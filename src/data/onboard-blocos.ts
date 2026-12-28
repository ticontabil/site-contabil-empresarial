// ============================================================================
// /onboard — telas novas de educação do cliente (primeira versão escrita a partir do esboço do gerente Márcio, 17/12/2026).
// REGRAS:
//   - Todo bloco nasce com `aprovado: false`: fica escondido na TV e na ficha-resumo até o Márcio aprovar o texto.
//     Para revisar, abra o /onboard com ?rascunho=1 (mostra os blocos ainda não aprovados). Aprovou? Troque para `true` aqui.
//   - Nenhum número de imposto, alíquota ou limite de faturamento escrito aqui: os do cliente vêm da ficha dele, preenchidos pela equipe.
//   - Sem percentual de economia de imposto e sem "o melhor", "líder", "incrível".
//   - "Nós" = contabilidade; a tela de direito NÃO dá resposta jurídica, só diz para quem levar o assunto.
//   - Cada tela tem no máximo ~6 linhas (leitura na TV). Itens com `func`/`contrata`/`atividades`/`regimes`/`campo` só aparecem quando a ficha pede
//     (mesmas regras de src/lib/onboard-regras.ts).
// ============================================================================
import type { Atividade, Precisa, Regime } from "../lib/onboard-regras.ts";
import { departamentos } from "./onboard.ts";
import type { Icone } from "./onboard-icones.ts";

/** Regras de exibição que um item, linha ou tela pode ter. */
export type Regras = { regimes?: Regime[]; func?: boolean; contrata?: boolean; atividades?: Atividade[]; campo?: "internet" | "estoque"; precisa?: Precisa };
export type Item = { texto: string; icone?: Icone } & Regras; // com ícone, a tela vira cartões; sem, vira lista

/** Atributos data-* que o script lê para esconder o que não vale para o cliente (ver visivel() em onboard-regras.ts). */
export function atributos(r: Regras): Record<string, string> {
  const a: Record<string, string> = {};
  if (r.regimes) a["data-regimes"] = r.regimes.join(" ");
  if (r.func !== undefined) a["data-func"] = r.func ? "sim" : "nao";
  if (r.contrata !== undefined) a["data-contrata"] = r.contrata ? "sim" : "nao";
  if (r.atividades) a["data-atividades"] = r.atividades.join(" ");
  if (r.campo) a["data-campo"] = r.campo;
  if (r.precisa) a["data-precisa"] = r.precisa;
  return a;
}

/** Os capítulos da reunião, na ordem. As telas de sempre (boas-vindas, escritório, departamentos) são o primeiro. */
export const capitulos = ["Quem somos", "Sua empresa", "Seu mês", "Cuidados", "Combinados"] as const;

/** Os blocos que a Marina pode ligar e desligar na ficha.
 *  A ORDEM DESTA LISTA É A ORDEM DAS TELAS NA APRESENTAÇÃO (ver telasDaFicha em src/lib/onboard-telas.ts). */
export const blocos: Record<string, { titulo: string; capitulo: (typeof capitulos)[number]; aprovado: boolean }> = {
  "quem-faz-o-que": { titulo: "Quem faz o quê", capitulo: "Sua empresa", aprovado: false },
  "honorarios": { titulo: "O que está nos honorários", capitulo: "Sua empresa", aprovado: false },
  "sua-empresa": { titulo: "Os dados da sua empresa", capitulo: "Sua empresa", aprovado: false },
  "regime-em-1-minuto": { titulo: "Seu regime em 1 minuto", capitulo: "Sua empresa", aprovado: false },
  "reserva-impostos": { titulo: "Quanto separar para os impostos", capitulo: "Sua empresa", aprovado: false },
  "dinheiro-da-empresa": { titulo: "Dinheiro da empresa não é dinheiro pessoal", capitulo: "Sua empresa", aprovado: false },
  "lucro-exemplo": { titulo: "Como saber se a empresa dá lucro", capitulo: "Sua empresa", aprovado: false },
  "notas-e-vendas": { titulo: "Vendas, compras e notas fiscais", capitulo: "Seu mês", aprovado: false },
  "o-que-enviar": { titulo: "O que enviar todo mês", capitulo: "Seu mês", aprovado: false },
  "calendario": { titulo: "Seu calendário", capitulo: "Seu mês", aprovado: false },
  ferramentas: { titulo: "Nossas ferramentas", capitulo: "Seu mês", aprovado: false },
  contratacao: { titulo: "Contratação de funcionários", capitulo: "Cuidados", aprovado: false },
  "custo-funcionario": { titulo: "Quanto custa um funcionário", capitulo: "Cuidados", aprovado: false },
  "antes-de-decidir": { titulo: "Antes de decidir, fale com a gente", capitulo: "Cuidados", aprovado: false },
  golpes: { titulo: "Segurança e golpes", capitulo: "Cuidados", aprovado: false },
  "nao-e-contabilidade": { titulo: "Isso não é com a contabilidade", capitulo: "Cuidados", aprovado: false },
  "com-quem-falo": { titulo: "Com quem eu falo", capitulo: "Combinados", aprovado: false },
  "teste-rapido": { titulo: "Teste rápido", capitulo: "Combinados", aprovado: false },
  "responsaveis": { titulo: "Quem cuida de quê na sua empresa", capitulo: "Combinados", aprovado: false },
  combinados: { titulo: "Combinados finais", capitulo: "Combinados", aprovado: false },
};

/** Gestoras que a Marina pode escolher em "Quem atende" (e que aparecem em "Com quem eu falo"). Fotos reais já usadas no site. */
export const equipe: Record<string, { nome: string; foto: string; enquadrar: string; departamento: string }> = {
  ...Object.fromEntries(
    departamentos.map((d) => [d.gestora.nome, { nome: d.gestora.nome, foto: d.gestora.foto, enquadrar: d.gestora.enquadrar, departamento: d.chave }]),
  ),
  // gestora do Departamento Geral: não é um dos 5 departamentos da apresentação, então nunca é a escolha automática; só entra se a ficha pedir
  Vanessa: { nome: "Vanessa", foto: "gestores/vanessa.jpg", enquadrar: "50% 30%", departamento: "geral" },
};

// ---------- quem faz o quê ----------
export const quemFazOQue = {
  titulo: "Quem faz o quê",
  nos: {
    titulo: "A contabilidade faz",
    itens: [
      { texto: "Organizamos a contabilidade" },
      { texto: "Calculamos impostos e guias" },
      { texto: "Entregamos as obrigações" },
      { texto: "Calculamos folha, férias e 13º", func: true },
      { texto: "Cuidamos de abertura e alvarás" },
    ] as Item[],
  },
  voce: {
    titulo: "Você faz",
    itens: [
      { texto: "Pagar as guias no prazo" },
      { texto: "Enviar extratos e notas todo mês" },
      { texto: "Emitir nota de cada venda", atividades: ["comercio", "industria"] },
      { texto: "Emitir nota de cada serviço", atividades: ["servico"] },
      { texto: "Avisar antes de contratar", contrata: true },
      { texto: "Não misturar conta pessoal" },
    ] as Item[],
  },
};

// ---------- seu regime em 1 minuto (sem números; os limites e as regras de cada regime entram na Etapa 3) ----------
export const regimeEmUmMinuto = {
  titulo: "Seu regime em 1 minuto",
  porRegime: {
    mei: { nome: "MEI", itens: [
      "Imposto fixo por mês, numa guia única",
      "Existe um limite de faturamento por ano: acompanhe com a gente",
      "Vender mais do que o limite muda o seu enquadramento",
      "Mesmo no MEI, o dinheiro da empresa não é o seu",
    ] },
    simples: { nome: "Simples Nacional", itens: [
      "Os impostos principais vêm reunidos numa guia por mês",
      "O valor depende do faturamento e da atividade da empresa",
      "Existe um limite de faturamento por ano",
      "Os sócios retiram por pró-labore ou lucro",
    ] },
    presumido: { nome: "Lucro Presumido", itens: [
      "Cada imposto tem a sua guia e o seu prazo",
      "O cálculo parte de uma presunção de lucro sobre o faturamento",
      "Exige mais organização e mais obrigações que o Simples",
      "Os sócios retiram por pró-labore ou lucro",
    ] },
    real: { nome: "Lucro Real", itens: [
      "O imposto é calculado sobre o lucro de verdade da empresa",
      "A contabilidade completa é a base de tudo: prazos mais rígidos",
      "Cada imposto tem a sua guia e o seu prazo",
      "Os sócios retiram por pró-labore ou lucro",
    ] },
  } as Record<Regime, { nome: string; itens: string[] }>,
};

// ---------- o que o cliente envia todo mês (o que acontece depois está em "Seu calendário") ----------
export const seuMes = {
  titulo: "O que enviar todo mês",
  itens: [
    { texto: "Extratos de todas as contas", icone: "extrato" },
    { texto: "Relatórios das maquininhas", icone: "maquininha" },
    { texto: "Notas de vendas e compras", icone: "nota" },
    { texto: "Comprovantes de despesas", icone: "sacola" },
    { texto: "Contratos de empréstimo", icone: "contrato" },
    { texto: "Movimentações dos sócios", icone: "pessoas" },
    { texto: "Dados dos funcionários", icone: "cracha", func: true },
    { texto: "Inventário do estoque", icone: "caixa", campo: "estoque" },
  ] as Item[],
  rodape: "Faltou algum documento? Avise e envie o que já tem.",
};

// ---------- telas com os dados do cliente (os valores vêm da ficha: ver dadosDaTela em src/lib/onboard-regras.ts) ----------
export type Quadro = { id: string;  regras?: Regras; pessoa?: string; titulo: string; chamada?: string; aviso?: string; linhas: ({ nome: string; dado?: string; valor?: string; total?: boolean; fatia?: boolean } & Regras)[]; rodape?: string };
export const quadros: Quadro[] = [
  {
    id: "sua-empresa", pessoa: "legalizacao", regras: { precisa: "empresa" }, titulo: "Os dados da sua empresa",
    linhas: [
      { nome: "CNPJ", dado: "cnpj" },
      { nome: "Atividades permitidas", dado: "atividades" },
      { nome: "Regime tributário", dado: "regime" },
      { nome: "Limite de faturamento", dado: "limite" },
      { nome: "Manter em dia", dado: "licencas" },
    ],
  },
  {
    id: "reserva-impostos", regras: { precisa: "reserva" }, titulo: "Quanto separar para os impostos",
    chamada: "Nem tudo o que entra na conta é seu.",
    linhas: [
      { nome: "Se você vender", valor: "R$ 10.000", regimes: ["simples", "presumido", "real"] },
      { nome: "Separe para os impostos", dado: "reserva", total: true, fatia: true, regimes: ["simples", "presumido", "real"] },
      { nome: "Fica para custos e lucro", dado: "sobra", fatia: true, regimes: ["simples", "presumido", "real"] },
      { nome: "Sua guia de cada mês", dado: "reserva", total: true, regimes: ["mei"] },
    ],
    rodape: "Valor estimado para a sua empresa hoje. Se as vendas mudarem, refazemos a conta.",
  },
  {
    id: "calendario", titulo: "Seu calendário",
    linhas: [
      { nome: "Envio dos documentos", dado: "dia-envio" },
      { nome: "Fechamento da folha", dado: "dia-folha", func: true },
      { nome: "Pagamento dos salários", dado: "dia-salarios", func: true },
      { nome: "Impostos e encargos", dado: "dia-impostos" },
      { nome: "Honorários contábeis", dado: "dia-honorarios" },
      { nome: "Obrigações anuais", valor: "Uma vez por ano" },
      { nome: "Certificados e alvarás", valor: "Antes de vencer" },
    ],
  },
  {
    id: "custo-funcionario", pessoa: "pessoal", regras: { contrata: true }, titulo: "Quanto realmente custa um funcionário?", aviso: "aviso-custo",
    linhas: [
      { nome: "Salário", dado: "salario", fatia: true },
      { nome: "Encargos", dado: "encargos", fatia: true },
      { nome: "Guardar para as férias", dado: "ferias", fatia: true },
      { nome: "Guardar para o 13º", dado: "decimo", fatia: true },
      { nome: "Benefícios", dado: "beneficios", fatia: true },
      { nome: "Custo por mês", dado: "custo", total: true },
    ],
    rodape: "Guarde todo mês: férias e 13º sempre chegam.",
  },
  {
    id: "responsaveis", regras: { precisa: "responsaveis" }, titulo: "Quem cuida de quê na sua empresa",
    linhas: [
      { nome: "Envia os documentos", dado: "resp-envio" },
      { nome: "Paga as guias", dado: "resp-pagamento" },
      { nome: "Fala com a gente", dado: "autorizados" },
    ],
    rodape: "Mudou alguém? Avise a contabilidade no mesmo dia.",
  },
];

/** ferramentas: a demonstração é ao vivo; a tela mostra os endereços oficiais (o telefone vem de site.ts, pela página) */
export const ferramentas = (telefone: string): Quadro => ({
  id: "ferramentas", pessoa: "atendimento", titulo: "Nossas ferramentas",
  linhas: [
    { nome: "Portal do cliente", valor: "portal.contabilempresarial.com.br" },
    { nome: "Pedidos de serviço", valor: "chamados.contabilempresarial.com.br" },
    { nome: "Telefone e WhatsApp", valor: telefone.replace(" (WhatsApp)", "") },
    { nome: "Atendimento", valor: "Segunda a sexta, das 8h às 18h" },
  ],
  rodape: "Vamos ver agora: onde chegam as guias e como enviar os documentos.",
});

// ---------- telas de dois cartões ----------
export const honorarios = { titulo: "O que está nos honorários", incluidos: "Já está incluído", aparte: "Cobrado à parte", vazio: "Nada por enquanto" };
export const retiradas = {
  titulo: "Como retirar dinheiro da empresa",
  cartoes: [
    { titulo: "Pró-labore", itens: ["É o pagamento do sócio que trabalha na empresa", "Tem valor combinado, todo mês", "Tem desconto de INSS"] },
    { titulo: "Distribuição de lucros", itens: ["É a parte do lucro que vai para os sócios", "Só existe quando a empresa dá lucro", "Precisa da contabilidade em dia"] },
  ],
  rodape: "Antes de uma retirada grande, fale com a gente.",
};

// ---------- telas de lista ----------
export type Lista = { id: string; bloco?: string; regras?: Regras; pessoa?: string; titulo: string; chamada?: string; chamadaMei?: string; itens: Item[] };
export const listas: Lista[] = [
  {
    id: "dinheiro-da-empresa", pessoa: "contabil", titulo: "Dinheiro da empresa não é dinheiro pessoal",
    chamada: "Vender R$ 50 mil não significa que você ganhou R$ 50 mil.",
    chamadaMei: "Vender R$ 6 mil não significa que você ganhou R$ 6 mil.", // R$ 50 mil não combina com o tamanho de um MEI
    itens: [
      { texto: "Conta da empresa separada da pessoal" },
      { texto: "Retirada tem nome: pró-labore ou lucro", regimes: ["simples", "presumido", "real"] },
      { texto: "No MEI, retire só o que realmente sobra", regimes: ["mei"] },
      { texto: "Colocou dinheiro seu? Avise para registrar" },
      { texto: "Conta pessoal paga pela empresa traz risco" },
    ],
  },
  {
    id: "notas-e-vendas", pessoa: "fiscal", titulo: "Vendas e notas fiscais",
    chamada: "Recebi R$ 5 mil no Pix. Foi venda, empréstimo ou transferência?",
    itens: [
      { texto: "Emita nota fiscal de cada venda", atividades: ["comercio", "industria"] },
      { texto: "Emita nota fiscal de cada serviço", atividades: ["servico"] },
      { texto: "Pix, cartão e dinheiro: explique cada entrada" },
      { texto: "O extrato não explica o Pix: conte para a gente" },
      { texto: "Cancelou ou devolveu? Avise para acertar a nota" },
      { texto: "Venda pela internet também tem nota", campo: "internet" },
    ],
  },
  {
    id: "compras", bloco: "notas-e-vendas", titulo: "Compras da empresa",
    itens: [
      { texto: "Compre no CNPJ da empresa, não no seu CPF", icone: "sacola" },
      { texto: "Exija nota de todos os fornecedores", icone: "nota" },
      { texto: "Devolveu uma compra? Guarde a nota da devolução", icone: "devolver" },
      { texto: "Controle o que entra e o que sai do estoque", icone: "caixa", campo: "estoque" },
    ],
  },
  {
    id: "contratacao", pessoa: "pessoal", regras: { contrata: true }, titulo: "Antes de contratar",
    chamada: "Quero contratar alguém para amanhã. O que faço hoje?",
    itens: [
      { texto: "Fale com o Departamento Pessoal antes do 1º dia" },
      { texto: "Separe os documentos da admissão" },
      { texto: "Exame de admissão antes de começar" },
      { texto: "Veja o que a segurança do trabalho exige da sua atividade" },
      { texto: "O registro vem antes do primeiro dia de trabalho" },
    ],
  },
  {
    id: "equipe-no-dia-a-dia", bloco: "contratacao", regras: { contrata: true }, titulo: "Com funcionário na equipe",
    itens: [
      { texto: "Controle de ponto todos os dias", icone: "relogio" },
      { texto: "Horas extras e faltas: informe todo mês", icone: "calendario" },
      { texto: "Férias e 13º: guarde dinheiro todo mês", icone: "cofre" },
      { texto: "Quer demitir? Fale com a gente antes", icone: "conversa" },
      { texto: "Pagamento por fora traz risco para você", icone: "alerta" },
    ],
  },
  {
    id: "antes-de-decidir", titulo: "Antes de decidir, fale com a gente",
    itens: [
      { texto: "Comprar veículo ou imóvel", icone: "carro" },
      { texto: "Contratar ou demitir", icone: "cracha", func: true },
      { texto: "Contratar o primeiro funcionário", icone: "cracha", func: false, contrata: true },
      { texto: "Abrir filial ou mudar de endereço", icone: "predio" },
      { texto: "Incluir outro sócio ou mudar de atividade", icone: "pessoas" },
      { texto: "Fazer financiamento ou retirada grande", icone: "dinheiro" },
      { texto: "Vender para outros estados ou crescer muito", icone: "subir" },
    ],
  },
  {
    id: "golpes", titulo: "Cuidado com golpes",
    itens: [
      { texto: "A Receita não manda guia por e-mail nem cobra por mensagem", icone: "email" },
      { texto: "Antes de pagar um boleto, confira o nome e o CNPJ de quem recebe", icone: "boleto" },
      { texto: "Ameaça de “CNPJ cancelado” por WhatsApp: desconfie", icone: "alerta" },
      { texto: "Nunca passe senhas nem o código que chega por SMS", icone: "cadeado" },
      { texto: "Certificado digital é a sua assinatura: não empreste", icone: "chave" },
      { texto: "Dúvida? Confirme com a gente pelo canal oficial", icone: "telefone" },
    ],
  },
];

// ---------- lucro: exemplo simples (valores ilustrativos, não são do cliente) ----------
type LinhaLucro = { nome: string; valor: string } & Regras;
const MAIORES: Regime[] = ["simples", "presumido", "real"]; // o MEI tem um exemplo do tamanho dele
/** as duas primeiras linhas: o nome do custo muda conforme o que a empresa faz */
const exemploLucro = (regimes: Regime[], vendas: string, custo: string): LinhaLucro[] => [
  { nome: "Vendas", valor: vendas, regimes },
  { nome: "Mercadorias vendidas", valor: custo, regimes, atividades: ["comercio"] },
  { nome: "Matéria-prima e produção", valor: custo, regimes, atividades: ["industria"] },
  { nome: "Materiais e terceiros", valor: custo, regimes, atividades: ["servico"] },
];
export const lucro = {
  titulo: "Como saber se a empresa dá lucro",
  aviso: "Exemplo com valores ilustrativos",
  linhas: [
    ...exemploLucro(MAIORES, "R$ 50.000", "− R$ 25.000"),
    { nome: "Funcionários", valor: "− R$ 8.000", func: true, regimes: MAIORES },
    { nome: "Impostos", valor: "− R$ 4.000", regimes: MAIORES },
    { nome: "Outras despesas", valor: "− R$ 7.000", regimes: MAIORES },
    ...exemploLucro(["mei"], "R$ 6.000", "− R$ 2.500"),
    { nome: "Funcionário", valor: "− R$ 1.900", func: true, regimes: ["mei"] },
    { nome: "Impostos e outras despesas", valor: "− R$ 600", regimes: ["mei"] },
  ] as LinhaLucro[],
  resultado: [
    { nome: "Lucro", valor: "R$ 6.000", func: true, regimes: MAIORES },
    { nome: "Lucro", valor: "R$ 14.000", func: false, regimes: MAIORES },
    { nome: "Lucro", valor: "R$ 1.000", func: true, regimes: ["mei"] },
    { nome: "Lucro", valor: "R$ 2.900", func: false, regimes: ["mei"] },
  ] as LinhaLucro[],
  rodape: "Faturamento, lucro e saldo no banco são coisas diferentes.",
};

// ---------- com quem eu falo ----------
export const comQuemFalo = {
  titulo: "Afinal, com quem eu falo?",
  linhas: [
    { assunto: "Impostos e notas fiscais", dep: "fiscal", nome: "Fiscal" },
    { assunto: "Funcionários e salários", dep: "pessoal", nome: "Departamento Pessoal", contrata: true },
    { assunto: "Lucro e movimentação bancária", dep: "contabil", nome: "Contábil" },
    { assunto: "Alvarás e alterações de cadastro", dep: "legalizacao", nome: "Legalização" },
    { assunto: "Boletos e honorários", dep: "financeiro", nome: "Financeiro" },
    { assunto: "Dúvidas gerais", dep: "atendimento", nome: "Atendimento" },
  ] as ({ assunto: string; dep: string; nome: string } & Regras)[],
};

// ---------- isso não é com a contabilidade ----------
// Os exemplos abaixo são só um rascunho para a tela ficar de pé: a lista real vem das perguntas que o atendimento mais recebe.
export const naoEContabilidade = {
  titulo: "Isso não é com a contabilidade",
  exemplos: [
    { pergunta: "Meu cliente não pagou. Posso cobrar na Justiça?", quem: "Advogado" },
    { pergunta: "Vou demitir por justa causa e posso ser processado.", quem: "Advogado trabalhista", func: true },
    { pergunta: "Preciso de um contrato com meu fornecedor.", quem: "Advogado" },
    { pergunta: "Quero registrar a minha marca.", quem: "Advogado ou agente de marcas" },
  ] as ({ pergunta: string; quem: string } & Regras)[],
  rodape: "Aqui ajudamos a entender os números; a decisão jurídica é com o seu advogado.",
};

// ---------- teste rápido (resposta aparece no clique) ----------
export const testeRapido = {
  // as seis perguntas do esboço; a de contratar só para quem tem ou vai ter funcionários
  perguntas: [
    { pergunta: "Posso pagar minha conta pessoal pela empresa?", cena: "carteiras", opcoes: ["Sim", "Não"], certa: 1, resposta: "Não. Misturar as contas confunde a contabilidade e traz risco. Retire o seu dinheiro de forma registrada." },
    { pergunta: "Todo Pix recebido é faturamento?", cena: "pix", opcoes: ["Sim", "Nem sempre"], certa: 1, resposta: "Nem sempre. Pode ser venda, empréstimo ou transferência. Conte para a gente o que foi cada entrada." },
    { pergunta: "Posso contratar primeiro e registrar depois?", cena: "registro", opcoes: ["Sim", "Não"], certa: 1, resposta: "Não. O registro vem antes do primeiro dia de trabalho.", contrata: true },
    { pergunta: "Se não vendi nada, ainda preciso enviar documentos?", cena: "sem-movimento", opcoes: ["Sim", "Não"], certa: 0, resposta: "Sim. Avise que o mês foi sem movimento: isso também é uma informação para a contabilidade." },
    { pergunta: "Se tenho dinheiro no banco, tive lucro?", cena: "saldo", opcoes: ["Sim", "Não"], certa: 1, resposta: "Não. Saldo no banco não é lucro: impostos, contas a pagar e fornecedores também passam por ali." },
    { pergunta: "Não recebi a guia do imposto. E agora?", cena: "guia", opcoes: ["Espero chegar", "Aviso vocês"], certa: 1, resposta: "Avise a contabilidade antes do vencimento. E nunca pague uma guia que chegou de desconhecidos." },
  ] as ({ pergunta: string; cena: string; opcoes: string[]; certa: number; resposta: string } & Regras)[],
};

// ---------- combinados finais (preenchidos pela Marina na ficha; a tela lê do servidor) ----------
export const combinadosTela = {
  titulo: "Combinados finais",
  vazio: "Nenhum combinado registrado ainda.",
  pendencias: "Pendências iniciais",
  proximo: "Próximo acompanhamento",
};

// ---------- ficha-resumo (A4): usa os mesmos textos das telas, para nunca dizerem coisas diferentes ----------
export const conteudoResumoBase = {
  nosso: quemFazOQue.nos.itens,
  voce: quemFazOQue.voce.itens,
  enviar: seuMes.itens,
  golpes: listas.find((l) => l.id === "golpes")!.itens,
  direito: naoEContabilidade.exemplos,
  comQuemFalo: comQuemFalo.linhas.map((l) => ({ ...l })),
};

/** Canais oficiais para o rodapé da ficha-resumo (nada pessoal): o telefone vem de site.ts, passado pela página. */
export const canaisResumo = (telefone: string) => [
  `Telefone e WhatsApp da Contábil: ${telefone.replace(" (WhatsApp)", "")}`,
  "Chamados: chamados.contabilempresarial.com.br",
  "Portal: portal.contabilempresarial.com.br",
  "Site: contabilempresarial.com.br",
];

/** telas dos departamentos no teste: um ícone por entrega (na ordem de departamentos[].lista, em onboard.ts);
 *  `textos` troca a lista quando a original é longa demais para ler na TV */
export const telasDeSetor: Record<string, { icones: Icone[]; textos?: string[] }> = {
  legalizacao: { icones: ["predio", "contrato", "chave", "extrato", "dinheiro", "cadeado"] },
  fiscal: { icones: ["boleto", "nota", "calendario"] },
  pessoal: { icones: ["email", "extrato", "pessoas"] },
  contabil: { icones: ["extrato", "subir", "calendario"] },
  atendimento: { icones: ["pessoas", "extrato", "conversa", "telefone"], textos: ["Seu pedido vai para a pessoa certa", "Tudo registrado e acompanhado", "Você não fica sem resposta", "Seguimos perto depois de contratar"] },
};

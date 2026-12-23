// ============================================================================
// /onboard — telas novas de educação do cliente (primeira versão escrita a partir do esboço do gerente Márcio, 17/12/2026).
// REGRAS:
//   - Todo bloco nasce com `aprovado: false`: fica escondido na TV e na ficha-resumo até o Márcio aprovar o texto.
//     Para revisar, abra o /onboard com ?rascunho=1 (mostra os blocos ainda não aprovados). Aprovou? Troque para `true` aqui.
//   - Nenhum número de imposto, alíquota ou limite de faturamento nesta etapa (isso é a Etapa 3, com o Fiscal conferindo).
//   - Sem percentual de economia de imposto e sem "o melhor", "líder", "incrível".
//   - "Nós" = contabilidade; a tela de direito NÃO dá resposta jurídica, só diz para quem levar o assunto.
//   - Cada tela tem no máximo ~6 linhas (leitura na TV). Itens com `func`/`contrata`/`atividades`/`regimes`/`campo` só aparecem quando a ficha pede
//     (mesmas regras de src/lib/onboard-regras.ts).
// ============================================================================
import type { Atividade, Regime } from "../lib/onboard-regras.ts";
import { departamentos } from "./onboard.ts";

/** Regras de exibição que um item, linha ou tela pode ter. */
export type Regras = { regimes?: Regime[]; func?: boolean; contrata?: boolean; atividades?: Atividade[]; campo?: "internet" | "estoque" };
export type Item = { texto: string } & Regras;

/** Atributos data-* que o script lê para esconder o que não vale para o cliente (ver visivel() em onboard-regras.ts). */
export function atributos(r: Regras): Record<string, string> {
  const a: Record<string, string> = {};
  if (r.regimes) a["data-regimes"] = r.regimes.join(" ");
  if (r.func !== undefined) a["data-func"] = r.func ? "sim" : "nao";
  if (r.contrata !== undefined) a["data-contrata"] = r.contrata ? "sim" : "nao";
  if (r.atividades) a["data-atividades"] = r.atividades.join(" ");
  if (r.campo) a["data-campo"] = r.campo;
  return a;
}

/** Os capítulos da reunião, na ordem. As telas de sempre (boas-vindas, escritório, departamentos) são o primeiro. */
export const capitulos = ["Quem somos", "Sua empresa", "Seu mês", "Cuidados", "Combinados"] as const;

/** Os blocos que a Marina pode ligar e desligar na ficha.
 *  A ORDEM DESTA LISTA É A ORDEM DAS TELAS NA APRESENTAÇÃO (ver telasDaFicha em src/lib/onboard-telas.ts). */
export const blocos: Record<string, { titulo: string; capitulo: (typeof capitulos)[number]; aprovado: boolean }> = {
  "quem-faz-o-que": { titulo: "Quem faz o quê", capitulo: "Sua empresa", aprovado: false },
  "regime-em-1-minuto": { titulo: "Seu regime em 1 minuto", capitulo: "Sua empresa", aprovado: false },
  "dinheiro-da-empresa": { titulo: "Dinheiro da empresa não é dinheiro pessoal", capitulo: "Sua empresa", aprovado: false },
  "lucro-exemplo": { titulo: "Como saber se a empresa dá lucro", capitulo: "Sua empresa", aprovado: false },
  "notas-e-vendas": { titulo: "Vendas, compras e notas fiscais", capitulo: "Seu mês", aprovado: false },
  "o-que-enviar": { titulo: "O que enviar e o que acontece todo mês", capitulo: "Seu mês", aprovado: false },
  ferramentas: { titulo: "Nossas ferramentas", capitulo: "Seu mês", aprovado: false },
  contratacao: { titulo: "Contratação de funcionários", capitulo: "Cuidados", aprovado: false },
  "antes-de-decidir": { titulo: "Antes de decidir, fale com a gente", capitulo: "Cuidados", aprovado: false },
  golpes: { titulo: "Segurança e golpes", capitulo: "Cuidados", aprovado: false },
  "nao-e-contabilidade": { titulo: "Isso não é com a contabilidade", capitulo: "Cuidados", aprovado: false },
  "com-quem-falo": { titulo: "Com quem eu falo", capitulo: "Combinados", aprovado: false },
  "teste-rapido": { titulo: "Teste rápido", capitulo: "Combinados", aprovado: false },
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
  rotulo: "(PAPÉIS)",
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
  rotulo: "(SEU REGIME)",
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
      "Os sócios retiram por pró-labore ou distribuição de lucros",
    ] },
    presumido: { nome: "Lucro Presumido", itens: [
      "Cada imposto tem a sua guia e o seu prazo",
      "O cálculo parte de uma presunção de lucro sobre o faturamento",
      "Exige mais organização e mais obrigações que o Simples",
      "Os sócios retiram por pró-labore ou distribuição de lucros",
    ] },
    real: { nome: "Lucro Real", itens: [
      "O imposto é calculado sobre o lucro de verdade da empresa",
      "A contabilidade completa é a base de tudo: prazos mais rígidos",
      "Cada imposto tem a sua guia e o seu prazo",
      "Os sócios retiram por pró-labore ou distribuição de lucros",
    ] },
  } as Record<Regime, { nome: string; itens: string[] }>,
};

// ---------- todo mês: o que o cliente envia e o que acontece depois (eram duas telas; juntas em 23/12/2026) ----------
export const seuMes = {
  rotulo: "(TODO MÊS)",
  titulo: "Seu mês com a contabilidade",
  enviar: {
    titulo: "Você envia",
    itens: [
      { texto: "Extratos de todas as contas" },
      { texto: "Relatórios de cartão" },
      { texto: "Notas de vendas e compras" },
      { texto: "Comprovantes de despesas e contratos de empréstimo" },
      { texto: "Dados dos funcionários", func: true },
      { texto: "Inventário do estoque", campo: "estoque" },
    ] as Item[],
  },
  depois: {
    titulo: "O que acontece depois",
    itens: [
      { texto: "Fechamos a folha", func: true },
      { texto: "Geramos as suas guias" },
      { texto: "Você paga até o vencimento" },
      { texto: "Todo ano: obrigações anuais, certificados e alvarás" },
    ] as Item[],
  },
};

// ---------- telas de lista ----------
export type Lista = { id: string; rotulo: string; titulo: string; chamada?: string; chamadaMei?: string; itens: Item[] };
export const listas: Lista[] = [
  {
    id: "dinheiro-da-empresa", rotulo: "(DINHEIRO DA EMPRESA)", titulo: "Dinheiro da empresa não é dinheiro pessoal",
    chamada: "Vender R$ 50 mil não significa que você ganhou R$ 50 mil.",
    chamadaMei: "Vender R$ 6 mil não significa que você ganhou R$ 6 mil.", // R$ 50 mil não combina com o tamanho de um MEI
    itens: [
      { texto: "Conta bancária da empresa separada da pessoal" },
      { texto: "Retirada tem nome: pró-labore ou distribuição de lucros", regimes: ["simples", "presumido", "real"] },
      { texto: "No MEI, retire só o que a atividade realmente sobra", regimes: ["mei"] },
      { texto: "Dinheiro que você coloca na empresa também se registra" },
      { texto: "Pagar despesa pessoal pela empresa traz risco" },
    ],
  },
  {
    id: "notas-e-vendas", rotulo: "(VENDAS E NOTAS)", titulo: "Vendas, compras e notas fiscais",
    chamada: "Recebi R$ 5 mil no Pix. Foi venda, empréstimo ou transferência?",
    itens: [
      { texto: "Emita nota fiscal de cada venda", atividades: ["comercio", "industria"] },
      { texto: "Emita nota fiscal de cada serviço", atividades: ["servico"] },
      { texto: "Pix, cartão e dinheiro: toda entrada precisa ser explicada" },
      { texto: "Compras da empresa no CNPJ, não no CPF" },
      { texto: "Vendas pela internet também têm nota e registro", campo: "internet" },
      { texto: "Controle o que entra e o que sai do estoque", campo: "estoque" },
      { texto: "Exija nota dos seus fornecedores" },
    ],
  },
  {
    id: "contratacao", rotulo: "(FUNCIONÁRIOS)", titulo: "Antes de contratar",
    chamada: "Quero contratar alguém para amanhã. O que faço hoje?",
    itens: [
      { texto: "Fale com o Departamento Pessoal antes do 1º dia", contrata: true },
      { texto: "Separe os documentos da admissão", contrata: true },
      { texto: "Exame de admissão antes de começar", contrata: true },
      { texto: "Controle de ponto, horas extras e faltas", contrata: true },
      { texto: "Férias e 13º: guarde dinheiro todo mês", contrata: true },
      { texto: "Pagamento por fora traz risco para você", contrata: true },
    ],
  },
  {
    id: "antes-de-decidir", rotulo: "(DECISÕES)", titulo: "Antes de decidir, fale com a gente",
    itens: [
      { texto: "Comprar veículo ou imóvel" },
      { texto: "Contratar ou demitir", func: true },
      { texto: "Contratar o primeiro funcionário", func: false, contrata: true },
      { texto: "Abrir filial ou mudar de endereço" },
      { texto: "Incluir outro sócio ou mudar de atividade" },
      { texto: "Fazer financiamento ou retirada grande" },
      { texto: "Vender para outros estados ou crescer muito" },
    ],
  },
  {
    id: "golpes", rotulo: "(SEGURANÇA)", titulo: "Cuidado com golpes",
    itens: [
      { texto: "A Receita não manda guia por e-mail nem cobra por mensagem" },
      { texto: "Antes de pagar um boleto, confira o nome e o CNPJ de quem recebe" },
      { texto: "Ameaça de “CNPJ cancelado” por WhatsApp: desconfie" },
      { texto: "Nunca passe senhas nem o código que chega por SMS" },
      { texto: "Dúvida? Confirme com a gente pelo canal oficial" },
    ],
  },
  {
    id: "ferramentas", rotulo: "(FERRAMENTAS)", titulo: "Nossas ferramentas",
    itens: [
      { texto: "Chamados: peça serviços e acompanhe cada pedido" },
      { texto: "Onde você recebe as guias e como envia os documentos" },
      { texto: "Canais e horários de atendimento" },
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
  rotulo: "(LUCRO)",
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
  rotulo: "(COM QUEM EU FALO)",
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
  rotulo: "(ISSO É COM OUTRO PROFISSIONAL)",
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
  rotulo: "(TESTE RÁPIDO)",
  // três perguntas para cada cliente: a do meio muda conforme ele tem (ou pretende ter) funcionários ou não
  perguntas: [
    { pergunta: "Posso pagar minha conta pessoal pela empresa?", resposta: "Não. Misturar as contas confunde a contabilidade e traz risco. Retire o seu dinheiro de forma registrada." },
    { pergunta: "Posso contratar primeiro e registrar depois?", resposta: "Não. O registro vem antes do primeiro dia de trabalho.", contrata: true },
    { pergunta: "Se não vendi nada, ainda preciso enviar documentos?", resposta: "Sim. Avise que o mês foi sem movimento: isso também é uma informação para a contabilidade.", contrata: false },
    { pergunta: "Não recebi a guia do imposto. E agora?", resposta: "Avise a contabilidade antes do vencimento. E nunca pague uma guia que chegou de desconhecidos." },
  ] as ({ pergunta: string; resposta: string } & Regras)[],
};

// ---------- combinados finais (preenchidos pela Marina na ficha; a tela lê do servidor) ----------
export const combinadosTela = {
  rotulo: "(COMBINADOS)",
  titulo: "Combinados finais",
  vazio: "Nenhum combinado registrado ainda.",
  pendencias: "Pendências iniciais",
  proximo: "Próximo acompanhamento",
};

// ---------- ficha-resumo (A4): usa os mesmos textos das telas, para nunca dizerem coisas diferentes ----------
export const conteudoResumoBase = {
  nosso: quemFazOQue.nos.itens,
  voce: quemFazOQue.voce.itens,
  enviar: seuMes.enviar.itens,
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

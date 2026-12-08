// ============================================================================
// Apresentação de integração do RH (/integracao), para cada pessoa admitida.
// Fonte das telas novas: PDF "Seja muito bem-vindo ao time" do RH (recebido em 02/12/2026).
// Até Missão/Visão/Valores, as telas são as da apresentação comercial (src/data/apresentacao.ts).
// Regra: nada inventado. Mudou uma regra, um benefício ou um convênio? Troque aqui.
// ============================================================================

/** Página de abertura, antes da apresentação. */
export const abertura = {
  // nome e tratamento: a Tathiana preenche na própria abertura (salvos no aparelho); sem nome, fica assim:
  saudacao: "Seja bem-vindo",
  nome: "ao time",
  rotulo: "(INTEGRAÇÃO DE NOVOS COLABORADORES)",
  botao: "Iniciar apresentação",
  papel: "Papel de boas-vindas",
  dica: "Use as setas do teclado para passar as telas",
};

/** Rótulo do contador da barra de progresso. */
export const atosRh = {
  boasVindas: "(BOAS-VINDAS)",
  diaADia: "(NO DIA A DIA)",
  tecnologia: "(TECNOLOGIA)",
  beneficios: "(BENEFÍCIOS)",
  fim: "(OBRIGADO)",
};

/** Capa (mesmo visual da comercial, com texto de boas-vindas). */
export const capa = {
  sobretitulo: "BOAS-VINDAS",
  titulo: "Seja bem-vindo, agora você faz parte do time e da nossa história",
  apoio: "Estamos muito felizes que você tenha se juntado a nós.",
  nomeGigante: "CONTÁBIL EMPRESARIAL",
};

/** Quem somos: mesma tela da comercial, sem a faixa das filiais e com a fachada em alta resolução
 *  ("Contábil Empresarial/Fachada.jpg", 8160×4592, reduzida para 3200 px). */
export const quemSomosFoto = { arquivo: "matriz-fachada-hd.jpg", descricao: "Entrada da matriz em Itumbiara, com a placa da Contábil sobre a porta" };

export const cidades = {
  rotulo: "(ONDE ATUAMOS)",
  titulo: "Quatro cidades. Um time só.",
  lista: [
    { nome: "Itumbiara", uf: "GO", tipo: "MATRIZ", foto: "fachadas/itumbiara.jpg" },
    { nome: "Uberlândia", uf: "MG", tipo: "FILIAL", foto: "fachadas/uberlandia.jpg" },
    { nome: "Goiânia", uf: "GO", tipo: "FILIAL", foto: "fachadas/goiania.jpg" },
    { nome: "Cachoeira Dourada", uf: "GO", tipo: "FILIAL", foto: "fachadas/cachoeira-dourada.jpg" },
  ],
};

/**
 * Organograma (página 10 do PDF). Fotos em src/assets/apresentacao/gestores (todos assinaram o termo de uso de imagem).
 * nivel: 0 direção, 1 gerência geral, 2 apoio à gestão (ao lado da gerência), 3 gestores de cada setor.
 */
export const organograma = {
  rotulo: "(ESTRUTURA ORGANIZACIONAL)",
  titulo: "Quem é quem. Na Contábil.",
  pessoas: [
    { nivel: 0, nome: "Olavo Mateus Jr", cargo: "Contador", foto: "gestores/olavo.jpg", enquadrar: "50% 25%" },
    { nivel: 0, nome: "Josiney Mateus", cargo: "Contador", foto: "gestores/josiney.jpg", enquadrar: "50% 25%" },
    { nivel: 1, nome: "Márcio Silva", cargo: "Gerente Geral", foto: "gestores/marcio.jpg", enquadrar: "50% 22%", icone: "gestao" },
    { nivel: 2, nome: "Kênia Mara", cargo: "Gestora de Processos", foto: "gestores/kenia.jpg", enquadrar: "50% 25%", icone: "ajustes" },
    { nivel: 2, nome: "Tathiana Oliveira", cargo: "Recursos Humanos", foto: "gestores/tathiana.jpg", enquadrar: "50% 25%", icone: "pessoal" },
    { nivel: 3, nome: "Ludmila", cargo: "Gestora Fiscal", foto: "gestores/ludmila.jpg", enquadrar: "50% 28%", icone: "fiscal" }, // no lugar da Bruna Miranda desde 04/12/2026
    { nivel: 3, nome: "Ana Júlia", cargo: "Gestora Contábil", foto: "gestores/ana-julia.jpg", enquadrar: "35% 24%", icone: "contabil" },
    { nivel: 3, nome: "Vanessa", cargo: "Gestora do Depto. Geral", foto: "gestores/vanessa.jpg", enquadrar: "50% 30%", icone: "gestao" },
    { nivel: 3, nome: "Michelly", cargo: "Gestora de Legalização", foto: "gestores/michele.jpg", enquadrar: "50% 30%", icone: "legalizacao" },
    { nivel: 3, nome: "Naiara", cargo: "Gestora do Depto. Pessoal", foto: "gestores/naiara.jpg", enquadrar: "50% 22%", icone: "pessoal" },
    { nivel: 3, nome: "Marina", cargo: "Gestora de Atendimento", foto: "gestores/marina.jpg", enquadrar: "55% 34%", icone: "atendimento" },
    { nivel: 3, nome: "Pedro Vanin", cargo: "Gestor Comercial", foto: "gestores/pedro.jpg", enquadrar: "50% 22%", icone: "comercial" },
  ],
  /** Uma legenda por passo (o último passo acende o time inteiro). */
  legendas: [
    { titulo: "Direção", texto: "Os sócios Olavo Júnior e Josiney, contadores, estão à frente da Contábil." },
    { titulo: "Gerência geral", texto: "Abaixo da direção, o Márcio é o gerente geral." },
    { titulo: "Processos e RH", texto: "Ao lado da gerência: a Kênia, gestora de processos, e a Tathiana, de Recursos Humanos." },
    { titulo: "Gestores de cada setor", texto: "Cada setor tem o seu gestor: Fiscal, Contábil, Departamento Geral, Legalização, Departamento Pessoal, Atendimento e Comercial." },
    { titulo: "O time de gestão", texto: "São essas as pessoas que você vai encontrar no dia a dia." },
  ],
};

export const horario = {
  rotulo: "(PONTUALIDADE)",
  titulo: "O tempo é valioso. Respeite e registre o ponto corretamente.",
  itens: [
    { numero: "08h às 18h", texto: "Horário de trabalho, de segunda a sexta-feira." },
    { numero: "1h30", texto: "De intervalo para o almoço." },
    { numero: "15 min", texto: "De intervalo para o lanche da tarde." },
    { numero: "até 2h", texto: "De horas extras por dia, somente com autorização do gestor." },
    { numero: "24h", texto: "Prazo para anexar atestados e declarações no sistema de ponto e entregar ao Departamento Pessoal." },
  ],
};

export const uniforme = {
  rotulo: "(APRESENTAÇÃO PESSOAL)",
  titulo: "Uniforme. É obrigatório.",
  itens: [
    { titulo: "Camisa", texto: "Fornecida pela empresa." },
    { titulo: "Calça preta", texto: "Jeans ou social." },
    { titulo: "Calçado", texto: "Sapato fechado ou sandália presa ao calcanhar." },
    { titulo: "Homens", texto: "Barba feita e cabelo curto." },
  ],
};

export const regimento = {
  rotulo: "(REGIMENTO INTERNO)",
  titulo: "Os nossos mandamentos. Pilares do nosso ambiente de trabalho.",
  itens: [
    { titulo: "Tratamento justo", texto: "Respeito aos seus colegas e à hierarquia é fundamental." },
    { titulo: "Cuidado com o patrimônio", texto: "Zelar pelos materiais, equipamentos e recursos da empresa é responsabilidade de todos." },
    { titulo: "Uso da internet", texto: "De forma consciente e profissional, sujeito a monitoramento conforme as normas internas e a legislação." },
    { titulo: "Confidencialidade", texto: "Manter o sigilo das informações internas e dos dados da empresa e dos clientes." },
    { titulo: "Promoções", texto: "O crescimento profissional é baseado no desempenho, nas competências e nos resultados." },
    { titulo: "Ética financeira", texto: "É proibido aceitar vantagens ou benefícios indevidos." },
    { titulo: "Direitos e deveres", texto: "Cumprir a CLT, o contrato de trabalho e as normas internas, respeitando os direitos e deveres de todos." },
  ],
};

export const conduta = {
  rotulo: "(CONDUTA E CONVIVÊNCIA)",
  titulo: "Como a gente convive. Todos os dias.",
  itens: [
    "Comunicação sempre respeitosa, profissional e sem apelidos.",
    "Evite falar alto.",
    "Mantenha o seu espaço e as áreas comuns limpos e organizados.",
    "Traga a sua garrafinha: evite descartáveis.",
    "Mudou endereço, estado civil ou teve filhos? Informe ao Departamento Pessoal.",
    "Período de experiência: 45 dias, prorrogável por mais 45.",
    "Proibido álcool, cigarro e relações amorosas no ambiente de trabalho.",
  ],
  regraDeOuro: "Trate os outros como gostaria de ser tratado.",
};

export const programa5s = {
  rotulo: "(PROGRAMA 5S)",
  titulo: "Melhorar sempre. Um senso de cada vez.",
  apoio: "O Programa 5S visa melhorar continuamente a nossa cultura organizacional.",
  sensos: [
    { n: "1S", nome: "Utilização", texto: "Manter no espaço de trabalho somente o necessário." },
    { n: "2S", nome: "Ordenação", texto: "Organizar o espaço de trabalho de forma eficaz." },
    { n: "3S", nome: "Limpeza", texto: "Ambiente limpo, mente limpa." },
    { n: "4S", nome: "Normatização", texto: "Padronização de normas é a chave." },
    { n: "5S", nome: "Autodisciplina", texto: "Seja proativo e responsável." },
  ],
};

export const beneficios = {
  rotulo: "(BENEFÍCIOS)",
  titulo: "Cuidar de você. Também faz parte.",
  nota: "Todos podem ser solicitados após o período de experiência.",
  itens: [
    { nome: "Uniben", valor: "Valor conforme a idade" },
    { nome: "Uniodonto", valor: "R$ 34,99" },
    { nome: "Odonto Prev", valor: "R$ 24,95" },
  ],
};

export const convenios = {
  rotulo: "(CONVÊNIOS)",
  titulo: "Vantagens na cidade. Com desconto em folha.",
  apoio: "Convênios exclusivos para os nossos colaboradores, com desconto direto em folha de pagamento junto aos nossos parceiros.",
  parceiros: [
    { nome: "HeimBurger Hamburgueria", logo: "heimburger.png" },
    { nome: "Bonzai Sushi Bar", logo: "bonzai.png" },
    { nome: "Paparazzi Café", logo: "paparazzi.png" },
    { nome: "Casarão Bar e Pizzaria", logo: "casarao.png" },
    { nome: "Drogaria Santa Rita", logo: "santa-rita.png" },
    { nome: "Drogarias Ultra Popular", logo: "ultra-popular.png" },
    { nome: "Unconventional", logo: "unconventional.png" },
    { nome: "Diverse", logo: "diverse.png" },
    { nome: "Rede de Postos Express", logo: "express.png" },
    { nome: "Açaiteria do Zé", logo: "acaiteria-do-ze.png" },
    { nome: "Estação Açaí", logo: "estacao-acai.png" },
  ],
};

export const encerramento = {
  rotulo: "(OBRIGADO)",
  titulo: "Obrigado por se juntar a nós.",
  textos: [
    "Sua presença aqui amplia as nossas capacidades e nos enche de entusiasmo.",
    "Juntos, podemos criar um ambiente de trabalho mais eficiente e agradável.",
  ],
  frase: "Não espere por oportunidades, crie-as. O sucesso é construído a cada passo, com dedicação, coragem e perseverança.",
  foto: { arquivo: "video/equipe-matriz.jpg", descricao: "Equipe da matriz em Itumbiara" },
};

// ---------------------------------------------------------------------------
// Bloco (TECNOLOGIA): três telas da T.I. para quem chega (acrescentado em 07/12/2026).
// Textos montados pela T.I. a partir da estrutura atual da Contábil: revisar com a T.I. antes de mudar.
// ---------------------------------------------------------------------------

/** Abertura do bloco: só anuncia o tema e o que vem nas três telas seguintes. */
export const aberturaTi = {
  rotulo: "(TECNOLOGIA)",
  titulo: "Tecnologia no seu dia a dia",
  forte: "Tecnologia",
  leve: "no seu",
  acento: "dia a dia",
  apoio: "O que você precisa saber para trabalhar com segurança e tranquilidade.",
  temas: ["Seus acessos", "Segurança digital", "Suporte de T.I."],
  giro: "TECNOLOGIA · SEGURANÇA · SUPORTE · ",
  nomeGigante: "TECNOLOGIA",
};

export const acessos = {
  rotulo: "(SEUS ACESSOS)",
  titulo: "Tudo pronto para você. É só entrar.",
  itens: [
    { icone: "computador", nome: "Usuário da rede", texto: "O seu login do computador, criado pela T.I. É pessoal e dá acesso ao computador e às pastas da rede." },
    { icone: "email", nome: "E-mail", texto: "O seu endereço @contabilempresarial.com.br, para falar com clientes e colegas." },
    { icone: "chat", nome: "Chat interno", texto: "chat.contabilempresarial.com.br: a conversa do dia a dia entre os setores." },
    { icone: "pasta", nome: "Pasta da rede", texto: "Os arquivos dos clientes ficam na rede (unidade T:), sempre no padrão do Arquivo Digital." },
  ],
};

export const seguranca = {
  rotulo: "(SEGURANÇA DIGITAL)",
  titulo: "Cuidar dos dados. É dever de todos.",
  itens: [
    { titulo: "Senha é pessoal", texto: "Não compartilhe e não anote em papel. Use uma senha forte, só sua." },
    { titulo: "Saiu da mesa? Bloqueie", texto: "Tecla Windows + L. O computador fica protegido em um segundo." },
    { titulo: "Desconfie de e-mails", texto: "Links, anexos e pedidos urgentes de senha ou pagamento: na dúvida, não clique." },
    { titulo: "Só programas autorizados", texto: "Instalar programas é com a T.I. Nada de baixar por conta própria." },
    { titulo: "Sigilo e monitoramento", texto: "Dados de clientes são protegidos pela LGPD: nada de enviar para e-mail ou WhatsApp pessoal. Os computadores têm o WorkMonitor, que acompanha em tempo real tudo o que é feito na máquina." },
    { titulo: "Avise na hora", texto: "Clicou em algo estranho? Fale com a T.I. imediatamente: quanto antes, menor o estrago." },
  ],
};

export const suporte = {
  rotulo: "(SUPORTE DE T.I.)",
  titulo: "Algo deu errado. Abra um chamado.",
  itens: [
    "Esqueceu a senha ou precisa redefini-la.",
    "Computador, impressora ou internet com problema.",
    "Precisa de acesso a uma pasta, a um sistema ou a um programa.",
    "Recebeu um e-mail ou uma mensagem suspeita.",
    "Equipamento novo, troca ou manutenção.",
  ],
  chamadosRotulo: "(CHAMADOS)",
  chamadosEndereco: "chamados.contabilempresarial.com.br",
  frase: "Na dúvida, não clique. Abra um chamado.",
};

/** Papel de boas-vindas (A4 deitado, arte do Hiago de 08/12/2026): as frases que a Tathiana pode escolher
 *  na central. "t" é o tratamento: "a" (bem-vinda) ou "o" (bem-vindo). A 4ª frase da lista original saiu. */
export const papel = {
  frases: [
    (_t: "a" | "o") => "Hoje começa uma nova etapa, e ficamos felizes que ela seja aqui com a gente. Pergunte, aprenda e conte com o time: seu lugar já está pronto.",
    (_t: "a" | "o") => "Desde 1984, a Contábil Empresarial cresce com pessoas que chegam para somar. Agora você faz parte dessa história. Que seja um caminho de aprendizado, parceria e conquistas.",
    (_t: "a" | "o") => "Que bom ter você aqui! Cada pessoa que chega traz um jeito novo de enxergar as coisas, e a gente quer conhecer o seu. Não tenha receio de perguntar: aqui ninguém caminha sozinho.",
    (t: "a" | "o") => `Todo primeiro dia tem um pouco de ansiedade e muita novidade. Respire fundo: você está cercad${t} de pessoas dispostas a ajudar. Seja muito bem-vind${t} à nossa equipe.`,
  ],
  minhaMax: 400,
};

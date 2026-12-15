// ============================================================================
// /onboard — reunião de boas-vindas para cada cliente novo (TV 4K da sala de reunião).
// Fonte: Figma "Apresentações" / página L&S Colchões (frames 1 a 9), recebido em 09/12/2026.
// Regra do Hiago: quando o Figma e o site não batem, vale o SITE (texto e foto), que é atualizado todo dia.
//   - Fiscal: Ludmila (o Figma ainda tinha a Bruna Miranda).
//   - Atendimento: foto da Marina (o Figma tinha a foto da Bruna com o nome da Marina).
//   - Segmentos: "30+", como no site (o Figma dizia "+ 32 seguimentos").
//   - Unidades: as 4 do site (Itumbiara, Goiânia, Uberlândia e Cachoeira Dourada).
//   - Escritório: foto atual da fachada (o Figma usava a antiga).
//   - Atendimento: o item repetido ("Direcionamos cada solicitação...") aparece uma vez só.
// Só a logo do cliente muda de reunião para reunião: ela é escolhida na abertura e fica só no navegador.
// ============================================================================
import { numeroClientes } from "./apresentacao.ts";

export const abertura = {
  rotulo: "(REUNIÃO DE BOAS-VINDAS)",
  titulo: "Logo do cliente",
  ajuda: "Escolha o arquivo da logo (PNG, JPG ou WEBP, de no máximo 2,5 MB). Se o cliente não tiver logo, toque em Nome e escreva o nome dele. Vale para todos os computadores até alguém trocar.",
  nomeExemplo: "Nome do cliente",
  botao: "Iniciar apresentação",
  dica: "Setas, espaço ou passador de slides para avançar · F para tela cheia",
  dicaToque: "Toque na direita da tela (ou deslize) para avançar, na esquerda para voltar",
  girar: "Gire o aparelho para ver a apresentação na tela toda",
  verTutorial: "Como configurar a logo?",
};

/**
 * Logos de clientes já guardadas no site (public/onboard-clientes/). Abrem pelo link /onboard?cliente=<chave>,
 * que já entra com a logo escolhida. Sem link, a logo continua sendo escolhida do computador na abertura.
 * fundo: "claro" (cartão branco), "escuro" (cartão preto, para logo branca) ou "nenhum".
 * Cliente sem logo: deixe sem `arquivo` e o nome aparece no lugar da logo.
 */
export const clientes: Record<string, { nome: string; arquivo?: string; fundo: "claro" | "escuro" | "nenhum" }> = {
  "barcelos-advocacia": { nome: "Barcelos Advocacia", arquivo: "/onboard-clientes/barcelos-advocacia.svg", fundo: "nenhum" }, // 09/12/2026
};

export const capa = {
  rotulo: "COMEÇANDO JUNTOS",
  titulo: "Bem-vindos!",
};

export const boasVindas = {
  rotulo: "(BOAS-VINDAS)",
  // foto do time em frente à matriz (Fotos da equipe/Foto horizontal.jpg, recortada no formato do quadro), pedida pelo Hiago em 09/12/2026
  foto: { arquivo: "equipe-fachada.jpg", descricao: "Equipe da Contábil Empresarial em frente à matriz, em Itumbiara" },
  // mosaico com a foto de cada colaborador, montado da pasta "Fotos colaboradores" (10/12/2026)
  mosaico: "/onboard-equipe/mosaico.webp",
  titulo: "Seja muito bem-vindo!",
  // {1984} vira negrito
  paragrafos: [
    "A partir de agora, a sua empresa conta com uma equipe dedicada a cuidar da sua contabilidade com a seriedade e a proximidade que construímos {desde 1984}.",
    "Nesta apresentação, você vai conhecer quem somos, como trabalhamos e quem são as pessoas responsáveis por cada etapa do seu atendimento.",
  ],
  slogan: "Tradição que se traduz em resultados.",
};

export const escritorio = {
  rotulo: "(QUEM SOMOS)",
  foto: { arquivo: "fachadas/itumbiara.jpg", descricao: "Fachada da matriz em Itumbiara (GO)" },
  titulo: "Nosso escritório",
  subtitulo: "Mais de 40 anos de história",
  texto: "Fundada em 1984 pelo Dr. Geraldo Augusto Mateus e fortalecida por Olavo Mateus Tinôco, a Contábil Empresarial é hoje liderada por Olavo Mateus Tinôco Júnior e Josiney Campos Mateus.",
  numeros: [
    { forte: `${numeroClientes.sufixo}${numeroClientes.valor}`, texto: "clientes atendidos" },
    { forte: "30+", texto: "segmentos" },
    { forte: "4 unidades", texto: "Itumbiara, Goiânia, Uberlândia e Cachoeira Dourada" },
    { forte: "4 departamentos", texto: "especializados, trabalhando de forma integrada" },
  ],
};

export type Departamento = {
  chave: string;
  fundo: string;
  rotulo: string;
  nome: string;
  chamada: string;
  texto: string;
  tituloLista: string;
  lista: string[];
  gestora: { nome: string; foto: string; enquadrar: string };
};

export const departamentos: Departamento[] = [
  {
    chave: "legalizacao",
    fundo: "onboard-fundos/legalizacao.jpg", // foto de fundo do slide no Figma
    rotulo: "(DEPARTAMENTO 01)",
    nome: "Legalização",
    chamada: "Sua empresa regularizada e pronta para operar.",
    texto: "Cuidamos de toda a parte burocrática: abertura, alterações contratuais, inscrições, alvarás, licenças e certificados.",
    tituloLista: "Entregáveis",
    lista: ["Abertura de empresa", "Alteração contratual", "Certificado digital", "Certificados em geral", "Regularização de débitos", "Alvarás e licenças"],
    gestora: { nome: "Michelly", foto: "gestores/michele.jpg", enquadrar: "50% 30%" },
  },
  {
    chave: "fiscal",
    fundo: "onboard-fundos/fiscal.jpg", // foto de fundo do slide no Figma
    rotulo: "(DEPARTAMENTO 02)",
    nome: "Fiscal",
    chamada: "Impostos em dia, sem surpresas.",
    texto: "Apuramos seus tributos, entregamos as obrigações acessórias e acompanhamos o enquadramento tributário mais adequado para o seu negócio.",
    tituloLista: "Entregáveis",
    lista: ["Envio das guias de impostos", "Envio de notas fiscais pelo cliente", "Obrigações acessórias"],
    gestora: { nome: "Ludmila", foto: "gestores/ludmila.jpg", enquadrar: "50% 28%" },
  },
  {
    chave: "pessoal",
    fundo: "onboard-fundos/pessoal.jpg", // foto de fundo do slide no Figma
    rotulo: "(DEPARTAMENTO 03)",
    nome: "Departamento Pessoal",
    chamada: "Cuidando de quem faz sua empresa acontecer.",
    texto: "Administramos toda a rotina dos seus colaboradores: admissões, folha de pagamento, férias, 13º, rescisões e encargos trabalhistas.",
    tituloLista: "Entregáveis",
    lista: ["Envio de informações da folha pelo cliente", "Entrega da folha e holerites", "Admissão / rescisão"],
    gestora: { nome: "Naiara", foto: "gestores/naiara.jpg", enquadrar: "50% 22%" },
  },
  {
    chave: "contabil",
    fundo: "onboard-fundos/contabil.jpg", // foto de fundo do slide no Figma
    rotulo: "(DEPARTAMENTO 04)",
    nome: "Contábil",
    chamada: "Os números que orientam suas decisões.",
    texto: "Organizamos a escrituração e produzimos os relatórios que mostram a saúde financeira da sua empresa, como balancetes, balanço patrimonial e DRE.",
    tituloLista: "Entregáveis",
    lista: ["Envio de extratos e documentos pelo cliente", "Balancete mensal", "Balanço anual"],
    gestora: { nome: "Ana Júlia", foto: "gestores/ana-julia.jpg", enquadrar: "35% 24%" },
  },
  {
    chave: "atendimento",
    fundo: "onboard-fundos/atendimento.jpg", // foto de fundo do slide no Figma
    rotulo: "(ATENDIMENTO)",
    nome: "Atendimento",
    chamada: "Ao seu lado do início ao fim.",
    texto: "Nosso time de atendimento é o elo entre a sua empresa e todos os nossos departamentos. É ele quem garante que cada demanda chegue à pessoa certa e seja resolvida no prazo.",
    tituloLista: "Como funciona",
    lista: [
      "Direcionamos cada solicitação para o departamento e o analista responsável.",
      "Registramos, organizamos e acompanhamos todos os seus pedidos até a conclusão.",
      "Você não fica sem resposta: acompanhamos cada etapa e mantemos você informado.",
      "Depois da contratação, seguimos próximos para garantir que tudo esteja funcionando como combinado.",
    ],
    gestora: { nome: "Marina", foto: "gestores/marina.jpg", enquadrar: "55% 34%" },
  },
];

export const encerramento = {
  topo: "Começamos juntos. Crescemos juntos.",
  titulo: "Obrigado pela confiança!",
  // {…} vira negrito
  texto: "Conte com a {Contábil Empresarial} em cada etapa do seu negócio.",
  slogan: "Tradição que se traduz em resultados.",
};

/** Mini tutorial da abertura: aparece na primeira vez em cada aparelho (e pelo link "Como configurar a logo?"). */
export const tutorial = [
  { titulo: "Escolha a logo do cliente", texto: "Clique em “Escolher arquivo” e selecione a logo (PNG, JPG ou WEBP, de até 2,5 MB). Ela aparece na prévia logo abaixo. Cliente sem logo? Clique em “Nome” e escreva o nome dele: ele aparece no lugar da logo." },
  { titulo: "Confira o fundo", texto: "Se a logo ficou apagada ou cortada, troque o fundo entre Claro, Escuro e Sem fundo até ela aparecer bem na prévia." },
  { titulo: "Clique em Salvar", texto: "A logo vai para o servidor: fica guardada e já aparece sozinha nas próximas vezes, em qualquer computador, até alguém trocar. Sem clicar em Salvar, ela vale só nesta tela." },
  { titulo: "Inicie a apresentação", texto: "Clique em “Iniciar apresentação”. Para trocar a logo durante a apresentação, toque na logo da Contábil no canto da tela (ou aperte a tecla L)." },
];

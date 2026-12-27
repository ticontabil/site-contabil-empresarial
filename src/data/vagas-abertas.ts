// Vagas abertas com página própria (/vaga-<slug>) e formulário que envia o currículo em PDF ao servidor
// (public/api/candidatura.php → e-mail para vagas@contabilempresarial.com.br).
// Texto dos cartazes enviados pelo Hiago em 30/11/2026. Para encerrar uma vaga: ativa = false. Vaga nova: a imagem de prévia do link vai em public/og-vaga-<slug>.jpg (1200x630); sem ela, vale a das vagas em geral.
// A cidade não estava nos cartazes: ficou a matriz (Itumbiara - GO) até alguém dizer outra.

export type VagaAberta = {
  ativa: boolean;
  slug: string;
  titulo: string;
  area: string; // linha de baixo do título no cartaz
  local: string;
  cidade: string; // para o Google (JobPosting)
  estado: string;
  publicada: string; // AAAA-MM-DD
  cartaz: string; // em src/assets/apresentacao/
  responsabilidades: string[];
  perfil?: string[];
  oferecemos: string[];
  papel?: string; // "Seu papel" (some da página quando o cartaz não tem)
  pj?: boolean; // contrato como Pessoa Jurídica (no Google: CONTRACTOR em vez de FULL_TIME)
  portfolio?: boolean; // o formulário ganha um campo (opcional) para o link do portfólio
};

export const EMAIL_VAGAS = "vagas@contabilempresarial.com.br";

export const vagasAbertas: VagaAberta[] = [
  {
    ativa: false, // retirada em 02/12/2026: o cartaz estava errado; vai entrar outra vaga no lugar
    slug: "social-midia-junior",
    titulo: "Social Mídia Júnior",
    area: "Captação de Conteúdo Digital, Marketing e Comunicação",
    local: "Itumbiara - GO",
    cidade: "Itumbiara",
    estado: "GO",
    publicada: "2026-11-30",
    cartaz: "vagas/social-midia-junior.jpg",
    responsabilidades: [
      "Captar fotos e vídeos da rotina da empresa",
      "Gravar vídeos institucionais com os colaboradores",
      "Produzir Stories e postar no Feed e Reels",
      "Fazer edições simples (cortes, luz e legendas)",
      "Cobrir eventos, treinamentos e ações internas e externas",
      "Sugerir ideias e acompanhar as tendências das redes",
      "Organizar o banco de fotos e vídeos",
      "Ter boa comunicação com a equipe e com os colaboradores",
    ],
    oferecemos: ["Salário fixo", "Benefícios"],
    papel: "Mostrar quem somos por trás das câmeras e fortalecer nossa marca. Quer fazer parte?",
  },
  {
    ativa: false, // retirada em 04/12/2026, a pedido do Hiago
    slug: "auxiliar-administrativo", // era auxiliar-de-arquivo até 30/11/2026 (o endereço antigo redireciona no .htaccess)
    titulo: "Auxiliar Administrativo",
    area: "Organização e Gestão de Documentos, Arquivo e Rotinas Administrativas",
    local: "Itumbiara - GO",
    cidade: "Itumbiara",
    estado: "GO",
    publicada: "2026-11-30",
    cartaz: "vagas/auxiliar-administrativo.jpg",
    responsabilidades: [
      "Organizar, classificar e arquivar documentos físicos e digitais",
      "Controlar a entrada e a saída de documentos e pastas",
      "Localizar e disponibilizar documentos às equipes quando solicitado",
      "Manter o arquivo organizado, identificado e atualizado",
      "Apoiar nas rotinas administrativas do setor",
    ],
    perfil: [
      "Organização, atenção aos detalhes e responsabilidade",
      "Cuidado com a confidencialidade das informações",
      "Boa comunicação e vontade de aprender",
      "Conhecimentos básicos de informática",
    ],
    oferecemos: ["Salário fixo", "Benefícios"],
    papel: "Manter tudo no lugar para que nossas equipes encontrem o que precisam, na hora certa. Quer fazer parte?",
  },
  {
    ativa: true,
    slug: "consultor-comercial-goiania",
    titulo: "Consultor Comercial",
    area: "Vendas e Relacionamento com Clientes, Prospecção e Novos Negócios",
    local: "Goiânia - GO",
    cidade: "Goiânia",
    estado: "GO",
    publicada: "2026-12-01",
    cartaz: "vagas/consultor-comercial-goiania.jpg", // cartaz "Vaga Comercial Goiânia" (crachá), enviado pelo Hiago em 01/12/2026
    pj: true,
    responsabilidades: [
      "Prospectar novos clientes para os serviços contábeis",
      "Realizar contatos por telefone, WhatsApp, e-mail e visitas comerciais",
      "Identificar oportunidades de negócio e apresentar soluções da empresa",
      "Elaborar propostas comerciais e acompanhar negociações",
      "Manter relacionamento e acompanhamento dos leads até o fechamento do contrato",
    ],
    perfil: [
      "Experiência na área comercial, vendas ou atendimento",
      "Boa comunicação e habilidade de negociação",
      "Proatividade e foco em resultados",
      "Meio de transporte próprio",
    ],
    oferecemos: ["Modalidade Pessoa Jurídica", "Salário a combinar"],
    papel: "Levar a nossa tradição até novos clientes e fechar parcerias que geram resultado. Quer fazer parte?",
  },
  {
    ativa: false, // retirada em 17/12/2026: vaga preenchida (o link leva para a lista de vagas)
    slug: "video-maker-junior",
    titulo: "Vídeo Maker Júnior",
    area: "Captação e Criação de Conteúdo, Marketing e Comunicação",
    local: "Itumbiara - GO",
    cidade: "Itumbiara",
    estado: "GO",
    publicada: "2026-12-02",
    cartaz: "vagas/video-maker-junior.jpg", // enviado pelo Hiago em 02/12/2026 (no lugar da vaga de Social Mídia)
    portfolio: true,
    responsabilidades: [
      "Fotografar e filmar a rotina da empresa",
      "Criar textos e legendas para as redes sociais",
      "Gerenciar e postar no Instagram (Feed, Reels e Stories)",
      "Fazer edições simples de fotos e vídeos",
      "Sugerir ideias de conteúdo",
    ],
    perfil: [
      "Saber gravar vídeos e tirar boas fotos",
      "Saber escrever e criar textos para redes sociais",
      "Ter noção de gestão de redes sociais",
    ],
    oferecemos: ["Salário: 1 salário mínimo", "Benefícios"], // cartaz corrigido em 04/12/2026: saiu o "Salário fixo"
    papel: "Mostrar quem somos por trás das câmeras e fortalecer nossa marca. Envie seu currículo com o link do seu portfólio. Quer fazer parte?",
  },
  {
    ativa: false, // retirada em 23/12/2026, a pedido do Hiago
    slug: "supervisor-de-atendimento",
    titulo: "Supervisor de Atendimento",
    area: "Liderança da Equipe de Atendimento e Relacionamento com Clientes",
    local: "Itumbiara - GO", // o cartaz não diz a cidade: ficou a matriz, como nas outras
    cidade: "Itumbiara",
    estado: "GO",
    publicada: "2026-12-17",
    cartaz: "vagas/supervisor-de-atendimento.jpg", // enviado pelo Hiago em 17/12/2026; trocado no mesmo dia pelo cartaz corrigido (sem "Seu papel")
    responsabilidades: [
      "Liderar e desenvolver a equipe de Atendimento",
      "Gerenciar demandas, canais de atendimento e prazos",
      "Garantir o alinhamento entre os departamentos",
      "Supervisionar o relacionamento e a satisfação dos clientes",
      "Gerenciar reclamações e resolver conflitos",
      "Monitorar indicadores e promover melhorias nos processos",
    ],
    perfil: [
      "Superior completo ou cursando Administração, Processos Gerenciais ou áreas afins",
      "Experiência em liderança e atendimento ao cliente",
      "Comunicação assertiva e gestão de conflitos",
      "Organização, proatividade e gestão de prioridades",
      "Perfil analítico e foco em resultados",
      "Diferencial: experiência em escritório contábil, gestão de processos ou Customer Success",
    ],
    oferecemos: ["Unimed", "Odontoprev", "Uniodonto", "Wellhub", "Salário a combinar"],
  },
];

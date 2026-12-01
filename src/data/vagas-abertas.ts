// Vagas abertas com página própria (/vaga-<slug>) e formulário que envia o currículo em PDF ao servidor
// (public/api/candidatura.php → e-mail para vagas@contabilempresarial.com.br).
// Texto dos cartazes enviados pelo Hiago em 30/11/2026. Para encerrar uma vaga: ativa = false.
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
  papel: string;
  pj?: boolean; // contrato como Pessoa Jurídica (no Google: CONTRACTOR em vez de FULL_TIME)
};

export const EMAIL_VAGAS = "vagas@contabilempresarial.com.br";

export const vagasAbertas: VagaAberta[] = [
  {
    ativa: true,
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
    ativa: true,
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
    cartaz: "vagas/consultor-comercial-goiania.jpg", // cartaz "Estamos Contratando" (PJ), enviado pelo Hiago em 01/12/2026
    pj: true,
    responsabilidades: [
      "Prospectar novos clientes para os serviços contábeis",
      "Realizar contatos por telefone, WhatsApp, e-mail e visitas comerciais",
      "Identificar oportunidades de negócio e apresentar as soluções da empresa",
      "Elaborar propostas comerciais e acompanhar as negociações",
      "Manter o relacionamento e o acompanhamento dos leads até o fechamento do contrato",
    ],
    perfil: [
      "Experiência na área comercial, vendas ou atendimento",
      "Boa comunicação e habilidade de negociação",
      "Proatividade e foco em resultados",
      "Meio de transporte próprio",
      "Diferencial: experiência comercial em bancos, cooperativas ou consórcios",
    ],
    oferecemos: ["Contrato como Pessoa Jurídica (PJ)", "Remuneração a combinar"],
    papel: "Levar as soluções da Contábil Empresarial a novas empresas em Goiânia e acompanhar cada negociação até o fechamento. Quer fazer parte?",
  },
];

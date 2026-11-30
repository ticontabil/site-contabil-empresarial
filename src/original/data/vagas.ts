// Vagas da página /trabalheconosco. No original elas vêm do banco (tabela job_openings).
// Em 23/11/2026 havia 3 vagas ativas, copiadas abaixo. Para remover todas, deixe a lista vazia: [].

import { vagasAbertas } from "../../data/vagas-abertas";

export type Vaga = {
  titulo: string;
  local: string;
  requisitos?: string;
  descricao: string;
  link?: string; // página da vaga com o formulário que envia o PDF (30/11/2026)
};

// 30/11/2026: as 3 vagas de 23/11 saíram; entram as vagas abertas (Social Mídia Júnior e Auxiliar de Arquivo),
// cada uma com página própria. O cartaz manda a pessoa para este site.
export const vagas: Vaga[] = vagasAbertas.filter((v) => v.ativa).map((v) => ({
  titulo: v.titulo,
  local: v.local,
  requisitos: v.perfil?.join("; "),
  descricao: v.responsabilidades.join("; ") + ".",
  link: `/vaga-${v.slug}`,
}));

export const trabalheConosco = {
  titulo: "Trabalhe",
  destaque: "Conosco",
  subtitulo: "Faça parte do nosso time! Confira as vagas em aberto e candidate-se.",
  estadosCivis: ["Solteiro(a)", "Casado(a)", "Divorciado(a)", "Viúvo(a)"],
};

// Lista das telas da integração do RH, no mesmo formato da apresentação comercial (TelaAtiva).
// As quatro primeiras são as telas da comercial (mesma chave = mesmo visual e mesmos efeitos).
import type { TelaAtiva } from "./apresentacao-telas.ts";
import { telas } from "../data/apresentacao.ts";
import * as rh from "../data/integracao.ts";

type Item = { chave: string; ato: string; titulo: string; passos: number };

const itens: Item[] = [
  { chave: "capa", ato: rh.atosRh.boasVindas, titulo: rh.capa.titulo, passos: 0 },
  { chave: "quemSomos", ato: rh.atosRh.boasVindas, titulo: telas.quemSomos.tela.titulo, passos: 0 },
  { chave: "time", ato: rh.atosRh.boasVindas, titulo: telas.time.tela.titulo, passos: 1 },
  { chave: "missao", ato: rh.atosRh.boasVindas, titulo: telas.missao.tela.titulo, passos: 1 },
  { chave: "rhCidades", ato: rh.atosRh.diaADia, titulo: rh.cidades.titulo, passos: 0 },
  { chave: "rhOrganograma", ato: rh.atosRh.diaADia, titulo: rh.organograma.titulo, passos: rh.organograma.legendas.length - 1 },
  { chave: "rhHorario", ato: rh.atosRh.diaADia, titulo: rh.horario.titulo, passos: rh.horario.itens.length - 1 },
  { chave: "rhUniforme", ato: rh.atosRh.diaADia, titulo: rh.uniforme.titulo, passos: 0 },
  { chave: "rhRegimento", ato: rh.atosRh.diaADia, titulo: rh.regimento.titulo, passos: rh.regimento.itens.length - 1 },
  { chave: "rhConduta", ato: rh.atosRh.diaADia, titulo: rh.conduta.titulo, passos: 1 },
  { chave: "rh5s", ato: rh.atosRh.diaADia, titulo: rh.programa5s.titulo, passos: rh.programa5s.sensos.length - 1 },
  { chave: "rhBeneficios", ato: rh.atosRh.beneficios, titulo: rh.beneficios.titulo, passos: 0 },
  { chave: "rhConvenios", ato: rh.atosRh.beneficios, titulo: rh.convenios.titulo, passos: 0 },
  { chave: "tiAbertura", ato: rh.atosRh.tecnologia, titulo: rh.aberturaTi.titulo, passos: 0 },
  { chave: "tiAcessos", ato: rh.atosRh.tecnologia, titulo: rh.acessos.titulo, passos: rh.acessos.itens.length - 1 },
  { chave: "tiSeguranca", ato: rh.atosRh.tecnologia, titulo: rh.seguranca.titulo, passos: rh.seguranca.itens.length - 1 },
  { chave: "tiSuporte", ato: rh.atosRh.tecnologia, titulo: rh.suporte.titulo, passos: 1 },
  { chave: "rhEncerramento", ato: rh.atosRh.fim, titulo: rh.encerramento.titulo, passos: 0 },
];

export function telasIntegracao(): TelaAtiva[] {
  return itens.map((t, i) => ({
    chave: t.chave as TelaAtiva["chave"],
    numero: i + 1,
    rotuloNumero: String(i + 1).padStart(2, "0"),
    ato: t.ato,
    titulo: t.titulo.replace(/\[|\]/g, ""),
    passos: t.passos,
    fala: "",
  }));
}

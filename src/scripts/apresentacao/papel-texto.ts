// Textos do papel de boas-vindas (sem DOM, para testar com node --test scripts/papel-texto.test.ts).
import { papel } from "../../data/integracao.ts";

export type Escolha = number | "minha";
export const CHAVE_PAPEL = "contabil-integracao-papel";

const MESES = ["Janeiro", "Fevereiro", "Março", "Abril", "Maio", "Junho", "Julho", "Agosto", "Setembro", "Outubro", "Novembro", "Dezembro"];

/** "08 de Dezembro", como na arte (sem o ano). */
export const dataPapel = (d: Date) => `${String(d.getDate()).padStart(2, "0")} de ${MESES[d.getMonth()]}`;

/** Limpa o texto próprio: tira espaços sobrando (mantém as quebras de linha) e corta em 400. */
export const limparPropria = (s: string) =>
  s.replace(/[ \t]+/g, " ").replace(/ *\n */g, "\n").replace(/\n{3,}/g, "\n\n").trim().slice(0, papel.minhaMax);

/** A mensagem que vai no papel. Texto próprio vazio ou escolha inválida: frase 1. */
export function mensagemPapel(escolha: Escolha, propria: string, t: "a" | "o"): string {
  if (escolha === "minha") return limparPropria(propria) || papel.frases[0](t);
  return (papel.frases[escolha] ?? papel.frases[0])(t);
}

export function lerEscolha(): { escolha: Escolha; propria: string } {
  try {
    const v = JSON.parse(localStorage.getItem(CHAVE_PAPEL) || "{}");
    const escolha: Escolha = v.escolha === "minha" ? "minha" : Number.isInteger(v.escolha) && papel.frases[v.escolha] ? v.escolha : 0;
    return { escolha, propria: String(v.propria || "").slice(0, papel.minhaMax) };
  } catch {
    return { escolha: 0, propria: "" };
  }
}

export function salvarEscolha(e: { escolha: Escolha; propria: string }) {
  try { localStorage.setItem(CHAVE_PAPEL, JSON.stringify(e)); } catch {}
}

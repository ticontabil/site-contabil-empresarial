// /onboard-teste — quais telas valem para uma ficha e em que ordem. Uma conta só, usada pela apresentação (montar)
// e pela ficha (quantas telas a reunião terá), para as duas nunca dizerem números diferentes.
import { visivel } from "./onboard-regras.ts";
import type { Atividade, Ficha, OpcoesVisivel, Regime, Regra } from "./onboard-regras.ts";

export type BlocoInfo = { id: string; titulo: string; aprovado: boolean; capitulo: string };

/** tudo que pode aparecer ou sumir conforme a ficha */
export const COM_REGRA = "[data-func], [data-contrata], [data-atividades], [data-regimes], [data-campo], [data-precisa]";

/** as condições que a tela (ou linha) traz nos atributos data-* */
export function regraDe(e: HTMLElement): Regra {
  const r: Regra = {};
  if (e.dataset.regimes) r.regimes = e.dataset.regimes.split(" ") as Regime[];
  if (e.dataset.func) r.func = e.dataset.func === "sim";
  if (e.dataset.contrata) r.contrata = e.dataset.contrata === "sim";
  if (e.dataset.atividades) r.atividades = e.dataset.atividades.split(" ") as Atividade[];
  if (e.dataset.campo) r.campo = e.dataset.campo as Regra["campo"];
  if (e.dataset.precisa) r.precisa = e.dataset.precisa as Regra["precisa"];
  if (e.dataset.bloco) r.bloco = e.dataset.bloco;
  return r;
}

/** telas que valem para a ficha: as de sempre, depois os blocos na ordem da lista `blocos`, e o "Obrigado" no fim */
export function telasDaFicha(todas: HTMLElement[], f: Ficha, blocos: BlocoInfo[], opcoes: OpcoesVisivel): HTMLElement[] {
  const ordem = (s: HTMLElement) => (s.dataset.bloco ? blocos.findIndex((b) => b.id === s.dataset.bloco) : s.matches(".fim") ? blocos.length : -1);
  return todas.filter((s) => visivel(regraDe(s), f, opcoes)).sort((a, b) => ordem(a) - ordem(b)); // sort é estável: dentro do bloco vale a ordem do HTML
}

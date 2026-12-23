// Pasta COMPARTILHADA de colaboradores (/equipe/): colaboradores.json + fotos/<nome>.webp, gerada por scripts/equipe-fotos.py
// e enviada à mão ao servidor (fica fora do GitHub: o repositório é público). Qualquer página do site pode ler daqui.
// Se a pasta não estiver no servidor, a lista vem vazia e a página segue só com o que já tem (as gestoras).
export type Colaborador = { nome: string; setor: string; foto: string; cargo?: string };

import { DEPARTAMENTOS, MAX_CARGO } from "./onboard-regras.ts";

export const PASTA_EQUIPE = "/equipe/";

/** só aceita o que o script gera: nomes de arquivo simples (nada de caminho) e textos curtos */
export function colaboradoresValidos(dados: unknown): Colaborador[] {
  if (!Array.isArray(dados)) return [];
  const saida: Colaborador[] = [];
  for (const d of dados) {
    if (!d || typeof d !== "object") continue;
    const { nome, setor, foto, cargo } = d as Record<string, unknown>;
    if (typeof nome !== "string" || typeof setor !== "string" || typeof foto !== "string") continue;
    if (!nome.trim() || nome.length > 40 || setor.length > 40 || !/^[a-z0-9-]+\.webp$/.test(foto)) continue;
    const c = typeof cargo === "string" && cargo.length <= MAX_CARGO ? cargo.trim() : "";
    saida.push({ nome: nome.trim(), setor: setor.trim(), foto, ...(c ? { cargo: c } : {}) });
  }
  return saida;
}

export const fotoDe = (c: Pick<Colaborador, "foto">) => `${PASTA_EQUIPE}fotos/${c.foto}`;
/** a mesma foto em 900×1080, para a moldura da tela do setor na TV */
export const fotoGrandeDe = (c: Pick<Colaborador, "foto">) => `${PASTA_EQUIPE}grandes/${c.foto}`;

const semAcento = (t: string) => t.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase();
/** "Ana Julia" e "Ana Júlia" são a mesma pessoa: compara sem acento e sem maiúsculas */
export const mesmoNome = (a: string, b: string) => semAcento(a) === semAcento(b);

export const NOMES_DEP: Record<string, string> = { legalizacao: "Legalização", fiscal: "Fiscal", pessoal: "Departamento Pessoal", contabil: "Contábil", atendimento: "Atendimento", geral: "Departamento Geral" };
/** o que aparece com o nome de quem vai no lugar da gestora, quando a ficha não diz o cargo: o cargo da lista; sem ele, só o que se sabe, o setor da pessoa */
export function cargoPadrao(nome: string, gestoras: { nome: string; departamento: string }[], colaboradores: Colaborador[]): string {
  const c = colaboradores.find((x) => mesmoNome(x.nome, nome));
  if (c?.cargo) return c.cargo; // cargos.csv da pasta de fotos
  const g = gestoras.find((p) => mesmoNome(p.nome, nome));
  if (g) return `Gestora · ${NOMES_DEP[g.departamento] ?? g.departamento}`; // gestora de outro setor
  return c ? `Equipe · ${c.setor}` : "Equipe Contábil Empresarial";
}

/** Quem pode ir à reunião: só gente dos cinco departamentos da apresentação (regra do Hiago, 23/12/2026); Marketing, Geral, RH, TI etc. ficam de fora.
 *  Primeiro a equipe do próprio setor, depois as gestoras, depois os outros departamentos. */
export function gruposDoSeletor(dep: string, gestoras: { nome: string; departamento: string }[], colaboradores: Colaborador[]): { titulo: string; nomes: string[] }[] {
  const chefes = gestoras.filter((g) => (DEPARTAMENTOS as readonly string[]).includes(g.departamento)).map((g) => g.nome);
  const equipeDe = (d: string) => ({ titulo: NOMES_DEP[d], nomes: colaboradores.filter((c) => c.setor === NOMES_DEP[d] && !gestoras.some((g) => mesmoNome(g.nome, c.nome))).map((c) => c.nome) });
  return [equipeDe(dep), { titulo: "Gestoras", nomes: chefes }, ...DEPARTAMENTOS.filter((d) => d !== dep).map(equipeDe)].filter((g) => g.nomes.length);
}

let pedido: Promise<Colaborador[]> | null = null;
/** baixa a lista uma vez só por página; erro ou pasta ausente = lista vazia */
export function carregarColaboradores(): Promise<Colaborador[]> {
  pedido ??= fetch(`${PASTA_EQUIPE}colaboradores.json`, { cache: "no-cache" })
    .then((r) => (r.ok ? r.json() : []))
    .then(colaboradoresValidos)
    .catch(() => []);
  return pedido;
}

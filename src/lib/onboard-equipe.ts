// Pasta COMPARTILHADA de colaboradores (/equipe/): colaboradores.json + fotos/<nome>.webp, gerada por scripts/equipe-fotos.py
// e enviada à mão ao servidor (fica fora do GitHub: o repositório é público). Qualquer página do site pode ler daqui.
// Se a pasta não estiver no servidor, a lista vem vazia e a página segue só com o que já tem (as gestoras).
export type Colaborador = { nome: string; setor: string; foto: string };

export const PASTA_EQUIPE = "/equipe/";

/** só aceita o que o script gera: nomes de arquivo simples (nada de caminho) e textos curtos */
export function colaboradoresValidos(dados: unknown): Colaborador[] {
  if (!Array.isArray(dados)) return [];
  const saida: Colaborador[] = [];
  for (const d of dados) {
    if (!d || typeof d !== "object") continue;
    const { nome, setor, foto } = d as Record<string, unknown>;
    if (typeof nome !== "string" || typeof setor !== "string" || typeof foto !== "string") continue;
    if (!nome.trim() || nome.length > 40 || setor.length > 40 || !/^[a-z0-9-]+\.webp$/.test(foto)) continue;
    saida.push({ nome: nome.trim(), setor: setor.trim(), foto });
  }
  return saida;
}

export const fotoDe = (c: Pick<Colaborador, "foto">) => `${PASTA_EQUIPE}fotos/${c.foto}`;
/** a mesma foto em 900×1080, para a moldura da tela do setor na TV */
export const fotoGrandeDe = (c: Pick<Colaborador, "foto">) => `${PASTA_EQUIPE}grandes/${c.foto}`;

const semAcento = (t: string) => t.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase();
/** "Ana Julia" e "Ana Júlia" são a mesma pessoa: compara sem acento e sem maiúsculas */
export const mesmoNome = (a: string, b: string) => semAcento(a) === semAcento(b);

let pedido: Promise<Colaborador[]> | null = null;
/** baixa a lista uma vez só por página; erro ou pasta ausente = lista vazia */
export function carregarColaboradores(): Promise<Colaborador[]> {
  pedido ??= fetch(`${PASTA_EQUIPE}colaboradores.json`, { cache: "no-cache" })
    .then((r) => (r.ok ? r.json() : []))
    .then(colaboradoresValidos)
    .catch(() => []);
  return pedido;
}

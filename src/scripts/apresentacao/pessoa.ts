// Quem está sendo recebido na integração do RH: nome e tratamento (bem-vinda / bem-vindo).
// Configurado em /apresentacao/integracao-configurar e salvo só neste aparelho (nada vai para o servidor).
export const CHAVE_PESSOA = "contabil-integracao-pessoa";

export type Pessoa = { nome: string; tratamento: "a" | "o" };

export function lerPessoa(): Pessoa {
  try {
    const v = JSON.parse(localStorage.getItem(CHAVE_PESSOA) || "{}");
    return { nome: String(v.nome || "").trim().slice(0, 40), tratamento: v.tratamento === "a" ? "a" : "o" };
  } catch {
    return { nome: "", tratamento: "o" };
  }
}

export function salvarPessoa(p: Pessoa) {
  try { localStorage.setItem(CHAVE_PESSOA, JSON.stringify(p)); } catch {}
}

/** "bem-vinda" ou "bem-vindo". */
export const bemVindo = (p: Pessoa) => `bem-vind${p.tratamento}`;


// /onboard — regras de exibição das telas e validação da ficha do cliente. Funções puras, sem dependências:
// rodam no navegador (montar a apresentação) e nos testes (node --test tests/onboard/regras.test.ts).
// As listas fechadas repetem as de public/api/_onboard_clientes.php (um teste confere que são iguais).

export const REGIMES = ["mei", "simples", "presumido", "real"] as const;
export const RAMOS = ["comercio", "servico", "industria", "misto"] as const;
export const FUNDOS = ["claro", "escuro", "nenhum"] as const;
export const ESTADOS = ["ativo", "inativo", "anonimizado"] as const;
export const DEPARTAMENTOS = ["legalizacao", "fiscal", "pessoal", "contabil", "atendimento"] as const;

export type Regime = (typeof REGIMES)[number];
export type Fundo = (typeof FUNDOS)[number];
export type Departamento = (typeof DEPARTAMENTOS)[number];

export type Ficha = {
  id?: number;
  versao?: number;
  nome: string;
  cnpj?: string;
  regime: Regime;
  funcionarios: boolean;
  ramo?: (typeof RAMOS)[number];
  internet?: boolean;
  estoque?: boolean;
  atendimento?: Partial<Record<Departamento, string>>; // nome de pessoa da lista fixa da equipe
  contato?: { nome: string; papel: string };
  diaEnvio?: number;
  dataReuniao?: string; // AAAA-MM-DD
  combinados?: string[];
  pendencias?: string[];
  proximoAcompanhamento?: string; // AAAA-MM-DD
  blocosOff?: string[];
  logo?: { arquivo: string; fundo: Fundo } | { nomeNoLugar: true; fundo: Fundo };
  status?: (typeof ESTADOS)[number];
  apresentadaEm?: string | null;
};

/** Quando uma tela, linha ou pergunta aparece. Todas as condições juntas precisam valer. */
export type Regra = {
  regimes?: Regime[];
  func?: boolean; // true: só com funcionários · false: só sem funcionários
  campo?: "internet" | "estoque";
  bloco?: string; // id do bloco em src/data/onboard-blocos.ts
};

export type OpcoesVisivel = { rascunho?: boolean; aprovados?: Record<string, boolean> };

export function visivel(r: Regra, f: Ficha, opt: OpcoesVisivel = {}): boolean {
  if (r.regimes && !r.regimes.includes(f.regime)) return false;
  if (r.func !== undefined && r.func !== f.funcionarios) return false;
  if (r.campo && f[r.campo] !== true) return false;
  if (r.bloco) {
    if (f.blocosOff?.includes(r.bloco)) return false; // desligado na ficha vale até em rascunho
    if (!opt.rascunho && opt.aprovados?.[r.bloco] !== true) return false;
    if (opt.rascunho && !(r.bloco in (opt.aprovados ?? {}))) return false; // bloco que nem existe nunca aparece
  }
  return true;
}

// ---------- validação (espelha ocLimpar, em PHP) ----------
const limparTexto = (s: unknown, max: number): string => {
  const t = (typeof s === "string" || typeof s === "number" ? String(s) : "").replace(/[\u0000-\u001f\u007f-\u009f]+/g, " ").replace(/\s+/g, " ").trim();
  return Array.from(t).slice(0, max).join("").trim();
};

function data(v: unknown, campo: string): string | undefined {
  if (v === undefined || v === null || v === "") return undefined;
  const m = typeof v === "string" ? /^(\d{4})-(\d{2})-(\d{2})$/.exec(v) : null;
  const d = m ? new Date(Date.UTC(+m[1], +m[2] - 1, +m[3])) : null;
  if (!m || !d || d.getUTCFullYear() !== +m[1] || d.getUTCMonth() !== +m[2] - 1 || d.getUTCDate() !== +m[3]) throw new Error(`Data inválida em ${campo}.`);
  return v as string;
}

const lista = (v: unknown, itens: number, letras: number): string[] =>
  (Array.isArray(v) ? v : []).map((x) => limparTexto(x, letras)).filter(Boolean).slice(0, itens);

export function validarFicha(x: unknown): { ok: true; ficha: Ficha } | { ok: false; erro: string } {
  try {
    if (!x || typeof x !== "object" || Array.isArray(x)) throw new Error("Ficha inválida.");
    const f = x as Record<string, any>;
    const nome = limparTexto(f.nome, 60);
    if (!nome) throw new Error("Escreva o nome da empresa.");
    if (!REGIMES.includes(f.regime)) throw new Error("Escolha o regime tributário.");
    if (typeof f.funcionarios !== "boolean") throw new Error("Informe se a empresa tem funcionários.");
    const o: Ficha = { nome, regime: f.regime, funcionarios: f.funcionarios };
    const cnpj = (typeof f.cnpj === "string" ? f.cnpj : "").replace(/[^0-9./-]/g, "").slice(0, 18);
    if (cnpj) o.cnpj = cnpj;
    if (f.ramo !== undefined && f.ramo !== "") {
      if (!RAMOS.includes(f.ramo)) throw new Error("Ramo inválido.");
      o.ramo = f.ramo;
    }
    for (const k of ["internet", "estoque"] as const) if (k in f) o[k] = !!f[k];
    if (f.atendimento && typeof f.atendimento === "object") {
      const a: Partial<Record<Departamento, string>> = {};
      for (const d of DEPARTAMENTOS) { const p = limparTexto(f.atendimento[d], 40); if (p) a[d] = p; }
      if (Object.keys(a).length) o.atendimento = a;
    }
    if (f.contato && typeof f.contato === "object") {
      const n = limparTexto(f.contato.nome, 60);
      if (n) o.contato = { nome: n, papel: limparTexto(f.contato.papel, 60) };
    }
    if (f.diaEnvio !== undefined && f.diaEnvio !== null && f.diaEnvio !== "") {
      const d = Number(f.diaEnvio);
      if (!Number.isInteger(d) || d < 1 || d > 31) throw new Error("O dia de envio vai de 1 a 31.");
      o.diaEnvio = d;
    }
    const dr = data(f.dataReuniao, "a data da reunião"); if (dr) o.dataReuniao = dr;
    const pa = data(f.proximoAcompanhamento, "o próximo acompanhamento"); if (pa) o.proximoAcompanhamento = pa;
    for (const k of ["combinados", "pendencias"] as const) { const l = lista(f[k], 20, 200); if (l.length) o[k] = l; }
    const off = (Array.isArray(f.blocosOff) ? f.blocosOff : []).filter((b: unknown): b is string => typeof b === "string" && /^[a-z0-9-]{1,40}$/.test(b));
    if (off.length) o.blocosOff = [...new Set(off)].slice(0, 40);
    if (f.logo && typeof f.logo === "object") {
      const fundo: Fundo = FUNDOS.includes(f.logo.fundo) ? f.logo.fundo : "claro";
      if (typeof f.logo.arquivo === "string" && /^c\d+-\d+\.(png|jpg|webp)$/.test(f.logo.arquivo)) o.logo = { arquivo: f.logo.arquivo, fundo };
      else if (f.logo.nomeNoLugar) o.logo = { nomeNoLugar: true, fundo };
    }
    return { ok: true, ficha: o };
  } catch (e) {
    return { ok: false, erro: e instanceof Error ? e.message : "Ficha inválida." };
  }
}

// /onboard — regras de exibição das telas e validação da ficha do cliente. Funções puras, sem dependências:
// rodam no navegador (montar a apresentação) e nos testes (node --test tests/onboard/regras.test.ts).
// As listas fechadas repetem as de public/api/_onboard_clientes.php (um teste confere que são iguais).

export const REGIMES = ["mei", "simples", "presumido", "real"] as const;
export const FUNDOS = ["claro", "escuro", "nenhum"] as const;
export const ESTADOS = ["ativo", "inativo", "anonimizado"] as const;
export const DEPARTAMENTOS = ["legalizacao", "fiscal", "pessoal", "contabil", "atendimento"] as const;

export const ATIVIDADES = ["servico", "comercio", "industria"] as const;

/** limites dos dados do cliente que vão para a TV: [quantas linhas, letras por linha] (repetidos no PHP) */
export const LINHAS_TV = { honorarios: [6, 32], licencas: [4, 40], autorizados: [3, 40] } as const;
export const DIAS_AGENDA = ["folha", "salarios", "impostos", "honorarios"] as const;

export const MAX_CARGO = 36; // uma linha embaixo da foto, na TV

export type Regime = (typeof REGIMES)[number];
export type Fundo = (typeof FUNDOS)[number];
export type Departamento = (typeof DEPARTAMENTOS)[number];
export type Atividade = (typeof ATIVIDADES)[number];

export type Ficha = {
  id?: number;
  versao?: number;
  nome: string;
  regime: Regime;
  funcionarios: boolean;
  /** ainda não tem funcionários, mas pretende contratar: vê a tela "Antes de contratar" e o Departamento Pessoal, sem as linhas de folha */
  vaiContratar?: boolean;
  atividade?: Atividade; // o que a empresa mais faz (ficha antiga não tem: vale como comércio, o texto de antes)
  internet?: boolean;
  estoque?: boolean;
  /** quem vai à reunião no lugar da gestora de cada setor (sem nada = a gestora). Só muda a tela do setor: o contato do cliente continua sendo a gestora */
  atendimento?: Partial<Record<Departamento, string>>;
  cargos?: Partial<Record<Departamento, string>>; // cargo de quem substitui, como aparece na TV ("Analista de marketing")
  contato?: { nome: string; papel: string };
  diaEnvio?: number;
  canalEnvio?: string; // por onde e em que formato envia os documentos
  // dados reais do cliente (esboço do Márcio, partes 1, 2, 6, 8 e 15): todos opcionais, quem preenche é a equipe
  empresa?: { cnpj?: string; atividades?: string; limite?: number; reserva?: number; licencas?: string[] }; // reserva: de cada R$ 10 mil vendidos (no MEI, a guia do mês)
  honorarios?: { incluidos?: string[]; aparte?: string[] };
  custo?: { salario?: number; encargos?: number; beneficios?: number };
  agenda?: Partial<Record<(typeof DIAS_AGENDA)[number], number>>; // dia do mês
  responsaveis?: { envio?: string; pagamento?: string; autorizados?: string[] };
  dataReuniao?: string; // AAAA-MM-DD
  combinados?: string[];
  pendencias?: string[];
  proximoAcompanhamento?: string; // AAAA-MM-DD
  blocosOff?: string[];
  logo?: { arquivo: string; fundo: Fundo } | { nomeNoLugar: true; fundo: Fundo };
  status?: (typeof ESTADOS)[number];
  apresentadaEm?: string | null;
};

/** linha sem pessoa definida (ex.: Financeiro, que não tem gestora na equipe fixa): manda para o canal oficial em vez de sair em branco */
export const SEM_PESSOA = "Canais oficiais";

export type Precisa = "honorarios" | "empresa" | "reserva" | "responsaveis";
export function temDados(p: Precisa, f: Ficha): boolean {
  const cheio = (v: unknown) => (Array.isArray(v) ? v.length > 0 : v !== undefined && v !== "");
  if (p === "reserva") return f.empresa?.reserva !== undefined;
  if (p === "empresa") return ["cnpj", "atividades", "limite", "licencas"].some((k) => cheio((f.empresa as Record<string, unknown> | undefined)?.[k]));
  return Object.values(f[p] ?? {}).some(cheio);
}

/** Quando uma tela, linha ou pergunta aparece. Todas as condições juntas precisam valer. */
export type Regra = {
  regimes?: Regime[];
  func?: boolean; // true: só com funcionários · false: só sem funcionários
  contrata?: boolean; // true: tem ou pretende ter funcionários · false: nem tem nem pretende
  atividades?: Atividade[];
  campo?: "internet" | "estoque";
  precisa?: Precisa; // a tela só entra se a ficha tiver esses dados
  bloco?: string; // id do bloco em src/data/onboard-blocos.ts
};

export type OpcoesVisivel = { rascunho?: boolean; aprovados?: Record<string, boolean> };

export function visivel(r: Regra, f: Ficha, opt: OpcoesVisivel = {}): boolean {
  if (r.regimes && !r.regimes.includes(f.regime)) return false;
  if (r.func !== undefined && r.func !== f.funcionarios) return false;
  if (r.contrata !== undefined && r.contrata !== (f.funcionarios || f.vaiContratar === true)) return false;
  if (r.atividades && !r.atividades.includes(f.atividade ?? "comercio")) return false;
  if (r.campo && f[r.campo] !== true) return false;
  if (r.precisa && !temDados(r.precisa, f)) return false;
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

/** AAAA-MM-DD mais N dias ("" se a data não vale): sugestão do próximo acompanhamento */
export function maisDias(iso: string, dias: number): string {
  const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso);
  return m ? new Date(Date.UTC(+m[1], +m[2] - 1, +m[3] + dias)).toISOString().slice(0, 10) : "";
}

const lista = (v: unknown, itens: number, letras: number): string[] =>
  (Array.isArray(v) ? v : []).map((x) => limparTexto(x, letras)).filter(Boolean).slice(0, itens);

/** linhas curtas que vão para a TV: longa demais avisa em vez de cortar no meio */
function linhasTv(v: unknown, [itens, letras]: readonly [number, number], onde: string): string[] {
  const l = lista(v, 100, 200);
  const longa = l.find((x) => Array.from(x).length > letras);
  if (longa) throw new Error(`Em ${onde}, “${longa}” é comprido demais para a TV: use até ${letras} letras por linha.`);
  if (l.length > itens) throw new Error(`Em ${onde} cabem até ${itens} linhas na TV.`);
  return l;
}
function inteiro(v: unknown, min: number, max: number, erro: string): number | undefined {
  if (v === undefined || v === null || v === "") return undefined;
  const n = Number(v);
  if (!Number.isInteger(n) || n < min || n > max) throw new Error(erro);
  return n;
}
/** CNPJ com ou sem pontuação (o formato novo aceita letras nas 12 primeiras posições) */
function cnpj(v: unknown): string {
  const c = limparTexto(v, 40).toUpperCase().replace(/[^A-Z0-9]/g, "");
  if (!c) return "";
  if (!/^[A-Z0-9]{12}\d{2}$/.test(c)) throw new Error("O CNPJ tem 14 caracteres. Confira ou deixe em branco.");
  return `${c.slice(0, 2)}.${c.slice(2, 5)}.${c.slice(5, 8)}/${c.slice(8, 12)}-${c.slice(12)}`;
}
/** tira o que ficou vazio; sem nada, o grupo inteiro some da ficha */
function soCheios<T extends object>(o: T): T | undefined {
  const e = Object.entries(o).filter(([, v]) => (Array.isArray(v) ? v.length : v !== undefined && v !== ""));
  return e.length ? (Object.fromEntries(e) as T) : undefined;
}
const REAIS = "Escreva os valores em reais, só o número, sem centavos.";
function dadosDoCliente(f: Record<string, any>): Partial<Ficha> {
  const g = (k: string): Record<string, unknown> => (f[k] && typeof f[k] === "object" ? f[k] : {});
  const e = g("empresa"), h = g("honorarios"), c = g("custo"), a = g("agenda"), r = g("responsaveis");
  return soCheios<Partial<Ficha>>({
    canalEnvio: limparTexto(f.canalEnvio, 40),
    empresa: soCheios({ cnpj: cnpj(e.cnpj), atividades: limparTexto(e.atividades, 80), limite: inteiro(e.limite, 1, 999999999, REAIS), reserva: inteiro(e.reserva, 0, 10000, "O valor para separar de impostos vai de 0 a 10.000."), licencas: linhasTv(e.licencas, LINHAS_TV.licencas, "licenças e certificados") }),
    honorarios: soCheios({ incluidos: linhasTv(h.incluidos, LINHAS_TV.honorarios, "serviços incluídos"), aparte: linhasTv(h.aparte, LINHAS_TV.honorarios, "serviços cobrados à parte") }),
    custo: soCheios({ salario: inteiro(c.salario, 1, 999999, REAIS), encargos: inteiro(c.encargos, 0, 999999, REAIS), beneficios: inteiro(c.beneficios, 0, 999999, REAIS) }),
    agenda: soCheios(Object.fromEntries(DIAS_AGENDA.map((k) => [k, inteiro(a[k], 1, 31, "Os dias do calendário vão de 1 a 31.")]))),
    responsaveis: soCheios({ envio: limparTexto(r.envio, 40), pagamento: limparTexto(r.pagamento, 40), autorizados: linhasTv(r.autorizados, LINHAS_TV.autorizados, "contatos autorizados") }),
  }) ?? {};
}

const reais = (n: number) => `R$ ${String(Math.round(n)).replace(/\B(?=(\d{3})+$)/g, ".")}`;
/** textos das telas com dados do cliente (atributo data-dado). Vazio = a linha sai da tela */
export function dadosDaTela(f: Ficha): Record<string, string> {
  const e = f.empresa ?? {}, c = f.custo ?? {}, r = f.responsaveis ?? {};
  const dia = (n?: number) => (n ? `Todo dia ${n}` : "A combinar");
  const valor = (n: number | undefined, sem = "") => (n === undefined ? sem : reais(n));
  const salario = c.salario ?? 2000; // o exemplo do esboço
  const ferias = Math.round((salario + salario / 3) / 12), decimo = Math.round(salario / 12); // férias com um terço, e 13º: um doze avos por mês
  const completo = c.salario !== undefined && c.encargos !== undefined && c.beneficios !== undefined;
  return {
    cnpj: e.cnpj ?? "", atividades: e.atividades ?? "", regime: NOMES_REGIME[f.regime], limite: e.limite ? `${reais(e.limite)} por ano` : "", licencas: (e.licencas ?? []).join(", "),
    reserva: valor(e.reserva), sobra: e.reserva === undefined ? "" : reais(10000 - e.reserva),
    salario: reais(salario), encargos: valor(c.encargos, "Conforme enquadramento"), ferias: reais(ferias), decimo: reais(decimo), beneficios: valor(c.beneficios, "Conforme contratação"),
    custo: completo ? reais(salario + c.encargos! + ferias + decimo + c.beneficios!) : "Peça a sua simulação",
    "aviso-custo": completo ? "Simulação para a sua empresa, com valores aproximados" : "Exemplo com valores ilustrativos",
    "dia-envio": dia(f.diaEnvio), "dia-folha": dia(f.agenda?.folha), "dia-salarios": dia(f.agenda?.salarios), "dia-impostos": dia(f.agenda?.impostos), "dia-honorarios": dia(f.agenda?.honorarios),
    "resp-envio": r.envio || "A combinar", "resp-pagamento": r.pagamento || "A combinar", autorizados: r.autorizados?.join(", ") || "A combinar",
    "envie-ate": [f.diaEnvio ? `Todo mês, até o dia ${f.diaEnvio}` : "", f.canalEnvio ?? ""].filter(Boolean).join(" · "),
  };
}

export function validarFicha(x: unknown): { ok: true; ficha: Ficha } | { ok: false; erro: string } {
  try {
    if (!x || typeof x !== "object" || Array.isArray(x)) throw new Error("Ficha inválida.");
    const f = x as Record<string, any>;
    const nome = limparTexto(f.nome, 60);
    if (!nome) throw new Error("Escreva o nome da empresa.");
    if (!REGIMES.includes(f.regime)) throw new Error("Escolha o regime tributário.");
    if (typeof f.funcionarios !== "boolean") throw new Error("Informe se a empresa tem funcionários.");
    const o: Ficha = { nome, regime: f.regime, funcionarios: f.funcionarios };
    if (!o.funcionarios && f.vaiContratar === true) o.vaiContratar = true;
    if (ATIVIDADES.includes(f.atividade)) o.atividade = f.atividade;
    for (const k of ["internet", "estoque"] as const) if (k in f) o[k] = !!f[k];
    if (f.atendimento && typeof f.atendimento === "object") {
      const a: Partial<Record<Departamento, string>> = {};
      for (const d of DEPARTAMENTOS) { const p = limparTexto(f.atendimento[d], 40); if (p) a[d] = p; }
      if (Object.keys(a).length) o.atendimento = a;
      const c: Partial<Record<Departamento, string>> = {};
      if (f.cargos && typeof f.cargos === "object") for (const d of DEPARTAMENTOS) { const t = limparTexto(f.cargos[d], MAX_CARGO); if (t && a[d]) c[d] = t; } // cargo só existe junto com a pessoa
      if (Object.keys(c).length) o.cargos = c;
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
    Object.assign(o, dadosDoCliente(f));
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

// ---------- ficha-resumo (uma página A4 para o cliente guardar) ----------
// Mesmas regras das telas: só entra o que vale para o regime e os campos da ficha, e só de bloco aprovado
// (ou em rascunho), nunca de bloco desligado na ficha. Devolve só texto: quem desenha usa textContent.
export const NOMES_REGIME: Record<Regime, string> = { mei: "MEI", simples: "Simples Nacional", presumido: "Lucro Presumido", real: "Lucro Real" };

export type ResumoItem = { texto: string } & Omit<Regra, "bloco">;
export type ResumoConteudo = {
  nosso: ResumoItem[];
  voce: ResumoItem[];
  enviar: ResumoItem[];
  golpes: ResumoItem[];
  direito: ({ pergunta: string; quem: string } & Omit<Regra, "bloco">)[];
  comQuemFalo: ({ assunto: string; dep: string; nome: string } & Omit<Regra, "bloco">)[];
  canais: string[];
  registro?: string;
};
export type ResumoBloco = { id: string; aprovado: boolean };
export type ResumoModelo = {
  titulo: string;
  empresa: { nome: string; regime: string };
  reuniao: string;
  contato?: string;
  comQuemFalo: { assunto: string; pessoa: string; departamento: string }[];
  nosso: string[];
  seu: string[];
  envieAte: string;
  enviar: string[];
  direito: string[];
  golpes: string[];
  combinados: string[];
  pendencias: string[];
  proximoAcompanhamento?: string;
  canais: string[];
  registro?: string;
};

const dataBR = (iso?: string) => (iso && /^\d{4}-\d{2}-\d{2}$/.test(iso) ? `${iso.slice(8, 10)}/${iso.slice(5, 7)}/${iso.slice(0, 4)}` : "");

export function montarResumo(
  f: Ficha,
  ctx: { equipe: Record<string, { nome: string; departamento: string }>; blocos: ResumoBloco[]; conteudo: ResumoConteudo; hoje: string; rascunho?: boolean },
): ResumoModelo {
  const aprovados = Object.fromEntries(ctx.blocos.map((b) => [b.id, b.aprovado]));
  const opt = { rascunho: ctx.rascunho, aprovados };
  const bloco = (id: string) => visivel({ bloco: id }, f, opt);
  const itens = (id: string, l: ResumoItem[]) => (bloco(id) ? l.filter((i) => visivel(i, f)).map((i) => i.texto) : []);
  const gestora = (dep: string) => Object.values(ctx.equipe).find((p) => p.departamento === dep)?.nome ?? "";
  const c = ctx.conteudo;
  const m: ResumoModelo = {
    titulo: "Reunião de boas-vindas",
    empresa: { nome: f.nome, regime: NOMES_REGIME[f.regime] },
    reuniao: dataBR(f.dataReuniao),
    comQuemFalo: bloco("com-quem-falo")
      ? c.comQuemFalo.filter((l) => visivel(l, f)).map((l) => ({ assunto: l.assunto, pessoa: gestora(l.dep) || SEM_PESSOA, departamento: l.nome }))
      : [],
    nosso: itens("quem-faz-o-que", c.nosso),
    seu: itens("quem-faz-o-que", c.voce),
    envieAte: bloco("o-que-enviar") && f.diaEnvio ? `Todo mês, até o dia ${f.diaEnvio}` : "",
    enviar: itens("o-que-enviar", c.enviar),
    direito: bloco("nao-e-contabilidade") ? c.direito.filter((d) => visivel(d, f)).map((d) => `${d.pergunta} → ${d.quem}`) : [],
    golpes: itens("golpes", c.golpes),
    combinados: bloco("combinados") ? f.combinados ?? [] : [],
    pendencias: bloco("combinados") ? f.pendencias ?? [] : [],
    canais: c.canais,
  };
  if (f.contato?.nome) m.contato = f.contato.papel ? `${f.contato.nome} (${f.contato.papel})` : f.contato.nome;
  if (bloco("combinados") && f.proximoAcompanhamento) m.proximoAcompanhamento = dataBR(f.proximoAcompanhamento);
  if (c.registro) m.registro = c.registro;
  return m;
}

// Regras de exibição e validação da ficha do /onboard: node --test tests/onboard/regras.test.ts
import { test } from "node:test";
import assert from "node:assert/strict";
import { visivel, validarFicha, maisDias, temDados, dadosDaTela, ATIVIDADES, DIAS_AGENDA, REGIMES, FUNDOS, ESTADOS } from "../../src/lib/onboard-regras.ts";
import type { Ficha } from "../../src/lib/onboard-regras.ts";

const mei: Ficha = { nome: "Padaria Teste", regime: "mei", funcionarios: false };
const simples: Ficha = { nome: "Loja Teste", regime: "simples", funcionarios: true };

test("sem regra, a tela aparece para qualquer ficha", () => {
  assert.equal(visivel({}, mei), true);
  assert.equal(visivel({}, simples), true);
});

test("regimes: só aparece nos regimes listados", () => {
  assert.equal(visivel({ regimes: ["simples", "presumido"] }, mei), false);
  assert.equal(visivel({ regimes: ["simples", "presumido"] }, simples), true);
});

test("func: true só com funcionários, false só sem funcionários", () => {
  assert.equal(visivel({ func: true }, mei), false);
  assert.equal(visivel({ func: true }, simples), true);
  assert.equal(visivel({ func: false }, simples), false);
  assert.equal(visivel({ func: false }, mei), true);
});

test("contrata: vale para quem tem e para quem vai contratar; a folha continua só para quem tem", () => {
  const vai: Ficha = { ...mei, vaiContratar: true };
  assert.deepEqual([mei, vai, simples].map((f) => visivel({ contrata: true }, f)), [false, true, true]);
  assert.deepEqual([mei, vai, simples].map((f) => visivel({ contrata: false }, f)), [true, false, false]);
  assert.deepEqual([mei, vai, simples].map((f) => visivel({ func: true }, f)), [false, false, true]);
});

test("atividades: ficha antiga, sem a resposta, vale como comércio", () => {
  assert.equal(visivel({ atividades: ["comercio"] }, mei), true);
  assert.equal(visivel({ atividades: ["servico"] }, mei), false);
  assert.equal(visivel({ atividades: ["servico"] }, { ...mei, atividade: "servico" }), true);
});

test("validarFicha: vai contratar só existe sem funcionários, e atividade fora da lista é descartada", () => {
  const ok = (x: object) => { const r = validarFicha({ nome: "X", regime: "mei", ...x }); assert.ok(r.ok); return r.ficha; };
  assert.equal(ok({ funcionarios: false, vaiContratar: true, atividade: "industria" }).vaiContratar, true);
  assert.equal(ok({ funcionarios: false, atividade: "industria" }).atividade, "industria");
  assert.ok(!("vaiContratar" in ok({ funcionarios: true, vaiContratar: true })));
  assert.ok(!("atividade" in ok({ funcionarios: true, atividade: "fazenda" })));
});

test("dados do cliente: tudo opcional; o que vem em branco some, o que vem errado avisa", () => {
  const v = (x: object) => validarFicha({ nome: "X", regime: "simples", funcionarios: true, ...x });
  const vazio = v({ empresa: { cnpj: "", licencas: [] }, honorarios: { incluidos: [] }, custo: {}, agenda: { folha: "" }, responsaveis: { envio: " " }, canalEnvio: "" });
  assert.ok(vazio.ok); assert.deepEqual(Object.keys(vazio.ficha), ["nome", "regime", "funcionarios"]);
  const ok = v({ empresa: { cnpj: "12345678000190", reserva: 0 }, agenda: { impostos: "20" } });
  assert.ok(ok.ok); assert.deepEqual([ok.ficha.empresa, ok.ficha.agenda], [{ cnpj: "12.345.678/0001-90", reserva: 0 }, { impostos: 20 }]);
  assert.ok(v({ empresa: { cnpj: "12.ABC.345/01DE-35" } }).ok, "CNPJ com letras vale");
  for (const ruim of [{ empresa: { cnpj: "123" } }, { empresa: { reserva: 10001 } }, { agenda: { folha: 32 } }, { custo: { salario: "2000,50" } }, { honorarios: { incluidos: ["a".repeat(33)] } }, { honorarios: { aparte: Array(7).fill("a") } }]) assert.equal(v(ruim).ok, false, JSON.stringify(ruim));
});

test("telas com dados do cliente só entram com o dado na ficha", () => {
  assert.equal(temDados("empresa", simples), false);
  assert.equal(temDados("empresa", { ...simples, empresa: { reserva: 900 } }), false, "a reserva tem tela própria");
  assert.equal(temDados("reserva", { ...simples, empresa: { reserva: 0 } }), true);
  assert.equal(visivel({ precisa: "honorarios" }, { ...simples, honorarios: { aparte: ["Alvará"] } }), true);
  assert.equal(visivel({ precisa: "responsaveis" }, simples), false);
});

test("custo do funcionário: férias com um terço e 13º por mês; o total só com os três valores", () => {
  const d = dadosDaTela(simples);
  assert.deepEqual([d.salario, d.ferias, d.decimo, d.encargos, d.custo], ["R$ 2.000", "R$ 222", "R$ 167", "Conforme enquadramento", "Peça a sua simulação"]);
  const c = dadosDaTela({ ...simples, custo: { salario: 3600, encargos: 500, beneficios: 0 } });
  assert.deepEqual([c.ferias, c.decimo, c.beneficios, c.custo], ["R$ 400", "R$ 300", "R$ 0", "R$ 4.800"]);
  assert.equal(dadosDaTela({ ...simples, empresa: { reserva: 850, limite: 4800000 } }).sobra, "R$ 9.150");
});

test("o exemplo de lucro fecha a conta para todo tipo de cliente", async () => {
  const { lucro } = await import("../../src/data/onboard-blocos.ts");
  const num = (t: string) => Number(t.replace(/[^\d−]/g, "").replace("−", "-"));
  for (const regime of REGIMES) for (const funcionarios of [true, false]) for (const atividade of ATIVIDADES) {
    const f: Ficha = { nome: "X", regime, funcionarios, atividade };
    const l = lucro.linhas.filter((x) => visivel(x, f)), r = lucro.resultado.filter((x) => visivel(x, f));
    assert.equal(r.length, 1); assert.equal(l.filter((x) => /Mercadorias|Matéria|Materiais/.test(x.nome)).length, 1);
    assert.equal(l.reduce((s, x) => s + num(x.valor), 0), num(r[0].valor), `${regime} ${funcionarios} ${atividade}`);
  }
});

test("campo: só aparece quando a caixa da ficha está marcada", () => {
  assert.equal(visivel({ campo: "estoque" }, { ...mei, estoque: undefined }), false);
  assert.equal(visivel({ campo: "estoque" }, { ...mei, estoque: false }), false);
  assert.equal(visivel({ campo: "estoque" }, { ...mei, estoque: true }), true);
});

test("bloco: desligado na ficha, ou não aprovado, esconde; rascunho mostra os não aprovados", () => {
  const aprovados = { golpes: true, teste: false };
  assert.equal(visivel({ bloco: "golpes" }, mei, { aprovados }), true);
  assert.equal(visivel({ bloco: "golpes" }, { ...mei, blocosOff: ["golpes"] }, { aprovados }), false);
  assert.equal(visivel({ bloco: "teste" }, mei, { aprovados }), false);
  assert.equal(visivel({ bloco: "teste" }, mei, { aprovados, rascunho: true }), true);
  assert.equal(visivel({ bloco: "naoexiste" }, mei, { aprovados }), false);
  assert.equal(visivel({ bloco: "teste" }, { ...mei, blocosOff: ["teste"] }, { aprovados, rascunho: true }), false, "desligado na ficha vale até em rascunho");
});

test("todas as condições juntas precisam valer", () => {
  assert.equal(visivel({ regimes: ["mei"], func: true }, mei), false);
  assert.equal(visivel({ regimes: ["simples"], func: true }, simples), true);
});

test("validarFicha aceita a ficha mínima", () => {
  const r = validarFicha({ nome: "  Padaria Teste ", regime: "mei", funcionarios: false });
  assert.equal(r.ok, true);
  if (r.ok) assert.deepEqual(r.ficha, { nome: "Padaria Teste", regime: "mei", funcionarios: false });
});

test("validarFicha recusa o que não pode", () => {
  assert.equal(validarFicha({ nome: "", regime: "mei", funcionarios: false }).ok, false);
  assert.equal(validarFicha({ nome: "X", regime: "lucro", funcionarios: false }).ok, false);
  assert.equal(validarFicha({ nome: "X", regime: "mei" }).ok, false, "funcionários é obrigatório");
  assert.equal(validarFicha({ nome: "X", regime: "mei", funcionarios: false, diaEnvio: 40 }).ok, false);
  assert.equal(validarFicha({ nome: "X", regime: "mei", funcionarios: false, dataReuniao: "2026-02-30" }).ok, false);
  assert.equal(validarFicha(null).ok, false);
});

test("validarFicha guarda texto como texto (não limpa HTML) mas limita tamanho e tira controle", () => {
  const r = validarFicha({ nome: "<b>&\"x\"</b>\n" + "A".repeat(100), regime: "real", funcionarios: true });
  assert.equal(r.ok, true);
  if (r.ok) {
    assert.ok(r.ficha.nome.startsWith("<b>&\"x\"</b> A"));
    assert.equal(r.ficha.nome.length, 60);
    assert.ok(!r.ficha.nome.includes("\n"));
  }
});

test("validarFicha limpa listas e campos opcionais", () => {
  const r = validarFicha({
    nome: "X", regime: "presumido", funcionarios: true, dataReuniao: "2026-12-18", diaEnvio: "5",
    combinados: ["  Enviar extratos  ", "", "B"], blocosOff: ["golpes", "Inválido!"], cnpj: "12.345.678/0001-90abc", ramo: "comercio",
    contato: { nome: "Joana", papel: "sócia" }, logo: { arquivo: "c1-123.png", fundo: "escuro" },
  });
  assert.equal(r.ok, true);
  if (r.ok) {
    assert.deepEqual(r.ficha.combinados, ["Enviar extratos", "B"]);
    assert.deepEqual(r.ficha.blocosOff, ["golpes"]);
    assert.equal(r.ficha.diaEnvio, 5);
    assert.ok(!("cnpj" in r.ficha) && !("ramo" in r.ficha), "CNPJ e ramo saíram da ficha: se vierem, são descartados");
    assert.deepEqual(r.ficha.logo, { arquivo: "c1-123.png", fundo: "escuro" });
  }
});

test("cargo só fica junto com a pessoa, e cabe na tela", () => {
  const r = validarFicha({ nome: "X", regime: "mei", funcionarios: false, atendimento: { contabil: "Fulana" }, cargos: { contabil: " Analista  de marketing ", fiscal: "Sobra" } });
  assert.ok(r.ok && JSON.stringify(r.ficha.cargos) === '{"contabil":"Analista de marketing"}');
  const longo = validarFicha({ nome: "X", regime: "mei", funcionarios: false, atendimento: { contabil: "Fulana" }, cargos: { contabil: "A".repeat(80) } });
  assert.ok(longo.ok && longo.ficha.cargos?.contabil?.length === 36);
});

test("maisDias vira o mês e o ano, e devolve vazio para data que não vale", () => {
  assert.equal(maisDias("2026-12-18", 30), "2027-01-17");
  assert.equal(maisDias("2028-01-30", 30), "2028-02-29");
  assert.equal(maisDias("", 30), "");
});

test("as listas fechadas existem", () => {
  assert.deepEqual([...REGIMES], ["mei", "simples", "presumido", "real"]);
  assert.deepEqual([...FUNDOS], ["claro", "escuro", "nenhum"]);
  assert.deepEqual([...ESTADOS], ["ativo", "inativo", "anonimizado"]);
});

// ---------- ficha-resumo (montarResumo) ----------
import { montarResumo } from "../../src/lib/onboard-regras.ts";
import type { ResumoConteudo } from "../../src/lib/onboard-regras.ts";

const conteudo: ResumoConteudo = {
  nosso: [{ texto: "Calculamos impostos" }, { texto: "Calculamos a folha", func: true }],
  voce: [{ texto: "Pagar as guias" }, { texto: "Avisar contratações", func: true }],
  enviar: [{ texto: "Extratos" }, { texto: "Informações da folha", func: true }, { texto: "Inventário", campo: "estoque" }],
  golpes: [{ texto: "Confirme boletos pelo canal oficial" }],
  direito: [{ pergunta: "Cobrar um cliente", quem: "Advogado" }, { pergunta: "Justa causa", quem: "Advogado trabalhista", func: true }],
  comQuemFalo: [
    { assunto: "Impostos e notas", dep: "fiscal", nome: "Fiscal" },
    { assunto: "Funcionários", dep: "pessoal", nome: "Departamento Pessoal", func: true },
    { assunto: "Boletos", dep: "financeiro", nome: "Financeiro" },
  ],
  canais: ["Portal: portal.exemplo.com.br"],
};
const equipeTeste = { Ludmila: { nome: "Ludmila", departamento: "fiscal" }, Naiara: { nome: "Naiara", departamento: "pessoal" } };
const todosAprovados = ["quem-faz-o-que", "o-que-enviar", "nao-e-contabilidade", "golpes", "com-quem-falo", "combinados"].map((id) => ({ id, aprovado: true }));
const ctx = { equipe: equipeTeste, blocos: todosAprovados, conteudo, hoje: "2026-12-17" };

test("resumo: MEI sem funcionários não tem folha nem Departamento Pessoal", () => {
  const r = montarResumo(mei, ctx);
  assert.deepEqual(r.nosso, ["Calculamos impostos"]);
  assert.deepEqual(r.seu, ["Pagar as guias"]);
  assert.ok(!r.comQuemFalo.some((l) => l.departamento === "Departamento Pessoal"));
  assert.deepEqual(r.direito, ["Cobrar um cliente → Advogado"]);
  assert.deepEqual(r.enviar, ["Extratos"]);
});

test("resumo: com funcionários e estoque entram as linhas de folha, o DP e o inventário, com o nome de quem atende", () => {
  const r = montarResumo({ ...simples, estoque: true }, ctx);
  assert.deepEqual(r.enviar, ["Extratos", "Informações da folha", "Inventário"]);
  assert.deepEqual(r.comQuemFalo.find((l) => l.departamento === "Departamento Pessoal"), { assunto: "Funcionários", pessoa: "Naiara", departamento: "Departamento Pessoal" });
  assert.equal(r.comQuemFalo.find((l) => l.departamento === "Fiscal")?.pessoa, "Ludmila");
  assert.equal(r.comQuemFalo.find((l) => l.departamento === "Financeiro")?.pessoa, "Canais oficiais", "sem gestora definida mostra o canal oficial, nunca em branco nem 'undefined'");
});

test("resumo: quem vai à reunião no lugar da gestora não vira o contato do cliente", () => {
  const r = montarResumo({ ...simples, atendimento: { fiscal: "Naiara" } }, ctx);
  assert.equal(r.comQuemFalo.find((l) => l.departamento === "Fiscal")?.pessoa, "Ludmila");
});

test("resumo: ficha mínima não gera 'undefined' nem campos soltos", () => {
  const r = montarResumo(mei, ctx);
  assert.equal(r.reuniao, "");
  assert.deepEqual(Object.keys(r.empresa), ["nome", "regime"]);
  assert.equal(r.envieAte, "");
  assert.deepEqual(r.combinados, []);
  assert.deepEqual(r.pendencias, []);
  assert.equal(r.proximoAcompanhamento, undefined);
  assert.ok(!JSON.stringify(r).includes("undefined"));
  assert.equal(r.empresa.regime, "MEI");
});

test("resumo: datas e dia de envio aparecem formatados", () => {
  const r = montarResumo({ ...simples, dataReuniao: "2026-12-18", diaEnvio: 5, proximoAcompanhamento: "2027-01-17", combinados: ["Enviar extratos"], pendencias: ["Certificado digital"] }, ctx);
  assert.equal(r.reuniao, "18/12/2026");
  assert.equal(r.envieAte, "Todo mês, até o dia 5");
  assert.equal(r.proximoAcompanhamento, "17/01/2027");
  assert.deepEqual(r.combinados, ["Enviar extratos"]);
  assert.deepEqual(r.pendencias, ["Certificado digital"]);
});

test("resumo: bloco não aprovado fica fora, a menos que seja rascunho; bloco desligado na ficha fica sempre fora", () => {
  const semGolpes = { ...ctx, blocos: todosAprovados.map((b) => (b.id === "golpes" ? { ...b, aprovado: false } : b)) };
  assert.deepEqual(montarResumo(mei, semGolpes).golpes, []);
  assert.deepEqual(montarResumo(mei, { ...semGolpes, rascunho: true }).golpes, ["Confirme boletos pelo canal oficial"]);
  assert.deepEqual(montarResumo({ ...mei, blocosOff: ["golpes"] }, { ...semGolpes, rascunho: true }).golpes, []);
  const nada = montarResumo(mei, { ...ctx, blocos: todosAprovados.map((b) => ({ ...b, aprovado: false })) });
  assert.deepEqual([nada.nosso, nada.seu, nada.enviar, nada.direito, nada.golpes, nada.comQuemFalo, nada.combinados], [[], [], [], [], [], [], []]);
});

test("resumo: texto do cliente volta como texto puro, sem escapar nem interpretar", () => {
  const nome = `<img src=x onerror=alert(1)> & "aspas"`;
  const r = montarResumo({ ...mei, nome, combinados: ["<b>negrito</b>"] }, ctx);
  assert.equal(r.empresa.nome, nome);
  assert.deepEqual(r.combinados, ["<b>negrito</b>"]);
});

// ---------- as listas fechadas do PHP e do TypeScript têm de ser iguais ----------
import { readFileSync } from "node:fs";
import { DEPARTAMENTOS } from "../../src/lib/onboard-regras.ts";

const php = readFileSync(new URL("../../public/api/_onboard_clientes.php", import.meta.url), "utf8");
const listaPhp = (nome: string): string[] => {
  const m = new RegExp(`const ${nome} = \\[([^\\]]*)\\];`).exec(php);
  assert.ok(m, `não achei ${nome} no PHP`);
  return [...m![1].matchAll(/'([^']+)'/g)].map((x) => x[1]);
};
test("listas do PHP e do TS são iguais (regimes, fundos, estados, departamentos)", () => {
  assert.deepEqual(listaPhp("OC_REGIMES"), [...REGIMES]);
  assert.deepEqual(listaPhp("OC_ATIVIDADES"), [...ATIVIDADES]);
  assert.deepEqual(listaPhp("OC_DIAS_AGENDA"), [...DIAS_AGENDA]);
  assert.deepEqual(listaPhp("OC_FUNDOS"), [...FUNDOS]);
  assert.deepEqual(listaPhp("OC_ESTADOS"), [...ESTADOS]);
  assert.deepEqual(listaPhp("OC_DEPARTAMENTOS"), [...DEPARTAMENTOS]);
});

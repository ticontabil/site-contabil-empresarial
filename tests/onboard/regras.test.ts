// Regras de exibição e validação da ficha do /onboard: node --test tests/onboard/regras.test.ts
import { test } from "node:test";
import assert from "node:assert/strict";
import { visivel, validarFicha, REGIMES, RAMOS, FUNDOS, ESTADOS } from "../../src/lib/onboard-regras.ts";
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
  assert.equal(validarFicha({ nome: "X", regime: "mei", funcionarios: false, ramo: "outro" }).ok, false);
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
    combinados: ["  Enviar extratos  ", "", "B"], blocosOff: ["golpes", "Inválido!"], cnpj: "12.345.678/0001-90abc",
    contato: { nome: "Joana", papel: "sócia" }, logo: { arquivo: "c1-123.png", fundo: "escuro" },
  });
  assert.equal(r.ok, true);
  if (r.ok) {
    assert.deepEqual(r.ficha.combinados, ["Enviar extratos", "B"]);
    assert.deepEqual(r.ficha.blocosOff, ["golpes"]);
    assert.equal(r.ficha.diaEnvio, 5);
    assert.equal(r.ficha.cnpj, "12.345.678/0001-90");
    assert.deepEqual(r.ficha.logo, { arquivo: "c1-123.png", fundo: "escuro" });
  }
});

test("as listas fechadas existem", () => {
  assert.deepEqual([...REGIMES], ["mei", "simples", "presumido", "real"]);
  assert.deepEqual([...RAMOS], ["comercio", "servico", "industria", "misto"]);
  assert.deepEqual([...FUNDOS], ["claro", "escuro", "nenhum"]);
  assert.deepEqual([...ESTADOS], ["ativo", "inativo", "anonimizado"]);
});

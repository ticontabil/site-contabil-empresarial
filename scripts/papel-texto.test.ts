// Testes dos textos do papel de boas-vindas: node --test scripts/papel-texto.test.ts
import { test } from "node:test";
import assert from "node:assert/strict";
import { dataPapel, mensagemPapel } from "../src/scripts/apresentacao/papel-texto.ts";
import { papel } from "../src/data/integracao.ts";

test("data no formato da arte", () => {
  assert.equal(dataPapel(new Date(2026, 11, 8)), "08 de Dezembro");
  assert.equal(dataPapel(new Date(2027, 0, 3)), "03 de Janeiro");
});

test("frase 4 troca o gênero", () => {
  const o = mensagemPapel(3, "", "o"), a = mensagemPapel(3, "", "a");
  assert.match(o, /cercado/); assert.match(o, /bem-vindo/); assert.doesNotMatch(o, /cercada|bem-vinda/);
  assert.match(a, /cercada/); assert.match(a, /bem-vinda/);
});

test("texto próprio vazio cai na frase 1", () => {
  assert.equal(mensagemPapel("minha", "   ", "a"), papel.frases[0]("a"));
});

test("texto próprio limitado a 400 e sem espaços sobrando", () => {
  assert.equal(mensagemPapel("minha", "x".repeat(500), "a").length, 400);
  assert.equal(mensagemPapel("minha", "  Olá,   time!  ", "o"), "Olá, time!");
});

test("escolha fora da lista cai na frase 1", () => {
  assert.equal(mensagemPapel(9, "", "o"), papel.frases[0]("o"));
});

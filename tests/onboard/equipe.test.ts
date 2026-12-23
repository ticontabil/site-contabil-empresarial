// Lista de colaboradores da pasta compartilhada /equipe/: node --test tests/onboard/equipe.test.ts
import { test } from "node:test";
import assert from "node:assert/strict";
import { colaboradoresValidos, fotoDe } from "../../src/lib/onboard-equipe.ts";

test("aceita o que o script gera", () => {
  const l = colaboradoresValidos([{ nome: " Fulana Teste ", setor: "Fiscal", foto: "fulana-teste.webp" }]);
  assert.deepEqual(l, [{ nome: "Fulana Teste", setor: "Fiscal", foto: "fulana-teste.webp" }]);
  assert.equal(fotoDe(l[0]), "/equipe/fotos/fulana-teste.webp");
});

test("descarta o que não é da lista: caminho, extensão errada, texto vazio ou comprido", () => {
  const l = colaboradoresValidos([
    { nome: "A", setor: "Fiscal", foto: "../x.webp" },
    { nome: "B", setor: "Fiscal", foto: "x.png" },
    { nome: "", setor: "Fiscal", foto: "c.webp" },
    { nome: "D".repeat(41), setor: "Fiscal", foto: "d.webp" },
    { nome: "E", setor: 3, foto: "e.webp" },
    null, "texto", 7,
    { nome: "Certo", setor: "Contábil", foto: "certo.webp" },
  ]);
  assert.deepEqual(l.map((c) => c.nome), ["Certo"]);
});

test("resposta que não é lista vira lista vazia", () => {
  assert.deepEqual(colaboradoresValidos({ nome: "x" }), []);
  assert.deepEqual(colaboradoresValidos(undefined), []);
});

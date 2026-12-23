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

test("cargo é opcional; comprido ou de outro tipo é ignorado, sem perder a pessoa", () => {
  const base = { nome: "A", setor: "Fiscal", foto: "a.webp" };
  assert.deepEqual(colaboradoresValidos([{ ...base, cargo: "Analista" }, { ...base, cargo: "x".repeat(37) }, { ...base, cargo: 3 }]).map((c) => c.cargo), ["Analista", undefined, undefined]);
});

test("resposta que não é lista vira lista vazia", () => {
  assert.deepEqual(colaboradoresValidos({ nome: "x" }), []);
  assert.deepEqual(colaboradoresValidos(undefined), []);
});

test("cargo padrão: gestora de outro setor, colaborador pelo setor, e desconhecido sem inventar", async () => {
  const { cargoPadrao } = await import("../../src/lib/onboard-equipe.ts");
  const gestoras = [{ nome: "Marina", departamento: "atendimento" }];
  const colab = [{ nome: "Fulana Teste", setor: "Marketing", foto: "fulana-teste.webp" }];
  assert.equal(cargoPadrao("Marina", gestoras, colab), "Gestora · Atendimento");
  assert.equal(cargoPadrao("Fulana Teste", gestoras, colab), "Equipe · Marketing");
  assert.equal(cargoPadrao("Fulana Teste", gestoras, [{ ...colab[0], cargo: "Analista de Teste" }]), "Analista de Teste", "o cargo da lista vale mais que o setor");
  assert.equal(cargoPadrao("Outra Pessoa", gestoras, colab), "Equipe Contábil Empresarial");
});

test("seletor: só os cinco departamentos, o próprio setor primeiro e ninguém repetido", async () => {
  const { gruposDoSeletor } = await import("../../src/lib/onboard-equipe.ts");
  const gestoras = [{ nome: "Ana Júlia", departamento: "contabil" }, { nome: "Vanessa", departamento: "geral" }];
  const c = (nome: string, setor: string) => ({ nome, setor, foto: "x.webp" });
  const l = [c("Ana Julia", "Contábil"), c("Fulana Teste", "Contábil"), c("Beltrana Teste", "Fiscal"), c("Sicrana Teste", "Marketing"), c("Vanessa", "Geral"), c("Outra Teste", "RH")];
  assert.deepEqual(gruposDoSeletor("contabil", gestoras, l), [{ titulo: "Contábil", nomes: ["Fulana Teste"] }, { titulo: "Gestoras", nomes: ["Ana Júlia"] }, { titulo: "Fiscal", nomes: ["Beltrana Teste"] }]);
});

// Estrutura da página /onboard-teste depois do build: node --test tests/onboard/estrutura.test.ts (rode `npm run build` antes)
import { test } from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { REGIMES } from "../../src/lib/onboard-regras.ts";
import { blocos, capitulos } from "../../src/data/onboard-blocos.ts";

const html = readFileSync(new URL("../../dist/onboard-teste.html", import.meta.url), "utf8");
const secoes = [...html.matchAll(/<section\b[^>]*class="[^"]*\bslide\b[^"]*"[^>]*>/g)].map((m) => m[0]);
const attr = (tag: string, nome: string) => new RegExp(`\\b${nome}="([^"]*)"`).exec(tag)?.[1];

const IDS = ["quem-faz-o-que", "honorarios", "sua-empresa", "regime-em-1-minuto", "reserva-impostos", "dinheiro-da-empresa", "lucro-exemplo", "notas-e-vendas", "o-que-enviar", "calendario", "ferramentas", "contratacao", "custo-funcionario", "antes-de-decidir", "golpes", "nao-e-contabilidade", "com-quem-falo", "teste-rapido", "responsaveis", "combinados"];

test("cada bloco do esboço tem tela e consta na lista de blocos", () => {
  for (const id of IDS) {
    assert.ok(secoes.some((s) => attr(s, "data-bloco") === id), `falta a tela do bloco ${id}`);
    assert.ok(id in blocos, `falta ${id} em blocos`);
  }
  assert.deepEqual(Object.keys(blocos), IDS, "a ordem da lista é a ordem das telas");
});

test("os blocos novos nascem não aprovados (escondidos até o Márcio aprovar)", () => {
  for (const [id, b] of Object.entries(blocos)) assert.equal(b.aprovado, false, `${id} já está aprovado`);
});

test("os capítulos vêm na ordem e nenhum aparece picado", () => {
  const seq = Object.values(blocos).map((b) => b.capitulo).filter((c, i, l) => c !== l[i - 1]);
  assert.deepEqual(["Quem somos", ...seq], [...capitulos]);
});

test("o Departamento Pessoal só aparece para quem tem ou vai ter funcionários", () => {
  assert.deepEqual(secoes.filter((s) => !attr(s, "data-bloco") && attr(s, "data-contrata")).map((s) => attr(s, "aria-label")), ["Departamento Pessoal"]);
});

test("data-tela é único nas telas novas", () => {
  const ids = secoes.map((s) => attr(s, "data-tela")).filter(Boolean);
  assert.equal(new Set(ids).size, ids.length);
});

test("data-regimes só usa regimes que existem", () => {
  for (const s of secoes) for (const r of (attr(s, "data-regimes") ?? "").split(" ").filter(Boolean)) assert.ok((REGIMES as readonly string[]).includes(r), r);
  for (const m of html.matchAll(/data-regimes="([^"]*)"/g)) for (const r of m[1].split(" ")) assert.ok((REGIMES as readonly string[]).includes(r), r);
});

test("a tela de contratação aparece para quem tem ou vai ter funcionários", () => {
  const s = secoes.find((x) => attr(x, "data-bloco") === "contratacao");
  assert.equal(attr(s ?? "", "data-contrata"), "sim");
});

test("teste rápido: as seis perguntas do esboço (a de contratar só para quem tem ou vai ter funcionários)", () => {
  const teste = secoes.filter((s) => attr(s, "data-bloco") === "teste-rapido");
  for (const [f, n] of [["sim", 6], ["nao", 5]] as const) assert.equal(teste.filter((s) => [undefined, f].includes(attr(s, "data-contrata"))).length, n, f);
});

test("textos novos não têm promessa proibida", () => {
  const novo = html.slice(html.indexOf('data-bloco="quem-faz-o-que"'), html.indexOf('class="slide fim"'));
  const texto = novo.replace(/<[^>]+>/g, " ");
  assert.ok(!/\d+\s*%/.test(texto), "tem percentual");
  for (const palavra of ["melhor", "líder", "incrível"]) assert.ok(!texto.toLowerCase().includes(palavra), palavra);
});

test("as fotos da equipe ficam reservadas para a tela Com quem eu falo", () => {
  assert.ok(/id="pessoas"/.test(html));
  for (const n of ["Michelly", "Ludmila", "Naiara", "Ana Júlia", "Marina"]) assert.ok(html.includes(`data-pessoa="${n}"`), n);
});

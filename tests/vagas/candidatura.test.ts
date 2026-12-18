// A lista de vagas aceitas pelo envio (public/api/candidatura.php) tem de ser a das vagas abertas no site.
// Se alguém abre uma vaga em src/data/vagas-abertas.ts e esquece o PHP, a pessoa vê "Esta vaga não está mais aberta".
import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { vagasAbertas } from "../../src/data/vagas-abertas.ts";

const php = readFileSync(new URL("../../public/api/candidatura.php", import.meta.url), "utf8");
const bloco = /const VAGAS = \[([\s\S]*?)\];/.exec(php);
const noPhp = new Map([...(bloco?.[1] ?? "").matchAll(/^\s*'([a-z0-9-]+)' => '([^']+)'/gm)].map((m) => [m[1], m[2]]));

test("toda vaga aberta no site é aceita pelo envio, com o mesmo título", () => {
  assert.ok(noPhp.size > 0, "não achei VAGAS no PHP");
  for (const v of vagasAbertas.filter((x) => x.ativa)) {
    assert.equal(noPhp.get(v.slug), v.titulo, `vaga aberta "${v.slug}" não está no candidatura.php`);
  }
});

test("vaga encerrada não é aceita pelo envio", () => {
  for (const v of vagasAbertas.filter((x) => !x.ativa)) {
    assert.ok(!noPhp.has(v.slug), `vaga encerrada "${v.slug}" ainda está no candidatura.php`);
  }
});

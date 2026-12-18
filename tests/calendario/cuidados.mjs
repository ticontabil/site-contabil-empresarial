// Teste dos cards de cuidados e dos botões das redes do /calendario: node tests/calendario/cuidados.mjs
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { dirname, join } from "node:path";

const aqui = dirname(fileURLToPath(import.meta.url));
const html = readFileSync(join(aqui, "../../public/api/_calendario/app.html"), "utf8");
let falhas = 0, total = 0;
function ok(c, msg) { total++; if (!c) { falhas++; console.log("FALHOU: " + msg); } }

const ini = html.indexOf("/*CUIDADOS-INICIO*/"), fim = html.indexOf("/*CUIDADOS-FIM*/");
ok(ini > 0 && fim > ini, "bloco de cuidados com marcadores no app.html");
if (ini > 0 && fim > ini) {
  const bloco = html.slice(ini, fim);
  const m = new Function(bloco + "\nreturn { CUIDADOS, cuidadoDoDia, verCuidados, redesAposClique };")();

  ok(Array.isArray(m.CUIDADOS) && m.CUIDADOS.length === 4, "quatro dicas");
  m.CUIDADOS.forEach(function (c) {
    ok(c.id && c.icone && c.titulo && c.texto, "dica completa: " + c.id);
    ok(c.texto.length <= 140, "texto curto (até 140 caracteres): " + c.id);
    ok(!/<|>/.test(c.titulo + c.texto), "sem marcação no texto: " + c.id);
  });
  ok(new Set(m.CUIDADOS.map(c => c.id)).size === 4, "ids diferentes");

  // rodízio: cada dia uma dica, quatro dias seguidos cobrem as quatro, inclusive na virada do ano
  const dias = ["2026-12-28", "2026-12-29", "2026-12-30", "2026-12-31", "2027-01-01", "2027-01-02", "2027-01-03", "2027-01-04"];
  const ids = dias.map(d => m.cuidadoDoDia(d).id);
  for (let i = 1; i < ids.length; i++) ok(ids[i] !== ids[i - 1], "dias seguidos têm dicas diferentes: " + dias[i - 1] + " → " + dias[i]);
  ok(new Set(ids.slice(0, 4)).size === 4 && new Set(ids.slice(4)).size === 4, "quatro dias seguidos cobrem as quatro dicas");
  ok(m.cuidadoDoDia("2026-12-18").id === m.cuidadoDoDia("2026-12-18").id, "o mesmo dia dá sempre a mesma dica");
  ok(m.cuidadoDoDia("lixo") && m.CUIDADOS.indexOf(m.cuidadoDoDia("lixo")) >= 0, "data inválida não quebra");

  // quem vê o card
  ok(m.verCuidados("equipe") === true, "a Yasmin (equipe) vê o card");
  ok(m.verCuidados("master") === false, "o Hiago (master) não vê o card");

  // clique nos botões das redes
  const todas = { instagram: true, tiktok: true, linkedin: true };
  let r = m.redesAposClique(todas, "tiktok");
  ok(!r.instagram && r.tiktok && !r.linkedin, "clicar numa rede mostra só ela");
  r = m.redesAposClique(r, "tiktok");
  ok(r.instagram && r.tiktok && r.linkedin, "clicar de novo na rede única volta a mostrar todas");
  r = m.redesAposClique(m.redesAposClique(todas, "tiktok"), "linkedin");
  ok(!r.instagram && !r.tiktok && r.linkedin, "clicar em outra rede troca para ela");
  r = m.redesAposClique({ instagram: true, tiktok: true, linkedin: false }, "instagram");
  ok(r.instagram && !r.tiktok && !r.linkedin, "com duas redes ligadas, clicar numa deixa só ela");
  ok(todas.instagram && todas.tiktok && todas.linkedin, "não altera o objeto original");
}

// estrutura da tela
ok(html.includes('id="cuidados"'), "faixa #cuidados na página");
ok(html.indexOf('id="cuidados"') < html.indexOf('class="barra"'), "faixa fica acima das abas");
const css = html.slice(html.indexOf("/*CUIDADOS-CSS*/"), html.indexOf("/*CUIDADOS-CSS-FIM*/"));
ok(css.length > 50, "CSS dos cuidados com marcadores");
ok(!/border-(left|right|inline-start|inline-end)/.test(css), "sem faixa lateral colorida nos cartões");
ok(!/inset\s*:[^;]*(-?\d+px)\s+0\s+0\s+(\d{2,}px)/.test(css) && !/box-shadow:\s*inset\s+[3-9]px/.test(css), "sem sombra interna grossa lateral");
(css.match(/font-weight\s*:\s*(\d+)/g) || []).forEach(function (f) { ok(parseInt(f.replace(/\D/g, ""), 10) <= 700, "peso de fonte até 700: " + f); });
ok(/desenharCuidados\(/.test(html), "desenharCuidados é chamado");
ok(!/cal-cuidado-ok|"Entendi"/.test(html), "sem botão 'Entendi': o card do dia fica sempre à vista");
ok(/"Ver todas"/.test(html), "'Ver todas' continua");

console.log(falhas ? falhas + " falha(s) em " + total + " verificações." : "OK: " + total + " verificações.");
process.exit(falhas ? 1 : 0);

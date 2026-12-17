// Teste de ponta a ponta do /onboard num navegador de verdade (Playwright), contra o site já construído.
// Antes: npm run build   ·   Rodar: node tests/onboard/e2e.mjs
// Sobe um servidor PHP local com o site pronto (dist/), pasta de dados temporária e senha 4444. Nomes de cliente são inventados.
import { spawn } from "node:child_process";
import { mkdtempSync, writeFileSync, rmSync, existsSync } from "node:fs";
import { createHmac, randomBytes } from "node:crypto";
import { tmpdir } from "node:os";
import { join, resolve } from "node:path";
import { pathToFileURL } from "node:url";

const raiz = resolve(import.meta.dirname, "../..");
const php = join(raiz, ".ferramentas/php82/php.exe");
const { chromium } = await import(pathToFileURL("C:/Users/User/.claude/skills/reanimate/scripts/node_modules/playwright/index.mjs").href);
if (!existsSync(join(raiz, "dist/onboard.html"))) { console.error("Rode npm run build antes."); process.exit(2); }

const tmp = mkdtempSync(join(tmpdir(), "onb-e2e-"));
const sal = randomBytes(16).toString("hex");
writeFileSync(join(tmp, "onboard-config.php"), `<?php return ['sal' => '${sal}', 'hash' => '${createHmac("sha256", sal).update("4444").digest("hex")}'];`);
const porta = 8900 + Math.floor(Math.random() * 90);
const servidor = spawn(php, ["-S", `127.0.0.1:${porta}`, "-t", join(raiz, "dist"), join(raiz, "tests/onboard/roteador.php")], { env: { ...process.env, ONBOARD_TESTE: tmp }, stdio: "ignore" });
const base = `http://127.0.0.1:${porta}`;
for (let i = 0; i < 50; i++) { try { await fetch(base + "/onboard"); break; } catch { await new Promise((r) => setTimeout(r, 100)); } }

const fotos = process.env.ONBOARD_SHOTS; // pasta para guardar capturas de tela (opcional)
const foto = async (pg, nome) => { if (fotos) await pg.screenshot({ path: join(fotos, nome + ".png") }); };
let falhas = 0, total = 0;
const ok = (c, msg) => { total++; if (!c) { falhas++; console.log("FALHOU: " + msg); } };
const browser = await chromium.launch();
try {
  const ctx = await browser.newContext({ viewport: { width: 1366, height: 768 } });
  const p = await ctx.newPage();
  const erros = [];
  p.on("pageerror", (e) => erros.push(String(e)));

  const entrar = async () => {
    await p.goto(base + "/onboard");
    await p.fill("input[name=pin]", "4444");
    await p.click("button[type=submit]");
    await p.waitForSelector("#central:not([hidden])");
  };
  await entrar();

  // ---- parte 1: lista, ficha, histórico, inativar
  ok(await p.locator("[data-novo]").isVisible(), "botão Novo cliente aparece");
  await p.waitForSelector("[data-sem-clientes]:not([hidden])");
  ok(/Nenhum cliente/i.test(await p.locator("[data-sem-clientes]").innerText()), "lista vazia avisa que não há cliente");
  await p.selectOption("[data-quem]", "Marina");

  await p.click("[data-novo]");
  await p.fill("input[name=nome]", "Padaria Teste");
  await p.check("input[name=regime][value=simples]");
  await p.check("input[name=funcionarios][value=sim]");
  await p.click("[data-salvar]");
  await p.waitForSelector("[data-aviso]:has-text('Ficha salva')");
  ok(await p.locator("input[name=bloco]").count() > 0 && await p.locator("input[name=bloco]:not(:checked)").count() === 0, "ficha nova nasce com todos os blocos ligados (nada em blocosOff)");
  await p.click("[data-voltar]");
  await p.waitForSelector(".cl-card");
  const card = p.locator(".cl-card", { hasText: "Padaria Teste" });
  ok(await card.count() === 1, "cliente aparece na lista");
  ok(/falta a logo/i.test(await card.innerText()), "cliente sem logo mostra 'falta a logo'");

  await foto(p, "central-lista");
  await card.click();
  await p.waitForSelector("[data-historico] li");
  ok(/ficha criada por Marina/i.test(await p.locator("[data-historico]").innerText()), "histórico: ficha criada por Marina");
  await p.check("input[name=regime][value=presumido]");
  await p.click("[data-salvar]");
  await p.waitForSelector("[data-historico] li:has-text('regime')");
  ok(/regime: simples → presumido/i.test(await p.locator("[data-historico]").innerText()), "histórico mostra a mudança de regime");

  await foto(p, "central-ficha");
  await p.click("[data-estado=inativo]");
  await p.waitForSelector(".cl-card", { state: "detached" });
  ok(await p.locator(".cl-card").count() === 0, "inativar tira da lista");
  await p.check("[data-inativos]");
  await p.waitForSelector(".cl-card");
  ok(await p.locator(".cl-card", { hasText: "Padaria Teste" }).count() === 1, "Mostrar inativos devolve o cliente");
  await p.uncheck("[data-inativos]");

  // ---- texto do servidor nunca vira HTML
  await p.click("[data-novo]");
  await p.fill("input[name=nome]", "<img src=x onerror=window.__x=1> & \"aspas\"");
  await p.check("input[name=regime][value=mei]");
  await p.check("input[name=funcionarios][value=nao]");
  await p.click("[data-salvar]");
  await p.waitForSelector("[data-aviso]:has-text('Ficha salva')");
  await p.click("[data-voltar]");
  await p.waitForSelector(".cl-card");
  ok(await p.locator(".cl-card img").count() === 0, "nome com <img> não vira imagem na lista");
  ok((await p.locator(".cl-card").first().innerText()).includes("<img src=x"), "o nome aparece como texto");
  ok(await p.evaluate(() => window.__x === undefined), "nada foi executado");

  // ---- sem o servidor: aviso e apresentação básica
  const p2 = await ctx.newPage();
  await p2.route("**/api/onboard-clientes.php*", (r) => r.abort());
  await p2.goto(base + "/onboard");
  await p2.waitForSelector("[data-basica]");
  ok(/Sem conexão com o servidor/.test(await p2.locator("#central").innerText()), "sem API: mostra o aviso");
  await p2.click("[data-basica]");
  ok(await p2.locator("#abertura").isVisible() && await p2.locator("#central").isHidden(), "Apresentação básica abre a abertura antiga");

  ok(erros.length === 0, "sem erros de JavaScript: " + erros.join(" | "));
} finally {
  await browser.close();
  servidor.kill();
  try { rmSync(tmp, { recursive: true, force: true }); } catch {}
}
console.log(falhas === 0 ? `OK (${total} verificacoes)` : `${falhas} FALHA(S) de ${total}`);
process.exit(falhas === 0 ? 0 : 1);

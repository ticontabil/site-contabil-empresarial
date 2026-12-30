// Confere a Content-Security-Policy do escala-portao.php num navegador de verdade, com a página real e gente inventada:
//   PHP_WASM=<pasta> node tests/escala/csp.mjs [--internet]
// Sem --internet, a biblioteca de planilhas é uma imitação servida no endereço dela (prova que o endereço está liberado);
// com --internet, baixa a de verdade do cdnjs.
import { spawn } from "node:child_process";
import { mkdtempSync, readFileSync, rmSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";
import { pathToFileURL } from "node:url";
import { RAIZ } from "./php.mjs";

const { chromium } = await import(pathToFileURL(process.env.PLAYWRIGHT || "C:/Users/PC/.claude/skills/reanimate/scripts/node_modules/playwright/index.mjs").href);
const internet = process.argv.includes("--internet"), porta = 9300 + Math.floor(Math.random() * 90), U = `http://localhost:${porta}`;
let total = 0, falhas = 0; const ok = (c, m, x) => { total++; if (!c) { falhas++; console.log("FALHOU: " + m, x === undefined ? "" : JSON.stringify(x).slice(0, 600)); } };
const dados = mkdtempSync(path.join(tmpdir(), "escala-csp-"));
const srv = spawn(process.execPath, [path.join(RAIZ, "tests/escala/servidor.mjs"), String(porta)], { env: { ...process.env, ESCALA_DADOS: dados }, stdio: ["ignore", "pipe", "inherit"] });
await new Promise((s, n) => { srv.stdout.on("data", (d) => /Escala em/.test(d) && s()); srv.on("exit", () => n(new Error("o servidor de teste não subiu"))); });
let b;
try {
  b = await chromium.launch(process.env.CHROMIUM ? { executablePath: process.env.CHROMIUM } : {});
  const c = await b.newContext({ viewport: { width: 1366, height: 900 }, acceptDownloads: true }), viol = [], fora = [];
  if (!internet) await c.route((u) => u.hostname !== "localhost" && /^https?:$/.test(u.protocol), (r) => r.request().url().endsWith("/xlsx/0.18.5/xlsx.full.min.js") ? r.fulfill({ contentType: "text/javascript", headers: { "access-control-allow-origin": "*" }, body: `window.XLSX = {
    read: (t) => ({ SheetNames: ["a"], Sheets: { a: t } }),
    utils: { sheet_to_json: (t) => { const [cab, ...l] = t.trim().split(/\\r?\\n/).map((x) => x.split(",")); return l.map((x) => Object.fromEntries(cab.map((k, i) => [k, x[i]]))); }, json_to_sheet: (l) => ({ l }), book_new: () => ({}), book_append_sheet: (w, s) => { w.s = s; } },
    writeFile: (w, nome) => { const a = document.createElement("a"); a.href = URL.createObjectURL(new Blob([JSON.stringify(w.s.l)])); a.download = nome; document.body.appendChild(a); a.click(); } };` }) : r.abort());
  // a imitação não tem a impressão digital (integrity) da biblioteca: só com --internet ela é conferida
  if (!internet) await c.addInitScript(() => Object.defineProperty(HTMLScriptElement.prototype, "integrity", { set() {}, get: () => "" }));
  c.on("request", (r) => { if (/^https?:/.test(r.url()) && !r.url().startsWith(U)) fora.push(r.url()); });
  await c.exposeFunction("__viola", (x) => viol.push(x));
  await c.addInitScript(() => document.addEventListener("securitypolicyviolation", (e) => window.__viola(`${e.violatedDirective} ${e.blockedURI} ${e.sample}`)));
  const p = await c.newPage(), erros = []; p.on("pageerror", (e) => erros.push(e.message)); p.on("dialog", (d) => d.accept());
  p.on("console", (m) => { if (/Content.Security.Policy|Refused to/i.test(m.text())) viol.push("console: " + m.text()); });
  const limpo = (n) => { ok(!viol.length && !erros.length, "sem violação: " + n, [viol, erros]); viol.length = erros.length = 0; };

  // tela de entrada: código, tema e formulário
  let r = await p.goto(U + "/"); ok(/default-src 'none'/.test(r.headers()["content-security-policy"]), "a entrada vem com a CSP");
  await p.click(".tg"); await p.waitForTimeout(900); ok((await p.getAttribute("html", "data-theme")) === "dark", "o botão do tema funciona"); await p.click(".tg"); await p.waitForTimeout(700);
  await p.click("text=Tenho um código"); await p.fill("[name=codigo]", "AAAA-2222"); await p.click(".ir"); ok(await p.locator(".erro").count() === 1, "o formulário do código vai e volta");
  await p.goto(U + "/"); ok(await p.evaluate(() => document.querySelector(".logo img").naturalWidth > 0), "a logo aparece");
  await p.fill("[name=nome]", "Hiago"); await p.fill("[name=senha]", "111111"); await p.click(".ver"); ok((await p.getAttribute("[name=senha]", "type")) === "text", "mostrar a senha funciona");
  await Promise.all([p.waitForURL(U + "/"), p.click(".ir")]); await p.waitForFunction(() => window.ESCALA_SERVIDOR === true); limpo("entrada");

  // carga com gente inventada
  const itens = { "cargos/s0": { nome: "Atendimento", piso: 2000, ordem: 0 }, "cargos/s1": { nome: "Fiscal", piso: 2500, ordem: 1 }, "empresa/nome": "Empresa Teste", "empresa/regime": "simples", "empresa/rat": 2, "empresa/fap": 1, "empresa/terceiros": 5.8, "regras/folgas": 2, "regras/maxSeguidos": 6, "regras/domingoCada": 3, "regras/domingoCadaArt386": 2, "regras/compensacao": false };
  for (let i = 0; i < 7; i++) { itens["horario/" + i] = { aberto: i < 6, abre: "08:00", fecha: "18:00", intIni: "12:00", intFim: "14:00" }; itens[`minimo/${i}/s0`] = itens[`minimo/${i}/s1`] = 1; }
  for (let i = 0; i < 8; i++) itens["equipe/p" + i] = { nome: "Pessoa " + i, cargo: "s" + (i % 2), salario: 2000, carga: 40, art386: false, gestor: false, ordem: i };
  const s = await c.request.post(U + "/api/escala.php?acao=semear", { headers: { "x-requested-with": "fetch" }, data: { itens } }); ok(s.ok(), "carga inicial", await s.text());
  r = await p.goto(U + "/"); ok(/default-src 'none'/.test(r.headers()["content-security-policy"]), "o programa vem com a CSP");
  await p.waitForFunction(() => typeof SRV !== "undefined" && SRV.pronto); await p.waitForTimeout(1500);
  await p.evaluate(() => { try { if (tour) fecharTour(true); } catch (_) {} });
  for (const [m, a] of [["simples", "escala"], ...["escala", "loja", "horarios", "equipe", "setores", "regras", "memoria"].map((x) => ["completo", x])]) { await p.evaluate(([x, y]) => irModo(x, y), [m, a]); await p.waitForTimeout(400); }
  limpo("todas as telas");

  // foto de pessoa (blob:) e imagem de fundo (blob: e data:)
  await p.evaluate(() => irModo("completo", "equipe")); await p.waitForTimeout(400);
  const png = Buffer.from(await p.evaluate(() => { const k = document.createElement("canvas"); k.width = k.height = 300; const x = k.getContext("2d"); for (let i = 0; i < 300; i += 10) { x.fillStyle = `hsl(${i},80%,50%)`; x.fillRect(i, 0, 10, 300 - i / 2); } return k.toDataURL("image/png").split(",")[1]; }), "base64");
  const arq = { name: "retrato.png", mimeType: "image/png", buffer: png };
  await p.locator("input[data-foto='p0']").setInputFiles(arq); await p.waitForFunction(() => document.querySelector("img.av")?.naturalWidth > 0, null, { timeout: 10000 }).catch(() => {});
  ok(await p.evaluate(() => /^blob:/.test(document.querySelector("img.av")?.src) && document.querySelector("img.av").naturalWidth > 0), "a foto da pessoa aparece");
  await p.waitForFunction(() => !SRV.fila.length && !SRV.indo); ok(!!(await (await c.request.get(U + "/api/escala.php?acao=itens")).json()).itens["fotos/p0"], "e chega ao servidor");
  await p.setInputFiles("#arq-fundo", arq); await p.waitForFunction(() => getComputedStyle(document.documentElement).getPropertyValue("--fundo-img").includes("data:image/jpeg"), null, { timeout: 10000 }).catch(() => {});
  ok(await p.evaluate(() => getComputedStyle(document.documentElement).getPropertyValue("--fundo-img").includes("data:image/jpeg")), "a imagem de fundo é trocada"); limpo("fotos e fundo");

  // folha da pessoa, com a foto, em JPG e PDF
  await p.evaluate(() => { abrirPerfil("p0"); document.querySelector("[data-dlg=pf-folha]").click(); });
  for (const [k, ini] of [["jpg", "ffd8ff"], ["pdf", "255044462d"]]) {
    await p.waitForSelector(`[data-dlg=fl-${k}]:not(:disabled)`); const [fl] = await Promise.all([p.waitForEvent("download", { timeout: 20000 }).catch(() => null), p.click(`[data-dlg=fl-${k}]`)]);
    ok(fl && new RegExp(`^escala-pessoa-0-.*\\.${k}$`).test(fl.suggestedFilename()) && readFileSync(await fl.path()).toString("hex", 0, 5).startsWith(ini), "a folha é baixada em " + k, fl?.suggestedFilename());
  }
  await p.waitForFunction(() => !SRV.fila.length && !SRV.indo); await p.evaluate(() => fecharDlg()); limpo("folha da pessoa");

  // planilha: importar e baixar
  await p.setInputFiles("#arq-planilha", { name: "equipe.csv", mimeType: "text/csv", buffer: Buffer.from("Nome,Setor,Cargo\nPessoa 0,Atendimento,Recepcionista\nPessoa Nova,Fiscal,Analista\n") });
  await p.waitForSelector("#cfg-prev [data-cfg='gravar']", { timeout: 20000 }).catch(() => {}); ok(/Pessoa Nova/.test(await p.innerText("#cfg-prev")), "a planilha é lida", await p.innerText("#cfg-prev"));
  const [d] = await Promise.all([p.waitForEvent("download", { timeout: 20000 }).catch(() => null), p.evaluate(() => baixarModelo())]); ok(d?.suggestedFilename() === "equipe-escala.xlsx" && !(await d.failure()), "o Excel é baixado");
  limpo("planilha"); ok(fora.length > 0 && fora.every((u) => u === "https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"), "nada mais é pedido fora do site", fora);

  // a política barra mesmo o resto
  // enquanto o Playwright avalia, o eval não passa pela política: tenta depois, por um script da página
  await p.evaluate(() => { const k = document.createElement("script"); k.textContent = "setTimeout(() => { try { (0, eval)('1'); window.EV = false; } catch (_) { window.EV = true; } }, 300)"; document.head.appendChild(k); });
  await p.waitForTimeout(800);
  const barrou = await p.evaluate(async () => { const s = (u) => new Promise((f) => { const e = document.createElement("script"); e.src = u; e.onload = () => f(false); e.onerror = () => f(true); document.head.appendChild(e); });
    return [await s("https://cdnjs.cloudflare.com/ajax/libs/angular.js/1.8.3/angular.min.js"), await s("/api/escala.php?acao=eu"), await fetch("https://fora.exemplo/").then(() => false, () => true), window.EV]; });
  ok(barrou.every(Boolean) && viol.length >= 4, "outro script do cdnjs, script do site, envio para fora e eval são barrados", [barrou, viol]); viol.length = 0;
  const q = await c.newPage(); await q.evaluate((u) => { const f = document.createElement("iframe"); f.src = u; document.body.append(f); }, U + "/"); await q.waitForTimeout(1500);
  ok(q.frames().length === 2 && !(await q.frames()[1].evaluate(() => !!document.querySelector("main, #cfg")).catch(() => false)), "a página não abre dentro de outra");
} catch (e) { ok(false, "o teste parou: " + e.message); }
finally { await b?.close(); srv.removeAllListeners("exit"); srv.kill(); await new Promise((s) => (srv.exitCode !== null || srv.signalCode ? s() : srv.on("exit", s))); try { rmSync(dados, { recursive: true, force: true }); } catch {} }
console.log(`CSP no navegador${internet ? " (biblioteca de verdade)" : ""}: ${total - falhas} de ${total} passaram`);
process.exit(falhas ? 1 : 0);

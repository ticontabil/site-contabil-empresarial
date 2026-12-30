// PHP=<php.exe> node tests/autoavaliacao/api.mjs   (servidor e banco temporários)
import { spawn } from "node:child_process"; import { mkdtempSync } from "node:fs"; import { tmpdir } from "node:os"; import path from "node:path";
const php = process.env.PHP || "php", porta = 8796, B = `http://127.0.0.1:${porta}`;
const sobe = async (env) => { const p = spawn(php, ["-S", `127.0.0.1:${porta}`, "-t", "public", "tests/autoavaliacao/roteador.php"], { env: { ...process.env, ...env }, stdio: "ignore" });
  for (let i = 0; i < 50; i++) { try { await fetch(B + "/robots.txt"); return p; } catch { await new Promise(r => setTimeout(r, 100)); } } throw Error("não subiu"); };
const desce = (p) => new Promise(r => { p.once("exit", r); p.kill(); });
let n = 0, f = 0; const ok = (c, m) => { n++; if (!c) { f++; console.log("FALHOU: " + m); } };
const get = async (u) => { const r = await fetch(B + "/api/autoavaliacao.php?acao=" + u); return { s: r.status, d: await r.json() }; };
const post = async (u, d, h = { "x-requested-with": "fetch" }) => { const r = await fetch(B + "/api/autoavaliacao.php?acao=" + u, { method: "POST", headers: h, body: typeof d === "string" ? d : JSON.stringify(d) }); return { s: r.status, d: await r.json() }; };
let p = await sobe({ AUTOAVALIACAO_TESTE: mkdtempSync(path.join(tmpdir(), "aa-")) });
try {
  const a = (await post("pessoa", { nome: "Ana Teste" })).d; ok(a.id === 1, "cria pessoa");
  ok((await post("pessoa", { nome: "X" }, {})).s === 403, "POST sem cabeçalho");
  ok((await post("pessoa", "{")).s === 400, "JSON quebrado");
  ok((await post("nada", {})).s === 404 && (await get("nada")).s === 404, "ação desconhecida");
  const ini = (await get("inicio")).d;
  const r = (await post("rodada-criar", { titulo: "T", prazo: "2099-01-01", perguntas: ini.modelo, pessoas: [a.id] })).d, e = r.envios[0];
  ok((await get("responder&c=" + e.token)).d.nome === "Ana", "abre o link");
  ok((await get("responder&c=../x")).s === 404, "link inválido");
  ok((await post("responder&c=" + e.token, { respostas: { prazos: 4 } })).s === 200, "rascunho");
  ok((await post("responder&c=" + e.token, { respostas: {}, enviar: true })).s === 400, "incompleto");
  ok((await post("rodada&id=1", { perguntas: ini.modelo.slice(1) })).s === 409, "perguntas travadas");
  ok((await post("ficha&id=" + e.id, { anotacoes: "oi" })).s === 200 && (await get("ficha&id=" + e.id)).d.anotacoes === "oi", "ficha");
  const h = await fetch(B + "/"); ok(h.status === 200 && /noindex/.test(h.headers.get("x-robots-tag")), "painel fora do Google");
  ok((await fetch(B + "/r/" + e.token)).status === 200, "página do link");
  ok((await fetch(B + "/api/_autoavaliacao/painel.html")).status === 403, "arquivo interno fechado");
} finally { await desce(p); }
p = await sobe({ AUTOAVALIACAO_TESTE: "" });
try { ok((await fetch(B + "/")).status === 403 && (await get("inicio")).s === 403, "sem a variável fica fechado"); } finally { await desce(p); }
console.log(`${n - f}/${n}`); process.exit(f ? 1 : 0);

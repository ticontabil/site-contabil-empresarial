// PHP=<php.exe> node tests/autoavaliacao/api.mjs   (servidor e banco temporários)
import { spawn } from "node:child_process"; import { mkdtempSync, writeFileSync } from "node:fs"; import { createHmac } from "node:crypto"; import { tmpdir } from "node:os"; import path from "node:path";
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
// entrada com senha, como no servidor de verdade
const pasta = mkdtempSync(path.join(tmpdir(), "aa-")), conf = (cod) => { const sal = "s".repeat(32); writeFileSync(path.join(pasta, "painelgeral-config.php"), `<?php return ["sal" => "${sal}", "hash" => "${createHmac("sha256", sal).update(cod).digest("hex")}"];`); };
let ck = ""; const pag = (d, h = {}, u = "/") => fetch(B + u, { redirect: "manual", method: d ? "POST" : "GET", headers: { ...(ck ? { cookie: ck } : {}), ...h }, body: d ? new URLSearchParams(d) : undefined });
const entra = async (d) => { const r = await pag(d); const c = r.headers.get("set-cookie"); if (r.status === 303 && c) ck = c.split(";")[0]; return r; };
const ini2 = async (c = ck) => (await fetch(B + "/api/autoavaliacao.php?acao=inicio", { headers: { cookie: c } })).status;
p = await sobe({ AUTOAVALIACAO_TESTE: pasta, AUTOAVALIACAO_SENHA: "1" });
try {
  ok((await fetch(B + "/")).status === 403 && (await get("inicio")).s === 401 && (await post("pessoa", { nome: "X" })).s === 401, "sem código configurado fica fechado");
  ok((await get("responder&c=" + "a".repeat(32))).s === 404, "questionário não pede senha");
  conf("codigo-um-2026"); const t0 = await (await pag()).text(); ok(/Criar senha e entrar/.test(t0) && !/central\.js/.test(t0), "primeiro acesso, sem entregar o painel");
  const S = "azul bicicleta 42", cria = (codigo, senha = S, repete = senha) => entra({ acao: "codigo", codigo, senha, repete });
  ok((await cria("errado-errado")).status === 401, "código errado"); ok((await cria("codigo-um-2026", "curta")).status === 422, "senha curta"); ok((await cria("codigo-um-2026", "vanessa2026")).status === 422, "senha óbvia"); ok((await cria("codigo-um-2026", S, S + "x")).status === 422, "senhas diferentes");
  ok((await pag({ acao: "codigo", codigo: "codigo-um-2026", senha: S, repete: S }, { origin: "https://outro.com" })).status === 403, "pedido de outro site");
  writeFileSync(path.join(pasta, "colaboradores.json"), JSON.stringify([["Vanessa", "Geral"], ["Um", "Geral"], ["Chefe", "Geral", "Gestora de Algo"], ["Dois", "TI"], ["Três", "Marketing"], ["Fora", "Fiscal"]].map(([nome, setor, cargo = "C"]) => ({ nome, setor, cargo, foto: "/x/a.webp" }))));
  ok((await cria("codigo-um-2026")).status === 303 && await ini2() === 200, "cria a senha e entra");
  const gente = (await (await fetch(B + "/api/autoavaliacao.php?acao=inicio", { headers: { cookie: ck } })).json()).pessoas; ok(gente.map((g) => g.nome).sort().join() === "Dois,Três,Um" && gente.every((g) => g.foto === "a.webp"), "traz a equipe uma vez, com foto, só os setores dela e sem gestores"); const c1 = ck; ok(/central\.js/.test(await (await pag()).text()), "entrega o painel");
  ck = ""; ok((await cria("codigo-um-2026", "outra senha 123")).status === 401, "código não vale de novo");
  const r = await entra({ acao: "entrar", senha: S }); ok(r.status === 303 && /httponly/i.test(r.headers.get("set-cookie")) && await ini2() === 200, "entra com a senha");
  await pag({ acao: "sair" }); ok(await ini2() === 401 && await ini2(c1) === 200, "sair encerra só esta sessão"); ck = "";
  conf("codigo-dois-2026"); ok((await cria("codigo-dois-2026", "verde montanha 7")).status === 303 && await ini2(c1) === 401 && await ini2() === 200, "código novo troca a senha e derruba as sessões"); ck = "";
  let s; for (let i = 0; i < 12; i++) s = (await entra({ acao: "entrar", senha: "chute" + i })).status; ok(s === 429 && (await entra({ acao: "entrar", senha: "verde montanha 7" })).status === 429, "limite de tentativas");
} finally { await desce(p); }
console.log(`${n - f}/${n}`); process.exit(f ? 1 : 0);

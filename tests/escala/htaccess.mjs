// Confere as regras do public/.htaccess que valem para a escala SEM Apache: um simulador simples do mod_rewrite
// (RewriteCond/RewriteRule por pasta, com L, R, F, G, S, NC, OR e a volta ao início depois de cada troca interna).
// Não substitui o teste no servidor de verdade. Rodar: node tests/escala/htaccess.mjs
import { readFileSync } from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

const raiz = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "../..");
const regras = []; let conds = [];
for (const l of readFileSync(path.join(raiz, "public/.htaccess"), "utf8").split(/\r?\n/)) {
  const m = /^\s*(RewriteCond|RewriteRule)\s+(\S+)\s+(\S+)(?:\s+\[([^\]]+)\])?\s*$/.exec(l);
  if (!m) { if (/^\s*Rewrite(Cond|Rule)/.test(l)) throw new Error("linha não entendida: " + l); continue; }
  const fl = (m[4] || "").split(",").filter(Boolean);
  if (m[1] === "RewriteCond") conds.push({ txt: m[2], pad: m[3], fl }); else { regras.push({ pad: m[2], para: m[3], fl, conds, l }); conds = []; }
}
const existe = new Set(["escala.html", "escala-portao.php", "apresentacao-portao.php", "api/escala.php", "api/_escala.php", "api/_calendario.php", "calendario-config.php", "index.html", "404.html", "logo-negative.png", "favicon.ico", "noticias.html", "integracao.html", "comercial.html"]);

/** Devolve o que o Apache faria: {vai: endereço} | {codigo} | {arquivo, query}. */
function pedir(host, uri, metodo = "GET", https = true) {
  let [cam, query = ""] = uri.split("?"); cam = decodeURIComponent(cam);
  for (let volta = 0; volta < 10; volta++) {
    const rel = cam.replace(/^\//, ""); let mudou = false, pular = 0;
    for (const r of regras) {
      if (pular > 0) { pular--; continue; }
      const neg = r.pad[0] === "!", re = new RegExp(neg ? r.pad.slice(1) : r.pad, r.fl.includes("NC") ? "i" : ""), g = re.exec(rel);
      if (!!g === neg) continue;
      let pct = [], passou = true, grupo = false, dentro = false;
      const val = (s) => s.replace(/%\{([A-Z_]+)\}/g, (_, v) => ({ REQUEST_METHOD: metodo, REQUEST_URI: cam, HTTPS: https ? "on" : "off", HTTP_HOST: host, QUERY_STRING: query, DOCUMENT_ROOT: "", REQUEST_FILENAME: "/" + rel }[v] ?? "")).replace(/\$(\d)/g, (_, n) => g?.[n] ?? "").replace(/%(\d)/g, (_, n) => pct[n] ?? "");
      for (const c of r.conds) {
        const t = val(c.txt), n = c.pad[0] === "!", p = n ? c.pad.slice(1) : c.pad; let b;
        if (p === "-f") b = existe.has(t.replace(/^\//, "")); else if (p === "-d") b = ["", "api"].includes(t.replace(/^\/|\/$/g, "")); else if (p[0] === "=") b = t === p.slice(1);
        else { const x = new RegExp(p, c.fl.includes("NC") ? "i" : "").exec(t); b = !!x; if (x && !n) pct = [...x]; }
        if (n) b = !b;
        grupo = dentro ? grupo || b : b; dentro = c.fl.includes("OR");
        if (!dentro) { if (!grupo) { passou = false; break; } }
      }
      if (!passou) continue;
      const S = r.fl.find((f) => /^S=/.test(f)); if (S) { pular = +S.slice(2); continue; }
      if (r.fl.includes("F")) return { codigo: 403 }; if (r.fl.includes("G")) return { codigo: 410 };
      const R = r.fl.find((f) => /^R/.test(f)); if (R) return { vai: val(r.para) };
      if (r.para !== "-") { let [a, q] = val(r.para).split("?"); const novo = "/" + a.replace(/^\//, ""); if (q !== undefined) query = r.fl.includes("QSA") && query ? q + "&" + query : q; if (novo !== cam) mudou = true; cam = novo; }
      if (r.fl.includes("L")) break;
    }
    if (!mudou) return existe.has(cam.replace(/^\/+/, "")) ? { arquivo: cam.replace(/^\/+/, ""), query } : { codigo: cam === "/" ? 200 : 404 };
  }
  return { codigo: "laço" };
}

let total = 0, falhas = 0;
const ok = (c, m, x) => { total++; if (!c) { falhas++; console.log("FALHOU: " + m, JSON.stringify(x)); } };
const D = "contabilempresarial.com.br", E = "escala." + D;
let r = pedir(E, "/"); ok(r.arquivo === "escala-portao.php", "escala. abre o portão novo", r);
r = pedir(E, "/?codigo"); ok(r.arquivo === "escala-portao.php" && r.query === "codigo", "o ?codigo chega ao portão", r);
r = pedir(E, "/", "POST"); ok(r.arquivo === "escala-portao.php", "POST da entrada", r);
for (const m of ["GET", "POST"]) { r = pedir(E, "/api/escala.php?acao=eu", m); ok(r.arquivo === "api/escala.php" && r.query === "acao=eu", "a API abre no host escala. (" + m + ")", r); }
r = pedir(D, "/escala"); ok(r.vai === `https://${E}/`, "/escala no domínio principal vai para o subdomínio", r);
r = pedir(D, "/escala", "POST"); ok(r.arquivo === "escala-portao.php", "POST em /escala cai no portão", r);
r = pedir(E, "/logo-negative.png"); ok(r.arquivo === "logo-negative.png", "a logo abre no host escala.", r);
const hosts = [D, "www." + D, E, "www." + E, E + ".", ...["calendario", "pedidos", "painel", "apresentacao", "onboard", "onboard2.0", "onboard-teste", "noticias", "privacidade", "vagas", "confra", "papainoel", "outro"].map((s) => s + "." + D), "15.1.2.3", "localhost"];
const formas = ["/escala", "/escala/", "/escala.html", "/escala.html/", "/Escala.html", "/ESCALA.HTML", "/ESCALA", "//escala.html", "///escala", "/escala.html/x", "/escala.html/x.png", "/escala%2ehtml", "/%65scala.html", "/escala.html?x=1", "/escala?arquivo=escala", "/apresentacao-portao.php?arquivo=escala", "/apresentacao/escala.html", "/comercial/escala.html", "/novo/escala", "/novo/escala.html"];
for (const h of hosts) for (const f of formas) for (const m of ["GET", "HEAD", "POST", "PROPFIND"]) for (const s of [true, false]) { r = pedir(h, f, m, s); ok(r.arquivo !== "escala.html" && r.codigo !== "laço", `escala.html nunca direto: ${m} ${h}${f}`, r); }
for (const h of hosts) for (const f of ["/api/_escala.php", "/api/_calendario.php", "/api/_dados/escala.sqlite", "/calendario-config.php"]) for (const m of ["GET", "POST"]) { r = pedir(h, f, m); ok(!r.arquivo, `fechado: ${m} ${h}${f}`, r); }
r = pedir("apresentacao." + D, "/"); ok(r.arquivo === "apresentacao-portao.php" && r.query === "arquivo=comercial", "apresentação comercial continua igual", r);
for (const h of [D, E]) { r = pedir(h, "/integracao"); ok(r.arquivo === "apresentacao-portao.php" && r.query === "arquivo=integracao", "/integracao continua igual em " + h, r); }
r = pedir(D, "/calendario"); ok(r.vai === `https://calendario.${D}/`, "calendário continua igual", r);
r = pedir(D, "/vagas-abertas"); ok(r.vai === `https://vagas.${D}/`, "o S=14 continua certo (última regra do bloco)", r); r = pedir(D, "/vaga-x", "POST"); ok(!r.vai, "POST pula o bloco dos endereços antigos", r);
console.log(`.htaccess (simulado): ${total - falhas} de ${total} passaram`);
process.exit(falhas ? 1 : 0);

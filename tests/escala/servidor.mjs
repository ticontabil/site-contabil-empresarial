// Servidor local da escala, com a página REAL (public/escala.html) e banco só de teste. Só responde neste computador.
//   PHP_WASM=<pasta> node tests/escala/servidor.mjs [porta]      (padrão 8790; banco em ESCALA_DADOS ou numa pasta temporária)
// Abra http://localhost:8790/ e entre como "Hiago" com a senha de teste 111111 (a mesma dos testes do calendário).
import { createServer } from "node:http";
import { existsSync, readFileSync, statSync, mkdtempSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";
import { abrirPhp, gravarConfig, RAIZ } from "./php.mjs";

const porta = +(process.argv[2] || 8790), pub = path.join(RAIZ, "public");
const dados = process.env.ESCALA_DADOS ? path.resolve(process.env.ESCALA_DADOS) : mkdtempSync(path.join(tmpdir(), "escala-local-"));
if (!existsSync(path.join(dados, "calendario-config.php"))) gravarConfig(dados, "111111");
const php = await abrirPhp({ docroot: pub, dados });
const TIPOS = { ".png": "image/png", ".webp": "image/webp", ".jpg": "image/jpeg", ".ico": "image/x-icon", ".js": "text/javascript", ".css": "text/css", ".webmanifest": "application/manifest+json" };

createServer((q, s) => {
  const partes = [];
  q.on("data", (d) => partes.push(d));
  q.on("end", async () => {
    try {
      const corpo = Buffer.concat(partes), cab = {};
      for (const [k, v] of Object.entries(q.headers)) if (!["connection", "content-length", "host"].includes(k)) cab[k] = String(v);
      // a escala mora na raiz do host escala.; aqui o próprio localhost faz esse papel
      if (cab.origin) cab.origin = cab.origin.replace(/\/\/[^/]+/, (h) => (h === "//" + q.headers.host ? "//escala.localhost" : h));
      const r = await php.pedir(q.method, q.url, { cab, corpo: corpo.length ? new Uint8Array(corpo) : null, host: "escala.localhost", ip: q.socket.remoteAddress });
      if (r.erros) console.error(r.erros.trim());
      if (r.h["x-estatico"]) {
        const f = path.join(pub, path.normalize(decodeURIComponent(q.url.split("?")[0]))), t = TIPOS[path.extname(f).toLowerCase()];
        if (t && f.startsWith(pub + path.sep) && existsSync(f) && statSync(f).isFile()) { s.writeHead(200, { "content-type": t }); return s.end(readFileSync(f)); }
        s.writeHead(404); return s.end("404");
      }
      const h = { ...r.h }; delete h["content-length"]; delete h["x-powered-by"];
      s.writeHead(r.c, h); s.end(Buffer.from(r.bytes));
    } catch (e) { console.error(e); s.writeHead(500); s.end("500"); }
  });
}).listen(porta, "127.0.0.1", () => console.log(`Escala em http://localhost:${porta}/  (banco de teste: ${dados})`));

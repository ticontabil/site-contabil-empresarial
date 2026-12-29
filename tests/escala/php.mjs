// Roda o PHP do site sem instalar PHP, com o PHP em WebAssembly do WordPress (não entra no projeto):
//   mkdir <pasta>; cd <pasta>; npm init -y; npm i @php-wasm/node @php-wasm/universal
//   PHP_WASM=<pasta> node tests/escala/api.mjs
import { createRequire } from "node:module";
import { pathToFileURL, fileURLToPath } from "node:url";
import { createHmac, randomBytes } from "node:crypto";
import { writeFileSync, mkdirSync } from "node:fs";
import path from "node:path";

export const RAIZ = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "../..");

if (!process.env.PHP_WASM) { console.error("Defina PHP_WASM com a pasta onde está o @php-wasm (veja tests/escala/php.mjs)."); process.exit(2); }
const req = createRequire(path.join(path.resolve(process.env.PHP_WASM), "x.js"));
const importar = (n) => import(pathToFileURL(req.resolve(n)).href);

/** Senha só de teste do master, gravada numa pasta temporária do jeito que o envio grava a de verdade. */
export function gravarConfig(pasta, pin) {
  mkdirSync(pasta, { recursive: true });
  const sal = randomBytes(16).toString("hex");
  writeFileSync(path.join(pasta, "calendario-config.php"), `<?php return ["master" => ["sal" => "${sal}", "hash" => "${createHmac("sha256", sal).update(pin).digest("hex")}"]];\n`);
}

/** @param versao "7.4" ou "8.3"  @param docroot pasta pública  @param dados pasta do banco e da senha de teste */
export async function abrirPhp({ versao = "7.4", docroot, dados }) {
  const N = await importar("@php-wasm/node"), U = await importar("@php-wasm/universal");
  const nova = async (n) => {
    const php = new U.PHP(await N.loadNodeRuntime(versao, { emscriptenOptions: { processId: n } }));
    for (const [v, r] of [["/site", docroot], ["/dados", dados], ["/teste", path.join(RAIZ, "tests/escala")]]) { php.mkdir(v); await php.mount(v, N.createNodeFsMountHandler(r)); }
    return php;
  };
  const php = await nova(1);
  let fila = Promise.resolve();
  const rodar = (o) => { const p = fila.then(() => php.run({ env: { CALENDARIO_TESTE: "/dados" }, ...o })); fila = p.catch(() => {}); return p; };
  return {
    async pedir(metodo, uri, { cab = {}, corpo = null, ip = "10.0.0.1", host = "escala.teste" } = {}) {
      const bin = corpo === null ? undefined : typeof corpo === "string" ? new TextEncoder().encode(corpo) : corpo;
      const r = await rodar({ scriptPath: "/teste/roteador.php", relativeUri: uri, method: metodo, headers: { host, ...cab }, body: bin, $_SERVER: { DOCUMENT_ROOT: "/site", REMOTE_ADDR: ip } });
      return { c: r.httpStatusCode, t: r.text, bytes: r.bytes, h: r.headers, erros: r.errors };
    },
    /** Código PHP com o banco da escala aberto em $db (só para preparar e conferir os testes). */
    async codigo(php) {
      const r = await rodar({ code: `<?php $_SERVER['DOCUMENT_ROOT']='/site'; require '/site/api/_escala.php'; $db = escBanco(); ${php}` });
      if (r.errors) throw new Error(r.errors);
      return r.text;
    },
  };
}

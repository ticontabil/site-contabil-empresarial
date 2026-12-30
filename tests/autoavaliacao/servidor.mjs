// Servidor de desenvolvimento, só neste computador: PHP=<php.exe> node tests/autoavaliacao/servidor.mjs → http://localhost:8795/
import { spawn } from "node:child_process"; import { existsSync, mkdirSync } from "node:fs"; import path from "node:path"; import { fileURLToPath } from "node:url";
const raiz = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "../..");
const local = [path.join(raiz, ".ferramentas/php82/php.exe"), path.resolve(raiz, "../../../.ferramentas/php82/php.exe")].find(existsSync);
const demo = process.argv[2] === "exemplo", porta = demo ? 8798 : 8795; // "exemplo" usa um banco à parte, com gente fictícia
const dados = process.env.AUTOAVALIACAO_TESTE || path.join(raiz, demo ? "dados-site/autoavaliacao-exemplo" : "dados-site/autoavaliacao"); mkdirSync(dados, { recursive: true });
const p = spawn(process.env.PHP || local || "php", ["-S", `localhost:${porta}`, "-t", "public", "tests/autoavaliacao/roteador.php"], { cwd: raiz, stdio: "inherit", env: { ...process.env, AUTOAVALIACAO_TESTE: dados } });
p.on("exit", (c) => process.exit(c ?? 0)); for (const s of ["SIGINT", "SIGTERM"]) process.on(s, () => p.kill());

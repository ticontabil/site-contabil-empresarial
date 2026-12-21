// Teste do visual das janelas do /calendario (listas dos campos de escolha e logo dos projetos): node tests/calendario/janelas.mjs
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { dirname, join } from "node:path";

const aqui = dirname(fileURLToPath(import.meta.url));
const html = readFileSync(join(aqui, "../../public/api/_calendario/app.html"), "utf8");
let falhas = 0, total = 0;
function ok(c, msg) { total++; if (!c) { falhas++; console.log("FALHOU: " + msg); } }

// a lista que abre nos campos de escolha: fundo e letra definidos (sem isso fica branca com letra clara no tema escuro)
const op = /select option,select optgroup\{([^}]*)\}/.exec(html);
ok(op && /background-color:var\(--painel\)/.test(op[1]) && /color:var\(--txt\)/.test(op[1]), "select option com fundo e letra do tema");
ok(/\[data-tema=escuro\]\{color-scheme:dark\}|html\[data-tema=escuro\]\{color-scheme:dark\}/.test(html), "tema escuro avisa o navegador (color-scheme)");

// logo do projeto onde o projeto aparece
function corpoDe(nome, n = 2600) { const i = html.indexOf("function " + nome + "("); return i < 0 ? "" : html.slice(i, i + n); }
ok(/marcaProjeto\(p\.projeto\)/.test(corpoDe("linhaPost")), "lista de avisos mostra a logo do projeto");
ok(/marcaProjeto\(o\.projeto\)/.test(corpoDe("cartaoOS")), "cartão do pedido mostra a logo da empresa");
ok(/marcaProjeto\(o\.projeto\)/.test(corpoDe("linhaOS")), "linha do pedido mostra a logo da empresa");
ok(/d\[0\] === "Empresa"[\s\S]{0,120}marcaProjeto/.test(corpoDe("conteudoOS", 9000)), "detalhe do pedido mostra a logo da empresa");
const nova = corpoDe("conteudoOSNova");
ok(/marcaProjeto\(proj\.value, "g"\)/.test(nova) && /class:"proj-sel"/.test(nova), "nova demanda mostra a logo ao lado da empresa");
ok(/proj\.addEventListener\("change"/.test(nova), "a logo muda junto com a empresa escolhida");
ok(/\.os-campo:has\(\.proj-sel\)/.test(html), "empresa com logo ganha linha própria no celular");
ok(/function marcaProjeto/.test(html) && /function chaveLogo/.test(html), "logos dos projetos (Contábil, Capacita, Nexxo) continuam");

console.log(falhas === 0 ? `OK: ${total} verificações.` : `${falhas} FALHA(S) de ${total}`);
process.exit(falhas === 0 ? 0 : 1);

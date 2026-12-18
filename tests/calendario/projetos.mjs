// Projetos oferecidos no calendário (o Sigma é só do calendário do Hiago): node tests/calendario/projetos.mjs
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { dirname, join } from "node:path";

const aqui = dirname(fileURLToPath(import.meta.url));
const html = readFileSync(join(aqui, "../../public/api/_calendario/app.html"), "utf8");
let falhas = 0, total = 0;
function ok(c, msg) { total++; if (!c) { falhas++; console.log("FALHOU: " + msg); } }
function trecho(inicio, fim) { const a = html.indexOf(inicio); const b = html.indexOf(fim, a); return a >= 0 && b > a ? html.slice(a, b) : ""; }

const codigo = [
  html.match(/var PROJETO_PADRAO = [^\n]*/)[0],
  html.match(/var PROJETO_SIGMA = [^\n]*/)?.[0] ?? "",
  html.match(/var PROJETOS_SUGERIDOS = [^\n]*/)[0],
  trecho("function normTipo", "\n/** cor do tipo"),
  trecho("function listaProjetos", "/** mostra o projeto"),
].join("\n");
ok(/PROJETO_SIGMA/.test(codigo), "o projeto Sigma está definido");

function lista(papel, posts) {
  return new Function("papel", "S", codigo + "\nreturn listaProjetos();")(() => papel, { posts: posts || [] });
}
const hiago = lista("master");
ok(hiago.includes("Sigma"), "o Hiago tem o projeto Sigma na lista");
ok(hiago.slice(0, 3).join("|") === "Contábil Empresarial|Capacita|Nexxo BPO", "os projetos de antes continuam, na mesma ordem");
ok(!lista("equipe").includes("Sigma"), "a Yasmin não recebe o Sigma na lista");
ok(lista("equipe", [{ projeto: "sigma" }]).filter(x => /sigma/i.test(x)).length === 1, "se a Yasmin já tem post do Sigma, ele aparece uma vez só");
ok(hiago.filter(x => /sigma/i.test(x)).length === 1 && lista("master", [{ projeto: "SIGMA" }]).filter(x => /sigma/i.test(x)).length === 1, "Sigma não duplica por maiúscula");

console.log(falhas ? falhas + " falha(s) em " + total + " verificações." : "OK: " + total + " verificações.");
process.exit(falhas ? 1 : 0);

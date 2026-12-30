// Teste da tela de Notas do /calendario (estrutura, aba, atalhos, segurança do editor): node tests/calendario/notas.mjs
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { dirname, join } from "node:path";

const aqui = dirname(fileURLToPath(import.meta.url));
const html = readFileSync(join(aqui, "../../public/api/_calendario/app.html"), "utf8");
let falhas = 0, total = 0;
function ok(c, msg) { total++; if (!c) { falhas++; console.log("FALHOU: " + msg); } }

// aba e janela
ok(/id="abaNotas"/.test(html), "aba Notas existe");
ok(/id="dlgNota"/.test(html) && /id="painelNota"/.test(html), "janela da nota existe");
ok(/var VISTAS = \[[^\]]*"notas"[^\]]*\]/.test(html), "notas está em VISTAS");
ok(/\["#abaNotas","notas"\]/.test(html), "aba Notas entra nas abas com pílula");
ok(/S\.vista === "notas"\) desenharNotas\(\)/.test(html), "desenhar() abre a tela de notas");
ok(/k === "7"\) irVista\("notas"\)/.test(html), "tecla 7 abre as notas");
ok(/item\("Notas"/.test(html), "menu Mais do celular tem Notas");
ok(/semFiltro = [^;]*S\.vista === "notas"/.test(html), "notas sem filtros do calendário");
ok(/fabNovo"\)\.hidden = [^;]*S\.vista === "notas"/.test(html), "botão flutuante de novo post some nas notas");

// recursos de texto pedidos
const barra = html.slice(html.indexOf("var NT_BARRA"), html.indexOf("function edNota"));
["bold", "italic", "underline", "strikeThrough", "insertUnorderedList", "insertOrderedList", "undo", "redo", "removeFormat"].forEach(c => ok(barra.includes('"' + c + '"'), "ferramenta: " + c));
["H2", "H3"].forEach(t => ok(barra.includes('"' + t + '"'), "ferramenta de título: " + t));
ok(/alternarTarefas/.test(barra) && /ul\.tarefas|"tarefas"/.test(html), "lista de tarefas com caixinhas");
ok(/foreColor/.test(html) && /hiliteColor/.test(html), "cor do texto e destaque");

// segurança e salvamento
ok(/addEventListener\("paste"[\s\S]{0,200}text\/plain/.test(html), "colar entra só como texto puro");
ok(/setTimeout\(salvarNota, logo \? 0 : 700\)/.test(html), "salva sozinho 700 ms depois de parar de digitar");
ok(/visibilitychange[\s\S]{0,120}salvarNota/.test(html), "grava ao trocar de aba ou bloquear o celular");
ok(/salvarNota\(nt\)/.test(html.slice(html.indexOf("function fecharNota"), html.indexOf("function apagarNota"))), "grava ao fechar");
ok(/confirmar\([^)]*apagada[^)]*\)/.test(html), "apagar pede confirmação");
ok(/api\("notas_listar"\)/.test(html) && /api\("nota_salvar"/.test(html) && /api\("nota_criar"/.test(html) && /api\("nota_apagar"/.test(html), "usa as quatro ações da API");

// regras visuais do Hiago
const css = html.slice(html.indexOf("/*NOTAS-CSS*/"), html.indexOf("/*NOTAS-CSS-FIM*/"));
ok(css.length > 500, "bloco de estilo das notas");
ok(!/border-left|border-inline-start|inset\s+\d/.test(css), "sem faixa lateral colorida nos cards");
ok(!/font-weight:\s*(800|900|bold|bolder)/.test(css), "peso de fonte até 700");
ok((css.match(/font-weight:(\d+)/g) || []).every(x => +x.split(":")[1] <= 700), "todos os pesos <= 700");
ok(/prefers-reduced-motion/.test(html), "respeita reduzir movimento (regra geral do app)");

console.log(falhas === 0 ? `OK: ${total} verificações.` : `${falhas} FALHA(S) de ${total}`);
process.exit(falhas === 0 ? 0 : 1);

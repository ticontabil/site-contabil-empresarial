// Central do papel de boas-vindas (/integracao): escolher a mensagem, ver a prévia e imprimir.
// Abre por qualquer [data-abrir-papel] (botão da abertura e opção do menu da logo).
// A escolha fica só neste aparelho. Na impressão, html.imprimindo-papel mostra só o #papel.
import { lerPessoa, salvarPessoa, type Pessoa } from "./pessoa.ts";
import { dataPapel, mensagemPapel, lerEscolha, salvarEscolha, type Escolha } from "./papel-texto.ts";
import { papel as dados } from "../../data/integracao.ts";

const html = document.documentElement;
const dialogo = document.getElementById("papel-central") as HTMLDialogElement | null;
const form = dialogo?.querySelector<HTMLFormElement>("[data-pc-form]");
const folha = document.querySelector<HTMLElement>("#papel .pb-folha");
const previa = dialogo?.querySelector<HTMLElement>("[data-pc-previa]");
const texto = form?.elements.namedItem("propria") as HTMLTextAreaElement | null;
const conta = dialogo?.querySelector<HTMLElement>("[data-pc-conta]");
const campoNome = form?.elements.namedItem("nome") as HTMLInputElement | null;
const limparNome = (s: string) => s.trim().replace(/\s+/g, " ").slice(0, 40);
const formInicio = document.querySelector<HTMLFormElement>("#inicio [data-in-form]");

const marcado = (nome: string) => form?.querySelector<HTMLInputElement>(`input[name=${nome}]:checked`)?.value;
const marcar = (nome: string, valor: string) => {
  const r = form?.querySelector<HTMLInputElement>(`input[name=${nome}][value="${valor}"]`);
  if (r) r.checked = true;
};

/** Tratamento atual: o da abertura (se ainda está na tela), senão o salvo no aparelho. */
function pessoaAtual(): Pessoa {
  const p = lerPessoa();
  const r = formInicio?.querySelector<HTMLInputElement>("input[name=tratamento]:checked");
  const nome = (formInicio?.elements.namedItem("nome") as HTMLInputElement | null)?.value;
  return { nome: nome !== undefined ? nome.trim().slice(0, 40) : p.nome, tratamento: r ? (r.value === "a" ? "a" : "o") : p.tratamento };
}

function preencher() {
  if (!folha || !form) return;
  const t = marcado("tratamento") === "a" ? "a" : "o";
  const v = marcado("frase");
  const escolha: Escolha = v === "minha" ? "minha" : Number(v) || 0;
  const propria = texto?.value || "";
  folha.querySelector("[data-papel-nome]")!.textContent = limparNome(campoNome?.value || "");
  folha.querySelectorAll<SVGPathElement>("[data-papel-titulo]").forEach((p) => p.toggleAttribute("hidden", p.dataset.papelTitulo !== t));
  const frase = folha.querySelector<HTMLElement>("[data-papel-frase]")!;
  frase.textContent = mensagemPapel(escolha, propria, t);
  frase.classList.toggle("longa", frase.textContent.length > 190);
  folha.querySelector("[data-papel-data]")!.textContent = dataPapel(new Date());
  // as frases da lista também mudam de gênero (a 4ª)
  form.querySelectorAll<HTMLInputElement>("input[name=frase]").forEach((r) => {
    if (r.value !== "minha") r.nextElementSibling!.textContent = dados.frases[Number(r.value)](t);
  });
  if (texto) texto.disabled = escolha !== "minha";
  if (conta && texto) conta.textContent = `${texto.value.length}/${dados.minhaMax}`;
  if (previa) {
    previa.replaceChildren(folha.cloneNode(true));
    escalarPrevia();
  }
  salvarEscolha({ escolha, propria });
  return t;
}

/** A miniatura ocupa a largura da prévia (a folha tem 841.89pt = 1122.5px). */
function escalarPrevia() {
  if (previa?.clientWidth) previa.style.setProperty("--k", String(previa.clientWidth / (841.89 * 96 / 72)));
}
addEventListener("resize", escalarPrevia);

function abrir() {
  if (!dialogo || !form) return;
  const { escolha, propria } = lerEscolha();
  marcar("frase", String(escolha));
  if (texto) texto.value = propria;
  const p = pessoaAtual();
  if (campoNome) campoNome.value = p.nome;
  marcar("tratamento", p.tratamento);
  preencher();
  dialogo.showModal();
  escalarPrevia(); // a largura só existe com a janela aberta
}

let tituloAntes = "";
function imprimir() {
  preencher();
  html.classList.add("imprimindo-papel");
  tituloAntes = document.title;
  document.title = " ";
  const logo = folha?.querySelector("img");
  Promise.all([document.fonts.ready, logo && !logo.complete ? logo.decode().catch(() => {}) : null]).then(() => print());
}
// some o modo "só o papel" depois de imprimir (afterprint não dispara em todo navegador)
const sairImpressao = () => {
  html.classList.remove("imprimindo-papel");
  if (tituloAntes) { document.title = tituloAntes; tituloAntes = ""; }
};
addEventListener("afterprint", sairImpressao);
matchMedia("print").addEventListener?.("change", (e) => { if (!e.matches) sairImpressao(); });
addEventListener("focus", sairImpressao);

// com a central aberta, o teclado é só dela: nada chega na abertura (inicio.ts) nem no motor (deck.ts),
// mesmo que o foco tenha ido parar no body. Registrado antes dos dois (papel.ts é importado primeiro).
addEventListener("keydown", (e) => { if (dialogo?.open && e.key !== "Escape") e.stopImmediatePropagation(); }, true);

if (dialogo && form) {
  form.addEventListener("input", (e) => {
    const t = preencher();
    // trocou o nome ou o título aqui: vale também para a abertura e para a capa
    const campo = (e.target as HTMLInputElement).name;
    if ((campo === "tratamento" || campo === "nome") && t) {
      const nome = limparNome(campoNome?.value || "");
      salvarPessoa({ nome, tratamento: t });
      const r = formInicio?.querySelector<HTMLInputElement>(`input[name=tratamento][value="${t}"]`);
      const n = formInicio?.elements.namedItem("nome") as HTMLInputElement | null;
      if (r) r.checked = true;
      if (n) n.value = campoNome?.value.slice(0, 40) || "";
      formInicio?.dispatchEvent(new Event("input"));
    }
  });
  // clicar no campo já escolhe "Escrever a minha"
  texto?.parentElement?.addEventListener("pointerdown", () => {
    if (texto.disabled) { marcar("frase", "minha"); preencher(); texto.focus(); }
  });
  dialogo.querySelector("[data-pc-imprimir]")?.addEventListener("click", imprimir);
  form.addEventListener("submit", (e) => e.preventDefault()); // Enter num rádio não fecha a janela
  dialogo.querySelector("[data-pc-fechar]")?.addEventListener("click", () => dialogo.close());
  // clique fora da caixa fecha
  dialogo.addEventListener("click", (e) => { if (e.target === dialogo) dialogo.close(); });
  document.querySelectorAll("[data-abrir-papel]").forEach((b) =>
    b.addEventListener("click", (e) => { e.preventDefault(); e.stopPropagation(); document.getElementById("marca")?.classList.remove("aberto"); abrir(); }),
  );
}

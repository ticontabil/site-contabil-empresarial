// /onboard — ficha-resumo A4 (uma página para o cliente guardar). Ouve "onboard:baixar-resumo" da central.
// PDF: o próprio "imprimir" do navegador (a CSS de impressão deixa só a ficha); JPG: html-to-image, carregado só no clique.
// Todo texto entra com textContent (nome, contato e combinados vêm do cliente).
import { montarResumo } from "../lib/onboard-regras.ts";
import type { Ficha, ResumoModelo, ResumoConteudo } from "../lib/onboard-regras.ts";

const raiz = document.getElementById("resumo") as HTMLElement;
const central = document.getElementById("central");
const API = "/api/onboard-clientes.php";

function el<K extends keyof HTMLElementTagNameMap>(tag: K, classe?: string, texto?: string): HTMLElementTagNameMap[K] {
  const e = document.createElement(tag);
  if (classe) e.className = classe;
  if (texto !== undefined) e.textContent = texto;
  return e;
}
function secao(titulo: string, ...filhos: HTMLElement[]): HTMLElement {
  const s = el("section", "rs-secao");
  s.append(el("h3", "", titulo), ...filhos);
  return s;
}
function lista(textos: string[]): HTMLElement {
  const ul = el("ul");
  textos.forEach((t) => ul.append(el("li", "", t)));
  return ul;
}

export function desenhar(m: ResumoModelo, f: Ficha) {
  raiz.replaceChildren();
  // topo: logo do cliente (ou o nome) + dados da empresa | título e data
  const topo = el("header", "rs-topo");
  const quem = el("div", "rs-quem");
  const logo = f.logo;
  if (logo && "arquivo" in logo) {
    const img = el("img", "rs-logo"); img.src = `/onboard-logo/${logo.arquivo}`; img.alt = ""; quem.append(img);
  }
  const dados = el("div");
  dados.append(el("h1", "", m.empresa.nome));
  dados.append(el("p", "rs-sub", [m.empresa.cnpj ? `CNPJ ${m.empresa.cnpj}` : "", m.empresa.regime].filter(Boolean).join(" · ")));
  quem.append(dados);
  const reuniao = el("div", "rs-reuniao");
  reuniao.append(el("strong", "", m.titulo));
  if (m.reuniao) reuniao.append(el("span", "", m.reuniao));
  if (m.contato) reuniao.append(el("span", "", m.contato));
  const marca = el("img", "rs-marca"); marca.src = "/logo.png"; marca.alt = "Contábil Empresarial";
  reuniao.prepend(marca);
  topo.append(quem, reuniao);
  raiz.append(topo);

  if (m.comQuemFalo.length) {
    const tab = el("table", "rs-tabela");
    for (const l of m.comQuemFalo) {
      const tr = el("tr");
      tr.append(el("td", "", l.assunto), el("td", "rs-forte", l.departamento), el("td", "", l.pessoa));
      tab.append(tr);
    }
    raiz.append(secao("Com quem eu falo", tab));
  }
  if (m.nosso.length || m.seu.length) {
    const duas = el("div", "rs-duas");
    if (m.nosso.length) duas.append(secao("O que é nosso", lista(m.nosso)));
    if (m.seu.length) duas.append(secao("O que é seu", lista(m.seu)));
    raiz.append(duas);
  }
  if (m.enviar.length) {
    const corpo: HTMLElement[] = [];
    if (m.envieAte) corpo.push(el("p", "rs-forte", m.envieAte));
    corpo.push(lista(m.enviar));
    raiz.append(secao("Envie todo mês", ...corpo));
  }
  const rodapes = el("div", "rs-duas");
  if (m.direito.length) rodapes.append(secao("Isso é com o seu advogado", lista(m.direito)));
  if (m.golpes.length) rodapes.append(secao("Cuidado com golpes", lista(m.golpes)));
  if (rodapes.children.length) raiz.append(rodapes);
  if (m.combinados.length || m.pendencias.length || m.proximoAcompanhamento) {
    const corpo: HTMLElement[] = [];
    if (m.combinados.length) { const ul = lista(m.combinados); ul.dataset.combinados = ""; corpo.push(ul); }
    if (m.pendencias.length) { corpo.push(el("p", "rs-forte", "Pendências iniciais")); corpo.push(lista(m.pendencias)); }
    if (m.proximoAcompanhamento) corpo.push(el("p", "rs-forte", `Próximo acompanhamento: ${m.proximoAcompanhamento}`));
    raiz.append(secao("Combinados", ...corpo));
  }
  const pe = el("footer", "rs-pe");
  pe.append(el("span", "", ["Canais oficiais", ...m.canais].join(" · ")));
  if (m.registro) pe.append(el("span", "", m.registro));
  raiz.append(pe);
  caberNaFolha();
}

/** a folha é fixa (A4): se o conteúdo não cabe, diminui a letra aos poucos e, no limite, troca o fim dos combinados por "e mais N" */
function caberNaFolha() {
  raiz.style.fontSize = "";
  let tam = 12;
  const sobra = () => raiz.scrollHeight - raiz.clientHeight;
  while (sobra() > 0 && tam > 8.5) { tam -= 0.25; raiz.style.fontSize = `${tam}px`; }
  if (sobra() <= 0) return;
  const lis = Array.from(raiz.querySelectorAll<HTMLElement>("[data-combinados] li"));
  let tirados = 0;
  while (sobra() > 0 && lis.length > 1) { lis.pop()!.remove(); tirados++; }
  if (tirados) {
    const ul = raiz.querySelector("[data-combinados]")!;
    ul.append(el("li", "", `…e mais ${tirados} combinado${tirados > 1 ? "s" : ""}, que estão com a Contábil`));
  }
}

function modeloDe(f: Ficha, rascunho: boolean): ResumoModelo {
  const blocos = JSON.parse(central?.dataset.blocos || "[]") as { id: string; aprovado: boolean }[];
  const equipe = Object.fromEntries((JSON.parse(central?.dataset.equipe || "[]") as { nome: string; departamento: string }[]).map((p) => [p.nome, p]));
  const conteudo = JSON.parse(raiz.dataset.conteudo || "{}") as ResumoConteudo;
  return montarResumo(f, { equipe, blocos, conteudo, hoje: new Date().toISOString().slice(0, 10), rascunho });
}

const semAcento = (s: string) => s.normalize("NFD").replace(/[̀-ͯ]/g, "").toLowerCase().replace(/[^a-z0-9]+/g, "-").replace(/^-+|-+$/g, "").slice(0, 40) || "cliente";
const nomeArquivo = (f: Ficha, ext: string) => `ficha-${semAcento(f.nome)}-${new Date().toISOString().slice(0, 10)}.${ext}`;

function registrar(id: number, quem: string, formato: string) {
  fetch(`${API}?acao=resumo`, { method: "POST", headers: { "X-Requested-With": "fetch", "Content-Type": "application/json" }, body: JSON.stringify({ id, quem, formato }) }).catch(() => {});
}

async function carregarImagens() {
  await document.fonts.ready;
  await Promise.all(Array.from(raiz.querySelectorAll("img")).map((i) => (i.complete ? Promise.resolve() : new Promise((ok) => { i.onload = i.onerror = () => ok(null); }))));
}

export async function baixarPdf(f: Ficha & { id: number }, rascunho: boolean, quem: string) {
  desenhar(modeloDe(f, rascunho), f);
  await carregarImagens();
  document.documentElement.classList.add("imprimindo-resumo");
  const titulo = document.title;
  document.title = nomeArquivo(f, "pdf").replace(/\.pdf$/, ""); // o navegador sugere este nome ao salvar como PDF
  const fim = () => { document.documentElement.classList.remove("imprimindo-resumo"); document.title = titulo; removeEventListener("afterprint", fim); };
  addEventListener("afterprint", fim);
  window.print(); // no navegador, print() só volta depois que a janela de impressão fecha
  // só registra depois de abrir a janela (se ela não abriu, nada foi gerado); cancelar na janela o navegador não conta
  registrar(f.id, quem, "pdf");
}

export async function baixarJpg(f: Ficha & { id: number }, rascunho: boolean, quem: string) {
  desenhar(modeloDe(f, rascunho), f);
  await carregarImagens();
  const { toJpeg } = await import("html-to-image"); // só carrega aqui, no clique
  const dados = await toJpeg(raiz, { pixelRatio: 2, quality: 0.92, backgroundColor: "#ffffff", width: 794, height: 1123, style: { position: "static", left: "0", top: "0", margin: "0" } }); // a ficha mora fora da tela: no clone ela vem para dentro
  const a = el("a"); a.href = dados; a.download = nomeArquivo(f, "jpg");
  document.body.append(a); a.click(); a.remove();
  registrar(f.id, quem, "jpg");
}

document.addEventListener("onboard:baixar-resumo", (ev) => {
  const d = (ev as CustomEvent).detail as { ficha: Ficha & { id: number }; formato: "pdf" | "jpg"; rascunho: boolean; quem: string };
  (d.formato === "pdf" ? baixarPdf : baixarJpg)(d.ficha, !!d.rascunho, d.quem).catch(() => {
    document.dispatchEvent(new CustomEvent("onboard:resumo-erro"));
  });
});

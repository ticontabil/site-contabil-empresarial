// /onboard-teste — abertura (logo do cliente) e navegação das telas. Feito para um PC fraco:
// sem bibliotecas, sem laço de animação; só troca de classes e transições de CSS.

import { dadosDaTela, visivel, SEM_PESSOA } from "../lib/onboard-regras.ts";
import type { Ficha, Departamento } from "../lib/onboard-regras.ts";
import { COM_REGRA, regraDe, telasDaFicha } from "../lib/onboard-telas.ts";
import type { BlocoInfo } from "../lib/onboard-telas.ts";
import { carregarColaboradores, cargoPadrao, fotoDe, fotoGrandeDe } from "../lib/onboard-equipe.ts";
import type { Colaborador } from "../lib/onboard-equipe.ts";

const CHAVE = "contabil-onboard-teste-logo"; // { src: dataURL, fundo } ou, para cliente sem logo, { nome, fundo }
const MAX_BYTES = 2.5 * 1024 * 1024; // cabe com folga no localStorage (que guarda ~5 MB)
const MAX_NOME = 60;
type Fundo = "claro" | "escuro" | "nenhum";
type Logo = { src?: string; nome?: string; fundo: Fundo }; // ou a imagem (src) ou o nome escrito no lugar dela

const html = document.documentElement;
// Modo central (padrão): a abertura é a lista de clientes novos (onboard-clientes.ts) e a apresentação se monta pela ficha.
// Modo básico: o link antigo /onboard?cliente=… ou o botão "Apresentação básica" (sem servidor): abertura só com a logo e as telas de sempre.
if (!new URLSearchParams(location.search).get("cliente")) html.classList.add("modo-central");
const palco = document.getElementById("palco") as HTMLElement;
const base = Array.from(palco.querySelectorAll<HTMLElement>(".slide:not([data-bloco])")); // as telas de sempre (modo básico)
let slides = base; // na apresentação montada pela ficha, vira a lista filtrada (ver montar)
const barra = palco.querySelector<HTMLElement>(".progresso-barra")!;
const anuncio = document.getElementById("anuncio")!;
const form = document.querySelector<HTMLFormElement>("[data-ab-form]")!;
const arquivo = form.querySelector<HTMLInputElement>("[data-ab-arquivo]")!;
const limpar = form.querySelector<HTMLButtonElement>("[data-ab-limpar]")!;
const erro = form.querySelector<HTMLElement>("[data-ab-erro]")!;
const salvarBtn = form.querySelector<HTMLButtonElement>("[data-ab-salvar]")!;
const aviso = form.querySelector<HTMLElement>("[data-ab-aviso]")!;
const nomeInput = form.querySelector<HTMLInputElement>("[data-ab-nome]")!;
const SERVIDOR = "/onboard-logo.php"; // guarda a logo (ou o nome) para todos os computadores (public/onboard-logo.php)
let noServidor = false;                // o servidor respondeu? (no computador de desenvolvimento não há PHP)
// logo, nome (ou só o fundo) escolhido que ainda não foi salvo para todos: só vai ao servidor no botão Salvar
let pendente: { arquivo?: File; nome?: string; tirar?: boolean; fundo: Fundo } | null = null;

// ---------- logo (ou nome do cliente sem logo) ----------
// nome numa linha só, sem espaços repetidos (o servidor faz a mesma limpeza)
const limparNome = (s: string) => s.replace(/[\u0000-\u001f\u007f]+/g, " ").replace(/\s+/g, " ").trim().slice(0, MAX_NOME).trim();
const fundoValido = (f: unknown): Fundo => (["claro", "escuro", "nenhum"].includes(f as string) ? (f as Fundo) : "claro");

function ler(): Logo | null {
  try {
    const l = JSON.parse(localStorage.getItem(CHAVE) || "null");
    if (l && typeof l.nome === "string" && limparNome(l.nome)) return { nome: limparNome(l.nome), fundo: fundoValido(l.fundo) };
    if (l && typeof l.src === "string" && (l.src.startsWith("data:image/") || l.src.startsWith("/onboard-clientes/") || l.src.startsWith("/onboard-logo/"))) return { src: l.src, fundo: fundoValido(l.fundo) };
  } catch {}
  return null;
}

// nome curto fica bem grande; nome comprido diminui para caber em até 2 ou 3 linhas
const tamanhoNome = (n: string) => (n.length <= 12 ? "p" : n.length <= 24 ? "m" : "g");

function tipoMarcado() { return form.querySelector<HTMLInputElement>("input[name=tipo]:checked")?.value === "nome" ? "nome" : "logo"; }
function mostrarTipo() {
  const t = tipoMarcado();
  form.querySelectorAll<HTMLElement>("[data-ab-so]").forEach((el) => (el.hidden = el.dataset.abSo !== t));
}

function aplicar(l: Logo | null) {
  html.classList.toggle("tem-logo", !!l);
  html.classList.toggle("tem-nome", !!l?.nome);
  document.querySelectorAll<HTMLElement>("[data-cliente]").forEach((c) => {
    c.dataset.fundo = l?.fundo ?? "claro";
    const img = c.querySelector<HTMLImageElement>("[data-cliente-img]")!;
    c.classList.remove("com-fundo");
    if (l?.src) { img.src = l.src; img.hidden = false; } else { img.removeAttribute("src"); img.hidden = true; }
    const nome = c.querySelector<HTMLElement>("[data-cliente-nome]");
    if (nome) { nome.textContent = l?.nome ?? ""; nome.hidden = !l?.nome; }
    c.classList.toggle("e-nome", !!l?.nome);
    if (l?.nome) c.dataset.tam = tamanhoNome(l.nome); else delete c.dataset.tam;
    const vazio = c.querySelector<HTMLElement>("[data-cliente-vazio]");
    if (vazio) vazio.hidden = !!l;
  });
  limpar.hidden = !l;
  limpar.textContent = l?.nome ? "Tirar nome" : "Tirar logo";
  const src = l?.src;
  if (src) temFundoProprio(src).then((sim) => {
    document.querySelectorAll<HTMLElement>("[data-cliente]").forEach((c) => {
      if (c.querySelector("[data-cliente-img]")?.getAttribute("src") === src) c.classList.toggle("com-fundo", sim); // ainda é a mesma logo
    });
  });
  const r = form.querySelector<HTMLInputElement>(`input[name=fundo][value=${l?.fundo ?? "claro"}]`);
  if (r) r.checked = true;
  // a aba (Logo ou Nome) segue o que está valendo; enquanto a pessoa digita, o campo não é mexido
  if (l) {
    const t = form.querySelector<HTMLInputElement>(`input[name=tipo][value=${l.nome ? "nome" : "logo"}]`);
    if (t) t.checked = true;
    mostrarTipo();
  }
  if (document.activeElement !== nomeInput) nomeInput.value = l?.nome ?? "";
}

// a logo já vem com fundo (JPG, ou PNG sem transparência nos cantos)? Então ela vira um retângulo ou quadrado
// de cantos arredondados, sem o cartão claro/escuro em volta.
function temFundoProprio(src: string): Promise<boolean> {
  return new Promise((ok) => {
    const im = new Image();
    im.onload = () => {
      try {
        const w = 48, h = 48, cv = document.createElement("canvas");
        cv.width = w; cv.height = h;
        const g = cv.getContext("2d")!;
        g.drawImage(im, 0, 0, w, h);
        const d = g.getImageData(0, 0, w, h).data;
        const a = (x: number, y: number) => d[(y * w + x) * 4 + 3];
        ok([a(0, 0), a(w - 1, 0), a(0, h - 1), a(w - 1, h - 1)].every((v) => v > 240));
      } catch { ok(false); }
    };
    im.onerror = () => ok(false);
    im.src = src;
  });
}

function salvar(l: Logo | null) {
  erro.hidden = true;
  try {
    if (l) localStorage.setItem(CHAVE, JSON.stringify(l)); else localStorage.removeItem(CHAVE);
  } catch {
    erro.textContent = "Não deu para guardar a logo neste navegador. Ela vale só até fechar a página.";
    erro.hidden = false;
  }
  aplicar(l);
}

function mostrar(el: HTMLElement, texto: string) { el.textContent = texto; el.hidden = !texto; }

// envia ao servidor; devolve a logo como ficou lá, "vazio" se foi tirada, ou null se deu erro
async function enviar(dados: FormData): Promise<Logo | "vazio" | null> {
  salvarBtn.disabled = true;
  mostrar(aviso, "Salvando…");
  try {
    const r = await fetch(SERVIDOR, { method: "POST", body: dados, cache: "no-store" });
    const j = await r.json().catch(() => ({}));
    if (!r.ok) { mostrar(aviso, ""); mostrar(erro, j.erro || "Não deu para salvar no servidor."); return null; }
    mostrar(erro, "");
    if (j.vazio) return "vazio";
    return typeof j.nome === "string" && j.nome ? { nome: j.nome, fundo: fundoValido(j.fundo) } : { src: j.src, fundo: fundoValido(j.fundo) };
  } catch {
    mostrar(aviso, ""); mostrar(erro, "Sem conexão com o servidor. A logo ficou só neste computador.");
    return null;
  } finally { salvarBtn.disabled = false; }
}

async function salvarParaTodos() {
  if (!pendente) return;
  const d = new FormData();
  if (pendente.tirar) d.append("acao", "tirar");
  else if (pendente.arquivo) { d.append("acao", "salvar"); d.append("arquivo", pendente.arquivo); }
  else if (pendente.nome) { d.append("acao", "nome"); d.append("nome", pendente.nome); }
  else d.append("acao", "fundo");
  d.append("fundo", pendente.fundo);
  const l = await enviar(d);
  if (!l) return;
  pendente = null; salvarBtn.hidden = true;
  if (l === "vazio") { salvar(null); mostrar(aviso, "Tirado de todos os computadores."); }
  else { salvar(l); mostrar(aviso, "Salvo para todos os computadores."); }
}

arquivo.addEventListener("change", () => {
  const f = arquivo.files?.[0];
  arquivo.value = "";
  if (!f) return;
  mostrar(erro, ""); mostrar(aviso, "");
  // o tipo vem da extensão quando o Windows não informa (acontece com .svg em alguns computadores)
  const ext = (f.name.split(".").pop() || "").toLowerCase();
  const tipos: Record<string, string> = { png: "image/png", jpg: "image/jpeg", jpeg: "image/jpeg", webp: "image/webp" };
  const tipo = /^image\/(png|jpeg|webp)$/.test(f.type) ? f.type : tipos[ext];
  if (!tipo) { mostrar(erro, ext === "svg" ? "SVG não é aceito. Use a logo em PNG, JPG ou WEBP." : "Use uma imagem PNG, JPG ou WEBP."); return; }
  if (f.size > MAX_BYTES) { mostrar(erro, "Arquivo grande demais (máximo 2,5 MB). Exporte a logo menor."); return; }
  const leitor = new FileReader();
  // dataURL montado com o tipo certo (um .svg lido como "application/octet-stream" não apareceria)
  leitor.onload = () => {
    const fundo = ler()?.fundo ?? fundoMarcado();
    salvar({ src: String(leitor.result).replace(/^data:[^;,]*/, `data:${tipo}`), fundo });
    if (!noServidor) return;
    pendente = { arquivo: new File([f], f.name, { type: tipo }), fundo };
    salvarBtn.hidden = false;
    mostrar(aviso, "Confira a prévia e clique em Salvar para valer em todos os computadores.");
  };
  leitor.readAsDataURL(f);
});
salvarBtn.addEventListener("click", salvarParaTodos);

limpar.addEventListener("click", async () => {
  if (noServidor && !pendente) {
    const d = new FormData(); d.append("acao", "tirar");
    if ((await enviar(d)) !== "vazio") return;
    mostrar(aviso, "Tirado de todos os computadores.");
  }
  pendente = null; salvarBtn.hidden = true;
  nomeInput.value = "";
  salvar(null);
});
const fundoMarcado = () => (form.querySelector<HTMLInputElement>("input[name=fundo]:checked")?.value ?? "claro") as Fundo;
form.addEventListener("change", async (ev) => {
  if ((ev.target as HTMLInputElement).name !== "fundo") return;
  const l = ler();
  if (!l) { document.querySelectorAll<HTMLElement>("[data-cliente]").forEach((c) => (c.dataset.fundo = fundoMarcado())); return; }
  salvar({ ...l, fundo: fundoMarcado() });
  if (pendente) { pendente.fundo = fundoMarcado(); return; } // vai junto quando clicar em Salvar
  if (noServidor && (l.nome || l.src?.startsWith("/onboard-logo/"))) {
    pendente = { fundo: fundoMarcado() };
    salvarBtn.hidden = false;
    mostrar(aviso, "Clique em Salvar para o fundo valer em todos os computadores.");
  }
});

// Logo ou Nome: trocar a aba só mostra o campo; o que está valendo só muda ao escolher um arquivo ou escrever o nome
form.addEventListener("change", (ev) => {
  if ((ev.target as HTMLInputElement).name !== "tipo") return;
  mostrarTipo();
  mostrar(erro, "");
  const atualL = ler();
  if (tipoMarcado() === "nome") {
    if (limparNome(nomeInput.value)) escreveuNome();
    else if (atualL?.src) mostrar(aviso, "Escreva o nome do cliente: ele entra no lugar da logo.");
  } else if (atualL?.nome) mostrar(aviso, "Escolha o arquivo da logo: ela entra no lugar do nome.");
});

// cliente sem logo: o nome escrito aparece na prévia na hora e vai para todos no botão Salvar
function escreveuNome() {
  mostrar(erro, "");
  const nome = limparNome(nomeInput.value);
  const fundo = ler()?.fundo ?? fundoMarcado();
  salvar(nome ? { nome, fundo } : null);
  if (!noServidor) return;
  pendente = nome ? { nome, fundo } : { tirar: true, fundo };
  salvarBtn.hidden = false;
  mostrar(aviso, nome ? "Confira a prévia e clique em Salvar para valer em todos os computadores." : "Clique em Salvar para tirar o nome de todos os computadores.");
}
nomeInput.addEventListener("input", escreveuNome);
// Enter no campo do nome salva (não começa a apresentação)
nomeInput.addEventListener("keydown", (ev) => {
  if (ev.key !== "Enter") return;
  ev.preventDefault();
  if (pendente && !salvarBtn.hidden) salvarParaTodos();
});
aplicar(ler());

// /onboard?cliente=barcelos-advocacia → já entra com a logo guardada no site (lista em src/data/onboard.ts), só nessa abertura
const chaveCliente = new URLSearchParams(location.search).get("cliente");
{
  let lista: Record<string, { nome: string; arquivo?: string; fundo: Fundo }> = {};
  try { lista = JSON.parse(palco.dataset.clientes || "{}"); } catch {}
  const c = chaveCliente ? lista[chaveCliente] : undefined;
  if (c) salvar(c.arquivo ? { src: c.arquivo, fundo: c.fundo } : { nome: limparNome(c.nome), fundo: c.fundo });
}

// a logo salva no servidor vale para todos os computadores (e fica guardada aqui também, para abrir sem internet)
// Página de TESTE: não lê nem grava a logo do servidor, que é a da sala de reunião (noServidor fica falso).
const PAGINA_DE_TESTE = true;
if (!PAGINA_DE_TESTE) fetch(SERVIDOR, { cache: "no-store" })
  .then((r) => (r.ok && (r.headers.get("content-type") || "").includes("json") ? r.json() : Promise.reject()))
  .then((j) => {
    noServidor = true;
    if (chaveCliente || pendente || fichaAtual) return; // o link de um cliente, uma logo recém-escolhida ou a ficha em apresentação (F5) mandam nesta abertura
    if (j.vazio) salvar(null);
    else if (typeof j.nome === "string" && limparNome(j.nome)) salvar({ nome: limparNome(j.nome), fundo: fundoValido(j.fundo) });
    else if (typeof j.src === "string" && j.src.startsWith("/onboard-logo/")) salvar({ src: j.src, fundo: fundoValido(j.fundo) });
  })
  .catch(() => {}); // sem servidor (ou sem internet): fica a logo guardada neste computador

// ---------- palco: 1920×1080 ampliado para caber na tela ----------
const temZoom = CSS.supports("zoom", "2");
function encaixar() {
  const k = Math.min(innerWidth / 1920, innerHeight / 1080);
  if (temZoom) {
    // `zoom` refaz o layout no tamanho final: o texto fica nítido na TV 4K
    palco.style.zoom = String(k);
    palco.style.left = `${(innerWidth - 1920 * k) / 2 / k}px`;
    palco.style.top = `${(innerHeight - 1080 * k) / 2 / k}px`;
  } else {
    palco.style.transformOrigin = "0 0";
    palco.style.left = `${(innerWidth - 1920 * k) / 2}px`;
    palco.style.top = `${(innerHeight - 1080 * k) / 2}px`;
    palco.style.transform = `scale(${k})`;
  }
}
// a abertura também cresce em telas grandes (TV 4K sem escala do Windows)
const caixa = form;
function encaixarAbertura() {
  const k = Math.max(1, Math.min(innerWidth / 1280, innerHeight / 860));
  if (temZoom) caixa.style.zoom = String(k);
}
encaixar();
encaixarAbertura();
addEventListener("resize", () => { encaixar(); encaixarAbertura(); });

// ---------- apresentação montada pela ficha ----------
// Todas as telas existem no HTML; cada uma diz quando aparece (data-regimes, data-func, data-contrata, data-atividades, data-campo, data-bloco).
// A cada "Apresentar" as telas novas voltam do modelo guardado, as que não valem para o cliente saem e as linhas que
// não se aplicam são removidas do DOM (nada fica escondido por CSS). Texto do cliente entra sempre com textContent.
const CHAVE_ATUAL = "contabil-onboard-atual"; // ficha em apresentação nesta aba (sessionStorage), para o F5 voltar à mesma tela
const API = "/api/onboard-clientes.php";
const centralEl = document.getElementById("central");
const blocos: BlocoInfo[] = JSON.parse(centralEl?.dataset.blocos || "[]"); // na ordem das telas
const aprovados: Record<string, boolean> = Object.fromEntries(blocos.map((b) => [b.id, b.aprovado]));
const equipe: { nome: string; departamento: string }[] = JSON.parse(centralEl?.dataset.equipe || "[]");
let colaboradores: Colaborador[] = []; // pasta compartilhada /equipe/ (quem a ficha escolheu fora das gestoras)
// a lista pode chegar depois da apresentação começar (F5 no meio): aí as fotos de quem foi escolhido entram na hora
void carregarColaboradores().then((c) => { colaboradores = c; if (fichaAtual) for (const s of slides) preencherQuemAtende(s, fichaAtual); });
const modelos = new Map<string, HTMLElement>();
palco.querySelectorAll<HTMLElement>(".slide[data-bloco]").forEach((s) => modelos.set(s.dataset.tela!, s.cloneNode(true) as HTMLElement));
type FichaAtual = Ficha & { id: number };
let fichaAtual: FichaAtual | null = null;
let quemAtual = "";
let enviouApresentada = false;

const dataBR = (iso?: string) => (iso && /^\d{4}-\d{2}-\d{2}$/.test(iso) ? `${iso.slice(8, 10)}/${iso.slice(5, 7)}/${iso.slice(0, 4)}` : "");
/** na TV cabem poucas linhas: corta cada item e, se sobrar, troca o último por "e mais N na ficha-resumo" */
function caberNaTv(textos: string[], max: number, letras = 64): string[] {
  const curtos = textos.map((t) => (t.length > letras ? t.slice(0, letras - 1).trimEnd() + "…" : t));
  if (curtos.length <= max) return curtos;
  return [...curtos.slice(0, max - 1), `…e mais ${curtos.length - max + 1} na ficha-resumo`];
}

function itens(ul: Element | null, textos: string[]) {
  ul?.replaceChildren(...textos.map((t) => { const li = document.createElement("li"); li.textContent = t; return li; }));
}

/** "Com quem eu falo": sempre a gestora, mesmo que outra pessoa vá à reunião no lugar dela */
function preencherPessoa(slot: HTMLElement) {
  const nome = equipe.find((p) => p.departamento === slot.dataset.pessoaDe)?.nome;
  slot.replaceChildren();
  if (!nome) { slot.append(document.createTextNode(SEM_PESSOA)); return; }
  const fig = Array.from(document.querySelectorAll<HTMLElement>("#pessoas [data-pessoa]")).find((x) => x.dataset.pessoa === nome);
  const foto = fig?.querySelector("picture, img");
  if (fig && foto) {
    const caixa = document.createElement("span");
    caixa.className = "cq-foto";
    caixa.style.setProperty("--enquadrar", fig.style.getPropertyValue("--enquadrar"));
    const copia = foto.cloneNode(true) as HTMLElement;
    (copia.matches("img") ? [copia as HTMLImageElement] : Array.from(copia.querySelectorAll("img"))).forEach((i) => (i.loading = "eager"));
    caixa.append(copia);
    slot.append(caixa);
  }
  slot.append(document.createTextNode(nome));
}

// tela de cada setor: a gestora é o padrão; se outra pessoa vai no lugar, entram a foto, o nome e o cargo dela (nunca "gestora responsável")
const gestoras = new Map<HTMLElement, Node[]>();
palco.querySelectorAll<HTMLElement>("[data-quem-atende]").forEach((g) => {
  g.querySelectorAll("img").forEach((i) => (i.decoding = "sync")); // a tela recebe uma cópia ao abrir: com "async" a foto podia aparecer em branco
  gestoras.set(g, Array.from(g.childNodes).map((n) => n.cloneNode(true)));
});
function preencherSetor(g: HTMLElement, f: Ficha | null) {
  const dep = g.dataset.quemAtende as Departamento;
  g.replaceChildren(...gestoras.get(g)!.map((n) => n.cloneNode(true)));
  const nome = f?.atendimento?.[dep];
  if (!nome || nome === equipe.find((p) => p.departamento === dep)?.nome) return;
  const cargo = f?.cargos?.[dep] || cargoPadrao(nome, equipe, colaboradores);
  const caixa = g.querySelector<HTMLElement>(".gestora-foto")!;
  const colab = colaboradores.find((c) => c.nome === nome);
  // gestora de outro setor já tem foto na página; os demais vêm da pasta /equipe/
  const deOutro = Array.from(gestoras.values()).find((ns) => ns.some((n) => (n as HTMLElement).querySelector?.("strong")?.textContent === nome));
  const pronta = deOutro?.map((n) => (n as HTMLElement).matches?.(".gestora-foto") ? (n as HTMLElement) : null).find(Boolean);
  if (pronta) caixa.replaceWith(pronta.cloneNode(true));
  else if (colab) {
    const img = document.createElement("img");
    img.alt = `${nome}, ${cargo}`; img.width = 450; img.height = 540; img.decoding = "async";
    img.onerror = () => { img.onerror = () => caixa.remove(); img.src = fotoDe(colab); }; // sem a grande, usa a pequena; sem nenhuma, só o nome
    img.src = fotoGrandeDe(colab);
    caixa.style.setProperty("--enquadrar", "50% 50%"); // a foto já vem recortada no rosto
    caixa.replaceChildren(img);
  } else caixa.remove();
  g.querySelector("figcaption span")!.textContent = cargo;
  const forte = g.querySelector<HTMLElement>("figcaption strong")!;
  forte.textContent = nome;
  forte.classList.toggle("longo", nome.length > 16); // nome comprido numa linha só, longe da logo do canto
}
/** tudo que mostra pessoas numa tela: a moldura do setor e as linhas de "Com quem eu falo" */
function preencherQuemAtende(s: HTMLElement, f: Ficha) {
  s.querySelectorAll<HTMLElement>("[data-quem-atende]").forEach((g) => preencherSetor(g, f));
  s.querySelectorAll<HTMLElement>("[data-pessoa-de]").forEach(preencherPessoa);
}

/** barra dividida em partes do tamanho de cada valor; sem todos os números (ex.: "Conforme enquadramento"), não há barra */
function desenharFatias(barraDe: HTMLElement, valores: string[]) {
  const n = valores.map((v) => (/^R\$ [\d.]+$/.test(v) ? Number(v.replace(/\D/g, "")) : NaN));
  barraDe.hidden = n.length < 2 || n.some(Number.isNaN);
  if (!barraDe.hidden) barraDe.replaceChildren(...n.map((v) => { const i = document.createElement("i"); i.style.flexGrow = String(v); return i; }));
}

/** telas com os dados do cliente: cada data-dado recebe o texto da ficha; linha de tabela sem dado sai */
function preencherDados(s: HTMLElement, f: Ficha) {
  const d = dadosDaTela(f);
  s.querySelectorAll<HTMLElement>("[data-dado]").forEach((e) => { const t = d[e.dataset.dado!] ?? ""; if (t) e.textContent = t; else (e.closest("[data-linha]") ?? e).remove(); });
  const barraDe = s.querySelector<HTMLElement>("[data-fatias]");
  if (barraDe) desenharFatias(barraDe, Array.from(s.querySelectorAll<HTMLElement>("[data-fatia] strong")).map((e) => e.textContent ?? ""));
  if (s.dataset.tela === "calendario") s.querySelectorAll<HTMLElement>("strong").forEach((e) => { // o dia grande: "Todo dia" pequeno em cima do número
    const dia = /^(Todo dia) (\d+)$/.exec(e.textContent ?? "");
    if (!dia) return;
    const n = document.createElement("b"); n.textContent = dia[2];
    e.replaceChildren(`${dia[1]} `, n);
  });
  s.querySelectorAll<HTMLElement>("[data-honorarios]").forEach((u) => itens(u, f.honorarios?.[u.dataset.honorarios as "incluidos" | "aparte"] ?? []));
}

function preencherCombinados(s: HTMLElement, f: Ficha) {
  itens(s.querySelector("[data-combinados]"), caberNaTv(f.combinados ?? [], 4));
  itens(s.querySelector("[data-pendencias]"), caberNaTv(f.pendencias ?? [], 2));
  s.querySelector<HTMLElement>("[data-pendencias-titulo]")!.hidden = !f.pendencias?.length;
  const prox = s.querySelector<HTMLElement>("[data-proximo]")!;
  prox.querySelector("strong")!.textContent = dataBR(f.proximoAcompanhamento);
  prox.hidden = !f.proximoAcompanhamento;
  s.classList.toggle("so-um", !f.proximoAcompanhamento && !f.pendencias?.length); // sem nada para a metade laranja, a tela fica toda branca
}

/** "Departamento 01, 02…" conta só os que entram (sem funcionários, o Departamento Pessoal sai e não fica um buraco no 03) */
function numerarDepartamentos(lista: HTMLElement[]) {
  let n = 0;
  for (const s of lista) {
    const r = s.matches(".dep") ? s.querySelector(".rotulo") : null;
    if (r && /DEPARTAMENTO/.test(r.textContent ?? "")) r.textContent = `(DEPARTAMENTO ${String(++n).padStart(2, "0")})`;
  }
}

/** Devolve as telas que valem para esta ficha, na ordem dos capítulos (lista `blocos`). */
function montar(f: Ficha, rascunho: boolean): HTMLElement[] {
  palco.querySelectorAll<HTMLElement>(".slide[data-bloco]").forEach((s) => {
    const m = modelos.get(s.dataset.tela!);
    if (m) s.replaceWith(m.cloneNode(true));
  });
  const lista = telasDaFicha(Array.from(palco.querySelectorAll<HTMLElement>(".slide")), f, blocos, { rascunho, aprovados });
  for (const s of lista) {
    if (!s.dataset.bloco) { preencherQuemAtende(s, f); continue; } // telas de sempre
    s.querySelectorAll<HTMLElement>(COM_REGRA).forEach((i) => { if (!visivel(regraDe(i), f)) i.remove(); });
    preencherQuemAtende(s, f);
    const ate = s.querySelector<HTMLElement>("[data-envie-ate]");
    if (ate) { ate.textContent = dadosDaTela(f)["envie-ate"]; ate.hidden = !ate.textContent; }
    preencherDados(s, f);
    if (s.dataset.tela === "combinados") preencherCombinados(s, f);
    s.classList.add("no-roteiro");
  }
  numerarDepartamentos(lista);
  const testes = lista.filter((s) => s.matches(".teste"));
  testes.forEach((s, i) => { // "Pergunta 2 de 5" e uma bolinha por pergunta (as que entram nesta reunião)
    const passo = s.querySelector<HTMLElement>("[data-teste-passo]")!;
    passo.textContent = `Pergunta ${i + 1} de ${testes.length}`;
    passo.after(...testes.map((_, k) => { const b = document.createElement("i"); if (k <= i) b.className = "on"; return b; }));
  });
  return lista;
}

function aplicarLogoDaFicha(f: Ficha) {
  const l = f.logo;
  if (l && "arquivo" in l) aplicar({ src: `/onboard-logo/${l.arquivo}`, fundo: l.fundo });
  else if (l) aplicar({ nome: limparNome(f.nome), fundo: l.fundo });
  else aplicar(null);
}

function apresentarFicha(f: FichaAtual, rascunho: boolean, quem: string, n = 0) {
  fichaAtual = f; quemAtual = quem; enviouApresentada = false;
  slides = montar(f, rascunho);
  aplicarLogoDaFicha(f);
  try { sessionStorage.setItem(CHAVE_ATUAL, JSON.stringify({ id: f.id, rascunho, quem })); } catch {}
  iniciar(Math.min(n, slides.length - 1));
}
document.addEventListener("onboard:apresentar", (ev) => {
  const d = (ev as CustomEvent).detail;
  apresentarFicha(d.ficha, !!d.rascunho, d.quem);
});

// ao chegar numa tela: o combinado relê a ficha do servidor; na última tela, registra "apresentada" (uma vez)
function chegouNa(s: HTMLElement, n: number) {
  const f = fichaAtual!;
  if (s.dataset.tela === "combinados") {
    fetch(`${API}?acao=ver&id=${f.id}`, { headers: { "X-Requested-With": "fetch" }, cache: "no-store" })
      .then((r) => r.json())
      .then((j) => { if (j.ok && fichaAtual === f && slides[atual] === s) { preencherCombinados(s, j.ficha); pintarCantos(); } })
      .catch(() => {}); // sem internet: fica o que a ficha tinha ao começar
  }
  if (n === slides.length - 1 && !enviouApresentada) {
    enviouApresentada = true;
    fetch(`${API}?acao=apresentada`, { method: "POST", headers: { "X-Requested-With": "fetch", "Content-Type": "application/json" }, body: JSON.stringify({ id: f.id, quem: quemAtual, telas: slides.length }) }).catch(() => {});
  }
}

// F5 no meio da apresentação: volta para a mesma tela se a ficha ainda existir e estiver ativa; senão, fica na abertura
async function retomar(n: number) {
  const voltar = () => history.replaceState(null, "", location.pathname + location.search);
  try {
    const g = JSON.parse(sessionStorage.getItem(CHAVE_ATUAL) || "null");
    if (!g?.id) return voltar();
    const r = await fetch(`${API}?acao=ver&id=${g.id}`, { headers: { "X-Requested-With": "fetch" }, cache: "no-store" });
    const j = await r.json();
    if (!r.ok || !j.ok || j.ficha.status !== "ativo") return voltar();
    apresentarFicha(j.ficha, !!g.rascunho, String(g.quem || ""), n);
  } catch { voltar(); }
}

// ---------- navegação ----------
let atual = -1;
function ir(n: number) {
  n = Math.max(0, Math.min(slides.length - 1, n));
  if (n === atual) return;
  slides[atual]?.classList.remove("ativa");
  atual = n;
  const s = slides[n];
  s.classList.add("ativa");
  html.classList.toggle("na-capa", n === 0);
  html.classList.toggle("no-fim", n === slides.length - 1);
  html.classList.toggle("fundo-laranja", slides[n].matches(".boas"));
  s.querySelectorAll(".palpite").forEach((b) => b.classList.remove("palpite"));
  s.classList.remove("mostrar"); // teste rápido: a resposta volta a ficar escondida
  if (fichaAtual) chegouNa(s, n);
  pintarCantos();
  barra.style.transform = `scaleX(${slides.length > 1 ? n / (slides.length - 1) : 1})`;
  pintarCapitulo();
  anuncio.textContent = `Tela ${n + 1} de ${slides.length}: ${s.getAttribute("aria-label") ?? ""}`;
  history.replaceState(null, "", `#${n + 1}`);
}

/** a logo, o nome do capítulo e a barra de progresso mudam de cor conforme o fundo que está atrás deles */
function pintarCantos() {
  const s = slides[atual], novo = s.matches(".novo"), resposta = s.matches(".teste.mostrar");
  html.classList.toggle("fundo-claro", novo && !resposta);
  html.classList.toggle("logo-branca", resposta || s.matches(".duo:not(.so-um)"));
  html.classList.toggle("logo-escura", novo && !resposta && !s.matches(".com-foto, .duo:not(.so-um)"));
}

// a seta/toque num teste rápido mostra a resposta antes de passar para a próxima tela
function avancar() {
  const s = slides[atual];
  if (s?.querySelector("[data-resposta]") && !s.classList.contains("mostrar")) { s.classList.add("mostrar"); pintarCantos(); return; }
  ir(atual + 1);
}

// ---------- capítulos: o nome do atual fica no canto de baixo; tecla C (ou toque nele) abre a lista para pular ----------
const capMenu = document.getElementById("capitulos")!;
const capLista = capMenu.querySelector<HTMLElement>("[data-cap-lista]")!;
const capAtual = palco.querySelector<HTMLButtonElement>("[data-cap-abrir]")!;
let caps: { titulo: string; inicio: number; telas: number }[] = []; // só os que têm tela nesta reunião
function acharCapitulos() {
  caps = [];
  slides.forEach((s, i) => {
    // as telas de sempre abrem a reunião ("Quem somos"); o "Obrigado" fecha o último capítulo
    const titulo = s.dataset.bloco ? blocos.find((b) => b.id === s.dataset.bloco)!.capitulo : i === slides.length - 1 && caps.length ? caps[caps.length - 1].titulo : "Quem somos";
    const c = caps[caps.length - 1];
    if (c?.titulo === titulo) c.telas++; else caps.push({ titulo, inicio: i, telas: 1 });
  });
  palco.querySelectorAll(".progresso-marca").forEach((m) => m.remove());
  if (caps.length > 1) barra.parentElement!.append(...caps.slice(1).map((c) => { const m = document.createElement("i"); m.className = "progresso-marca"; m.style.left = `${(c.inicio / (slides.length - 1)) * 100}%`; return m; }));
}
const capituloAgora = () => caps.findLastIndex((c) => c.inicio <= atual);
function pintarCapitulo() {
  capAtual.hidden = caps.length < 2;
  const t = caps[capituloAgora()]?.titulo ?? "";
  capAtual.textContent = t;
  capAtual.setAttribute("aria-label", `Capítulo ${t}. Abrir a lista de capítulos`);
}
function abrirCapitulos() {
  if (caps.length < 2) return;
  capLista.replaceChildren(...caps.map((c, i) => {
    const li = document.createElement("li"), b = document.createElement("button"), n = document.createElement("span"), q = document.createElement("small");
    b.type = "button";
    n.textContent = c.titulo; q.textContent = c.telas === 1 ? "1 tela" : `${c.telas} telas`;
    b.append(n, q);
    if (i === capituloAgora()) b.setAttribute("aria-current", "true");
    b.addEventListener("click", () => { fecharCapitulos(); ir(c.inicio); });
    li.append(b);
    return li;
  }));
  capMenu.hidden = false;
  capLista.querySelectorAll("button")[capituloAgora()]?.focus();
}
function fecharCapitulos() { capMenu.hidden = true; (document.activeElement as HTMLElement | null)?.blur(); }
function teclaNosCapitulos(ev: KeyboardEvent) {
  const bs = Array.from(capLista.querySelectorAll("button"));
  const i = bs.indexOf(document.activeElement as HTMLButtonElement);
  const k = ev.key;
  if (k === "Enter" || k === " ") { ev.preventDefault(); bs[Math.max(0, i)].click(); }
  else if (["ArrowDown", "ArrowRight", "PageDown"].includes(k) || (k === "Tab" && !ev.shiftKey)) { ev.preventDefault(); bs[(i + 1) % bs.length].focus(); }
  else if (["ArrowUp", "ArrowLeft", "PageUp"].includes(k) || k === "Tab") { ev.preventDefault(); bs[(i - 1 + bs.length) % bs.length].focus(); }
  else if (/^[1-9]$/.test(k)) { ev.preventDefault(); bs[+k - 1]?.click(); }
  else if (["Escape", "Backspace", "c", "C"].includes(k)) { ev.preventDefault(); fecharCapitulos(); }
}
capAtual.addEventListener("click", abrirCapitulos);

function telaCheia() {
  if (document.fullscreenElement) document.exitFullscreen?.().catch(() => {});
  else html.requestFullscreen?.().catch(() => {});
}

function iniciar(n = 0) {
  html.classList.add("apresentando");
  // tela cheia e, no celular/tablet, trava deitado (Android; no iPhone/iPad fica o aviso para girar)
  html.requestFullscreen?.().then(() => (screen.orientation as ScreenOrientation & { lock?: (o: string) => Promise<void> }).lock?.("landscape")).catch(() => {});
  atual = -1;
  capMenu.hidden = true;
  acharCapitulos();
  palco.querySelectorAll(".slide.ativa").forEach((x) => x.classList.remove("ativa"));
  ir(n);
}

form.addEventListener("submit", (ev) => { ev.preventDefault(); slides = base; fichaAtual = null; gestoras.forEach((_, g) => preencherSetor(g, null)); numerarDepartamentos(base); iniciar(0); }); // apresentação básica: as telas de sempre

// ---------- mini tutorial (primeira vez em cada aparelho; guarda só um aviso no próprio aparelho, sem cookie) ----------
const CHAVE_TUT = "contabil-onboard-tutorial";
const tut = document.getElementById("tutorial")!;
const passos: { titulo: string; texto: string }[] = JSON.parse(tut.dataset.passos || "[]");
const tutPontos = tut.querySelector<HTMLElement>("[data-tut-pontos]")!;
const tutProx = tut.querySelector<HTMLButtonElement>("[data-tut-prox]")!;
const tutVoltar = tut.querySelector<HTMLButtonElement>("[data-tut-voltar]")!;
const tutPular = tut.querySelector<HTMLButtonElement>("[data-tut-pular]")!;
let tutN = 0;
function tutMostrar(n: number) {
  tutN = Math.max(0, Math.min(passos.length - 1, n));
  tut.querySelector("[data-tut-passo]")!.textContent = `Passo ${tutN + 1} de ${passos.length}`;
  tut.querySelector("[data-tut-titulo]")!.textContent = passos[tutN].titulo;
  tut.querySelector("[data-tut-texto]")!.textContent = passos[tutN].texto;
  tutPontos.innerHTML = passos.map((_, i) => `<i class="${i === tutN ? "on" : ""}"></i>`).join("");
  tutVoltar.hidden = tutN === 0;
  tutPular.hidden = tutN === passos.length - 1;
  tutProx.textContent = tutN === passos.length - 1 ? "Entendi" : "Próximo";
  tutProx.focus();
}
function tutAbrir() { tut.hidden = false; tutMostrar(0); }
function tutFechar() {
  tut.hidden = true;
  try { localStorage.setItem(CHAVE_TUT, "1"); } catch {}
}
tutProx.addEventListener("click", () => (tutN === passos.length - 1 ? tutFechar() : tutMostrar(tutN + 1)));
tutVoltar.addEventListener("click", () => tutMostrar(tutN - 1));
tutPular.addEventListener("click", tutFechar);
document.querySelector("[data-tut-abrir]")?.addEventListener("click", tutAbrir);
if (!html.classList.contains("modo-central")) { try { if (passos.length && !localStorage.getItem(CHAVE_TUT)) tutAbrir(); } catch { if (passos.length) tutAbrir(); } }

addEventListener("keydown", (ev) => {
  if (!tut.hidden) { // com o tutorial aberto, as teclas não começam a apresentação
    if (ev.key === "Escape") { ev.preventDefault(); tutFechar(); }
    else if (ev.key === "ArrowRight") { ev.preventDefault(); tutProx.click(); }
    else if (ev.key === "ArrowLeft") { ev.preventDefault(); tutMostrar(tutN - 1); }
    return;
  }
  if (!html.classList.contains("apresentando")) {
    // na abertura, Enter (ou o passador de slides) começa, se o foco não estiver num botão ou campo
    const alvo = ev.target as HTMLElement;
    if (html.classList.contains("modo-central")) return; // na central, quem começa a apresentação é o botão Apresentar da ficha
    if (["Enter", "PageDown", "ArrowRight"].includes(ev.key) && !alvo.closest("button, input, label, a")) { ev.preventDefault(); iniciar(0); }
    return;
  }
  if (ev.ctrlKey || ev.metaKey || ev.altKey) return;
  if (!capMenu.hidden) { teclaNosCapitulos(ev); return; }
  const k = ev.key;
  if (["ArrowRight", "ArrowDown", "PageDown", " ", "Enter"].includes(k)) { ev.preventDefault(); avancar(); }
  else if (["ArrowLeft", "ArrowUp", "PageUp", "Backspace"].includes(k)) { ev.preventDefault(); ir(atual - 1); }
  else if (k === "Home") { ev.preventDefault(); ir(0); }
  else if (k === "End") { ev.preventDefault(); ir(slides.length - 1); }
  else if (k === "f" || k === "F") { ev.preventDefault(); telaCheia(); }
  else if (k === "c" || k === "C") { ev.preventDefault(); abrirCapitulos(); }
  else if (k === "l" || k === "L") { ev.preventDefault(); configurar(); }
});

// teste rápido: tocar num palpite marca a escolha do cliente e já mostra a resposta
palco.addEventListener("click", (ev) => {
  const b = (ev.target as HTMLElement).closest<HTMLButtonElement>("[data-palpite]");
  const s = b?.closest<HTMLElement>(".slide");
  if (!b || !s || s !== slides[atual]) return;
  b.blur(); // a seta e o Enter continuam passando a tela
  if (s.classList.contains("mostrar")) return;
  b.classList.add("palpite");
  avancar();
});

// volta para a abertura (trocar a logo): tecla L ou toque na logo da Contábil no canto
function configurar() {
  html.classList.remove("apresentando");
  capMenu.hidden = true;
  document.exitFullscreen?.().catch(() => {});
  history.replaceState(null, "", location.pathname + location.search); // F5 agora cai na abertura, não numa tela
  try { sessionStorage.removeItem(CHAVE_ATUAL); } catch {}
  document.dispatchEvent(new CustomEvent("onboard:voltar"));
}
document.querySelector("[data-configurar]")?.addEventListener("click", configurar);

// clique ou toque: metade direita da tela avança, metade esquerda volta (mouse sem fio, celular, tablet);
// vale também nas faixas pretas em volta do palco, que no celular são grandes
addEventListener("click", (ev) => {
  if (!html.classList.contains("apresentando") || (ev.target as HTMLElement).closest("#girar, #abertura, [data-configurar], [data-cap-abrir], [data-palpite], #capitulos button")) return;
  if (!capMenu.hidden) { fecharCapitulos(); return; } // toque fora da lista só fecha
  if (Date.now() - deslizou < 400) return; // o toque de um deslizar não conta como clique
  if (ev.clientX > innerWidth / 2) avancar(); else ir(atual - 1);
});
// deslizar o dedo: para a esquerda avança, para a direita volta
let x0 = 0, y0 = 0, deslizou = 0;
addEventListener("touchstart", (ev) => { x0 = ev.touches[0].clientX; y0 = ev.touches[0].clientY; }, { passive: true });
addEventListener("touchend", (ev) => {
  if (!html.classList.contains("apresentando") || !capMenu.hidden) return;
  const dx = ev.changedTouches[0].clientX - x0, dy = ev.changedTouches[0].clientY - y0;
  if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy) * 1.5) { deslizou = Date.now(); if (dx < 0) avancar(); else ir(atual - 1); }
}, { passive: true });


// recarregou no meio (F5)? volta para a mesma tela
const daUrl = parseInt(location.hash.slice(1), 10);
if (daUrl >= 1) {
  if (!html.classList.contains("modo-central")) { if (daUrl <= slides.length) iniciar(daUrl - 1); }
  else retomar(daUrl - 1);
}

// carrega as fotos das telas seguintes enquanto a capa está na tela
addEventListener("load", () => {
  palco.querySelectorAll<HTMLImageElement>("img[loading=lazy]").forEach((img) => (img.loading = "eager"));
});

// /onboard — abertura (logo do cliente) e navegação das telas. Feito para um PC fraco:
// sem bibliotecas, sem laço de animação; só troca de classes e transições de CSS.

const CHAVE = "contabil-onboard-logo"; // { src: dataURL, fundo: "claro" | "escuro" | "nenhum" }
const MAX_BYTES = 2.5 * 1024 * 1024; // cabe com folga no localStorage (que guarda ~5 MB)
type Fundo = "claro" | "escuro" | "nenhum";
type Logo = { src: string; fundo: Fundo };

const html = document.documentElement;
const palco = document.getElementById("palco") as HTMLElement;
const slides = Array.from(palco.querySelectorAll<HTMLElement>(".slide"));
const barra = palco.querySelector<HTMLElement>(".progresso-barra")!;
const anuncio = document.getElementById("anuncio")!;
const form = document.querySelector<HTMLFormElement>("[data-ab-form]")!;
const arquivo = form.querySelector<HTMLInputElement>("[data-ab-arquivo]")!;
const limpar = form.querySelector<HTMLButtonElement>("[data-ab-limpar]")!;
const erro = form.querySelector<HTMLElement>("[data-ab-erro]")!;

// ---------- logo ----------
function ler(): Logo | null {
  try {
    const l = JSON.parse(localStorage.getItem(CHAVE) || "null");
    if (l && typeof l.src === "string" && (l.src.startsWith("data:image/") || l.src.startsWith("/onboard-clientes/"))) return { src: l.src, fundo: ["claro", "escuro", "nenhum"].includes(l.fundo) ? l.fundo : "claro" };
  } catch {}
  return null;
}

function aplicar(l: Logo | null) {
  html.classList.toggle("tem-logo", !!l);
  document.querySelectorAll<HTMLElement>("[data-cliente]").forEach((c) => {
    c.dataset.fundo = l?.fundo ?? "claro";
    const img = c.querySelector<HTMLImageElement>("[data-cliente-img]")!;
    if (l) { img.src = l.src; img.hidden = false; } else { img.removeAttribute("src"); img.hidden = true; }
    const vazio = c.querySelector<HTMLElement>("[data-cliente-vazio]");
    if (vazio) vazio.hidden = !!l;
  });
  limpar.hidden = !l;
  const r = form.querySelector<HTMLInputElement>(`input[name=fundo][value=${l?.fundo ?? "claro"}]`);
  if (r) r.checked = true;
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

arquivo.addEventListener("change", () => {
  const f = arquivo.files?.[0];
  arquivo.value = "";
  if (!f) return;
  erro.hidden = true;
  // o tipo vem da extensão quando o Windows não informa (acontece com .svg em alguns computadores)
  const ext = (f.name.split(".").pop() || "").toLowerCase();
  const tipos: Record<string, string> = { png: "image/png", svg: "image/svg+xml", jpg: "image/jpeg", jpeg: "image/jpeg", webp: "image/webp" };
  const tipo = /^image\/(png|svg\+xml|jpeg|webp)$/.test(f.type) ? f.type : tipos[ext];
  if (!tipo) { erro.textContent = "Use uma imagem PNG, SVG, JPG ou WEBP."; erro.hidden = false; return; }
  if (f.size > MAX_BYTES) { erro.textContent = "Arquivo grande demais (máximo 2,5 MB). Exporte a logo menor."; erro.hidden = false; return; }
  const leitor = new FileReader();
  // dataURL montado com o tipo certo (um .svg lido como "application/octet-stream" não apareceria)
  leitor.onload = () => salvar({ src: String(leitor.result).replace(/^data:[^;,]*/, `data:${tipo}`), fundo: (ler()?.fundo ?? fundoMarcado()) });
  leitor.readAsDataURL(f);
});
limpar.addEventListener("click", () => salvar(null));
const fundoMarcado = () => (form.querySelector<HTMLInputElement>("input[name=fundo]:checked")?.value ?? "claro") as Fundo;
form.addEventListener("change", (ev) => {
  if ((ev.target as HTMLInputElement).name !== "fundo") return;
  const l = ler();
  if (l) salvar({ ...l, fundo: fundoMarcado() });
  else document.querySelectorAll<HTMLElement>("[data-cliente]").forEach((c) => (c.dataset.fundo = fundoMarcado()));
});
aplicar(ler());

// /onboard?cliente=barcelos-advocacia → já entra com a logo guardada no site (lista em src/data/onboard.ts)
{
  const chave = new URLSearchParams(location.search).get("cliente");
  let lista: Record<string, { arquivo: string; fundo: Fundo }> = {};
  try { lista = JSON.parse(palco.dataset.clientes || "{}"); } catch {}
  const c = chave ? lista[chave] : undefined;
  if (c) salvar({ src: c.arquivo, fundo: c.fundo });
}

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
  html.classList.toggle("fundo-laranja", slides[n].matches(".boas, .dep"));
  barra.style.transform = `scaleX(${slides.length > 1 ? n / (slides.length - 1) : 1})`;
  anuncio.textContent = `Tela ${n + 1} de ${slides.length}: ${s.getAttribute("aria-label") ?? ""}`;
  history.replaceState(null, "", `#${n + 1}`);
}

function telaCheia() {
  if (document.fullscreenElement) document.exitFullscreen?.().catch(() => {});
  else html.requestFullscreen?.().catch(() => {});
}

function iniciar(n = 0) {
  html.classList.add("apresentando");
  html.requestFullscreen?.().catch(() => {});
  atual = -1;
  ir(n);
}

form.addEventListener("submit", (ev) => { ev.preventDefault(); iniciar(0); });

addEventListener("keydown", (ev) => {
  if (!html.classList.contains("apresentando")) {
    // na abertura, Enter (ou o passador de slides) começa, se o foco não estiver num botão ou campo
    const alvo = ev.target as HTMLElement;
    if (["Enter", "PageDown", "ArrowRight"].includes(ev.key) && !alvo.closest("button, input, label, a")) { ev.preventDefault(); iniciar(0); }
    return;
  }
  if (ev.ctrlKey || ev.metaKey || ev.altKey) return;
  const k = ev.key;
  if (["ArrowRight", "ArrowDown", "PageDown", " ", "Enter"].includes(k)) { ev.preventDefault(); ir(atual + 1); }
  else if (["ArrowLeft", "ArrowUp", "PageUp", "Backspace"].includes(k)) { ev.preventDefault(); ir(atual - 1); }
  else if (k === "Home") { ev.preventDefault(); ir(0); }
  else if (k === "End") { ev.preventDefault(); ir(slides.length - 1); }
  else if (k === "f" || k === "F") { ev.preventDefault(); telaCheia(); }
  else if (k === "l" || k === "L") {
    // volta para a abertura (trocar a logo)
    ev.preventDefault();
    html.classList.remove("apresentando");
    document.exitFullscreen?.().catch(() => {});
  }
});

// clique: metade direita avança, metade esquerda volta (útil com mouse sem fio)
palco.addEventListener("click", (ev) => {
  const r = palco.getBoundingClientRect();
  ir(ev.clientX > r.left + r.width / 2 ? atual + 1 : atual - 1);
});

// recarregou no meio (F5)? volta para a mesma tela
const daUrl = parseInt(location.hash.slice(1), 10);
if (daUrl >= 1 && daUrl <= slides.length) iniciar(daUrl - 1);

// carrega as fotos das telas seguintes enquanto a capa está na tela
addEventListener("load", () => {
  palco.querySelectorAll<HTMLImageElement>("img[loading=lazy]").forEach((img) => (img.loading = "eager"));
});

// /onboard — abertura (logo do cliente) e navegação das telas. Feito para um PC fraco:
// sem bibliotecas, sem laço de animação; só troca de classes e transições de CSS.

const CHAVE = "contabil-onboard-logo"; // { src: dataURL, fundo } ou, para cliente sem logo, { nome, fundo }
const MAX_BYTES = 2.5 * 1024 * 1024; // cabe com folga no localStorage (que guarda ~5 MB)
const MAX_NOME = 60;
type Fundo = "claro" | "escuro" | "nenhum";
type Logo = { src?: string; nome?: string; fundo: Fundo }; // ou a imagem (src) ou o nome escrito no lugar dela

const html = document.documentElement;
// Modo central (padrão): a abertura é a lista de clientes novos (onboard-clientes.ts) e a apresentação se monta pela ficha.
// Modo básico: o link antigo /onboard?cliente=… ou o botão "Apresentação básica" (sem servidor): abertura só com a logo, 8 telas.
if (!new URLSearchParams(location.search).get("cliente")) html.classList.add("modo-central");
const palco = document.getElementById("palco") as HTMLElement;
const slides = Array.from(palco.querySelectorAll<HTMLElement>(".slide:not([data-bloco])"));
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
fetch(SERVIDOR, { cache: "no-store" })
  .then((r) => (r.ok && (r.headers.get("content-type") || "").includes("json") ? r.json() : Promise.reject()))
  .then((j) => {
    noServidor = true;
    if (chaveCliente || pendente) return; // o link de um cliente (ou uma logo recém-escolhida) manda nesta abertura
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
  // tela cheia e, no celular/tablet, trava deitado (Android; no iPhone/iPad fica o aviso para girar)
  html.requestFullscreen?.().then(() => (screen.orientation as ScreenOrientation & { lock?: (o: string) => Promise<void> }).lock?.("landscape")).catch(() => {});
  atual = -1;
  ir(n);
}

form.addEventListener("submit", (ev) => { ev.preventDefault(); iniciar(0); });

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
  const k = ev.key;
  if (["ArrowRight", "ArrowDown", "PageDown", " ", "Enter"].includes(k)) { ev.preventDefault(); ir(atual + 1); }
  else if (["ArrowLeft", "ArrowUp", "PageUp", "Backspace"].includes(k)) { ev.preventDefault(); ir(atual - 1); }
  else if (k === "Home") { ev.preventDefault(); ir(0); }
  else if (k === "End") { ev.preventDefault(); ir(slides.length - 1); }
  else if (k === "f" || k === "F") { ev.preventDefault(); telaCheia(); }
  else if (k === "l" || k === "L") { ev.preventDefault(); configurar(); }
});

// volta para a abertura (trocar a logo): tecla L ou toque na logo da Contábil no canto
function configurar() {
  html.classList.remove("apresentando");
  document.exitFullscreen?.().catch(() => {});
}
document.querySelector("[data-configurar]")?.addEventListener("click", configurar);

// clique ou toque: metade direita da tela avança, metade esquerda volta (mouse sem fio, celular, tablet);
// vale também nas faixas pretas em volta do palco, que no celular são grandes
addEventListener("click", (ev) => {
  if (!html.classList.contains("apresentando") || (ev.target as HTMLElement).closest("#girar, #abertura, [data-configurar]")) return;
  if (Date.now() - deslizou < 400) return; // o toque de um deslizar não conta como clique
  ir(ev.clientX > innerWidth / 2 ? atual + 1 : atual - 1);
});
// deslizar o dedo: para a esquerda avança, para a direita volta
let x0 = 0, y0 = 0, deslizou = 0;
addEventListener("touchstart", (ev) => { x0 = ev.touches[0].clientX; y0 = ev.touches[0].clientY; }, { passive: true });
addEventListener("touchend", (ev) => {
  if (!html.classList.contains("apresentando")) return;
  const dx = ev.changedTouches[0].clientX - x0, dy = ev.changedTouches[0].clientY - y0;
  if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy) * 1.5) { deslizou = Date.now(); ir(dx < 0 ? atual + 1 : atual - 1); }
}, { passive: true });


// recarregou no meio (F5)? volta para a mesma tela
const daUrl = parseInt(location.hash.slice(1), 10);
if (!html.classList.contains("modo-central") && daUrl >= 1 && daUrl <= slides.length) iniciar(daUrl - 1);

// carrega as fotos das telas seguintes enquanto a capa está na tela
addEventListener("load", () => {
  palco.querySelectorAll<HTMLImageElement>("img[loading=lazy]").forEach((img) => (img.loading = "eager"));
});

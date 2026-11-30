// Rodapé novo (src/components/site-novo/RodapeNovo.astro): luz do teto, logo acendendo, partículas e o cartão
// do rodapé que fica em pé com a rolagem. A /novo chama contato() pelo site-novo.ts; as páginas internas
// (vagas, Trabalhe Conosco) importam este arquivo e ele liga sozinho.
const $ = <T extends Element = HTMLElement>(s: string, r: ParentNode = document) => r.querySelector<T>(s);
const H = false; // a /novo não usa mais o modo horizontal
const reduz = matchMedia("(prefers-reduced-motion: reduce)").matches;
const faixa = (v: number, a: number, b: number) => Math.min(1, Math.max(0, (v - a) / (b - a)));

// ======================= 10 · contato: clone do hero da Aligno =======================
// Tempos medidos na referência (relógio virtual, 30 fps): título aparece em t0, letras abrem até +0,56 s,
// letras piscam de +0,47 a +0,77 s, luz do teto: acende +0,80, apaga +1,00, acende +1,30, apaga +1,40,
// acende de vez +1,80. Cartão (rodapé): rotateX 40° → 0° e sobe 159 px nos primeiros ~476 px de rolagem.
export function contato() {
  const sec = $("#contato");
  if (!sec) return null;
  const palco = $(".ct-palco", sec)!;
  // a logo não tem letras separadas: ela pisca inteira junto com a luz (classe luz-on)
  const letras: HTMLElement[] = [];
  let timers: number[] = [];
  const depois = (ms: number, f: () => void) => timers.push(window.setTimeout(f, ms));
  const limpar = () => { timers.forEach(clearTimeout); timers = []; };

  // partículas: ~140 pontos brancos de 1 px, deriva lenta (como o canvas 2D da referência)
  const cv = $<HTMLCanvasElement>(".ct-particulas", sec)!;
  const cx = cv.getContext("2d")!;
  let pts: { x: number; y: number; vx: number; vy: number; a: number; f: number }[] = [];
  let rafP = 0, ligadas = false;
  const iniciarPts = () => {
    const w = cv.clientWidth, h = cv.clientHeight, dpr = Math.min(2, devicePixelRatio || 1);
    cv.width = w * dpr; cv.height = h * dpr; cx.setTransform(dpr, 0, 0, dpr, 0, 0);
    const n = Math.round(140 * (w * h) / (1440 * 1220));
    pts = Array.from({ length: n }, () => ({ x: Math.random() * w, y: Math.random() * h, vx: (Math.random() - 0.5) * 0.12, vy: (Math.random() - 0.5) * 0.12 - 0.04, a: 0.25 + Math.random() * 0.6, f: Math.random() * 6.28 }));
  };
  const desenharPts = (t: number) => {
    const w = cv.clientWidth, h = cv.clientHeight;
    cx.clearRect(0, 0, w, h);
    for (const p of pts) {
      p.x = (p.x + p.vx + w) % w; p.y = (p.y + p.vy + h) % h;
      cx.globalAlpha = p.a * (0.7 + 0.3 * Math.sin(t / 900 + p.f));
      cx.beginPath(); cx.arc(p.x, p.y, 1, 0, 6.2832); cx.fillStyle = "#fff"; cx.fill();
    }
    if (ligadas) rafP = requestAnimationFrame(desenharPts);
  };

  // o rodapé fica em pé conforme a rolagem (0 → ~476 px da referência, proporcional à tela)
  const deitar = () => {
    const k = Math.min(1, innerWidth / 1440);
    let rolado: number;
    if (H) rolado = sec.scrollTop;
    else rolado = innerHeight - palco.getBoundingClientRect().top - 0.35 * innerHeight; // começa quando o cartão aparece
    // termina de ficar em pé no máximo quando a página acaba (o rodapé ficou mais curto sem as "Dúvidas Rápidas")
    const falta = H ? 0 : Math.max(0, document.documentElement.scrollHeight - innerHeight - scrollY);
    const fim = Math.max(1, Math.min(476 * Math.max(0.6, k), rolado + falta - 8));
    const d = 1 - faixa(rolado, 0, fim);
    sec.style.setProperty("--deita", (reduz ? 0 : Math.pow(d, 1.3)).toFixed(4));
  };

  const entrar = () => {
    limpar();
    sec.classList.remove("entrou", "luz-on");
    letras.forEach((l) => l.classList.remove("apagada"));
    void sec.offsetWidth;
    if (reduz) { sec.classList.add("entrou", "luz-on"); return; }
    depois(150, () => sec.classList.add("entrou"));
    // letras piscando (+0,47 s a +0,77 s): a cada quadro algumas somem
    for (let f = 0; f < 9; f++) depois(150 + 470 + f * 33, () => letras.forEach((l) => l.classList.toggle("apagada", Math.random() < 0.28)));
    depois(150 + 800, () => { letras.forEach((l) => l.classList.remove("apagada")); sec.classList.add("luz-on"); });
    depois(150 + 1000, () => sec.classList.remove("luz-on"));
    depois(150 + 1300, () => sec.classList.add("luz-on"));
    depois(150 + 1400, () => sec.classList.remove("luz-on"));
    depois(150 + 1800, () => sec.classList.add("luz-on"));
    if (!ligadas) { ligadas = true; iniciarPts(); rafP = requestAnimationFrame(desenharPts); }
    deitar();
  };
  const sair = () => { limpar(); ligadas = false; cancelAnimationFrame(rafP); };
  if (H) sec.addEventListener("scroll", () => requestAnimationFrame(deitar), { passive: true });
  else {
    addEventListener("scroll", () => requestAnimationFrame(deitar), { passive: true });
    new IntersectionObserver(([e]) => (e.isIntersecting ? entrar() : sair()), { threshold: 0.25 }).observe(sec);
  }
  addEventListener("resize", () => { if (ligadas) iniciarPts(); deitar(); });
  deitar();
  return { entrar, sair };
}

// páginas internas: liga sozinho (na /novo o rodapé é uma das páginas, .pg, e quem chama é o site-novo.ts)
if (!$("#contato")?.classList.contains("pg")) contato();

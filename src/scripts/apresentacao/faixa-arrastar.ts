// Faixa das fotos das gestoras (tela "O time"): continua rolando sozinha, mas agora dá para
// arrastar com o mouse ou com o dedo, e rolar com o touchpad (dois dedos para os lados) ou a roda do mouse.
// Com o ponteiro em cima, ela para (como antes) e pode ser levada para qualquer lado; ao soltar, ela desliza
// um pouco e volta a rolar sozinha. Enquanto mexe na faixa, a apresentação não troca de tela.
const html = document.documentElement;

export function iniciarFaixasArrastaveis() {
  if (html.classList.contains("estatico")) return;
  const parada = matchMedia("(prefers-reduced-motion: reduce)").matches;
  document.querySelectorAll<HTMLElement>(".faixa-gestoras").forEach((faixa) => {
    const trilha = faixa.querySelector<HTMLElement>(".trilha");
    const tela = faixa.closest<HTMLElement>(".tela");
    if (!trilha || !tela) return;
    faixa.classList.add("arrastavel");

    const VELOCIDADE = 40; // segundos para rolar meia trilha (o mesmo da animação antiga)
    let x = 0, vel = 0, emCima = false, arrastando = false, ultimoX = 0, ultimoT = 0, antes = 0;
    const meia = () => trilha.scrollWidth / 2;
    // o palco é escalado: converte pixels da tela em pixels do palco
    const escala = () => faixa.getBoundingClientRect().width / (faixa.offsetWidth || 1) || 1;
    const aplicar = () => {
      const m = meia();
      if (m > 0) { x %= m; if (x > 0) x -= m; }
      trilha.style.transform = `translate3d(${x}px, 0, 0)`;
    };

    const quadro = (t: number) => {
      const dt = Math.min(0.05, (t - (antes || t)) / 1000);
      antes = t;
      if (tela.classList.contains("atual") && !arrastando) {
        if (Math.abs(vel) > 5) { x += vel * dt; vel *= Math.pow(0.04, dt); } // deslizar depois de soltar
        else { vel = 0; if (!emCima && !parada) x -= (meia() / VELOCIDADE) * dt; }
        aplicar();
      }
      requestAnimationFrame(quadro);
    };
    requestAnimationFrame(quadro);

    faixa.addEventListener("pointerenter", (e) => { if (e.pointerType === "mouse") emCima = true; });
    faixa.addEventListener("pointerleave", () => { emCima = false; });
    faixa.addEventListener("pointerdown", (e) => {
      if (e.button > 0) return;
      arrastando = true; vel = 0; ultimoX = e.clientX; ultimoT = e.timeStamp;
      faixa.setPointerCapture(e.pointerId);
      faixa.classList.add("arrastando");
    });
    faixa.addEventListener("pointermove", (e) => {
      if (!arrastando) return;
      const dx = (e.clientX - ultimoX) / escala();
      const dt = Math.max(1, e.timeStamp - ultimoT) / 1000;
      x += dx; vel = vel * 0.6 + (dx / dt) * 0.4;
      ultimoX = e.clientX; ultimoT = e.timeStamp;
      aplicar();
    });
    const soltar = (e: PointerEvent) => {
      if (!arrastando) return;
      arrastando = false;
      if (e.timeStamp - ultimoT > 120) vel = 0; // parou antes de soltar: não desliza
      faixa.classList.remove("arrastando");
    };
    faixa.addEventListener("pointerup", soltar);
    faixa.addEventListener("pointercancel", soltar);
    // touchpad (dois dedos para os lados) e roda do mouse: rolam a faixa e não trocam a tela
    faixa.addEventListener("wheel", (e) => {
      e.preventDefault();
      e.stopPropagation();
      const d = Math.abs(e.deltaX) > Math.abs(e.deltaY) ? e.deltaX : e.deltaY;
      x -= (d * (e.deltaMode === 1 ? 32 : 1)) / escala();
      vel = 0;
      aplicar();
    }, { passive: false });
  });
}

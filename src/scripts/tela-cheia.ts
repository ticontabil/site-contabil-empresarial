// Tela cheia forçada no celular e no tablet (todas as páginas do site).
// O navegador só deixa entrar em tela cheia a partir de um toque da pessoa. Por isso TODO toque pede a tela cheia
// de novo se ela não estiver ligada (quem sai pelo "voltar" ou pela barra do sistema volta no toque seguinte).
// Aparelho de toque = tela de toque de verdade (vale também para tablet com teclado ou caneta e Android em "modo computador").
// iPhone: o Safari não deixa nenhuma página ficar em tela cheia. Lá, o jeito é "Adicionar à Tela de Início" (site-novo.webmanifest).

export const ehAparelhoDeToque = () =>
  navigator.maxTouchPoints > 0 || matchMedia("(any-pointer: coarse)").matches || "ontouchstart" in window;

const doc = document as any;
export const estaEmTelaCheia = () => !!(doc.fullscreenElement || doc.webkitFullscreenElement);
const comoApp = () => matchMedia("(display-mode: fullscreen), (display-mode: standalone)").matches || (navigator as any).standalone === true;

export function pedirTelaCheia() {
  if (estaEmTelaCheia() || comoApp()) return;
  const el = document.documentElement as any;
  try { (el.requestFullscreen || el.webkitRequestFullscreen)?.call(el, { navigationUI: "hide" })?.catch?.(() => {}); } catch {}
}

/** Liga o pedido em todo toque. `pode` permite pausar (ex.: quem desligou de propósito pelos dois toques na logo). */
export function telaCheiaEmTodoToque(pode: () => boolean = () => true) {
  if (!ehAparelhoDeToque()) return;
  const pedir = () => { if (pode()) pedirTelaCheia(); };
  addEventListener("touchend", pedir, { passive: true });
  addEventListener("click", pedir);
  addEventListener("pointerup", (e) => { if (e.pointerType !== "mouse") pedir(); });
}

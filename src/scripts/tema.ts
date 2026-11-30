// Versão preta / branca (30/11/2026). Cada visita abre na preta; a escolha fica só nesta aba (sessionStorage),
// para valer ao navegar entre as páginas do site. As cores estão em site-branco.css (tudo dentro de .sn-branco);
// a logo troca pelo CSS. Aqui: o clique, a cor da barra do navegador e a animação em círculo a partir do botão.
const html = document.documentElement;
const botao = document.getElementById("sn-tema") as HTMLButtonElement | null;
const corBarra = document.querySelector<HTMLMetaElement>('meta[name="theme-color"]');

function marcar(branco: boolean) {
  if (corBarra) corBarra.content = branco ? "#ffffff" : "#000000";
  if (!botao) return;
  const txt = branco ? "Mudar para a versão preta" : "Mudar para a versão branca";
  botao.setAttribute("aria-pressed", String(branco));
  botao.setAttribute("aria-label", txt);
  botao.title = txt;
}
function aplicar(branco: boolean) {
  html.classList.toggle("sn-branco", branco);
  try { branco ? sessionStorage.setItem("sn-tema", "branco") : sessionStorage.removeItem("sn-tema"); } catch {}
  marcar(branco);
}
marcar(html.classList.contains("sn-branco"));
new Image().src = "/logo.png"; // a logo colorida já fica pronta, para a troca não piscar

botao?.addEventListener("click", () => {
  const branco = !html.classList.contains("sn-branco");
  const doc = document as Document & { startViewTransition?: (f: () => void) => { ready: Promise<void>; finished: Promise<void> } };
  if (!doc.startViewTransition || matchMedia("(prefers-reduced-motion: reduce)").matches) { aplicar(branco); return; }
  const r = botao.getBoundingClientRect();
  const x = r.left + r.width / 2, y = r.top + r.height / 2;
  const raio = Math.hypot(Math.max(x, innerWidth - x), Math.max(y, innerHeight - y));
  html.classList.add("sn-trocando-tema");
  const t = doc.startViewTransition(() => aplicar(branco));
  t.finished.finally(() => html.classList.remove("sn-trocando-tema"));
  t.ready.then(() => {
    html.animate({ clipPath: [`circle(0px at ${x}px ${y}px)`, `circle(${raio}px at ${x}px ${y}px)`] },
      { duration: 700, easing: "cubic-bezier(0.77, 0, 0.18, 1)", pseudoElement: "::view-transition-new(root)" });
  }).catch(() => {});
});

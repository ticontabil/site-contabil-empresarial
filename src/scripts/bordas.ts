// Degradês do topo e de baixo da tela (.sn-borda): cada um acompanha a cor da parte da página que está passando por ele.
// Vale em todas as páginas e nas duas versões:
//  - versão escura: fica cinza-claro sobre as seções claras (.sn-clara);
//  - versão branca: fica preto sobre as partes que continuam escuras (o rodapé com a luminária, .sn-contato).
// Quando o topo está sobre uma parte escura na versão branca, o html ganha .sn-topo-escuro (logo branca no lugar da colorida).
const $ = (s: string) => document.querySelector<HTMLElement>(s);
const $$ = (s: string) => [...document.querySelectorAll<HTMLElement>(s)];

const topo = $(".sn-borda.topo"), base = $(".sn-borda.base");
if (topo && base) {
  const html = document.documentElement;
  const claras = $$(".sn-clara");
  const escuras = $$(".sn-contato, [data-borda-escura]");
  const sobre = (lista: HTMLElement[], y: number) =>
    lista.some((c) => { const r = c.getBoundingClientRect(); return r.height > 0 && r.top <= y && r.bottom >= y; });
  const ver = () => {
    const branco = html.classList.contains("sn-branco");
    const lista = branco ? escuras : claras;
    const t = sobre(lista, 20), b = sobre(lista, innerHeight - 20);
    topo.classList.toggle("clara", !branco && t);
    base.classList.toggle("clara", !branco && b);
    topo.classList.toggle("escura", branco && t);
    base.classList.toggle("escura", branco && b);
    if (html.classList.contains("sn-topo-escuro") !== (branco && t)) html.classList.toggle("sn-topo-escuro", branco && t);
  };
  let pedido = 0;
  const agendar = () => { if (!pedido) pedido = requestAnimationFrame(() => { pedido = 0; ver(); }); };
  addEventListener("scroll", agendar, { passive: true });
  addEventListener("resize", agendar);
  // troca de versão (botão sol/lua) e o rodapé que "fica em pé" mexem no layout sem rolagem
  new MutationObserver(agendar).observe(html, { attributes: true, attributeFilter: ["class"] });
  setInterval(agendar, 600);
  ver();
}

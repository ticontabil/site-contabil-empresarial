import { lerPessoa, bemVindo } from "./pessoa.ts";
// Página de abertura (#inicio) que vem antes das telas (integração do RH).
// Enquanto ela está na frente, o html fica com .com-inicio e o motor (deck.ts) não anda.
// O clique em "Iniciar apresentação" (ou Enter, espaço, seta para a direita) entra em tela cheia,
// some com a abertura e avisa o motor com o evento "iniciar".
const html = document.documentElement;
const inicio = document.getElementById("inicio");

// nome de quem está chegando (configurado em /apresentacao/integracao-configurar)
{
  const p = lerPessoa();
  const saudacao = `Seja ${bemVindo(p)},`;
  const s = inicio?.querySelector("[data-saudacao]"), n = inicio?.querySelector("[data-nome]");
  if (s) s.textContent = p.nome ? saudacao : `Seja ${bemVindo(p)}`; // sem nome: "Seja bem-vindo ao time."
  if (n && p.nome) n.textContent = `${p.nome}.`;
  // capa: "Seja bem-vinda, Maria," no lugar de "Seja bem-vindo,"
  const forte = document.querySelector(".tela.capa .titulo strong");
  if (forte) forte.textContent = p.nome ? `Seja ${bemVindo(p)}, ${p.nome},` : saudacao;
  if (p.nome) document.title = `Integração · ${p.nome} · Contábil Empresarial`;
}

if (inicio) {
  if (html.classList.contains("estatico") || html.classList.contains("embutido")) {
    inicio.remove();
  } else {
    html.classList.add("com-inicio");
    const comecar = () => {
      if (inicio.classList.contains("saindo")) return;
      const el = html as any;
      try { (el.requestFullscreen || el.webkitRequestFullscreen)?.call(el)?.catch?.(() => {}); } catch {}
      inicio.classList.add("saindo");
      html.classList.remove("com-inicio");
      inicio.dispatchEvent(new CustomEvent("iniciar"));
      setTimeout(() => inicio.remove(), 1200);
    };
    inicio.querySelector("[data-iniciar]")?.addEventListener("click", comecar);
    // captura: chega antes do teclado do motor
    addEventListener("keydown", (e) => {
      if (!html.classList.contains("com-inicio")) return;
      if (e.ctrlKey || e.metaKey || e.altKey) return;
      if (["Enter", " ", "ArrowRight", "ArrowDown", "PageDown"].includes(e.key)) { e.preventDefault(); comecar(); }
      if (e.key !== "Tab") e.stopImmediatePropagation();
    }, true);
  }
}

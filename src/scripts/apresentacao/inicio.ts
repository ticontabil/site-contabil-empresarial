import { lerPessoa, salvarPessoa, bemVindo, type Pessoa } from "./pessoa.ts";
// Página de abertura (#inicio) da integração do RH, no único endereço /integracao.
// A Tathiana escreve o nome de quem está chegando e escolhe bem-vinda / bem-vindo; o título muda na hora.
// O play (ou Enter) salva o nome neste aparelho, entra em tela cheia, some com a abertura e avisa o motor
// com o evento "iniciar". Enquanto a abertura está na frente, o html fica com .com-inicio e o motor (deck.ts) não anda.
const html = document.documentElement;
const inicio = document.getElementById("inicio");
const form = inicio?.querySelector<HTMLFormElement>("[data-in-form]");
const campoNome = form?.elements.namedItem("nome") as HTMLInputElement | null;

const ler = (): Pessoa => ({
  nome: (campoNome?.value || "").trim().replace(/\s+/g, " ").slice(0, 40),
  tratamento: form?.querySelector<HTMLInputElement>("input[name=tratamento]:checked")?.value === "a" ? "a" : "o",
});

/** Escreve o nome na abertura e na capa. Sem nome: "Seja bem-vindo ao time." */
function aplicar(p: Pessoa) {
  const s = inicio?.querySelector("[data-saudacao]"), n = inicio?.querySelector("[data-nome]");
  if (s) s.textContent = p.nome ? `Seja ${bemVindo(p)},` : `Seja ${bemVindo(p)}`;
  if (n) n.textContent = p.nome ? `${p.nome}.` : "ao time.";
  // capa: "Seja bem-vinda, Maria," no lugar de "Seja bem-vindo,"
  const forte = document.querySelector(".tela.capa .titulo strong");
  if (forte) forte.textContent = p.nome ? `Seja ${bemVindo(p)}, ${p.nome},` : `Seja ${bemVindo(p)},`;
  document.title = p.nome ? `Integração · ${p.nome} · Contábil Empresarial` : "Integração · Contábil Empresarial";
}

// começa com o último nome usado neste aparelho
{
  const p = lerPessoa();
  if (campoNome) campoNome.value = p.nome;
  const r = form?.querySelector<HTMLInputElement>(`input[name=tratamento][value="${p.tratamento}"]`);
  if (r) r.checked = true;
  aplicar(p);
}

if (inicio) {
  if (html.classList.contains("estatico") || html.classList.contains("embutido")) {
    inicio.remove();
  } else {
    html.classList.add("com-inicio");
    form?.addEventListener("input", () => aplicar(ler()));
    const comecar = () => {
      if (inicio.classList.contains("saindo")) return;
      const p = ler();
      salvarPessoa(p);
      aplicar(p);
      (document.activeElement as HTMLElement | null)?.blur?.();
      const el = html as any;
      try { (el.requestFullscreen || el.webkitRequestFullscreen)?.call(el)?.catch?.(() => {}); } catch {}
      inicio.classList.add("saindo");
      html.classList.remove("com-inicio");
      inicio.dispatchEvent(new CustomEvent("iniciar"));
      setTimeout(() => inicio.remove(), 1200);
    };
    form?.addEventListener("submit", (e) => { e.preventDefault(); comecar(); });
    // captura: chega antes do teclado do motor. Escrevendo o nome, só o Enter dá o play (pelo submit).
    addEventListener("keydown", (e) => {
      if (!html.classList.contains("com-inicio")) return;
      if ((e.target as Element | null)?.closest?.("#papel-central")) return; // central do papel aberta: o teclado é dela
      const escrevendo = (e.target as Element | null)?.matches?.("input"); // no nome ou nas opções: as setas são do campo
      if (!escrevendo && !e.ctrlKey && !e.metaKey && !e.altKey && ["ArrowRight", "ArrowDown", "PageDown"].includes(e.key)) {
        e.preventDefault(); comecar();
      }
      if (e.key !== "Tab") e.stopImmediatePropagation();
    }, true);
  }
}

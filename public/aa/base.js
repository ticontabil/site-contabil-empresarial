/* Partes comuns do painel e do questionário: movimento do Portal do Cliente, tema, pedidos ao servidor e avisos. */
const $ = (s, r = document) => r.querySelector(s), $$ = (s, r = document) => [...r.querySelectorAll(s)];
const esc = (s) => String(s ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]);
const ICO = {
  check: '<path d="M5 12.5l4.5 4.5L19 7.5"/>', ir: '<path d="M9 5l7 7-7 7"/>', voltar: '<path d="M15 5l-7 7 7 7"/>', mais: '<path d="M12 5v14M5 12h14"/>', x: '<path d="M6 6l12 12M18 6L6 18"/>',
  link: '<path d="M10 14a4 4 0 005.7 0l3-3A4 4 0 0013 5.300l-1 1M14 10a4 4 0 00-5.700 0l-3 3A4 4 0 0011 18.700l1-1"/>', zap: '<path d="M4 20l1.300-4A8 8 0 118.500 19z"/><path d="M9 9.500c.5 2.500 2.500 4.500 5 5"/>',
  lapis: '<path d="M4 20l1-4L16 5l3 3L8 19z"/>', imprimir: '<path d="M7 9V4h10v5M7 17H4v-7h16v7h-3M7 14h10v6H7z"/>', sobe: '<path d="M6 14l6-6 6 6"/>', desce: '<path d="M6 10l6 6 6-6"/>',
  cadeado: '<rect x="5" y="11" width="14" height="9" rx="2.500"/><path d="M8 11V8a4 4 0 018 0v3"/>', relogio: '<circle cx="12" cy="12" r="8.500"/><path d="M12 7.500V12l3 2"/>', data: '<rect x="4" y="5.500" width="16" height="14.500" rx="3"/><path d="M4 10h16M8.500 3.500v4M15.500 3.500v4"/>',
};
const ico = (n) => `<svg class="ico" viewBox="0 0 24 24" aria-hidden="true">${ICO[n]}</svg>`;
const espera = (ms) => new Promise((r) => setTimeout(r, ms));
const menosMovimento = () => matchMedia("(prefers-reduced-motion: reduce)").matches;
async function emergir(l) {
  l = l.filter(Boolean); if (!l.length || menosMovimento()) return;
  l.forEach((e) => e.classList.add("plano"));
  await Promise.race([new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r))), espera(60)]);
  l.forEach((e, i) => { e.style.setProperty("--d", Math.min(i * 45, 420) + "ms"); e.classList.add("emergindo"); e.classList.remove("plano"); });
  await espera(1300); l.forEach((e) => { e.classList.remove("emergindo"); e.style.removeProperty("--d"); });
}
async function afundar(l) {
  if (!l.length || menosMovimento()) return;
  l.forEach((e, i) => { e.style.setProperty("--d", Math.min(i * 25, 200) + "ms"); e.classList.add("afundando"); });
  await espera(380 + Math.min(l.length * 25, 200));
}
function ligarTema(b) {
  const h = document.documentElement, marca = () => b.setAttribute("aria-checked", String(h.dataset.theme === "dark")); marca();
  b.onclick = () => {
    const troca = () => { h.dataset.theme = h.dataset.theme === "dark" ? "light" : "dark"; marca(); try { localStorage.setItem("aa-tema", h.dataset.theme); } catch {} };
    if (!document.startViewTransition || menosMovimento()) return troca();
    const r = b.getBoundingClientRect(); h.style.setProperty("--vt-x", r.left + r.width / 2 + "px"); h.style.setProperty("--vt-y", r.top + r.height / 2 + "px");
    h.classList.add("vt-tema"); document.startViewTransition(troca).finished.finally(() => h.classList.remove("vt-tema"));
  };
}
let avisoT; function aviso(t, erro) { $("#aviso")?.remove(); const d = document.createElement("div"); d.id = "aviso"; d.setAttribute("role", erro ? "alert" : "status"); if (erro) d.className = "erro"; d.textContent = t; document.body.append(d); clearTimeout(avisoT); avisoT = setTimeout(() => d.remove(), erro ? 6000 : 2600); }
async function api(q, corpo, vivo) {
  let r, d;
  try {
    r = await fetch("/api/autoavaliacao.php?acao=" + q, corpo === undefined ? {} : { method: "POST", headers: { "Content-Type": "application/json", "X-Requested-With": "fetch" }, body: JSON.stringify(corpo), keepalive: !!vivo });
    d = await r.json();
  } catch { throw Object.assign(new Error("Sem conexão com o servidor. Confira a internet e tente de novo."), { status: 0 }); }
  if (!r.ok) throw Object.assign(new Error(d.erro || "Algo falhou. Tente de novo."), { status: r.status });
  return d;
}
const dataBr = (d) => d ? d.slice(0, 10).split("-").reverse().join("/") : "";
const dataLonga = (d) => new Date(d + "T12:00:00").toLocaleDateString("pt-BR", { weekday: "long", day: "numeric", month: "long" });
const ESCALA = ["", "Preciso melhorar muito", "Preciso melhorar", "Dou conta", "Faço bem", "Faço muito bem"];

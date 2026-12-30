/* O.S., cartões de prazo, Sistema e o painel como app no celular. Usa as funções do central.js e do painel. */
Object.assign(ICO, {
  os: '<path d="M6.500 4h11A1.500 1.500 0 0119 5.500V20l-2.500-1.500L14 20l-2-1.500L10 20l-2.500-1.500L5 20V5.500A1.500 1.500 0 016.500 4zM9 8.500h6M9 12.500h6"/>', grade: '<rect x="4" y="4" width="6.500" height="6.500" rx="2"/><rect x="13.500" y="4" width="6.500" height="6.500" rx="2"/><rect x="4" y="13.500" width="6.500" height="6.500" rx="2"/><rect x="13.500" y="13.500" width="6.500" height="6.500" rx="2"/>',
  pausa: '<path d="M9 6v12M15 6v12"/>', toca: '<path d="M8 5.500l10 6.500-10 6.500z"/>', baixar: '<path d="M12 4v11M7.500 11l4.500 4.500 4.500-4.500M5 19.500h14"/>', fora: '<path d="M10 6H6.500A1.500 1.500 0 005 7.500v10A1.500 1.500 0 006.500 19h10a1.500 1.500 0 001.500-1.500V14M13.500 5H19v5.500M19 5l-8 8"/>', sair: '<path d="M10 4.500H6.500a2 2 0 00-2 2v11a2 2 0 002 2H10M14.500 8l4 4-4 4M18 12H9.500"/>',
});
/* os mesmos sistemas do /calendario: todo funcionário acessa */
const SISTEMAS = [["Ponto Aqui", "Bater o ponto", "https://pontoaqui.app.br/", "relogio"], ["Portal Interno", "Portal da equipe", "https://portal.contabilempresarial.com.br/", "casa"], ["Chamados", "Central de Solicitações", "https://chamados.contabilempresarial.com.br/", "prancheta"], ["Chat", "Chat da equipe", "https://chat.contabilempresarial.com.br/chat", "fala"]];
const linksSistema = () => SISTEMAS.map(([n, d, u, i]) => `<a class="op" href="${u}" target="_blank" rel="noopener">${ico(i)}<span><b>${n}</b><small>${d}</small></span>${ico("fora")}</a>`).join("");
function ligarSistema() {
  const b = $("#btnSis"), m = $("#menuSis"); m.innerHTML = linksSistema();
  m.addEventListener("beforetoggle", (e) => { const ab = e.newState === "open"; b.setAttribute("aria-expanded", ab); if (!ab) return; const r = b.getBoundingClientRect(); m.style.top = r.bottom + 10 + "px"; m.style.left = Math.max(12, Math.min(r.left, innerWidth - 312)) + "px"; });
  m.onclick = (e) => { if (e.target.closest("a")) m.hidePopover(); }; addEventListener("scroll", () => m.matches(":popover-open") && m.hidePopover(), { passive: true });
}

/* ---------- O.S. ---------- */
const EST = { aberta: "Abertas", andamento: "Em andamento", concluida: "Concluídas" };
const falta = (d) => { const n = difDias(I.hoje, d); return n < -1 ? `Venceu há ${-n} dias` : n === -1 ? "Venceu ontem" : n === 0 ? "É hoje" : n === 1 ? "É amanhã" : `Faltam ${n} dias`; };
const ordemOs = (a, b) => (a.prazo || "9999") < (b.prazo || "9999") ? -1 : (a.prazo || "9999") > (b.prazo || "9999") ? 1 : b.urgente - a.urgente || b.id - a.id;
function abrirOs(o = {}) {
  const F = janela(`<h2>${o.id ? "O.S. " + o.id : "Nova O.S."}</h2><div class="campo"><label for="ot">O que precisa ser feito</label><input id="ot" name="t" maxlength="140" value="${esc(o.titulo)}"></div><div class="campo"><label for="od">Detalhes</label><textarea id="od" name="de" rows="3" maxlength="5000">${esc(o.detalhe)}</textarea></div>
    <div class="dois"><div class="campo"><label for="oq">Quem faz</label><select id="oq" name="p">${opcoesGente(o.pessoa_id, "Eu mesma")}</select></div><div class="campo"><label for="oz">Prazo</label><input id="oz" name="z" type="date" value="${o.prazo || ""}"></div></div>
    ${o.id ? `<div class="campo"><label for="oe">Situação</label><select id="oe" name="e">${Object.entries({ aberta: "Aberta", andamento: "Em andamento", concluida: "Concluída" }).map(([k, t]) => `<option value="${k}" ${o.estado === k ? "selected" : ""}>${t}</option>`).join("")}</select></div>` : ""}
    <label class="linha"><input type="checkbox" name="u" ${o.urgente ? "checked" : ""}>É urgente</label><div id="oav">${campoAviso(o, "os")}</div>${botoes(o.id)}`,
    async (F) => { await api("os", { ...(o.id ? { id: o.id, estado: F.e.value } : {}), titulo: F.t.value, detalhe: F.de.value, pessoa_id: +F.p.value || null, prazo: F.z.value, urgente: F.u.checked, ...lerAviso(F, "os") }); aviso("O.S. salva"); });
  const z = () => { $("#oav").hidden = !F.z.value; }; F.z.oninput = z; z(); if (!o.id) $("#ot").focus();
  if (o.id) aoExcluir(F, "Excluir esta O.S.?", "os-excluir&id=" + o.id);
}
let filtroOs = "aberta";
function verOs() {
  return () => {
    tela.innerHTML = `<div class="titulo"><div><h1 tabindex="-1">O.S.</h1><p>Tudo o que tem prazo. Aparece também no calendário e nos avisos.</p></div><button class="btn" id="no">${ico("mais")}Nova O.S.</button></div><div class="linha" id="fo"></div><div class="notas-g" id="lo"></div>`;
    const pinta = () => {
      $("#fo").innerHTML = Object.entries(EST).map(([k, t]) => `<button type="button" class="chip" data-k="${k}" aria-pressed="${filtroOs === k}">${t} <small>${I.os.filter((o) => o.estado === k).length}</small></button>`).join("");
      $$("[data-k]").forEach((b) => b.onclick = () => { filtroOs = b.dataset.k; pinta(); emergir($$(".pap")); });
      const L = I.os.filter((o) => o.estado === filtroOs); if (filtroOs !== "concluida") L.sort(ordemOs);
      $("#lo").innerHTML = L.map((o) => { const fim = o.estado === "concluida", p = o.pessoa_id ? pess(o.pessoa_id) : null; return `<article class="pap os ${fim ? "feita" : ""}" data-o="${o.id}"><div class="topo"><span class="suave peq">O.S. ${o.id}</span>${o.urgente && !fim ? `<span class="urg">Urgente</span>` : ""}</div><button class="tx" title="Abrir"><b>${esc(o.titulo)}</b>${o.detalhe ? `\n${esc(o.detalhe)}` : ""}</button><div class="meta">${p ? `<span>${foto(p)}${esc(p.nome)}</span>` : ""}${fim ? `<span>${ico("check")}${dataBr(o.concluida_em)}</span>` : o.prazo ? `<span class="${o.prazo <= maisDias(I.hoje, 1) ? "ja" : ""}">${ico("relogio")}${falta(o.prazo)}${difDias(I.hoje, o.prazo) > 1 ? ", " + curta(o.prazo) : ""}</span>` : `<span>Sem prazo</span>`}</div><div class="linha">${o.estado === "aberta" ? `<button class="btn fantasma pequeno" data-e="andamento">${ico("toca")}Começar</button>` : ""}${fim ? `<button class="btn fantasma pequeno" data-e="aberta">${ico("voltar")}Reabrir</button>` : `<button class="btn fantasma pequeno" data-e="concluida">${ico("check")}Concluir</button>`}</div></article>`; }).join("") || `<p class="suave">${{ aberta: "Nenhuma O.S. aberta.", andamento: "Nenhuma em andamento.", concluida: "Nenhuma concluída ainda." }[filtroOs]}</p>`;
      $$("[data-o]").forEach((x) => { const o = I.os.find((y) => y.id === +x.dataset.o); $(".tx", x).onclick = () => abrirOs(o); $$("[data-e]", x).forEach((b) => b.onclick = tenta(async () => { Object.assign(o, await api("os", { id: o.id, estado: b.dataset.e })); await afundar([x]); pinta(); buscarAvisos(); aviso(o.estado === "concluida" ? "O.S. concluída" : o.estado === "andamento" ? "O.S. em andamento" : "O.S. reaberta"); })); });
    };
    $("#no").onclick = () => abrirOs(); pinta(); emergir($$(".pap"));
  };
}

/* ---------- cartões passando: o que está perto de vencer, do mais urgente para o menos ---------- */
function cartoes() {
  const H = I.hoje, ate = (n) => maisDias(H, n), L = [], bota = (d, t, s, i, abre, p) => L.push({ d, t, s, i, abre, p });
  I.os.forEach((o) => o.estado !== "concluida" && o.prazo && o.prazo <= ate(15) && bota(o.prazo, o.titulo, `O.S. ${o.id}${o.pessoa_id ? ", com " + pess(o.pessoa_id).nome : ""}${o.urgente ? ", urgente" : ""}`, "os", () => abrirOs(o), o.pessoa_id && pess(o.pessoa_id)));
  I.anotacoes.forEach((a) => a.dia && !a.feita && a.dia <= ate(7) && bota(a.dia, a.texto.split("\n")[0], "Lembrete seu", "sino", () => abrirAnotacao(a), a.pessoa_id && pess(a.pessoa_id)));
  I.conversas.forEach((c) => c.dia <= ate(10) && bota(c.dia, "Conversa com " + pess(c.pessoa_id).nome, "Feedback da autoavaliação", "fala", () => location.hash = "#/ficha/" + c.envio_id, pess(c.pessoa_id)));
  I.prazos.forEach((c) => c.dia <= ate(10) && bota(c.dia, c.texto, "Combinado com " + pess(c.pessoa_id).nome, "alvo", () => location.hash = "#/ficha/" + c.envio_id, pess(c.pessoa_id)));
  eventosVale().forEach((e) => e.dia >= H && e.dia <= ate(14) && bota(e.dia, nomeEv(e), [TIPOS[e.tipo][0] === "Outro" ? "Compromisso" : TIPOS[e.tipo][0], e.hora && "às " + e.hora].filter(Boolean).join(", "), TIPOS[e.tipo][1], () => abrirEvento(e), e.pessoa_id && pess(e.pessoa_id)));
  feriasVale().forEach((f) => { const p = pess(f.pessoa_id), v = maisDias(f.fim, 1); if (f.inicio >= H && f.inicio <= ate(30)) bota(f.inicio, p.nome + " sai de férias", f.confirmada ? `Volta em ${curta(v)}` : "Datas ainda a confirmar", "mala", () => abrirFerias(f), p); else if (f.inicio < H && v >= H && v <= ate(7)) bota(v, p.nome + " volta das férias", "", "mala", () => abrirFerias(f), p); });
  ativos().forEach((p) => { if (p.aniversario && proxNiv(p) <= ate(15)) bota(proxNiv(p), "Aniversário de " + p.nome, D0(proxNiv(p)).toLocaleDateString("pt-BR", { day: "numeric", month: "long" }), "bolo", () => location.hash = "#/calendario/" + proxNiv(p).slice(0, 7), p); });
  I.rodadas.forEach((r) => !r.fechada && r.responderam < r.total && r.prazo <= ate(10) && bota(r.prazo, `${plural(r.total - r.responderam, "pessoa ainda não respondeu", "pessoas ainda não responderam")}`, "Autoavaliação " + r.titulo, "prancheta", () => location.hash = "#/rodada/" + r.id));
  L.sort((a, b) => a.d < b.d ? -1 : a.d > b.d ? 1 : 0);
  /* sem prazo por perto, ajuda a preencher o que falta */
  if (L.length < 4) {
    const n = ativos().filter((p) => !p.aniversario).length, dica = (t, s, i, abre) => L.push({ t, s, i, abre });
    if (n) dica("Complete os aniversários", `${plural(n, "pessoa sem data", "pessoas sem data")}`, "bolo", () => location.hash = "#/equipe");
    if (!I.ferias.some((f) => f.fim >= H)) dica("Marque as férias da equipe", "O painel avisa antes de cada saída", "mala", () => location.hash = "#/ferias");
    if (!I.os.length) dica("Crie a primeira O.S.", "Com prazo, ela passa aqui e no calendário", "os", () => abrirOs());
    if (!I.rodadas.length) dica("Prepare a autoavaliação", "As perguntas já vêm prontas", "prancheta", () => location.hash = "#/nova");
  }
  return L;
}
let paradoPor = false;
function ligarCartoes(el) {
  const L = cartoes(); if (!L.length) return el.remove();
  el.innerHTML = `<div class="trem" tabindex="-1">${L.map((c, i) => `<button type="button" class="cartao ${c.d && c.d <= I.hoje ? "ja" : ""}" data-c="${i}">${c.p ? foto(c.p) : `<i class="bola">${ico(c.i)}</i>`}<span class="cx"><strong>${c.d ? falta(c.d) : "Para começar"}</strong><b>${esc(c.t)}</b>${c.s ? `<small>${esc(c.s)}</small>` : ""}</span></button>`).join("")}</div><div class="rodape"><span class="pts" aria-hidden="true">${L.map(() => "<i></i>").join("")}</span><button type="button" class="ctl" data-pp></button></div>`;
  const T = $(".trem", el), cs = $$(".cartao", el), pts = $$(".pts i", el), pp = $("[data-pp]", el); let i = 0, seguro = 0;
  cs.forEach((c) => c.onclick = () => L[+c.dataset.c].abre());
  const fim = () => T.scrollLeft + T.clientWidth >= T.scrollWidth - 4, passa = () => T.scrollWidth > T.clientWidth + 4;
  const marca = () => { i = cs.reduce((m, c, n) => Math.abs(c.offsetLeft - cs[0].offsetLeft - T.scrollLeft) < Math.abs(cs[m].offsetLeft - cs[0].offsetLeft - T.scrollLeft) ? n : m, 0); if (fim() && passa()) i = cs.length - 1; pts.forEach((p, n) => p.classList.toggle("on", n === i)); };
  const vai = () => { if (!T.isConnected) return clearInterval(rel); if (paradoPor || menosMovimento() || document.hidden || Date.now() < seguro || (matchMedia("(hover:hover)").matches && el.matches(":hover")) || $(":focus-visible", T) || $("#dlg").open || !passa()) return; const n = fim() ? 0 : i + 1; T.scrollTo({ left: cs[n].offsetLeft - cs[0].offsetLeft, behavior: "smooth" }); };
  const rel = setInterval(vai, 4500), botao = () => { pp.innerHTML = ico(paradoPor ? "toca" : "pausa"); pp.setAttribute("aria-label", paradoPor ? "Voltar a passar os cartões" : "Parar os cartões"); };
  pp.onclick = () => { paradoPor = !paradoPor; botao(); }; botao(); T.addEventListener("scroll", marca, { passive: true }); ["touchstart", "wheel"].forEach((x) => T.addEventListener(x, () => { seguro = Date.now() + 9000; }, { passive: true }));
  const cabe = () => { if (T.isConnected) $(".rodape", el).hidden = !passa(); }; new ResizeObserver(cabe).observe(T); marca();
}

/* ---------- celular: barra de baixo, instalar e avisos com o app fechado ---------- */
let pedirInstalar = null; const instalado = () => matchMedia("(display-mode: standalone)").matches || navigator.standalone === true;
const ehIphone = /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === "MacIntel" && navigator.maxTouchPoints > 1);
addEventListener("beforeinstallprompt", (e) => { e.preventDefault(); pedirInstalar = e; cartaoInstalar(); }); addEventListener("appinstalled", () => { pedirInstalar = null; $("#inst")?.remove(); aviso("Painel instalado"); });
async function instalar() {
  if (pedirInstalar) { const p = pedirInstalar; pedirInstalar = null; p.prompt(); await p.userChoice; $("#inst")?.remove(); return; }
  const d = $("#dlg"); if (d.open) d.close();
  d.innerHTML = `<form method="dialog"><h2>Instalar no celular</h2><ol class="passos">${ehIphone ? "<li>No Safari, toque no botão Compartilhar.</li><li>Escolha <b>Adicionar à Tela de Início</b>.</li><li>Toque em <b>Adicionar</b>.</li>" : "<li>Abra o menu do navegador, nos três pontinhos.</li><li>Toque em <b>Instalar aplicativo</b> ou <b>Adicionar à tela inicial</b>.</li><li>Confirme em <b>Instalar</b>.</li>"}</ol><p class="suave">O ícone do Painel Geral aparece junto dos outros aplicativos.</p><div class="pe-form"><button class="btn">Entendi</button></div></form>`; d.showModal();
}
/* convite na abertura, só no celular e até ela dispensar */
function cartaoInstalar() {
  const alvo = $(".inicio"); let nao; try { nao = localStorage.getItem("aa-sem-instalar"); } catch {}
  if (!alvo || $("#inst") || instalado() || nao || !matchMedia("(max-width:760px)").matches || !(pedirInstalar || ehIphone)) return;
  alvo.insertAdjacentHTML("beforebegin", `<section class="bloco inst" id="inst"><img src="/aa/icone-192.png" alt="" width="52" height="52"><div><b>Use como aplicativo</b><p class="suave peq">Abre direto da tela do celular.</p></div><button class="btn pequeno" data-sim>Instalar</button><button class="btn fantasma icone pequeno" data-nao aria-label="Agora não">${ico("x")}</button></section>`);
  $("#inst [data-sim]").onclick = instalar; $("#inst [data-nao]").onclick = () => { try { localStorage.setItem("aa-sem-instalar", "1"); } catch {} $("#inst").remove(); };
}
const podePush = () => "serviceWorker" in navigator && "PushManager" in window && podeNotificar && isSecureContext;
const swPronto = () => Promise.race([navigator.serviceWorker.ready, espera(8000).then(() => { throw new Error("O navegador não ligou as notificações. Recarregue a página e tente de novo."); })]);
async function ligarPush() {
  const r = await swPronto(); let s = await r.pushManager.getSubscription();
  if (!s) { const c = (await api("push-chave")).chave, b = atob(c.replace(/-/g, "+").replace(/_/g, "/")); s = await r.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: Uint8Array.from(b, (x) => x.charCodeAt(0)) }); }
  await api("push", s.toJSON());
}
if ("serviceWorker" in navigator && isSecureContext && location.pathname === "/") {
  navigator.serviceWorker.register("/painelgeral-sw.js").then(() => { if (podePush() && Notification.permission === "granted") ligarPush().catch(() => {}); }).catch(() => {});
  navigator.serviceWorker.addEventListener("message", (e) => { const h = e.data?.abrir; if (typeof h === "string" && h.startsWith("#/")) { if (location.hash === h) rota(); else location.hash = h; } });
}
/* ao sair, este aparelho deixa de receber os avisos */
async function sair() { try { await Promise.race([navigator.serviceWorker?.getRegistration().then(async (r) => (await r?.pushManager?.getSubscription())?.unsubscribe()), espera(1500)]); } catch {} $(".sair").submit(); }
function abrirMais() {
  const d = $("#dlg"), it = (h, i, t) => `<a class="op" href="${h}">${ico(i)}<span><b>${t}</b></span></a>`;
  d.innerHTML = `<form method="dialog" class="mais-f"><h2>Mais</h2><div class="ops">${it("#/ferias", "mala", "Férias")}${it("#/avaliacoes", "prancheta", "Avaliações")}${it("#/equipe", "gente", "Equipe")}</div><h3>Sistema</h3><div class="ops">${linksSistema()}</div><div class="ops">${instalado() ? "" : `<button type="button" class="op" data-inst>${ico("baixar")}<span><b>Instalar no celular</b></span></button>`}<button type="button" class="op" data-cfg>${ico("sino")}<span><b>Quando avisar</b></span></button><button type="button" class="op" data-sair>${ico("sair")}<span><b>Sair</b></span></button></div><button class="btn fantasma">Fechar</button></form>`;
  $$("a[href^='#']", d).forEach((a) => a.addEventListener("click", () => d.close())); if ($("[data-inst]", d)) $("[data-inst]", d).onclick = instalar; $("[data-cfg]", d).onclick = () => { d.close(); configAvisos(); }; $("[data-sair]", d).onclick = sair; d.showModal();
}
function ligarApp() {
  ligarSistema(); $("#bMais").onclick = abrirMais; $(".sair").onsubmit = (e) => { e.preventDefault(); sair(); };
  const m = $("meta[name=theme-color]"), cor = () => { m.content = document.documentElement.dataset.theme === "dark" ? "#23272E" : "#E9EDF2"; }; cor(); new MutationObserver(cor).observe(document.documentElement, { attributes: true, attributeFilter: ["data-theme"] });
}

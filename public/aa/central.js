/* Central da gestora: início, calendário, férias e anotações. Usa I (dados do servidor), foto(), rota() e tenta() do painel. */
Object.assign(ICO, {
  casa: '<path d="M4 11.500L12 4.500l8 7M6.500 9.800V19.500h11V9.800M10 19.500v-5h4v5"/>', prancheta: '<rect x="5" y="5" width="14" height="15.500" rx="2.500"/><path d="M9 3.500h6v3H9zM8.500 13l2.300 2.300 4.700-4.800"/>',
  bolo: '<path d="M4 20h16v-6.500a2.500 2.500 0 00-2.500-2.500h-11A2.500 2.500 0 004 13.500zM4 16c2 1.500 3.300-1 5.300 0s3.300 1 5.400 0 3.300 1 5.300 0M12 11V8M12 5.500v-.8"/>', mala: '<rect x="4" y="8" width="16" height="11.500" rx="2.500"/><path d="M9 8V5.500A1.500 1.500 0 0110.500 4h3A1.500 1.500 0 0115 5.500V8M9 12v4M15 12v4"/>',
  nota: '<path d="M6 4h12v11l-5 5H6zM13 20v-5h5M9 9h6M9 12.500h3"/>', fixa: '<path d="M9 4h6l-1 6 3 3H7l3-3zM12 13v7"/>', fala: '<path d="M5 5h14v10h-8l-4 4v-4H5z"/>', lixo: '<path d="M5 7h14M9 7V4.500h6V7M7 7l1 13h8l1-13"/>', alvo: '<circle cx="12" cy="12" r="8"/><path d="M8.500 12.200l2.500 2.500 4.500-5"/>', folga: '<circle cx="12" cy="12" r="4"/><path d="M12 3.500v2M12 18.500v2M3.500 12h2M18.500 12h2M6 6l1.400 1.400M16.600 16.600L18 18M18 6l-1.400 1.400M7.400 16.600L6 18"/>', gente: '<circle cx="9" cy="9" r="3"/><path d="M3.500 19c.5-3.500 2.500-5 5.500-5s5 1.500 5.500 5M15.500 6.300a3 3 0 010 5.400M17 14.300c2 .6 3.200 2.200 3.500 4.700"/>', livro: '<path d="M12 6.500C10 5 7 5 4.500 5.500v13C7 18 10 18 12 19.500c2-1.500 5-1.500 7.500-1v-13C17 5 14 5 12 6.500zM12 6.500v13"/>', engre: '<path d="M4 7h9M17 7h3M4 17h3M11 17h9"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="17" r="2"/>', sino: '<path d="M6 16.500V11a6 6 0 0112 0v5.500l1.500 1.500h-15zM10 20.500h4"/>',
});
const D0 = (s) => new Date(s + "T12:00:00"), iso = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`;
const maisDias = (s, n) => { const d = D0(s); d.setDate(d.getDate() + n); return iso(d); }, difDias = (a, b) => Math.round((D0(b) - D0(a)) / 864e5);
const curta = (s) => s.slice(8, 10) + "/" + s.slice(5, 7), pess = (id) => I.pessoas.find((p) => p.id === id) || { id, nome: "?", foto: "" };
const quando = (s) => { const n = difDias(I.hoje, s); return n === 0 ? "Hoje" : n === 1 ? "Amanhã" : n < 0 ? (n === -1 ? "Ontem" : curta(s)) : n < 7 ? D0(s).toLocaleDateString("pt-BR", { weekday: "long" }).replace("-feira", "") : curta(s); };
const plural = (n, a, b) => n + " " + (n === 1 ? a : b);
/* 29/02 em ano comum é lembrado em 28/02 */
const nivEm = (p, ano) => p.aniversario === "02-29" && new Date(ano, 1, 29).getMonth() !== 1 ? ano + "-02-28" : ano + "-" + p.aniversario;
const proxNiv = (p) => { const a = +I.hoje.slice(0, 4), x = nivEm(p, a); return x >= I.hoje ? x : nivEm(p, a + 1); };
const ativos = () => I.pessoas.filter((p) => p.ativo), feriasVale = () => I.ferias.filter((f) => pess(f.pessoa_id).ativo);
const opcoesGente = (sel, vazio) => `${vazio ? `<option value="">${vazio}</option>` : ""}${I.pessoas.filter((p) => p.ativo || p.id === sel).map((p) => `<option value="${p.id}" ${p.id === sel ? "selected" : ""}>${esc(p.nome)}</option>`).join("")}`;

function janela(html, salvar) {
  const d = $("#dlg"); d.innerHTML = `<form novalidate>${html}</form>`; const F = $("form", d);
  $("[data-cancela]", F).onclick = () => d.close();
  F.onsubmit = async (e) => { e.preventDefault(); const b = $("[data-salva]", F); if (b.disabled) return; b.disabled = true; try { await salvar(F); d.close(); rota(true); } catch (x) { b.disabled = false; aviso(x.message, true); d.append($("#aviso")); } };
  d.showModal(); return F;
}
const botoes = (exclui) => `<div class="pe-form">${exclui ? `<button type="button" class="btn fantasma icone" data-exclui aria-label="Excluir" style="margin-right:auto">${ico("lixo")}</button>` : ""}<button type="button" class="btn fantasma" data-cancela>Cancelar</button><button class="btn" data-salva>Salvar</button></div>`;
const aoExcluir = (F, pergunta, q) => { $("[data-exclui]", F).onclick = async () => { if (!confirm(pergunta)) return; try { await api(q, {}); $("#dlg").close(); aviso("Excluído"); rota(true); } catch (x) { aviso(x.message, true); $("#dlg").append($("#aviso")); } }; };

/* quando avisar: vazio = o combinado em "Avisos" para o tipo; -1 = sem aviso */
const DIAS = [[0, "No dia"], [1, "1 dia antes"], [2, "2 dias antes"], [3, "3 dias antes"], [7, "1 semana antes"], [15, "15 dias antes"], [30, "30 dias antes"], [-1, "Não avisar"]];
const nomeDias = (n) => DIAS.find(([d]) => d === n)?.[1] || n + " dias antes";
const opDias = (sel) => (sel !== null && !DIAS.some(([d]) => d === sel) ? [...DIAS, [sel, nomeDias(sel)]] : DIAS).map(([d, t]) => `<option value="${d}" ${d === sel ? "selected" : ""}>${t}</option>`).join("");
const campoAviso = (x, tipo) => { const p = I.avisosPadrao[tipo], ad = x.aviso_dias ?? null; return `<div class="dois"><div class="campo"><label for="avd">Avisar</label><select id="avd" name="avd"><option value="" ${ad === null ? "selected" : ""}>Padrão: ${nomeDias(p.dias).toLowerCase()}</option>${opDias(ad)}</select></div><div class="campo"><label for="avh">Horário do aviso</label><input id="avh" name="avh" type="time" value="${x.aviso_hora || p.hora}"></div></div>`; };
const lerAviso = (F, tipo) => ({ aviso_dias: F.avd.value === "" ? null : +F.avd.value, aviso_hora: F.avh.value && F.avh.value !== I.avisosPadrao[tipo].hora ? F.avh.value : null });

const TIPOS = { dayoff: ["Day off", "folga"], reuniao: ["Reunião", "gente"], treinamento: ["Treinamento", "livro"], compromisso: ["Outro", "data"] };
const nomeEv = (e) => e.tipo === "dayoff" ? "Day off de " + pess(e.pessoa_id).nome : e.titulo;
function abrirEvento(e = {}) {
  let tipo = e.tipo || "dayoff"; const av = () => tipo === "dayoff" ? "dayoff" : "evento";
  const F = janela(`<h2>${e.id ? "Editar marcação" : "Marcar no calendário"}</h2><div class="linha" role="group" aria-label="Tipo">${Object.entries(TIPOS).map(([k, [t, i]]) => `<button type="button" class="chip" data-t="${k}">${ico(i)}${t}</button>`).join("")}</div>
    <p class="suave peq" id="exp">Um dia livre da pessoa: ela não trabalha.</p><div class="campo" id="cti"><label for="et">O que é</label><input id="et" name="t" maxlength="120" value="${esc(e.titulo)}"></div>
    <div class="campo"><label for="ep">Quem</label><select id="ep" name="p">${opcoesGente(e.pessoa_id, "Escolha")}</select></div><div class="dois"><div class="campo"><label for="ed">Dia</label><input id="ed" name="d" type="date" value="${e.dia || ""}"></div><div class="campo" id="cho"><label for="eh">Horário</label><input id="eh" name="h" type="time" value="${e.hora || ""}"></div></div>
    <p id="mais" role="status" hidden style="color:var(--alerta);font-weight:600"></p><div id="cav">${campoAviso(e, av())}</div><div class="campo"><label for="eo">Observação</label><input id="eo" name="o" maxlength="200" value="${esc(e.obs)}"></div>${botoes(e.id)}`,
    async (F) => { await api("evento", { ...(e.id ? { id: e.id } : {}), tipo, titulo: F.t.value, pessoa_id: +F.p.value || null, dia: F.d.value, hora: F.h.value, obs: F.o.value, ...lerAviso(F, av()) }); aviso("Marcado"); });
  const pinta = () => { const off = tipo === "dayoff"; $$("[data-t]", F).forEach((b) => b.setAttribute("aria-pressed", b.dataset.t === tipo)); $("#exp").hidden = !off; $("#cti").hidden = $("#cho").hidden = off; F.p.options[0].text = off ? "Escolha" : "Ninguém em especial"; junto(); };
  const junto = () => { const j = tipo === "dayoff" && F.d.value ? foraEm(F.d.value).filter((x) => x.p.id !== +F.p.value) : []; $("#mais").hidden = !j.length; $("#mais").textContent = "Também fora nesse dia: " + j.map((x) => x.p.nome).join(", "); };
  $$("[data-t]", F).forEach((b) => b.onclick = () => { const antes = av(); tipo = b.dataset.t; if (av() !== antes) $("#cav").innerHTML = campoAviso({ aviso_dias: F.avd.value === "" ? null : +F.avd.value }, av()); pinta(); });
  F.addEventListener("input", junto); pinta(); if (e.id) aoExcluir(F, "Excluir esta marcação?", "evento-excluir&id=" + e.id);
}
/* quem não trabalha no dia: férias ou day off */
const eventosVale = () => I.eventos.filter((e) => !e.pessoa_id || pess(e.pessoa_id).ativo);
const foraEm = (s) => [...feriasVale().filter((f) => f.inicio <= s && f.fim >= s).map((f) => ({ p: pess(f.pessoa_id), f })), ...eventosVale().filter((e) => e.tipo === "dayoff" && e.dia === s).map((e) => ({ p: pess(e.pessoa_id), e }))];

/* ---------- avisos ---------- */
const AVT = { os: ["Prazo das O.S.", "os"], aniversario: ["Aniversários", "bolo"], ferias: ["Saída de férias", "mala"], dayoff: ["Day off", "folga"], evento: ["Reuniões, treinamentos e outros", "data"], conversa: ["Conversas de feedback", "fala"], combinado: ["Prazo dos combinados", "alvo"], anotacao: ["Lembretes das anotações", "sino"] };
const podeNotificar = "Notification" in window;
function pintaSino() { const b = $("#sino"), n = I.avisos.length; b.setAttribute("aria-label", n ? plural(n, "aviso", "avisos") : "Avisos"); $("i", b).hidden = !n; $("i", b).textContent = n > 99 ? "99+" : n; }
/* cada aviso toca uma vez neste navegador, enquanto a central estiver aberta */
function tocar() {
  let ja = []; try { ja = JSON.parse(localStorage.getItem("aa-tocados") || "[]"); } catch {}
  const novos = I.avisos.filter((a) => !ja.includes(a.chave)); if (!novos.length) return;
  if (podeNotificar && Notification.permission === "granted") { try { novos.slice(0, 4).forEach((a) => { const n = new Notification(a.texto, { body: `${quando(a.dia)}${a.hora ? ", às " + a.hora : ""}`, icon: "/aa/icone-192.png", tag: a.chave }); n.onclick = () => { focus(); abrirAvisos(); n.close(); }; }); } catch {} } else return;
  try { localStorage.setItem("aa-tocados", JSON.stringify([...ja, ...novos.map((a) => a.chave)].slice(-400))); } catch {}
}
async function buscarAvisos() { try { const l = await api("avisos"); if (!I) return; I.avisos = l; pintaSino(); tocar(); } catch {} }
setInterval(buscarAvisos, 60000);
function abrirDe(a) {
  if (a.tipo === "os") return abrirOs(I.os.find((x) => x.id === a.id));
  if (a.tipo === "ferias") return abrirFerias(I.ferias.find((x) => x.id === a.id)); if (a.tipo === "anotacao") return abrirAnotacao(I.anotacoes.find((x) => x.id === a.id));
  if (a.tipo === "dayoff" || a.tipo === "evento") return abrirEvento(I.eventos.find((x) => x.id === a.id)); location.hash = a.tipo === "conversa" ? "#/ficha/" + a.id : "#/calendario/" + a.dia.slice(0, 7);
}
function abrirAvisos() {
  const d = $("#dlg"), pede = podeNotificar && Notification.permission === "default";
  const pinta = () => {
    d.innerHTML = `<form method="dialog"><div class="linha"><h2>Avisos</h2><button type="button" class="btn fantasma icone pequeno fim" id="cfg" aria-label="Escolher quando avisar" title="Escolher quando avisar">${ico("engre")}</button></div>
      <div>${I.avisos.map((a, i) => `<div class="ev"><i class="bola">${ico(AVT[a.tipo][1])}</i><div><button type="button" class="tx-l" data-ab="${i}"><b>${esc(a.texto)}</b></button><span>${quando(a.dia)}${a.hora ? ", às " + a.hora : ""}</span></div><button type="button" class="btn fantasma icone pequeno" data-ok="${i}" aria-label="Dispensar: ${esc(a.texto)}" title="Dispensar">${ico("check")}</button></div>`).join("") || `<p class="suave">Nenhum aviso agora.</p>`}</div>
      ${pede ? `<button type="button" class="btn fantasma" id="lig">${ico("sino")}Receber também como notificação</button>` : !podeNotificar && ehIphone && !instalado() ? `<p class="peq suave">Para receber notificações no iPhone, instale o painel: menu Mais, Instalar no celular.</p>` : podeNotificar && Notification.permission === "denied" ? `<p class="peq suave">As notificações estão bloqueadas neste navegador. Libere no cadeado ao lado do endereço.</p>` : ""}
      <div class="pe-form">${I.avisos.length > 1 ? `<button type="button" class="btn fantasma" id="td">Dispensar todos</button>` : ""}<button class="btn">Fechar</button></div></form>`;
    const ver = async (l) => { try { await api("aviso-visto", { chaves: l.map((a) => a.chave) }); I.avisos = I.avisos.filter((a) => !l.includes(a)); pintaSino(); pinta(); } catch (x) { aviso(x.message, true); d.append($("#aviso")); } };
    $$("[data-ok]", d).forEach((b) => b.onclick = () => ver([I.avisos[+b.dataset.ok]])); $$("[data-ab]", d).forEach((b) => b.onclick = () => { const a = I.avisos[+b.dataset.ab]; d.close(); abrirDe(a); });
    if ($("#td")) $("#td").onclick = () => ver([...I.avisos]); if ($("#lig")) $("#lig").onclick = async () => { if (await Notification.requestPermission() === "granted" && podePush()) await ligarPush().catch((x) => aviso(x.message, true)); tocar(); d.close(); abrirAvisos(); }; $("#cfg").onclick = () => { d.close(); configAvisos(); };
  };
  pinta(); d.showModal();
}
function configAvisos() {
  janela(`<h2>Quando avisar</h2><p class="suave peq">Vale para tudo do mesmo tipo. Em O.S., férias, marcações e anotações você também pode escolher um aviso só daquela data.</p>${Object.entries(AVT).map(([k, [t, i]]) => `<div class="cfg"><span>${ico(i)}${t}</span><select name="d-${k}" aria-label="${t}: quando avisar">${opDias(I.avisosPadrao[k].dias)}</select><input type="time" name="h-${k}" value="${I.avisosPadrao[k].hora}" aria-label="${t}: horário"></div>`).join("")}${botoes()}`,
    async (F) => { await api("avisos-padrao", Object.fromEntries(Object.keys(AVT).map((k) => [k, { dias: +F["d-" + k].value, hora: F["h-" + k].value }]))); aviso("Avisos salvos"); });
}

/* quem mais está fora entre duas datas */
const juntos = (ini, fim, menos) => feriasVale().filter((f) => f.pessoa_id !== menos && f.inicio <= fim && f.fim >= ini);
function abrirFerias(f = {}) {
  const dias0 = f.id ? difDias(f.inicio, f.fim) + 1 : 30;
  if (!ativos().length) return aviso("Cadastre a equipe primeiro.", true);
  const F = janela(`<h2>${f.id ? "Editar férias" : "Marcar férias"}</h2><div class="campo"><label for="fp">Quem</label><select id="fp" name="p">${opcoesGente(f.pessoa_id)}</select></div>
    <div class="dois"><div class="campo"><label for="fi">Primeiro dia</label><input id="fi" name="i" type="date" value="${f.inicio || ""}"></div><div class="campo"><label for="fd">Quantos dias</label><input id="fd" name="d" type="number" min="1" max="60" inputmode="numeric" value="${dias0}"></div></div>
    <div class="linha">${[10, 14, 15, 20, 30].map((n) => `<button type="button" class="chip" data-d="${n}">${n}</button>`).join("")}</div><p id="volta" class="suave" role="status"></p>
    <label class="linha"><input type="checkbox" name="c" ${f.confirmada ? "checked" : ""}>Datas confirmadas</label><div class="campo"><label for="fo2">Observação</label><input id="fo2" name="o" maxlength="200" value="${esc(f.obs)}" placeholder="Quem cobre, o que deixar pronto"></div>${campoAviso(f, "ferias")}${botoes(f.id)}`,
    async (F) => { await api("ferias", { ...(f.id ? { id: f.id } : {}), pessoa_id: +F.p.value, inicio: F.i.value, dias: Math.trunc(+F.d.value) || 0, confirmada: F.c.checked, obs: F.o.value, ...lerAviso(F, "ferias") }); aviso("Férias salvas"); });
  const conta = () => { const n = Math.trunc(+F.d.value); $$("[data-d]", F).forEach((b) => b.setAttribute("aria-pressed", +b.dataset.d === n)); if (!F.i.value || !(n > 0 && n <= 60)) return $("#volta").textContent = "Escolha o primeiro dia para ver a volta.";
    const fim = maisDias(F.i.value, n - 1), j = juntos(F.i.value, fim, +F.p.value); $("#volta").innerHTML = `Último dia ${dataBr(fim)}. Volta em <b>${esc(dataLonga(maisDias(fim, 1)))}</b>.${j.length ? `<br><b style="color:var(--alerta)">Também de férias: ${j.map((x) => `${esc(pess(x.pessoa_id).nome)} (${curta(x.inicio)} a ${curta(x.fim)})`).join(", ")}</b>` : ""}`; };
  F.addEventListener("input", conta); $$("[data-d]", F).forEach((b) => b.onclick = () => { F.d.value = b.dataset.d; conta(); }); conta();
  if (f.id) aoExcluir(F, "Excluir estas férias?", "ferias-excluir&id=" + f.id);
}
function abrirAnotacao(a = {}) {
  const F = janela(`<h2>${a.id ? "Editar anotação" : "Nova anotação"}</h2><div class="campo"><label for="at">Anotação</label><textarea id="at" name="t" rows="6" maxlength="10000">${esc(a.texto)}</textarea></div><div class="dois"><div class="campo"><label for="ap">Sobre quem</label><select id="ap" name="p">${opcoesGente(a.pessoa_id, "Ninguém em especial")}</select></div><div class="campo"><label for="ad">Lembrar em</label><input id="ad" name="d" type="date" value="${a.dia || ""}"></div></div><div id="aav">${campoAviso(a, "anotacao")}</div>${botoes(a.id)}`,
    async (F) => { await api("anotacao", { ...(a.id ? { id: a.id } : {}), texto: F.t.value, pessoa_id: +F.p.value || null, dia: F.d.value, ...lerAviso(F, "anotacao") }); aviso("Anotação salva"); });
  const temDia = () => { $("#aav").hidden = !F.d.value; }; F.d.oninput = temDia; temDia();
  $("#at").focus(); if (a.id) aoExcluir(F, "Excluir esta anotação?", "anotacao-excluir&id=" + a.id);
}

/* tudo o que acontece num dia; as férias entram na saída e na volta */
function doDia(s) {
  const a = +s.slice(0, 4), v = [];
  ativos().forEach((p) => p.aniversario && nivEm(p, a) === s && v.push({ i: "bolo", t: "Aniversário de " + p.nome, c: p.nome, p, h: "#/equipe" }));
  feriasVale().forEach((f) => { const p = pess(f.pessoa_id); if (f.inicio === s) v.push({ i: "mala", t: p.nome + " sai de férias", c: p.nome + " sai", p, f }); if (maisDias(f.fim, 1) === s) v.push({ i: "mala", t: p.nome + " volta das férias", c: p.nome + " volta", p, f }); });
  eventosVale().forEach((e) => e.dia === s && v.push({ i: TIPOS[e.tipo][1], t: (e.hora ? e.hora + " " : "") + nomeEv(e), c: e.tipo === "dayoff" ? pess(e.pessoa_id).nome + " off" : (e.hora ? e.hora + " " : "") + e.titulo, p: e.pessoa_id ? pess(e.pessoa_id) : null, e, x: e.obs }));
  I.os.forEach((o) => o.prazo === s && o.estado !== "concluida" && v.push({ i: "os", t: `O.S. ${o.id}: ${o.titulo}`, c: o.titulo, o, p: o.pessoa_id ? pess(o.pessoa_id) : null }));
  I.conversas.forEach((x) => x.dia === s && v.push({ i: "fala", t: "Conversa de feedback com " + pess(x.pessoa_id).nome, c: pess(x.pessoa_id).nome, p: pess(x.pessoa_id), h: "#/ficha/" + x.envio_id }));
  I.prazos.forEach((x) => x.dia === s && v.push({ i: "alvo", t: `${pess(x.pessoa_id).nome}: ${x.texto}`, c: x.texto, p: pess(x.pessoa_id), h: "#/ficha/" + x.envio_id }));
  I.anotacoes.forEach((x) => x.dia === s && !x.feita && v.push({ i: "sino", t: x.texto.split("\n")[0], c: x.texto.split("\n")[0], a: x, p: x.pessoa_id ? pess(x.pessoa_id) : null }));
  return v;
}
const linhaEv = (e, s, extra = "") => { const dentro = `${e.p ? foto(e.p) : `<i class="bola">${ico(e.i)}</i>`}<div><b>${esc(e.t)}</b>${extra ? `<span>${esc(extra)}</span>` : ""}</div>${s ? `<span class="quando ${s <= I.hoje ? "ja" : ""}">${quando(s)}</span>` : ""}`;
  return e.h ? `<a class="ev" href="${e.h}">${dentro}</a>` : `<button type="button" class="ev" ${e.f ? `data-fer="${e.f.id}"` : e.e ? `data-eve="${e.e.id}"` : e.o ? `data-ord="${e.o.id}"` : `data-ano="${e.a.id}"`}>${dentro}</button>`; };
const ligaEv = (r) => { $$("[data-fer]", r).forEach((b) => b.onclick = () => { $("#dlg").close(); abrirFerias(I.ferias.find((f) => f.id === +b.dataset.fer)); }); $$("[data-eve]", r).forEach((b) => b.onclick = () => { $("#dlg").close(); abrirEvento(I.eventos.find((e) => e.id === +b.dataset.eve)); }); $$("[data-ano]", r).forEach((b) => b.onclick = () => { $("#dlg").close(); abrirAnotacao(I.anotacoes.find((a) => a.id === +b.dataset.ano)); }); $$("[data-ord]", r).forEach((b) => b.onclick = () => { $("#dlg").close(); abrirOs(I.os.find((o) => o.id === +b.dataset.ord)); }); $$("a.ev", r).forEach((a) => a.addEventListener("click", () => $("#dlg").open && $("#dlg").close())); };

function verInicio() {
  return () => {
    const H = I.hoje, ate = maisDias(H, 14), vazio = (t) => `<p class="suave">${t}</p>`;
    /* precisa de atenção: lembretes e prazos vencidos ou de hoje, e o que vem nos próximos 14 dias */
    const lemb = I.anotacoes.filter((a) => a.dia && !a.feita && a.dia <= ate).map((a) => [a.dia, { t: a.texto.split("\n")[0], i: "sino", a, p: a.pessoa_id ? pess(a.pessoa_id) : null }, "Lembrete"]);
    const conv = I.conversas.filter((c) => c.dia <= ate).map((c) => [c.dia, { t: pess(c.pessoa_id).nome, p: pess(c.pessoa_id), h: "#/ficha/" + c.envio_id }, "Conversa de feedback"]);
    const pra = I.prazos.filter((c) => c.dia <= ate).map((c) => [c.dia, { t: c.texto, p: pess(c.pessoa_id), h: "#/ficha/" + c.envio_id }, "Combinado com " + pess(c.pessoa_id).nome]);
    const mar = eventosVale().filter((e) => e.dia >= H && e.dia <= ate).map((e) => [e.dia, { t: nomeEv(e), i: TIPOS[e.tipo][1], e, p: e.pessoa_id ? pess(e.pessoa_id) : null }, [TIPOS[e.tipo][0] === "Outro" ? "Compromisso" : TIPOS[e.tipo][0], e.hora].filter(Boolean).join(", às ")]);
    const ord = I.os.filter((o) => o.estado !== "concluida" && o.prazo && o.prazo <= ate).map((o) => [o.prazo, { t: o.titulo, i: "os", o, p: o.pessoa_id ? pess(o.pessoa_id) : null }, `O.S. ${o.id}${o.pessoa_id ? ", com " + pess(o.pessoa_id).nome : ""}`]);
    const ag = [...ord, ...mar, ...lemb, ...conv, ...pra].sort((a, b) => a[0] < b[0] ? -1 : 1);
    const fora = feriasVale().filter((f) => f.inicio <= H && f.fim >= H), vem = feriasVale().filter((f) => f.inicio > H && f.inicio <= maisDias(H, 60)), niv = ativos().filter((p) => p.aniversario).map((p) => [proxNiv(p), p]).sort((a, b) => a[0] < b[0] ? -1 : 1).filter(([d], i) => d <= maisDias(H, 45) || i < 3), sem = ativos().filter((p) => !p.aniversario).length;
    const r = I.rodadas.find((x) => !x.fechada), hora = new Date().getHours();
    tela.innerHTML = `<div class="abre"><div class="retrato">${I.gestoraFoto ? `<img src="/equipe/fotos/${esc(I.gestoraFoto)}" alt="Foto de ${esc(I.gestora)}" onerror="this.outerHTML='<span>${esc(I.gestora[0])}</span>'">` : `<span>${esc(I.gestora[0])}</span>`}</div><section class="cartoes" aria-label="Perto de vencer"></section><div class="titulo saudacao"><div><h1 tabindex="-1">${hora < 12 ? "Bom dia" : hora < 18 ? "Boa tarde" : "Boa noite"}, ${esc(I.gestora)}</h1><p>${esc(dataLonga(H).replace(/^./, (c) => c.toUpperCase()))}</p></div><button class="btn fantasma" id="nf">${ico("mala")}Marcar férias</button><button class="btn fantasma" id="ne">${ico("data")}Marcar data</button><button class="btn" id="na">${ico("mais")}Anotar</button></div></div>
      <div class="inicio"><section class="bloco"><h2 class="ti">${ico("sino")}Para você cuidar</h2>${ag.map(([d, e, x]) => linhaEv(e, d, x)).join("") || vazio("Nada marcado para os próximos 14 dias.")}</section>
      <section class="bloco"><div class="linha"><h2 class="ti">${ico("mala")}Férias</h2><a class="btn fantasma pequeno fim" href="#/ferias">Ver o ano</a></div>${fora.map((f) => linhaEv({ t: pess(f.pessoa_id).nome, p: pess(f.pessoa_id), f }, "", `De férias agora. Volta ${quando(maisDias(f.fim, 1)).toLowerCase()}`)).join("")}${vem.map((f) => linhaEv({ t: pess(f.pessoa_id).nome, p: pess(f.pessoa_id), f }, f.inicio, `${plural(difDias(f.inicio, f.fim) + 1, "dia", "dias")}, até ${curta(f.fim)}${f.confirmada ? "" : ", a confirmar"}`)).join("") || (fora.length ? "" : vazio("Ninguém de férias nos próximos 60 dias."))}</section>
      <section class="bloco"><h2 class="ti">${ico("bolo")}Aniversários</h2>${niv.map(([d, p]) => linhaEv({ t: p.nome, p, h: "#/calendario/" + d.slice(0, 7) }, d, `${D0(d).toLocaleDateString("pt-BR", { day: "numeric", month: "long" })}`)).join("")}${sem ? `<p class="suave" style="margin-top:8px">${plural(sem, "pessoa ainda está sem data", "pessoas ainda estão sem data")}. <a href="#/equipe" style="color:var(--acento-t);font-weight:600">Preencher na Equipe</a></p>` : niv.length ? "" : vazio("Cadastre a equipe para ver os aniversários.")}</section>
      <section class="bloco"><div class="linha"><h2 class="ti">${ico("prancheta")}Autoavaliação</h2><a class="btn fantasma pequeno fim" href="${r ? "#/rodada/" + r.id : I.rodadas.length ? "#/avaliacoes" : "#/nova"}">${I.rodadas.length ? "Abrir" : "Criar"}</a></div>${r ? `<p>${esc(r.titulo)}, até ${curta(r.prazo)}</p><div class="linha"><b>${r.responderam} de ${r.total} responderam</b><div class="barra">${r.responderam ? `<i style="width:${100 * r.responderam / r.total}%"></i>` : ""}</div></div>` : vazio("Nenhuma em andamento.")}</section></div>`;
    $("#ne").onclick = () => abrirEvento(); $("#nf").onclick = () => abrirFerias(); $("#na").onclick = () => abrirAnotacao(); ligaEv(tela); ligarCartoes($(".cartoes")); cartaoInstalar(); emergir([$(".retrato"), ...$$(".cartao").slice(0, 4), ...$$(".bloco")]);
  };
}

function verCalendario(_, bruto) {
  return () => {
    const m = /^\d{4}-(0[1-9]|1[0-2])$/.test(bruto || "") ? bruto : I.hoje.slice(0, 7), [a, mm] = m.split("-").map(Number), n = new Date(a, mm, 0).getDate(), ini = new Date(a, mm - 1, 1).getDay(), vizinho = (d) => iso(new Date(a, mm - 1 + d, 1, 12)).slice(0, 7), dias = [...Array(n)].map((_, i) => `${m}-${String(i + 1).padStart(2, "0")}`);
    const nome = D0(m + "-01").toLocaleDateString("pt-BR", { month: "long", year: "numeric" }).replace(" de ", " ");
    const cel = (s) => { const ev = doDia(s), fora = foraEm(s);
      return `<button class="dia ${ev.length ? "tem" : ""} ${s === I.hoje ? "hoje" : ""}" data-s="${s}" aria-label="${esc(dataLonga(s))}${ev.length ? ": " + esc(ev.map((e) => e.t).join("; ")) : ""}${fora.length ? ". Fora: " + esc(fora.map((f) => f.p.nome).join(", ")) : ""}"><span class="n">${+s.slice(8)}</span>${ev.slice(0, 3).map((e) => `<span class="e" title="${esc(e.t)}">${ico(e.i)}<span>${esc(e.c)}</span></span>`).join("")}${ev.length > 3 ? `<span class="suave">mais ${ev.length - 3}</span>` : ""}${fora.length ? `<span class="longe">${fora.slice(0, 5).map((f) => foto(f.p)).join("")}</span>` : ""}</button>`; };
    tela.innerHTML = `<div class="titulo"><div><h1 tabindex="-1">${nome[0].toUpperCase() + nome.slice(1)}</h1></div>${m !== I.hoje.slice(0, 7) ? `<a class="btn fantasma" href="#/calendario">Hoje</a>` : ""}<a class="btn fantasma icone" href="#/calendario/${vizinho(-1)}" aria-label="Mês anterior">${ico("voltar")}</a><a class="btn fantasma icone" href="#/calendario/${vizinho(1)}" aria-label="Próximo mês">${ico("ir")}</a><button class="btn" id="ne">${ico("mais")}Marcar</button></div>
      <div class="leg"><span>${ico("bolo")}Aniversário</span><span>${ico("mala")}Férias</span><span>${ico("folga")}Day off</span><span>${ico("gente")}Reunião</span><span>${ico("livro")}Treinamento</span><span>${ico("data")}Outro</span><span>${ico("os")}O.S.</span><span>${ico("fala")}Conversa</span><span>${ico("alvo")}Combinado</span><span>${ico("sino")}Lembrete</span></div>
      <section class="bloco"><div class="mes">${["Dom", "Seg", "Ter", "Qua", "Qui", "Sex", "Sáb"].map((d) => `<span class="sem">${d}</span>`).join("")}${"<span></span>".repeat(ini)}${dias.map(cel).join("")}</div></section>
      <section class="bloco agenda"><h2>Neste mês</h2>${dias.flatMap((s) => doDia(s).map((e) => linhaEv(e, "", curta(s)))).join("") || `<p class="suave">Nada marcado.</p>`}</section>`;
    ligaEv($(".agenda")); $("#ne").onclick = () => abrirEvento();
    $$(".dia").forEach((b) => b.onclick = () => { const s = b.dataset.s, ev = doDia(s), fora = feriasVale().filter((f) => f.inicio < s && f.fim >= s), d = $("#dlg");
      d.innerHTML = `<form method="dialog"><h2>${esc(dataLonga(s).replace(/^./, (c) => c.toUpperCase()))}</h2><div>${ev.map((e) => linhaEv(e, "")).join("")}${fora.map((f) => linhaEv({ t: pess(f.pessoa_id).nome, p: pess(f.pessoa_id), f }, "", "De férias até " + curta(f.fim))).join("")}${ev.length + fora.length ? "" : `<p class="suave">Nada marcado neste dia.</p>`}</div><div class="linha"><button type="button" class="btn" id="de">${ico("mais")}Marcar</button><button type="button" class="btn fantasma" id="df">${ico("mala")}Férias</button><button type="button" class="btn fantasma" id="dl">${ico("sino")}Lembrete</button><button type="button" class="btn fantasma" id="dor">${ico("os")}O.S.</button><button class="btn fantasma fim">Fechar</button></div></form>`;
      ligaEv(d); $("#de").onclick = () => { d.close(); abrirEvento({ dia: s }); }; $("#dor").onclick = () => { d.close(); abrirOs({ prazo: s }); }; $("#dl").onclick = () => { d.close(); abrirAnotacao({ dia: s }); }; $("#df").onclick = () => { d.close(); abrirFerias({ inicio: s }); }; d.showModal(); });
    emergir($$(".bloco"));
  };
}

function verFerias(_, bruto) {
  return () => {
    const a = /^20\d\d$/.test(bruto || "") ? +bruto : +I.hoje.slice(0, 4), i0 = a + "-01-01", fz = a + "-12-31", tot = difDias(i0, fz) + 1, noAno = feriasVale().filter((f) => f.inicio <= fz && f.fim >= i0), pos = (s) => 100 * difDias(i0, s) / tot;
    const pares = []; noAno.forEach((f, i) => noAno.slice(i + 1).forEach((g) => { const x = f.inicio > g.inicio ? f.inicio : g.inicio, y = f.fim < g.fim ? f.fim : g.fim; if (x <= y && y >= I.hoje && f.pessoa_id !== g.pessoa_id) pares.push(`${pess(f.pessoa_id).nome} e ${pess(g.pessoa_id).nome}: ${x === y ? "em " + curta(x) : `de ${curta(x)} a ${curta(y)}`}`); }));
    tela.innerHTML = `<div class="titulo"><div><h1 tabindex="-1">Férias de ${a}</h1></div><a class="btn fantasma icone" href="#/ferias/${a - 1}" aria-label="Ano anterior">${ico("voltar")}</a><a class="btn fantasma icone" href="#/ferias/${a + 1}" aria-label="Próximo ano">${ico("ir")}</a><button class="btn" id="nf">${ico("mais")}Marcar férias</button></div>
      ${pares.length ? `<section class="bloco junto">${ico("sino")}<div>Fora ao mesmo tempo<ul>${pares.map((p) => `<li>${esc(p)}</li>`).join("")}</ul></div></section>` : ""}
      <section class="bloco ano">${ativos().length ? `<div class="cabm"><span></span><div class="ms">${["Jan", "Fev", "Mar", "Abr", "Mai", "Jun", "Jul", "Ago", "Set", "Out", "Nov", "Dez"].map((x) => `<span>${x}</span>`).join("")}</div><span></span></div>` : `<p class="suave">Cadastre a equipe na página Equipe.</p>`}${ativos().map((p) => { const L = noAno.filter((f) => f.pessoa_id === p.id), d = L.reduce((s, f) => s + difDias(f.inicio < i0 ? i0 : f.inicio, f.fim > fz ? fz : f.fim) + 1, 0);
        return `<div class="lin"><div class="quem">${foto(p)}<span>${esc(p.nome)}</span></div><div class="trilha">${a === +I.hoje.slice(0, 4) ? `<i class="hj" style="left:${pos(I.hoje)}%"></i>` : ""}${L.map((f) => { const x = f.inicio < i0 ? i0 : f.inicio, y = f.fim > fz ? fz : f.fim, t = `${dataBr(f.inicio)} a ${dataBr(f.fim)}${f.confirmada ? "" : ", a confirmar"}`; return `<button class="${f.confirmada ? "" : "prev"}" data-fer="${f.id}" style="left:${pos(x)}%;width:${100 * (difDias(x, y) + 1) / tot}%" title="${t}" aria-label="Férias de ${esc(p.nome)}: ${t}"></button>`; }).join("")}</div><span class="tot">${d ? plural(d, "dia", "dias") : "Sem data"}</span></div>`; }).join("")}</section>
      <section class="bloco"><h2>Datas</h2>${noAno.map((f) => linhaEv({ t: pess(f.pessoa_id).nome, p: pess(f.pessoa_id), f }, "", `${dataBr(f.inicio)} a ${dataBr(f.fim)}, volta em ${curta(maisDias(f.fim, 1))}${f.confirmada ? "" : ". A confirmar"}${f.obs ? ". " + f.obs : ""}`)).join("") || `<p class="suave" style="margin-top:6px">Nenhuma marcada em ${a}.</p>`}</section>`;
    $("#nf").onclick = () => abrirFerias(); ligaEv(tela); emergir($$(".bloco"));
  };
}

let busca = "", soNota = "abertas", rascunho = "";
function verAnotacoes() {
  return () => {
    tela.innerHTML = `<div class="titulo"><div><h1 tabindex="-1">Anotações</h1><p>Só você vê. Com uma data, a anotação vira lembrete no início e no calendário.</p></div></div>
      <form class="bloco escreve" id="nova"><textarea name="t" rows="3" maxlength="10000" placeholder="Escreva aqui" aria-label="Nova anotação">${esc(rascunho)}</textarea><div class="linha"><select name="p" aria-label="Sobre quem">${opcoesGente(null, "Sobre quem (opcional)")}</select><input type="date" name="d" aria-label="Lembrar em"><button class="btn fim">Guardar</button></div></form>
      <div class="linha"><div class="linha" id="fn"></div><input type="search" id="bn" class="fim" style="width:min(300px,100%)" placeholder="Procurar" aria-label="Procurar anotação" value="${esc(busca)}"></div><div class="notas-g" id="ng"></div>`;
    const sem = (s) => s.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase();
    const pinta = () => { const L = I.anotacoes.filter((a) => (soNota === "abertas" ? !a.feita : a.feita) && (!busca || sem(a.texto + " " + (a.pessoa_id ? pess(a.pessoa_id).nome : "")).includes(sem(busca))));
      $("#fn").innerHTML = [["abertas", "Abertas", (a) => !a.feita], ["feitas", "Concluídas", (a) => a.feita]].map(([k, t, f]) => `<button type="button" class="chip" data-k="${k}" aria-pressed="${soNota === k}">${t} <small>${I.anotacoes.filter(f).length}</small></button>`).join(""); $$("[data-k]").forEach((b) => b.onclick = () => { soNota = b.dataset.k; pinta(); emergir($$(".pap")); });
      $("#ng").innerHTML = L.map((a) => `<article class="pap ${a.feita ? "feita" : ""}" data-a="${a.id}"><button class="tx" title="Editar">${esc(a.texto)}</button>${a.pessoa_id || a.dia ? `<div class="meta">${a.pessoa_id ? `<span>${ico("nota")}${esc(pess(a.pessoa_id).nome)}</span>` : ""}${a.dia ? `<span class="${a.dia <= I.hoje && !a.feita ? "ja" : ""}">${ico("sino")}${quando(a.dia)}</span>` : ""}</div>` : ""}<div class="linha"><button class="btn fantasma pequeno" data-ok>${ico(a.feita ? "voltar" : "check")}${a.feita ? "Reabrir" : "Concluir"}</button><button class="btn fantasma icone pequeno fim ${a.fixa ? "on" : ""}" data-fx aria-pressed="${a.fixa}" aria-label="Manter no topo" title="Manter no topo">${ico("fixa")}</button></div></article>`).join("") || `<p class="suave">${busca ? "Nada encontrado." : soNota === "abertas" ? "Nenhuma anotação aberta." : "Nenhuma concluída."}</p>`;
      $$(".pap").forEach((x) => { const a = I.anotacoes.find((y) => y.id === +x.dataset.a), muda = (d) => tenta(async () => { Object.assign(a, await api("anotacao", { id: a.id, ...d })); if ("feita" in d) await afundar([x]); I.anotacoes.sort((p, q) => q.fixa - p.fixa || q.id - p.id); pinta(); }); $(".tx", x).onclick = () => abrirAnotacao(a); $("[data-ok]", x).onclick = muda({ feita: !a.feita }); $("[data-fx]", x).onclick = muda({ fixa: !a.fixa }); }); };
    const F = $("#nova"); F.t.oninput = () => { rascunho = F.t.value; };
    F.onsubmit = async (e) => { e.preventDefault(); const b = $(".btn", F); if (b.disabled) return; b.disabled = true; try { const a = await api("anotacao", { texto: F.t.value, pessoa_id: +F.p.value || null, dia: F.d.value }); I.anotacoes.unshift(a); I.anotacoes.sort((p, q) => q.fixa - p.fixa || q.id - p.id); rascunho = ""; F.reset(); F.t.value = ""; soNota = "abertas"; busca = $("#bn").value = ""; pinta(); emergir([$(`[data-a="${a.id}"]`)]); } catch (x) { aviso(x.message, true); } b.disabled = false; };
    $("#bn").oninput = (e) => { busca = e.target.value.trim(); pinta(); }; pinta(); emergir([F, ...$$(".pap")]);
  };
}

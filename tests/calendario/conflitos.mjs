// Teste de quem edita ao mesmo tempo (post e nota): nada pode sumir sem aviso. Roda as funções da tela contra um servidor de mentira, sem navegador:
// node tests/calendario/conflitos.mjs
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { dirname, join } from "node:path";

const aqui = dirname(fileURLToPath(import.meta.url));
const html = readFileSync(join(aqui, "../../public/api/_calendario/app.html"), "utf8").replace(/\r\n/g, "\n");
let falhas = 0, total = 0;
function ok(c, msg) { total++; if (!c) { falhas++; console.log("FALHOU: " + msg); } }
/** trecho do app.html entre duas marcas */
function trecho(de, ate) {
  const i = html.indexOf(de), f = html.indexOf(ate, i + 1);
  if (i < 0 || f < 0) { console.log("FALHOU: não achei no app.html: " + (i < 0 ? de : ate)); process.exit(1); }
  return html.slice(i, f);
}
const espera = ms => new Promise(r => setTimeout(r, ms));
const copia = o => JSON.parse(JSON.stringify(o));

/* ---------- post ---------- */
function telaPost(aberto, noServidor) {
  const t = { form: { titulo: aberto.titulo, legenda: aberto.legenda }, pedidos: [], erros: [], blocos: [] };
  const S = { posts: [copia(aberto)] }, P = { id: aberto.id, dados: copia(aberto) }, campos = { "#fTitulo": { disabled: false }, "#erroPainel": {} };
  const amb = {
    S, P, CAMPOS: { titulo: "título", legenda: "legenda" }, ETAPAS: {}, REDES: {}, copia,
    $: s => campos[s] || null, h: (tag, at, ...f) => ({ tag, at: at || {}, f }), troca: (el, x) => t.blocos.push(x),
    lerForm: () => copia(t.form), mudou: p => ["titulo", "legenda"].some(k => (t.form[k] || "") !== (p[k] || "")),
    achar: id => S.posts.find(p => p.id === id), podeEditar: () => true, recadoDigitado: () => "", porRecado() {}, document: { activeElement: null, getElementById: () => null },
    carregar: async () => { S.posts = [copia(noServidor.v)]; }, desenharPainel() { t.form = { titulo: P.dados.titulo, legenda: P.dados.legenda }; },
    guardar: p => { S.posts = [copia(p)]; }, guardar_() {}, erroPainel: m => t.erros.push(m), aviso: m => t.erros.push(m), fechar() {}, abrir() {}, fmtData: String, fmtFormato: String,
    api: async (acao, d) => {
      t.pedidos.push(copia(d));
      if (d.versao !== noServidor.v.versao) return { ok: false, http: 409, erro: "mudou" };
      noServidor.v = { ...noServidor.v, titulo: d.titulo, legenda: d.legenda, versao: d.versao + 1 };
      return { ok: true, http: 200, post: copia(noServidor.v) };
    },
  };
  const nomes = Object.keys(amb), codigo = trecho("function valorCampo(", "function guardar(post)") + trecho("function gravarForm(){", "function salvar(){");
  return Object.assign(t, new Function(...nomes, codigo + "\nreturn { gravarForm, recarregarPost, acompanhar, minhaAcao, reabrir };")(...nomes.map(n => amb[n])), { S, P });
}
{
  const antigo = { id: 1, versao: 3, titulo: "Título", legenda: "antiga" }, servidor = { v: { ...antigo, versao: 4, legenda: "NOVA DA OUTRA PESSOA" } }, t = telaPost(antigo, servidor);
  t.S.posts = [copia(servidor.v)]; // a atualização de 25 s trocou a lista com a janela aberta
  t.form.titulo = "Meu título";
  const r = await t.gravarForm();
  ok(r === null && servidor.v.legenda === "NOVA DA OUTRA PESSOA", "post: o texto novo da outra pessoa não é sobrescrito");
  ok(t.pedidos[0].versao === 3, "post: envia a versão de quando a janela abriu, não a da lista");
  ok(t.form.titulo === "Meu título" && t.form.legenda === "NOVA DA OUTRA PESSOA", "post: no conflito fica o que foi digitado e entra o que mudou no resto");
  ok(t.blocos.length === 1 && t.blocos[0].at.class === "nota alerta", "post: avisa do conflito");
  const r2 = await t.gravarForm();
  ok(r2 && servidor.v.titulo === "Meu título" && servidor.v.legenda === "NOVA DA OUTRA PESSOA", "post: salvar de novo grava as duas mudanças");
  t.form.titulo = "Mais um"; ok(await t.gravarForm() && t.pedidos.at(-1).versao === 5, "post: a próxima gravação usa a versão que voltou do servidor");
}
{
  const antigo = { id: 1, versao: 3, titulo: "Título", legenda: "l" }, servidor = { v: { ...antigo, versao: 4, titulo: "Título da outra" } }, t = telaPost(antigo, servidor);
  t.form.titulo = "Meu título"; await t.gravarForm();
  ok(t.form.titulo === "Meu título" && JSON.stringify(t.blocos).includes("Título da outra"), "post: mesmo campo dos dois lados mostra o que a outra versão dizia");
}
{ // sozinho: remarquei, abri o post antes de o servidor responder, editei e salvei
  const antigo = { id: 1, versao: 3, titulo: "Título", legenda: "l" }, servidor = { v: copia(antigo) }, t = telaPost(antigo, servidor);
  t.minhaAcao(1, espera(20).then(() => { servidor.v = { ...servidor.v, versao: 4 }; t.acompanhar(3, copia(servidor.v)); }));
  t.form.titulo = "Meu título";
  const r = await t.gravarForm();
  ok(r && r.versao === 5 && t.pedidos.length === 1 && t.pedidos[0].versao === 4 && !t.blocos.length, "post: a minha própria ação não vira aviso de conflito");
}
{ // a resposta da minha ação não esconde a mudança de outra pessoa
  const antigo = { id: 1, versao: 3, titulo: "Título", legenda: "l" }, t = telaPost(antigo, { v: copia(antigo) });
  t.acompanhar(4, { ...antigo, versao: 5, legenda: "DA OUTRA" });
  ok(t.P.dados.versao === 3, "post: a janela só acompanha a ação feita sobre a versão que ela mostra");
}
{ // digitei enquanto a etapa mudava
  const antigo = { id: 1, versao: 3, titulo: "Título", legenda: "l" }, novo = { ...antigo, versao: 4, legenda: "l2" }, t = telaPost(antigo, { v: copia(novo) });
  t.acompanhar(3, novo); t.S.posts = [copia(novo)]; t.form.legenda = "l2"; t.form.titulo = "Digitado depois"; t.reabrir(1);
  ok(t.form.titulo === "Digitado depois" && t.form.legenda === "l2" && t.P.dados.titulo === "Título", "post: mudar a etapa não apaga o que foi digitado enquanto o servidor respondia");
}
{ // a atualização automática saiu antes de eu remarcar e chegou depois: não pode desfazer o que está na tela
  for (const quando of ["antes da gravação responder", "depois da gravação responder"]) {
    const srv = { data: "2026-01-01" }, S = { notas: { mexeu: 0 }, posts: [] }, resp = o => ({ ok: true, status: 200, json: async () => o });
    let listas = 0;
    const fetchFalso = async url => {
      if (url.includes("acao=editar")) { await espera(20); srv.data = "2026-01-02"; await espera(20); return resp({ ok: true }); }
      const lida = srv.data; if (++listas === 1) await espera(quando.startsWith("antes") ? 10 : 70); return resp({ ok: true, posts: [{ id: 1, data: lida }] });
    };
    const codigo = trecho("var GRAVA = ", "/* ---------- tema:") + trecho("function carregar(silencioso)", "function carregarProgramas(");
    const { api, carregar } = new Function("S", "fetch", "desenhar", "aviso", "location", codigo + "\nreturn { api, carregar };")(S, fetchFalso, () => {}, () => {}, {});
    const l = carregar(true); S.posts = [{ id: 1, data: "2026-01-02" }]; let voltou = false;
    const olho = setInterval(() => { if (S.posts[0].data !== "2026-01-02") voltou = true; }, 2);
    await Promise.all([l, api("editar", {})]); clearInterval(olho);
    ok(!voltou && S.posts[0].data === "2026-01-02" && listas === 2, "post: lista velha que chega " + quando + " é descartada e pedida de novo");
  }
}
ok(/var p = P\.dados;/.test(trecho("function apagar(){", "function duplicar(")), "post: apagar usa a versão que a pessoa está vendo");

/* ---------- nota ---------- */
function telaNota(servidor, op = {}) {
  const t = { avisos: [], envios: [], faixas: [], estado: "", titulo: { value: servidor.v.titulo }, ed: { innerHTML: servidor.v.corpo, get textContent() { return this.innerHTML.replace(/<[^>]*>/g, ""); }, querySelector: () => null }, op };
  const dlg = { open: true, close() { this.open = false; t.definirNT(null); } };
  const S = { vista: "notas", notas: { itens: [copia(servidor.v)], pronto: true, mexeu: 0, soltas: {} } };
  const amb = {
    S, copia, edNota: () => t.ed,
    $: s => ({ "#dlgNota": dlg, "#dlgNota .nt-titulo": t.titulo, "#dlgNota .nt-estado": { set textContent(v) { t.estado = v; } }, "#painelNota .nt-barra": { after: x => t.faixas.push(x) } })[s] || null,
    h: (tag, at, ...f) => ({ tag, at, f }), aviso: m => t.avisos.push(m), ordenarNotas() {}, desenharGradeNotas() {}, carregarNotas: async () => {}, montarEditorNota() {}, abrirNota() {},
    api: async (acao, d) => {
      t.envios.push({ acao, ...copia(d || {}) }); t.emVoo = (t.emVoo || 0) + 1; t.maxEmVoo = Math.max(t.maxEmVoo || 0, t.emVoo);
      await espera(20); t.emVoo--;
      if (t.op.cair) throw new Error("rede");
      if (acao === "nota_criar") { servidor.copia = { id: 99, versao: 1, titulo: d.titulo, corpo: d.corpo }; return { ok: true, http: 200, nota: copia(servidor.copia) }; }
      if (d.versao !== servidor.v.versao) return { ok: false, http: 409, erro: "mudou" };
      servidor.v = { ...servidor.v, titulo: d.titulo, corpo: d.corpo, versao: d.versao + 1 };
      return { ok: true, http: 200, nota: copia(servidor.v) };
    },
    setTimeout: (f, ms) => { if (ms < 5000) return setTimeout(f, 5); t.tentarDepois = f; return 0; }, clearTimeout,
  };
  const nomes = Object.keys(amb), codigo = "var NT = null;\n" + trecho("function trocarNotaNaLista(", "function apagarNota(){");
  Object.assign(t, new Function(...nomes, codigo + "\nreturn { agendarSalvarNota, fecharNota, definirNT: function(x){ NT = x; } };")(...nomes.map(n => amb[n])), { S });
  t.nt = { id: servidor.v.id, dados: copia(servidor.v), titulo: servidor.v.titulo, corpo: servidor.v.corpo, timer: 0 };
  t.definirNT(t.nt);
  t.digitar = x => { t.ed.innerHTML += x; t.agendarSalvarNota(); };
  return t;
}
const nova = () => ({ v: { id: 7, versao: 1, titulo: "Nota", corpo: "a", cor: "padrao", fixada: false } });
{
  const s = nova(), t = telaNota(s);
  for (let i = 0; i < 40; i++) { t.digitar("" + (i % 10)); await espera(4); }
  await espera(150);
  ok(t.maxEmVoo === 1, "nota: uma gravação por vez");
  ok(s.v.corpo === t.ed.innerHTML && !t.nt.conflito && t.estado === "Salvo", "nota: digitar sem parar não dá conflito consigo mesma e grava tudo");
  ok(t.envios.every((e, i) => e.versao === i + 1), "nota: cada gravação usa a versão devolvida pela anterior");
}
{
  const s = nova(), t = telaNota(s); t.digitar("b"); await espera(12); t.ed.innerHTML += "ULTIMA"; t.fecharNota(); await espera(150);
  ok(s.v.corpo === "abULTIMA" && !Object.keys(t.S.notas.soltas).length, "nota: fechar enquanto salva não perde o que foi digitado por último");
}
{
  const s = nova(), t = telaNota(s, { cair: true }); t.digitar("X"); t.fecharNota(); await espera(80);
  ok(t.S.notas.soltas[7] && t.S.notas.soltas[7].corpo === "aX" && t.avisos.length === 1, "nota: sem conexão ao fechar, avisa e guarda o texto");
  t.op.cair = false; t.tentarDepois(); await espera(80);
  ok(s.v.corpo === "aX" && !t.S.notas.soltas[7], "nota: grava sozinha quando a conexão volta");
}
{
  const s = nova(), t = telaNota(s); s.v = { ...s.v, versao: 2, corpo: "DO CELULAR" }; t.digitar("MEU"); await espera(80); const n = t.envios.length; t.digitar("!"); await espera(80);
  ok(t.nt.conflito && t.faixas.length === 1 && t.envios.length === n && s.v.corpo === "DO CELULAR", "nota: no conflito avisa, para de salvar sozinha e não sobrescreve a outra");
  t.faixas[0].f[1].at.onclick({ currentTarget: {} }); t.fecharNota(); await espera(100); // clicou em guardar e fechou logo em seguida
  ok(s.copia && s.copia.corpo === "aMEU!" && /minha cópia/.test(s.copia.titulo) && s.v.corpo === "DO CELULAR", "nota: a minha versão vira cópia e a outra fica como estava");
  ok(t.envios.filter(e => e.acao === "nota_criar").length === 1, "nota: uma cópia só");
}

console.log(falhas === 0 ? `OK: ${total} verificações.` : `${falhas} FALHA(S) de ${total}`);
process.exit(falhas === 0 ? 0 : 1);

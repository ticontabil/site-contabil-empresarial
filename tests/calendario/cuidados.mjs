// Teste dos cards de cuidados e dos botões das redes do /calendario: node tests/calendario/cuidados.mjs
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { dirname, join } from "node:path";

const aqui = dirname(fileURLToPath(import.meta.url));
const html = readFileSync(join(aqui, "../../public/api/_calendario/app.html"), "utf8");
let falhas = 0, total = 0;
function ok(c, msg) { total++; if (!c) { falhas++; console.log("FALHOU: " + msg); } }

const ini = html.indexOf("/*CUIDADOS-INICIO*/"), fim = html.indexOf("/*CUIDADOS-FIM*/");
ok(ini > 0 && fim > ini, "bloco de cuidados com marcadores no app.html");
if (ini > 0 && fim > ini) {
  const bloco = html.slice(ini, fim);
  const m = new Function(bloco + "\nreturn { CUIDADOS, CATEGORIAS, SELOS, PROPORCOES, RESOLUCOES, rotuloCuidado, cuidadoDoDia, cuidadoSeguinte, verCuidados, LINKS_REDES, redesComLink };")();

  const N = m.CUIDADOS.length;
  ok(Array.isArray(m.CUIDADOS) && N >= 5, "lista de dicas (qualquer quantidade, no mínimo as cinco primeiras): " + N);
  m.CUIDADOS.forEach(function (c) {
    ok(c.id && c.icone && c.titulo && c.texto, "dica completa: " + c.id);
    ok(c.texto.length <= 140, "texto curto (até 140 caracteres): " + c.id + " (" + c.texto.length + ")");
    ok(c.titulo.length <= 60, "título curto (até 60 caracteres): " + c.id);
    ok(m.CATEGORIAS[c.categoria], "categoria conhecida: " + c.id);
    ok(m.SELOS[c.selo], "selo conhecido (padrão da empresa ou informação geral): " + c.id);
    ok(!c.desenho || c.desenho === "proporcoes" || c.desenho === "resolucoes", "desenho conhecido: " + c.id);
    ok(!/<|>/.test(c.titulo + c.texto), "sem marcação no texto: " + c.id);
  });
  ok(new Set(m.CUIDADOS.map(c => c.id)).size === N, "ids diferentes");
  const por = id => m.CUIDADOS.find(c => c.id === id);
ok(m.CUIDADOS.some(c => c.categoria === "equipamentos") && m.CUIDADOS.some(c => c.categoria === "marketing"), "as duas categorias existem");
["4k", "resolucao", "jpg-png", "mp4", "svg-pdf", "webp-gif", "proporcoes"].forEach(id => ok(por(id) && por(id).categoria === "marketing", "dica de marketing: " + id));
ok(por("mp4") && por("mp4").selo === "padrao" && /MP4/.test(por("mp4").texto) && /Contábil/.test(por("mp4").texto), "vídeo em MP4 é padrão da Contábil");
ok(["jpg-png", "svg-pdf", "webp-gif", "4k", "resolucao", "proporcoes"].every(id => por(id) && por(id).selo === "geral"), "o resto de marketing é informação geral");
ok(m.CUIDADOS.filter(c => c.categoria === "equipamentos").every(c => c.selo === "padrao"), "cuidados com equipamento são padrão da empresa");
ok(por("proporcoes") && por("proporcoes").desenho === "proporcoes" && /^\d{2}\/\d{2}\/\d{4}$/.test(por("proporcoes").conferido || ""), "proporções têm desenho e data de conferência");
ok(por("4k") && por("4k").desenho === "resolucoes", "4K x Full HD tem desenho");
ok(m.rotuloCuidado(por("4k")) === "Dica de marketing" && m.rotuloCuidado(por("celular")) === "Dica de cuidado", "rótulo muda com a categoria");
// desenhos em escala
const rp = Object.fromEntries(m.PROPORCOES.map(x => [x.nome, x]));
ok(m.PROPORCOES.length === 5 && ["1:1", "4:5", "9:16", "16:9", "1,91:1"].every(n => rp[n]), "cinco proporções desenhadas");
ok(m.PROPORCOES.every(x => x.uso && x.largura > 0 && x.altura > 0), "cada proporção tem uso e medidas");
const razao = { "1:1": 1, "4:5": 4 / 5, "9:16": 9 / 16, "16:9": 16 / 9, "1,91:1": 1.91 };
m.PROPORCOES.forEach(x => ok(Math.abs(x.largura / x.altura - razao[x.nome]) < 0.005, "desenho na proporção certa: " + x.nome));
ok(m.RESOLUCOES.length === 2, "dois retângulos: Full HD e 4K");
const fhd = m.RESOLUCOES.find(x => /Full HD/.test(x.nome)), uhd = m.RESOLUCOES.find(x => /4K/.test(x.nome));
ok(fhd && uhd && fhd.largura === 1920 && fhd.altura === 1080 && uhd.largura === 3840 && uhd.altura === 2160, "medidas oficiais: 1920×1080 e 3840×2160");
ok(uhd.largura * uhd.altura === 4 * fhd.largura * fhd.altura, "4K tem 4 vezes os pixels do Full HD");
ok(m.CUIDADOS.every(c => /microfone/.test(c.id) ? /microfone/i.test(c.texto) : true), "a dica do microfone fala de microfone");

  // rodízio: cada dia uma dica, quatro dias seguidos cobrem as quatro, inclusive na virada do ano
  const dias = ["2026-12-26", "2026-12-27", "2026-12-28", "2026-12-29", "2026-12-30", "2026-12-31", "2027-01-01", "2027-01-02", "2027-01-03", "2027-01-04"];
  const ids = dias.map(d => m.cuidadoDoDia(d).id);
  for (let i = 1; i < ids.length; i++) ok(ids[i] !== ids[i - 1], "dias seguidos têm dicas diferentes: " + dias[i - 1] + " → " + dias[i]);
  const muitos = Array.from({ length: N }, (_, i) => m.cuidadoDoDia(new Date(Date.UTC(2026, 11, 18 + i)).toISOString().slice(0, 10)).id);
  ok(new Set(muitos).size === N, "dias seguidos cobrem todas as dicas");
  ok(m.cuidadoDoDia("2026-12-18").id === m.cuidadoDoDia("2026-12-18").id, "o mesmo dia dá sempre a mesma dica");
  ok(m.cuidadoDoDia("lixo") && m.CUIDADOS.indexOf(m.cuidadoDoDia("lixo")) >= 0, "data inválida não quebra");

  // carrossel: a próxima dica, e depois da última volta para a primeira
  ok(m.cuidadoSeguinte(0) === 1 && m.cuidadoSeguinte(2) === 3 && m.cuidadoSeguinte(N - 1) === 0, "carrossel: seguinte, e volta ao começo depois da última");
  let k = 0; const vistos = new Set();
  for (let n = 0; n < m.CUIDADOS.length; n++) { vistos.add(k); k = m.cuidadoSeguinte(k); }
  ok(vistos.size === m.CUIDADOS.length && k === 0, "carrossel: uma volta passa por todas as dicas e fecha o ciclo");

  // quem vê o card
  ok(m.verCuidados("equipe") === true, "a Yasmin (equipe) vê o card");
  ok(m.verCuidados("master") === false, "o Hiago (master) não vê o card");

  // logos das redes: abrem o perfil da empresa (não filtram o calendário)
  ok(m.LINKS_REDES.instagram === "https://www.instagram.com/contabilempresarial/", "link do Instagram da empresa");
  ok(m.LINKS_REDES.tiktok === "https://www.tiktok.com/@contabil.empresarial", "link do TikTok da empresa");
  ok(m.LINKS_REDES.linkedin === "https://www.linkedin.com/company/contabil-empresarial", "link do LinkedIn da empresa");
  ok(m.redesComLink().length === 3, "as três redes têm botão");
  ok(Object.values(m.LINKS_REDES).every(u => u === "" || /^https:\/\/[^\s"'<>]+$/.test(u)), "todo link é https ou está vazio (rede ainda sem link)");
  ok(m.redesComLink().indexOf("instagram") >= 0 && m.redesComLink().indexOf("tiktok") >= 0, "redes com link entram nos botões");
  ok(m.redesComLink().every(k => m.LINKS_REDES[k]), "rede sem link não ganha botão");
}

// estrutura da tela
ok(html.includes('id="cuidados"'), "faixa #cuidados na página");
ok(html.indexOf('id="cuidados"') < html.indexOf('class="barra"'), "faixa fica acima das abas");
const css = html.slice(html.indexOf("/*CUIDADOS-CSS*/"), html.indexOf("/*CUIDADOS-CSS-FIM*/"));
ok(css.length > 50, "CSS dos cuidados com marcadores");
ok(!/border-(left|right|inline-start|inline-end)/.test(css), "sem faixa lateral colorida nos cartões");
ok(!/inset\s*:[^;]*(-?\d+px)\s+0\s+0\s+(\d{2,}px)/.test(css) && !/box-shadow:\s*inset\s+[3-9]px/.test(css), "sem sombra interna grossa lateral");
(css.match(/font-weight\s*:\s*(\d+)/g) || []).forEach(function (f) { ok(parseInt(f.replace(/\D/g, ""), 10) <= 700, "peso de fonte até 700: " + f); });
ok(/desenharCuidados\(/.test(html), "desenharCuidados é chamado");
ok(!/cal-cuidado-ok|"Entendi"/.test(html), "sem botão 'Entendi': o card do dia fica sempre à vista");
ok(/"Ver todas"/.test(html), "'Ver todas' continua");
ok(/setInterval\([\s\S]{0,400}semMovimento\.matches/.test(html.slice(html.indexOf("function girarCuidados"), html.indexOf("function desenharCuidados"))), "o carrossel para com 'reduzir movimento'");
ok(/CUID\.sobre/.test(html) && /pausaAte/.test(html), "o carrossel para com mouse em cima e depois de toque");
ok(/class:"cuid-ponto"/.test(html), "bolinhas para escolher a dica");
const fnR = html.slice(html.indexOf("if (mostraRedes) {"), html.indexOf("aplicarCuidado(false);\n  if (mostraCard)"));
ok(/h\("a",\{class:"rd-bt"/.test(fnR) && /target:"_blank"/.test(fnR) && /rel:"noopener noreferrer"/.test(fnR), "logos são links que abrem em outra aba, com rel seguro");
ok(!/redesAposClique|S\.rede\s*=/.test(fnR), "clicar na logo não mexe no filtro do calendário");
ok(/cuid-selo/.test(html) && /cuid-des/.test(html), "selo e desenho aparecem no card");
ok(/function desenhoCuidado/.test(html), "função que monta o desenho");

console.log(falhas ? falhas + " falha(s) em " + total + " verificações." : "OK: " + total + " verificações.");
process.exit(falhas ? 1 : 0);

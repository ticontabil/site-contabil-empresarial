// Testes das regras de tela do lembrete de publicar, do "Criar e enviar" e do programa do dia: node tests/calendario/melhorias.mjs
import { readFileSync } from "node:fs";
const html = readFileSync(new URL("../../public/api/_calendario/app.html", import.meta.url), "utf8").replace(/\r/g, "");
const pega = nome => { const i = html.indexOf("\nfunction " + nome + "("); if (i < 0) throw new Error("não achei a função " + nome); return html.slice(i, html.indexOf("\n}\n", i) + 3); };
const umaLinha = nome => html.match(new RegExp("\\nfunction " + nome + "\\(.*\\}.*\\n"))[0];
let falhas = 0, total = 0;
const ok = (c, m) => { total++; if (!c) { falhas++; console.log("FALHOU:", m); } };

/** as funções da tela com o relógio e o papel escolhidos pelo teste */
function tela(agora, papel = "equipe", progMes = {}) {
  const fixo = new Date(agora), Relogio = function (...a) { return a.length ? new Date(...a) : new Date(fixo); };
  const perguntas = [];
  const f = new Function("Date", "papel", "S", "confirmar", "ehStory", "progCheio",
    umaLinha("iso") + umaLinha("dePartes") + umaLinha("meu") + umaLinha("soTitulo") + pega("atrasado") + pega("emBranco") + pega("conferirEnvio") + pega("programaDe") +
    "return { atrasado:atrasado, meu:meu, emBranco:emBranco, soTitulo:soTitulo, conferirEnvio:conferirEnvio, programaDe:programaDe };");
  return { ...f(Relogio, () => papel, { progMes }, (texto, titulo) => { perguntas.push(titulo + " | " + texto); return Promise.resolve(false); }, p => p.formato === "Stories", r => !!(r.nome || r.tema)), perguntas };
}
const post = o => ({ estado: "aprovado", data: "2027-01-05", hora: "", rede: "instagram", formato: "Feed", copy: "c", legenda: "l", arte: "https://x", criado_por: "equipe", ...o });

let t = tela("2027-01-05T10:00:00");
ok(!t.atrasado(post({})), "aprovado de hoje, sem hora: não está atrasado");
ok(t.atrasado(post({ data: "2027-01-04" })), "aprovado de ontem está atrasado");
ok(!t.atrasado(post({ data: "2027-01-06" })), "aprovado de amanhã não");
ok(!t.atrasado(post({ hora: "09:00" })), "passou exatamente uma hora: ainda não");
ok(t.atrasado(post({ hora: "08:59" })), "passou mais de uma hora do horário marcado: atrasado");
for (const estado of ["rascunho", "para_aprovar", "ajustes", "publicado"]) ok(!t.atrasado(post({ estado, data: "2026-12-01" })), estado + " vencido não ganha o selo");
ok(t.atrasado(post({ data: "2026-12-31" })), "virada de ano: 31/12 é antes de 05/01");

ok(t.meu(post({})) && !tela("2027-01-05T10:00:00", "master").meu(post({})) && tela("2027-01-05T10:00:00", "master").meu(post({ criado_por: "master" })), "quem publica é quem criou");

ok(t.emBranco(post({})).length === 0, "completo: nada em branco");
ok(t.emBranco(post({ copy: "", legenda: "", arte: "" })).join() === "copy,legenda,link da arte", "post: copy, legenda e arte");
ok(t.emBranco(post({ formato: "Stories", copy: "", legenda: "", arte: "" })).join() === "texto do story,link da arte", "story não cobra legenda");
ok(t.emBranco(post({ rede: "linkedin", formato: "Texto", copy: "", legenda: "", arte: "" })).join() === "legenda", "post só de texto no LinkedIn não cobra arte");

const vazio = post({ copy: "", legenda: "", arte: "" });
ok(await t.conferirEnvio([post({ legenda: "", arte: "" })]) === true && t.perguntas.length === 0, "com algum conteúdo envia sem perguntar");
ok(await t.conferirEnvio([vazio]) === false && /só com o título/.test(t.perguntas[0]), "só título: pergunta antes, e a resposta decide");
ok(await t.conferirEnvio([post({}), vazio, vazio]) === false && /2 dos 3 estão/.test(t.perguntas[1]), "em lote, diz quantos estão vazios");

ok(await tela("2027-01-05T10:00:00", "master").conferirEnvio([vazio]) === true, "o Hiago não é perguntado nos posts dele");

const prog = [{ dia: 2, nome: "Contábil Responde", tema: "" }, { dia: 7, nome: "Domingo", tema: "" }, { dia: 3, nome: "", tema: "" }];
t = tela("2027-01-05T10:00:00", "equipe", { "2027-01": prog, "2027-02": "indo" });
ok(t.programaDe("2027-01-05")?.nome === "Contábil Responde", "terça usa o programa de terça");
ok(t.programaDe("2027-01-10")?.nome === "Domingo", "domingo é o dia 7");
ok(t.programaDe("2027-01-06") === null, "programa em branco não aparece");
ok(t.programaDe("2027-02-02") === null && t.programaDe("2027-03-02") === null, "mês ainda carregando ou não buscado: nada, sem erro");

if (falhas) { console.log(`melhorias: ${falhas} FALHA(S) de ${total}`); process.exit(1); }
console.log(`OK: ${total} verificações.`);

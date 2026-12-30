// Testa a entrada, a API e o histórico da escala: PHP_WASM=<pasta> node tests/escala/api.mjs [7.4|8.3]
import { mkdtempSync, mkdirSync, copyFileSync, readFileSync, writeFileSync, rmSync, existsSync, readdirSync, statSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";
import { createHmac, randomBytes } from "node:crypto";
import { abrirPhp, gravarConfig, RAIZ } from "./php.mjs";

const versao = process.argv[2] || "7.4";
let total = 0, falhas = 0;
const ok = (c, m, extra) => { total++; if (!c) { falhas++; console.log("FALHOU: " + m, extra === undefined ? "" : JSON.stringify(extra).slice(0, 600)); } };

// site de teste: os PHP de verdade e uma página falsa com os marcadores
const tmp = mkdtempSync(path.join(tmpdir(), "escala-teste-"));
const site = path.join(tmp, "site"), dados = path.join(tmp, "dados");
mkdirSync(path.join(site, "api"), { recursive: true });
for (const f of ["escala-portao.php", "apresentacao-portao.php", "api/_comum.php", "api/_calendario.php", "api/_escala.php", "api/escala.php"]) copyFileSync(path.join(RAIZ, "public", f), path.join(site, f));
const PAGINA = `<!doctype html><title>App</title><script>\n/*EXEMPLO-INI*/const EQUIPE_EX = [{"nome":"Pessoa Secreta","salario":12345}];\nconst FOTOS_EX = {"x":"data:image/png;base64,FOTOSECRETA"};\nconst CARGOS_EX = [{"id":"x","piso":98765}];/*EXEMPLO-FIM*/\nconst f = x => typeof FOTOS_EX !== "undefined" ? FOTOS_EX[x] : ""; const APP = 1;</script>`;
const pagina = (t) => writeFileSync(path.join(site, "escala.html"), t);
pagina(PAGINA);
const PIN = "918273";
gravarConfig(dados, PIN);
const srv = await abrirPhp({ versao, docroot: site, dados });

const cookieDe = (r) => /ce_escala=([a-f0-9]{64})/.exec(JSON.stringify(r.h["set-cookie"] || ""))?.[1] ?? null;
const form = (campos, o = {}) => srv.pedir("POST", o.uri || "/", { ...o, cab: { "content-type": "application/x-www-form-urlencoded", ...(o.ck ? { cookie: "ce_escala=" + o.ck } : {}), ...(o.cab || {}) }, corpo: new URLSearchParams(campos).toString() });
const entrar = async (nome, senha, o) => { const r = await form({ acao: "entrar", nome, senha }, o); return { ...r, ck: cookieDe(r) }; };
const api = async (ck, metodo, q, corpo, o = {}) => {
  const cab = { ...(ck ? { cookie: "ce_escala=" + ck } : {}), ...(metodo === "POST" ? { "content-type": "application/json", "x-requested-with": "fetch" } : {}), ...(o.cab || {}) };
  const r = await srv.pedir(metodo, "/api/escala.php?acao=" + q, { cab, corpo: corpo === undefined ? null : typeof corpo === "string" ? corpo : JSON.stringify(corpo) });
  let j = null; try { j = JSON.parse(r.t); } catch {}
  if (!j) ok(false, `resposta que não é JSON em ${q}: ${r.c} ${r.t.slice(0, 300)} ${r.erros}`);
  return { c: r.c, j: j || {}, h: r.h, t: r.t };
};
const ler = (ck, desde = 0) => api(ck, "GET", "itens&desde=" + desde).then((r) => r.j);
const gravar = (ck, base, ops, msg = "teste", mais = {}) => api(ck, "POST", "gravar", { base, msg, ops: ops.map(([k, v, b]) => (b === undefined ? { k, v } : { k, v, base: b })), ...mais });
const hist = (ck, q = "") => api(ck, "GET", "historico" + q).then((r) => r.j);
const soltar = () => srv.codigo("$db->exec('DELETE FROM tentativas');");

// ---------- portão sem sessão ----------
let r = await srv.pedir("GET", "/");
ok(r.c === 401 && r.t.includes("Entrar na escala"), "sem sessão: tela de entrar com 401", r.c);
ok(!r.t.includes("APP = 1") && !r.t.includes("Secreta"), "sem sessão: nada da página sai");
ok(!/user-scalable|<select|Hiago/i.test(r.t), "a tela não trava o zoom nem mostra quem tem acesso");
ok(/no-store/.test(JSON.stringify(r.h["cache-control"])), "portão não fica em cache");
for (const u of ["/escala", "/escala/", "/escala.html", "/escala.html/", "/ESCALA.HTML", "/Escala", "//escala.html", "/escala.html/x", "/escala-portao.php"]) {
  r = await srv.pedir("GET", u, { host: "contabilempresarial.teste" });
  ok(r.c === 401 && !r.t.includes("APP = 1"), "fechado sem sessão: " + u, r.c);
}
for (const a of ["escala", "escala.html", "Escala", "/escala", "comercial/../escala", "apresentacao/../escala.html"]) {
  r = await srv.pedir("GET", "/apresentacao-portao.php?arquivo=" + encodeURIComponent(a), { host: "escala.teste" });
  ok(r.c === 404 && !r.t.includes("APP"), "o portão das apresentações não conhece mais a escala: " + a, r.c);
}
r = await srv.pedir("GET", "/integracao"); ok(r.c === 401 && r.t.includes("Acesso restrito"), "/integracao continua pedindo a senha dela", r.c);
r = await srv.pedir("GET", "/comercial"); ok(r.c === 401 && r.t.includes("Acesso restrito"), "/comercial continua pedindo a senha dela", r.c);
r = await srv.pedir("DELETE", "/"); ok(r.c === 405, "método estranho no portão: 405", r.c);
r = await api(null, "GET", "eu"); ok(r.c === 401 && r.j.ok === false, "API sem sessão: 401");
r = await api("0".repeat(64), "GET", "itens"); ok(r.c === 401, "cookie inventado: 401");

// ---------- master ----------
r = await entrar("hiago", "000000"); ok(r.c === 401 && !r.ck, "senha errada do master não entra");
r = await entrar("Hiago", "abc" + PIN); ok(!r.ck, "senha do master com letras não entra");
r = await entrar("  HIAGO ", PIN); const M = r.ck;
ok(r.c === 303 && M, "master entra com a senha do calendário, sem ligar para maiúsculas e espaços", r.c);
ok(/HttpOnly/i.test(JSON.stringify(r.h["set-cookie"])) && /SameSite=Lax/i.test(JSON.stringify(r.h["set-cookie"])), "cookie HttpOnly e SameSite=Lax");
r = await form({ acao: "entrar", nome: "Hiago", senha: PIN }, { cab: { "x-forwarded-proto": "https" } }); ok(/secure/i.test(JSON.stringify(r.h["set-cookie"])), "cookie Secure em https");
r = await form({ acao: "entrar", nome: "Hiago", senha: PIN }, { cab: { origin: "https://site-de-fora.com" } }); ok(r.c === 403 && !cookieDe(r), "formulário vindo de outro site: 403");
r = await form({ acao: "entrar", nome: "Hiago", senha: PIN }, { uri: "/escala//mal.com", cab: { origin: "http://escala.teste" } }); ok(JSON.stringify(r.h.location) === '["/"]', "não redireciona para fora", r.h.location);
r = await srv.pedir("GET", "/", { cab: { cookie: "ce_escala=" + M } });
ok(r.c === 200 && r.t.includes("APP = 1") && r.t.includes("const EQUIPE_EX = [], FOTOS_EX = {}, CARGOS_EX = []; window.ESCALA_SERVIDOR = true;"), "com sessão: a página sai com o exemplo trocado", r.c);
ok(!/Pessoa Secreta|12345|FOTOSECRETA|EXEMPLO-/.test(r.t), "nenhum dado de exemplo no HTML");
r = await srv.pedir("HEAD", "/", { cab: { cookie: "ce_escala=" + M } }); ok(r.c === 200 && !r.t.includes("APP"), "HEAD sem corpo");

// ---------- portão falha fechado ----------
const ruins = {
  "sem marcadores": PAGINA.replace("/*EXEMPLO-INI*/", "").replace("/*EXEMPLO-FIM*/", ""), "sem o fim": PAGINA.replace("/*EXEMPLO-FIM*/", ""), "sem o início": PAGINA.replace("/*EXEMPLO-INI*/", ""),
  "marcadores trocados": PAGINA.replace("INI", "X").replace("FIM", "INI").replace("X*/", "FIM*/"), "marcador repetido": PAGINA + "/*EXEMPLO-FIM*/",
  "lista fora dos marcadores": PAGINA + `<script>var EQUIPE_EX = [{"nome":"Pessoa Secreta"}]</script>`, "piso fora dos marcadores": PAGINA + `<script>var CARGOS_EX = [{"nome":"Pessoa Secreta"}]</script>`, "marcadores em volta de nada": "/*EXEMPLO-INI*//*EXEMPLO-FIM*/" + PAGINA.replace("/*EXEMPLO-INI*/", "").replace("/*EXEMPLO-FIM*/", ""),
};
for (const [n, t] of Object.entries(ruins)) { pagina(t); r = await srv.pedir("GET", "/", { cab: { cookie: "ce_escala=" + M } }); ok(r.c === 500 && !/Secreta|APP = 1/.test(r.t) && r.t.includes("manutenção"), "falha fechado: " + n, r.c); }
rmSync(path.join(site, "escala.html")); r = await srv.pedir("GET", "/", { cab: { cookie: "ce_escala=" + M } }); ok(r.c === 500, "falha fechado: sem a página", r.c);
pagina(PAGINA);

// ---------- carga inicial ----------
r = await api(M, "GET", "eu");
ok(r.j.eu?.papel === "master" && r.j.vazio === true && r.j.novas?.total === 0, "eu do master, banco vazio", r.j);
r = await gravar(M, 0, [["dpCompensacao", "sim"]]); ok(r.c === 422 && r.j.vazio === true, "gravar antes da carga é recusado", r.j);
const FOTO = "data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==";
const pes = (nome, cargo, salario, ordem, x = {}) => ({ nome, cargo, salario, carga: 40, art386: false, gestor: false, ordem, ...x });
const inicial = {
  "cargos/atd": { nome: "Atendimento", piso: 2300, ordem: 0 }, "cargos/fis": { nome: "Fiscal", piso: 3200, ordem: 1 }, "cargos/com": { nome: "Comercial", piso: 3000, ordem: 2 },
  "equipe/ana": pes("Ana", "atd", 2501, 0, { gestor: true }), "equipe/bia": pes("Bia", "atd", 2502, 1), "equipe/caio": pes("Caio", "fis", 3503, 2), "equipe/duda": pes("Duda", "fis", 3504, 3, { funcao: "Analista Fiscal" }), "equipe/edu": pes("Édu", "atd", 2505, 4, { funcao: "" }),
  "fotos/bia": FOTO, "fotos/caio": FOTO, "empresa/nome": "Empresa Teste", "empresa/regime": "simples", "empresa/rat": 2, "empresa/fap": 1, "empresa/terceiros": 5.8,
  "regras/folgas": 2, "regras/maxSeguidos": 6, "regras/domingoCada": 3, "regras/domingoCadaArt386": 2, "regras/compensacao": false,
  "ajustes/bia|2027-01-05": "F", "ajustes/caio|2027-01-05": "F", "ausencias/a1": { e: "caio", de: "2027-01-10", ate: "2027-01-20", tipo: "Férias" }, "feriadoAbre/2027-01-01": true,
};
for (let d = 0; d < 7; d++) { inicial["horario/" + d] = { aberto: d !== 6, abre: "08:00", fecha: "18:00", intIni: "12:00", intFim: "14:00" }; for (const c of ["atd", "fis", "com"]) inicial[`minimo/${d}/${c}`] = 1; }
r = await api(M, "POST", "semear", { itens: { ...inicial, "equipe/x": pes("X", "nao-existe", 1, 9) } }); ok(r.c === 422, "carga com setor inexistente é recusada", r.j);
ok((await api(M, "GET", "eu")).j.vazio === true, "carga recusada não deixa nada no banco");
r = await api(M, "POST", "semear", { itens: inicial }); ok(r.c === 200 && r.j.rev === 1, "carga inicial", r.j.erro);
r = await api(M, "POST", "semear", { itens: inicial }); ok(r.c === 409, "segunda carga é recusada", r.j);
let t = await ler(M);
ok(Object.keys(t.itens).length === Object.keys(inicial).length && t.completo === true, "master recebe tudo");
ok(t.itens["equipe/edu"].v.ordem === 4 && t.itens["empresa/terceiros"].v === 5.8 && t.itens["fotos/bia"].v === FOTO, "a carga respeita a ordem enviada, os números e as fotos", t.itens["equipe/edu"]);
ok(t.itens["equipe/duda"].v.funcao === "Analista Fiscal" && !("funcao" in t.itens["equipe/ana"].v) && !("funcao" in t.itens["equipe/edu"].v), "a carga leva o cargo da pessoa, e só quando tem", t.itens["equipe/duda"]);

// ---------- acessos e código ----------
r = await api(M, "POST", "acesso_criar", { nome: "José  Ângelo", papel: "gestor", setores: ["atd"] });
const codA = r.j.codigo, idA = r.j.acesso?.id;
ok(r.c === 200 && /^[A-HJKMNP-Z2-9]{4}-[A-HJKMNP-Z2-9]{4}$/.test(codA), "cria gestor e mostra o código XXXX-XXXX", r.j);
r = await api(M, "POST", "acesso_criar", { nome: "jose angelo", papel: "rh" }); ok(r.c === 422, "nome repetido (sem acento) é recusado");
for (const [n, c] of [["setor inexistente", { nome: "Zeca", papel: "gestor", setores: ["zzz"] }], ["gestor sem setor", { nome: "Zeca", papel: "gestor", setores: [] }], ["papel master", { nome: "Zeca", papel: "master" }], ["nome com <", { nome: "<b>Zeca", papel: "rh" }], ["sem nome", { papel: "rh" }]]) { r = await api(M, "POST", "acesso_criar", c); ok(r.c === 422, "acesso recusado: " + n, r.j); }
const codR = (await api(M, "POST", "acesso_criar", { nome: "Rita", papel: "rh", setores: ["atd"] })).j.codigo;
const rf = (await api(M, "POST", "acesso_criar", { nome: "Fábio", papel: "gestor", setores: ["fis"] })).j; const idF = rf.acesso.id;
r = await api(M, "GET", "acessos");
ok(r.j.acessos.length === 4 && !JSON.stringify(r.j).includes(codA) && !/senha"|\$2y|hash/.test(JSON.stringify(r.j)), "acessos não devolve código nem hash", r.j);
let a = r.j.acessos.find((x) => x.id === idA);
ok(a.temSenha === false && a.ativo === true && a.ultimoAcesso === null && a.codigoAte > Date.now() / 1000 + 6 * 86400, "acessos traz temSenha, ativo, ultimoAcesso e codigoAte", a);
ok(!(await srv.codigo("echo json_encode($db->query('SELECT * FROM usuarios')->fetchAll());")).includes(codA.replace("-", "")), "o banco não guarda o código legível");

r = await entrar("José Ângelo", "qualquer1"); const erroSenha = /class="erro"[^>]*>([^<]+)/.exec(r.t)[1]; ok(r.c === 401 && r.t.includes('value="José Ângelo"'), "sem senha criada não entra, e o nome digitado fica no campo");
r = await srv.pedir("GET", "/?codigo"); ok(r.t.includes("Primeiro acesso") && !r.t.includes('name="senha"'), "tela do código pede só o código");
r = await form({ acao: "codigo", codigo: "AAAA-2222" }); const erroCod = /class="erro"[^>]*>([^<]+)/.exec(r.t)[1]; ok(r.c === 401, "código errado: 401");
r = await form({ acao: "codigo", codigo: codA.replace("-", " ").toLowerCase() }); ok(r.c === 200 && r.t.includes("Olá, José Ângelo") && !cookieDe(r), "código em minúsculas e sem hífen vale; passo 2 mostra o nome", r.c);
r = await form({ acao: "criar_senha", codigo: codA, senha: "curta" }); ok(r.c === 422 && r.t.includes("Crie sua senha") && r.t.includes("pelo menos 8"), "senha curta: continua no passo 2", r.c);
r = await form({ acao: "criar_senha", codigo: codA, senha: "12345678" }); ok(r.c === 422, "senha óbvia é recusada");
r = await form({ acao: "criar_senha", codigo: codA, senha: "José Ângelo" }); ok(r.c === 422, "o próprio nome não serve de senha");
r = await form({ acao: "criar_senha", codigo: codA, senha: "folga na sexta" }); let A = cookieDe(r); ok(r.c === 303 && A, "senha criada: entra (o código só é gasto aqui)", r.c);
r = await form({ acao: "criar_senha", codigo: codA, senha: "outra senha boa" }); ok(r.c === 401 && !cookieDe(r) && r.t.includes(erroCod), "código usado não vale de novo, com o mesmo erro");
r = await form({ acao: "codigo", codigo: codA }); ok(r.c === 401 && r.t.includes(erroCod), "código usado não abre o passo 2");
await srv.codigo("$db->exec(\"UPDATE usuarios SET codigo_ate = 1000 WHERE nome = 'Rita'\");");
r = await form({ acao: "codigo", codigo: codR }); ok(r.c === 401 && r.t.includes(erroCod), "código vencido: mesmo erro");
const novoR = (await api(M, "POST", "acesso_codigo", { id: (await api(M, "GET", "acessos")).j.acessos.find((x) => x.nome === "Rita").id })).j.codigo;
r = await form({ acao: "criar_senha", codigo: codR, senha: "segunda feira" }); ok(!cookieDe(r), "gerar código novo invalida o anterior");
r = await form({ acao: "criar_senha", codigo: novoR, senha: "segunda feira" }); const R = cookieDe(r); ok(R, "RH cria a senha com o código novo");
r = await form({ acao: "criar_senha", codigo: rf.codigo, senha: "imposto de renda" }); let F = cookieDe(r); ok(F, "gestor do Fiscal entra");
r = await entrar("JOSE   ANGELO", "folga na sexta"); ok(r.ck, "entra sem acento, em maiúsculas e com espaço a mais"); A = r.ck;
r = await entrar("José Ângelo", "errada errada"); ok(r.t.includes(erroSenha), "senha errada: mesma mensagem");
r = await entrar("Ninguém Aqui", "errada errada"); ok(r.c === 401 && r.t.includes(erroSenha), "nome inexistente: mesma mensagem");
r = await api(R, "GET", "acessos"); ok(r.c === 403, "RH não vê acessos");
for (const q of ["acesso_criar", "acesso_codigo", "acesso_mudar"]) for (const [n, ck] of [["RH", R], ["gestor", A]]) { r = await api(ck, "POST", q, { id: idA, nome: "Intruso", papel: "rh", setores: ["fis"], ativo: true }); ok(r.c === 403, `${n} não faz ${q}`, r.j); }
r = await api(M, "POST", "acesso_mudar", { id: 1, ativo: false }); ok(r.c === 422, "o master não pode ser desligado");
r = await api(M, "POST", "acesso_codigo", { id: 1 }); ok(r.c === 422, "não há código para o master");
r = await api(M, "POST", "acesso_mudar", { id: idA, papel: "master" }); ok(r.c === 422, "ninguém vira master pela API");

// ---------- limite de tentativas ----------
await soltar();
for (let i = 0; i < 5; i++) r = await entrar("Rita", "errada" + i, { ip: "10.9.9.9" });
ok(r.c === 401, "até 5 erros a resposta é a comum");
r = await entrar("Rita", "segunda feira", { ip: "10.9.9.9" }); ok(r.c === 429 && !r.ck, "6ª tentativa bloqueada, mesmo com a senha certa", r.c);
r = await entrar("Rita", "segunda feira", { ip: "10.9.9.8" }); ok(r.ck, "de outro endereço a pessoa ainda entra");
await soltar();
await srv.codigo("for ($i = 0; $i < 20; $i++) escContarTentativa($db, ['p|rita' => 99]);");
r = await entrar("Rita", "segunda feira", { ip: "10.9.9.7" }); ok(r.c === 429, "limite por pessoa somando todos os endereços", r.c);
r = await entrar("José Ângelo", "folga na sexta", { ip: "10.9.9.7" }); ok(r.ck, "o bloqueio de uma pessoa não atinge as outras");
await soltar();
for (let i = 0; i < 10; i++) r = await form({ acao: "codigo", codigo: "ABCD-23" + (10 + i) }, { ip: "10.8.8.8" });
r = await form({ acao: "codigo", codigo: "ABCD-2345" }, { ip: "10.8.8.8" }); ok(r.c === 429, "limite de códigos por endereço", r.c);
await soltar();
await srv.codigo("for ($i = 0; $i < 30; $i++) escContarTentativa($db, ['i|10.7.7.7' => 99]);");
r = await entrar("Hiago", PIN, { ip: "10.7.7.7" }); ok(r.c === 429, "limite por endereço", r.c);
await srv.codigo("$db->exec('UPDATE tentativas SET ts = ts - 1000');"); r = await entrar("Hiago", PIN, { ip: "10.7.7.7" }); ok(r.ck, "depois de 15 minutos libera");
ok(!/10\.7\.7\.7|rita/.test(await srv.codigo("echo json_encode($db->query('SELECT * FROM tentativas')->fetchAll());")), "tentativas não guardam endereço nem nome");

// ---------- o que cada gestor vê ----------
t = await ler(A); let ks = Object.keys(t.itens);
ok(ks.filter((k) => k.startsWith("equipe/")).sort().join() === "equipe/ana,equipe/bia,equipe/edu", "gestor só vê gente do setor dele", ks);
ok(!/salario|piso|3503|2501|Caio|Fiscal/.test(JSON.stringify(t)), "gestor não recebe salário, piso nem nada de outro setor");
ok(!ks.some((k) => /^empresa\/(rat|fap|terceiros|regime)/.test(k)) && ks.includes("empresa/nome"), "gestor não recebe os dados de custo da empresa");
ok(!ks.some((k) => /caio|duda|\/fis$|ausencias\/a1/.test(k)) && ks.includes("fotos/bia") && ks.includes("ajustes/bia|2027-01-05") && ks.includes("horario/0") && ks.includes("minimo/0/atd"), "gestor recebe só o que é do alcance dele", ks);
ok(t.itens["equipe/edu"].v.ordem === 4 && t.itens["cargos/atd"].v.nome === "Atendimento", "a ordem fixa vai para o gestor");
t = await ler(R); ok(t.itens["equipe/caio"].v.salario === 3503 && t.itens["empresa/rat"].v === 2, "RH vê tudo");

// ---------- permissões do gestor ----------
let rev = t.rev;
const nega = async (n, ops, c = 403) => { const antes = (await ler(M)).rev; const x = await gravar(A, rev, ops); ok(x.c === c && (await ler(M)).rev === antes, "gestor não pode: " + n, [x.c, x.j]); ok(!/3503|Caio|salario/.test(x.t), "a recusa não conta nada: " + n, x.j); };
const bia = { nome: "Bia", cargo: "atd", carga: 40, art386: false };
await nega("gravar salário", [["equipe/bia", { ...bia, salario: 9999 }]]);
await nega("gravar o salário igual ao atual (seria adivinhar)", [["equipe/bia", { ...bia, salario: 2502 }]]);
await nega("virar gestor pelo cadastro", [["equipe/bia", { ...bia, gestor: true }]]);
await nega("mudar a própria marca de gestor", [["equipe/ana", { nome: "Ana", cargo: "atd", gestor: false }]]);
await nega("mandar gente para outro setor", [["equipe/bia", { ...bia, cargo: "fis" }]]);
await nega("puxar gente de outro setor", [["equipe/caio", { ...bia, nome: "Caio", cargo: "atd" }]]);
await nega("apagar gente de outro setor", [["equipe/caio", null]]);
await nega("ajuste de outro setor", [["ajustes/caio|2027-01-06", "T"]]);
await nega("apagar ajuste de outro setor", [["ajustes/caio|2027-01-05", null]]);
await nega("ausência de outro setor", [["ausencias/n1", { e: "caio", de: "2027-01-01", ate: "2027-01-02", tipo: "Férias" }]]);
await nega("roubar ausência de outro setor", [["ausencias/a1", { e: "bia", de: "2027-01-01", ate: "2027-01-02", tipo: "Férias" }]]);
await nega("apagar ausência de outro setor", [["ausencias/a1", null]]);
await nega("mínimo de outro setor", [["minimo/0/fis", 0]]);
for (const [k, v] of [["horario/0", { aberto: false }], ["regras/folgas", 1], ["empresa/nome", "X"], ["empresa/rat", 1], ["cargos/atd", { nome: "X" }], ["cargos/novo", { nome: "Novo" }], ["cargos/atd", null], ["feriadoAbre/2027-01-01", false], ["feriadosExtras/f1", { data: "2027-01-02", nome: "X" }], ["dpCompensacao", "sim"], ["fotos/bia", FOTO.replace("WjR9", "WjR8")], ["fotos/bia", null]]) await nega(k, [[k, v]]);
await nega("esconder uma mudança proibida no meio de outras boas", [["ajustes/bia|2027-02-01", "F"], ["regras/folgas", 1]]);
ok(!("ajustes/bia|2027-02-01" in (await ler(M)).itens), "tudo ou nada: a parte boa também não entrou");
r = await api(A, "POST", "semear", { itens: inicial }); ok(r.c === 403, "gestor não faz a carga inicial");
r = await api(A, "POST", "acesso_mudar", { id: idA, papel: "rh" }); ok(r.c === 403, "gestor não se promove");

// ---------- o que o gestor pode ----------
const pode = async (n, ops, mais) => { rev = (await ler(A)).rev; const x = await gravar(A, rev, ops, n, mais); ok(x.c === 200, "gestor pode: " + n, x.j); return x.j; };
let j = await pode("Mudou o nome da Bia", [["equipe/bia", { ...bia, nome: "Bia Silva", carga: 36, ordem: 77 }]]);
ok(!("salario" in j.itens["equipe/bia"].v) && j.itens["equipe/bia"].v.ordem === 1, "resposta sem salário; ordem não muda", j);
t = await ler(M); ok(t.itens["equipe/bia"].v.salario === 2502 && t.itens["equipe/bia"].v.carga === 36, "o salário foi preservado");
j = await pode("Colocou Gil", [["equipe/gil", { nome: "Gil", cargo: "atd", ordem: 500 }]]);
ok(j.itens["equipe/gil"].v.ordem === 5, "pessoa nova: maior ordem do setor + 1, ignorando o que veio", j.itens);
ok((await ler(M)).itens["equipe/gil"].v.salario === 2300, "pessoa nova entra com o piso do setor");
await pode("mínimo do setor dele", [["minimo/0/atd", 2]]);
await pode("Férias da Bia", [["ausencias/f1", { e: "bia", de: "2027-02-01", ate: "2027-02-10", tipo: "Férias" }], ["ajustes/bia|2027-01-05", null]]);
await pode("Gil ainda não entrou", [["ausencias/e1", { e: "gil", de: "2000-01-01", ate: "2027-01-14", tipo: "entrou" }], ["ausencias/s1", { e: "gil", de: "2028-01-01", ate: "2099-12-31", tipo: "saiu" }]]);
let h = await hist(A); ok(h.eventos[0].mudancas.map((m) => m.para.tipo).sort().join() === "entrou,saiu" && h.eventos[0].mudancas[0].nome === "Gil", "o histórico devolve o tipo da ausência", h.eventos[0]);
j = await pode("Tirou a Bia", [["equipe/bia", null]]);
ok(j.itens["fotos/bia"]?.v === null && j.itens["ausencias/f1"]?.v === null, "tirar a pessoa leva foto e ausências junto", j.itens);
j = await pode("Desfez", [["equipe/bia", { ...bia, nome: "Bia Silva", carga: 36, ordem: 1, gestor: false }], ["fotos/bia", FOTO], ["ausencias/f1", { e: "bia", de: "2027-02-01", ate: "2027-02-10", tipo: "Férias" }]]);
t = await ler(M); ok(t.itens["equipe/bia"].v.salario === 2502 && t.itens["equipe/bia"].v.ordem === 1 && t.itens["fotos/bia"].v === FOTO, "desfazer devolve salário, ordem e foto", t.itens["equipe/bia"]);
await pode("tirar", [["equipe/bia", null]]); await pode("desfazer sem mandar a foto", [["equipe/bia", { ...bia, nome: "Bia Silva" }], ["ausencias/f1", { e: "bia", de: "2027-02-01", ate: "2027-02-10", tipo: "Férias" }]]);
ok((await ler(M)).itens["fotos/bia"].v === FOTO, "a foto volta sozinha");

// ---------- ordem ----------
j = (await gravar(R, (await ler(R)).rev, [["cargos/nov", { nome: "Novo", piso: 1000 }], ["equipe/n1", { nome: "N1", cargo: "nov" }], ["equipe/n2", { nome: "N2", cargo: "nov", ordem: 0 }], ["equipe/f9", { nome: "F9", cargo: "fis", ordem: 1 }]])).j;
ok(j.itens["equipe/n1"].v.ordem === 0 && j.itens["equipe/n2"].v.ordem === 1 && j.itens["equipe/f9"].v.ordem === 4 && j.itens["equipe/n1"].v.salario === 1000, "ordem conta só o setor; setor vazio começa em 0", j.itens);
j = (await gravar(R, j.rev, [["equipe/f9", { nome: "F9", cargo: "nov", ordem: 0 }]])).j; ok(j.itens["equipe/f9"].v.ordem === 4 && j.itens["equipe/f9"].v.salario === 3200, "trocar de setor não muda a ordem nem o salário");
r = await gravar(R, j.rev, [["cargos/nov", null]]); ok(r.c === 422, "setor com gente não pode ser apagado");
r = await gravar(R, j.rev, [["cargos/nov", null], ["equipe/n1", null], ["equipe/n2", null], ["equipe/f9", null]]); ok(r.c === 200, "setor vazio pode", r.j);
rev = r.j.rev; await gravar(R, rev, [["minimo/1/com", 3]]); r = await gravar(R, rev + 1, [["cargos/com", null]]); ok(r.j.itens?.["minimo/1/com"]?.v === null, "apagar o setor leva os mínimos", r.j);

// ---------- conflito ----------
rev = (await ler(M)).rev;
r = await gravar(R, rev, [["ajustes/ana|2027-03-01", "F"]]); ok(r.c === 200, "RH marca folga");
r = await gravar(A, rev, [["ajustes/ana|2027-03-01", "T"], ["ajustes/ana|2027-03-02", "T"]]);
ok(r.c === 409 && r.j.conflito === true && r.j.quem === "Rita" && r.j.quando > 1e9 && r.j.itens["ajustes/ana|2027-03-01"].v === "F", "conflito: 409 com quem, quando e o valor atual", r.j);
ok(!("ajustes/ana|2027-03-02" in (await ler(M)).itens), "conflito não grava nada");
let nEv = (await hist(M)).eventos[0].id;
r = await gravar(A, rev, [["ajustes/ana|2027-03-01", "F"]]); ok(r.c === 200 && r.j.rev === rev + 1 && (await hist(M)).eventos[0].id === nEv, "pedir o que já está não é conflito nem vira histórico", r.j);
r = await gravar(A, rev, [["ajustes/ana|2027-03-01", "T", rev + 1]]); ok(r.c === 200, "a base do próprio item vale mais que a geral", r.j);
r = await gravar(A, rev, [["ajustes/ana|2027-03-01", "F"]]); ok(r.c === 409, "a mudança de outra pessoa no meio não passa despercebida só porque a última foi minha", r.j);
rev = (await ler(M)).rev; await gravar(A, rev, [["ajustes/ana|2027-03-03", "F"]]); r = await gravar(A, rev, [["ajustes/ana|2027-03-03", "T"]]); ok(r.c === 200, "mudança própria não é conflito");
r = await gravar(A, 99999, [["ajustes/ana|2027-03-03", "F"]]); ok(r.c === 409, "base de um banco que não existe mais: 409");
r = await gravar(F, 1, [["ajustes/caio|2027-01-05", "T"]]); ok(r.c === 200, "base 1 depois da carga vale", r.j);
r = await gravar(F, 0, [["empresa/nome", "x"]]); ok(r.c === 403, "sem permissão vem antes do conflito");

// t/f: dias fixados pelo programa
rev = (await ler(A)).rev; nEv = (await hist(M)).eventos[0].id; let n0 = (await api(M, "GET", "eu")).j.novas.total;
r = await gravar(A, rev, [["ajustes/ana|2027-04-01", "t"], ["ajustes/ana|2027-04-02", "f"], ["ajustes/ana|2027-04-03", "t"]], "Combinou a escala"); ok(r.c === 200, "gestor fixa dias", r.j);
h = await hist(M); ok(h.eventos[0].id === nEv, "evento só de t/f fica fora da lista");
ok((await api(M, "GET", "eu")).j.novas.total === n0, "e fora das novidades");
h = await hist(M, "&auto=1"); ok(h.eventos[0].auto === true && h.eventos[0].fixados === 3 && h.eventos[0].mudancas.length === 3 && h.eventos[0].mudancas.every((m) => m.auto === true && m.nome === "Ana" && /^ajustes\/ana\|2027-04-0\d$/.test(m.k)), "com auto=1 ele aparece, com a pessoa e o dia", h.eventos[0]);
rev = r.j.rev; r = await gravar(A, rev, [["ajustes/ana|2027-04-01", "F"], ["ajustes/ana|2027-04-04", "f"]], "Trocou"); h = await hist(M);
ok(h.eventos[0].auto === false && h.eventos[0].fixados === 1 && h.eventos[0].mudancas.length === 1 && h.eventos[0].mudancas[0].de === "t" && h.eventos[0].mudancas[0].para === "F", "misturado: só a mudança da pessoa aparece", h.eventos[0]);
r = await gravar(R, rev, [["ajustes/ana|2027-04-01", "f"]]); ok(r.c === 409, "t/f não passa por cima de T/F de outra pessoa");
r = await gravar(A, rev, [["ajustes/ana|2027-04-01", "t"]]); ok(r.c === 409, "nem do T/F da mesma pessoa feito em outra aba", r.j);
rev = (await ler(A)).rev; r = await gravar(A, rev, [["ajustes/ana|2027-04-01", "t"]]); ok(r.c === 200, "com a base em dia pode");
r = await gravar(A, rev, [["ajustes/ana|2027-04-01", "x"]]); ok(r.c === 422, "outro valor não");

// ---------- lápides e mudança de alcance ----------
let base = (await ler(A)).rev;
await gravar(R, base, [["ajustes/ana|2027-03-03", null], ["equipe/duda", null]]);
t = await ler(M, base); ok(t.completo === false && t.itens["ajustes/ana|2027-03-03"].v === null && t.itens["equipe/duda"].v === null, "lápides com desde > 0", t);
ok(!("equipe/duda" in (await ler(M)).itens), "sem lápides com desde = 0");
t = await ler(A, base); ok(t.itens["ajustes/ana|2027-03-03"]?.v === null && !("equipe/duda" in t.itens), "gestor recebe só as lápides do setor dele", t);
base = t.rev; t = await ler(A, base); ok(Object.keys(t.itens).length === 0 && t.rev === base && JSON.stringify(t).includes('"itens":{}'), "sem novidade: vazio");
base = (await ler(F)).rev; const biaRh = (await ler(R)).itens["equipe/bia"].v;
await gravar(R, base, [["equipe/bia", { ...biaRh, cargo: "fis" }]], "Moveu Bia para o Fiscal com salário 2502");
t = await ler(A, base); ok(["equipe/bia", "fotos/bia", "ausencias/f1"].every((k) => t.itens[k] && t.itens[k].v === null), "quem saiu do setor some da tela do gestor, com foto e ausências", t);
t = await ler(F, base); ok(t.itens["equipe/bia"]?.v?.nome === "Bia Silva" && t.itens["fotos/bia"]?.v === FOTO && t.itens["ausencias/f1"]?.v, "e aparece inteira para o gestor novo, mesmo o que é antigo", t);
ok(!("salario" in t.itens["equipe/bia"].v), "sem o salário");
r = await gravar(A, base, [["ajustes/bia|2027-05-01", "F"]]); ok(r.c === 409 && r.j.itens["equipe/bia"].v === null && r.j.quem === "Rita", "mexer em quem acabou de sair do setor é conflito", r.j);
r = await gravar(A, (await ler(A)).rev, [["ajustes/bia|2027-05-01", "F"]]); ok(r.c === 403, "e depois de atualizar é falta de permissão", r.j);
h = await hist(A); let e = h.eventos[0]; ok(e.mudancas[0].k === "equipe/bia" && e.mudancas[0].para === null && e.mudancas[0].de.nome === "Bia Silva" && !/2502|salario|fis/.test(JSON.stringify(e)), "histórico de quem perdeu a pessoa não mostra o destino nem a frase com salário", e);
h = await hist(F); e = h.eventos[0]; ok(e.mudancas[0].de === null && e.mudancas[0].para.cargo === "fis" && !/2502/.test(JSON.stringify(e)), "histórico de quem recebeu a pessoa", e);
base = (await ler(M)).rev; await gravar(R, base, [["equipe/caio", null]]); r = await gravar(F, base, [["ajustes/caio|2027-05-01", "F"]]); ok(r.c === 409 && r.j.itens["equipe/caio"]?.v === null, "mexer em quem outra pessoa acabou de tirar é conflito", r.j);
// o master muda os setores do gestor
base = (await ler(F)).rev; r = await api(M, "POST", "acesso_mudar", { id: idF, setores: ["atd"] }); ok(r.c === 200, "master troca o setor do gestor", r.j);
t = await ler(F, base); ok(t.completo === true && t.itens["equipe/ana"]?.v && Object.values(t.itens).every((x) => x.v !== null) && !Object.keys(t.itens).some((k) => /bia|duda|\/fis$|a1$/.test(k)), "alcance novo: completo, só com o que ela vê agora, sem citar o que saiu", Object.keys(t.itens));
r = await gravar(F, t.rev, [["minimo/0/fis", 3]]); ok(r.c === 403, "a permissão antiga cai na hora");
await api(M, "POST", "acesso_mudar", { id: idF, setores: ["atd", "fis"] });

// ---------- histórico ----------
rev = (await ler(M)).rev; const ana = (await ler(R)).itens["equipe/ana"].v;
await gravar(R, rev, [["equipe/ana", { ...ana, salario: 7777 }]], "Aumentou o salário da Ana para 7777");
h = await hist(A); ok(!/7777/.test(JSON.stringify(h)), "mudança só de salário não aparece para o gestor", h.eventos[0]);
h = await hist(M); ok(h.eventos[0].msg.includes("7777") && h.eventos[0].mudancas[0].de.salario === 2501 && h.eventos[0].quem === "Rita", "o master vê tudo", h.eventos[0]);
rev = (await ler(M)).rev; await gravar(R, rev, [["equipe/ana", { ...ana, nome: "Ana Paula", salario: 8888 }], ["horario/1", { aberto: true, abre: "09:00", fecha: "18:00" }]], "Ana 8888", { efeitos: [{ id: "edu", de: "2027-01-04", para: "2027-01-05" }, { id: "bia", de: "2027-01-06", para: null }, { id: "naoexiste", de: null, para: "2027-01-06" }] });
h = await hist(A); e = h.eventos[0]; ok(e.mudancas.length === 1 && e.mudancas[0].para.nome === "Ana Paula" && !/8888/.test(JSON.stringify(e)) && e.msg === "Mudou dados do seu setor", "mudança mista: o gestor vê a parte dele, sem a frase", e);
ok(e.efeitos.length === 1 && e.efeitos[0].nome === "Édu" && e.efeitosInformados === true, "efeitos do cálculo filtrados pelo setor do gestor", e.efeitos);
h = await hist(M); ok(h.eventos[0].efeitos.length === 2, "o master vê os efeitos de todos; pessoa inexistente é ignorada", h.eventos[0].efeitos);
rev = (await ler(M)).rev; for (const [n, ef] of [["demais", Array.from({ length: 201 }, () => ({ id: "ana", de: null, para: "2027-01-01" }))], ["data ruim", [{ id: "ana", de: "ontem", para: null }]], ["campo estranho", [{ id: "ana", x: 1 }]], ["não é lista", "x"]]) { r = await gravar(M, rev, [["minimo/2/atd", 2]], "x", { efeitos: ef }); ok(r.c === 422, "efeitos recusados: " + n, r.j); }
h = await hist(M, "&setor=fis"); ok(h.eventos.length && h.eventos.every((x) => x.mudancas.every((m) => ["fis", "atd", "nov"].includes(m.setor))), "filtro por setor");
h = await hist(M, "&pessoa=gil"); ok(h.eventos.length === 2 && h.eventos.every((x) => x.mudancas.every((m) => m.nome === "Gil")), "filtro por pessoa", h.eventos.length);
h = await hist(M, "&quem=" + idA); ok(h.eventos.length > 5 && h.eventos.every((x) => x.quem === "José Ângelo") && h.autores.length === 4, "filtro por quem mudou");
h = await hist(A, "&setor=fis"); ok(h.eventos.length === 0 && !h.autores, "gestor não filtra outro setor nem recebe a lista de contas");
h = await hist(R); ok(h.eventos.every((x) => x.tipo === "escala"), "RH não vê os registros de acesso"); ok((await hist(M)).eventos.some((x) => x.tipo === "acesso"), "o master vê");
let fotoH = JSON.stringify(await hist(M)); ok(!fotoH.includes("base64") && fotoH.includes('"k":"fotos/bia"'), "histórico registra a foto sem a imagem");
for (const s of ["UPDATE eventos SET msg = 'x'", "DELETE FROM eventos", "DELETE FROM mudancas", "UPDATE mudancas SET de = 'x'", "DELETE FROM efeitos"]) ok((await srv.codigo(`try { $db->exec("${s}"); echo 'passou'; } catch (Throwable $e) { echo 'travou'; }`)) === "travou", "o banco recusa: " + s);
// páginas
await srv.codigo("$m = escUsuario($db, 1); for ($i = 0; $i < 60; $i++) escGravar($db, $m, escRev($db), [['k' => 'minimo/3/atd', 'v' => 10 + $i]], 'Lote ' . $i);");
h = await hist(M); ok(h.eventos.length === 50 && h.mais === true, "50 por página", h.eventos.length);
const h2 = await hist(M, "&antes=" + h.eventos[49].id); ok(h2.eventos[0].id < h.eventos[49].id && h2.eventos[0].msg === "Lote 9", "a página seguinte continua de onde parou", h2.eventos[0]);
{ let ids = [], antes = 0; for (;;) { const p = await hist(A, "&antes=" + antes); ids.push(...p.eventos.map((x) => x.id)); if (!p.mais) break; antes = ids[ids.length - 1]; } ok(new Set(ids).size === ids.length && ids.length > 60, "gestor pagina sem repetir nem pular", ids.length); }

// ---------- última visita ----------
r = await api(M, "GET", "eu"); ok(r.j.novas.porPessoa.every((p) => p.nome !== "Hiago") && r.j.novas.total === r.j.novas.porPessoa.reduce((s, p) => s + p.n, 0) && r.j.novas.total > 10, "novidades do master: só dos outros", r.j.novas);
const ult = (await hist(M)).eventos[0].id; r = await api(M, "POST", "historico_visto", { id: ult }); ok(r.j.visto === ult && r.j.novas.total === 0 && r.j.vistoEm > 1e9, "marcar como visto zera", r.j);
r = await api(M, "POST", "historico_visto", { id: 1 }); ok(r.j.visto === ult, "não volta para trás"); r = await api(R, "POST", "historico_visto", { id: 999999 }); ok(r.j.visto === ult, "não passa do último registro", r.j);
r = await api(M, "POST", "historico_visto", { id: "1" }); ok(r.c === 422, "visto só com número");
await api(A, "POST", "historico_visto", { id: ult }); rev = (await ler(M)).rev;
await gravar(R, rev, [["minimo/4/fis", 9]]); await gravar(R, rev + 1, [["equipe/ana", { ...ana, nome: "Ana Paula", salario: 9999 }]]);
r = await api(A, "GET", "eu"); ok(r.j.novas.total === 0, "novidades do gestor respeitam o alcance", r.j.novas); r = await api(M, "GET", "eu"); ok(r.j.novas.total === 2 && r.j.novas.porPessoa[0].nome === "Rita" && r.j.novas.porPessoa[0].n === 2, "o master conta as duas", r.j.novas);
const novoG = (await api(M, "POST", "acesso_criar", { nome: "Nina", papel: "gestor", setores: ["atd"] })).j; r = await form({ acao: "criar_senha", codigo: novoG.codigo, senha: "senha da nina" }); ok((await api(cookieDe(r), "GET", "eu")).j.novas.total === 0, "conta nova não começa com o histórico inteiro como novidade");

// ---------- entradas maliciosas ----------
rev = (await ler(M)).rev; const ruim = async (n, k, v, c = 422) => { const x = await gravar(M, rev, [[k, v]]); ok(x.c === c, "recusado: " + n, [x.c, x.j]); };
for (const k of ["__proto__", "equipe/__proto__", "equipe/constructor", "fotos/toString", "equipe/", "equipe/a/b", "equipe/a b", "equipe/a\n", "equipe/../x", "equipe/é", "nada/x", "horario/7", "horario/00", "minimo/0", "minimo/9/atd", "minimo/0/constructor", "ajustes/ana", "ajustes/ana|2027-13-01", "ajustes/ana|2027-02-30", "ajustes/ana|2027-01-01|x", "feriadoAbre/ontem", "regras/outra", "empresa/cnpj", "dpCompensacao/x", "", 5, null, ["a"], "equipe/" + "a".repeat(300), "x' OR 1=1 --"]) await ruim("chave " + JSON.stringify(k).slice(0, 60), k, "T");
for (const [n, k, v] of [["pessoa com campo estranho", "equipe/z", { nome: "Z", cargo: "atd", papel: "master" }], ["nome com HTML", "equipe/z", { nome: "<img src=x onerror=alert(1)>", cargo: "atd" }], ["nome vazio", "equipe/z", { nome: " ", cargo: "atd" }], ["nome que não é texto", "equipe/z", { nome: ["a"], cargo: "atd" }], ["setor inexistente", "equipe/z", { nome: "Z", cargo: "zzz" }], ["sem setor", "equipe/z", { nome: "Z" }], ["salário negativo", "equipe/z", { nome: "Z", cargo: "atd", salario: -1 }], ["salário em texto", "equipe/z", { nome: "Z", cargo: "atd", salario: "1e3" }], ["art386 em texto", "equipe/z", { nome: "Z", cargo: "atd", art386: "sim" }],
  ["hora ruim", "horario/0", { aberto: true, abre: "25:00" }], ["apagar horário", "horario/0", null], ["apagar regra", "regras/folgas", null], ["regra fora do limite", "regras/folgas", 9], ["mínimo quebrado", "minimo/0/atd", 1.5], ["ausência ao contrário", "ausencias/z", { e: "ana", de: "2027-02-02", ate: "2027-02-01" }], ["ausência de ninguém", "ausencias/z", { e: "ninguem", de: "2027-02-01", ate: "2027-02-02" }], ["ajuste de ninguém", "ajustes/ninguem|2027-01-01", "T"], ["foto de ninguém", "fotos/ninguem", FOTO], ["regime", "empresa/regime", "mei"],
  ["foto que não é imagem", "fotos/ana", "data:image/png;base64," + Buffer.from("<script>alert(1)</script>").toString("base64")], ["foto svg", "fotos/ana", "data:image/svg+xml;base64,PHN2Zz4="], ["foto com tipo trocado", "fotos/ana", FOTO.replace("png", "jpeg")], ["foto com aspas", "fotos/ana", FOTO + '" onerror="x'], ["foto de fora", "fotos/ana", "https://mal.com/x.png"], ["foto enorme", "fotos/ana", "data:image/png;base64," + "A".repeat(210000)]]) await ruim(n, k, v);
for (const [n, c, http] of [["sem ops", { base: rev }, 422], ["ops vazio", { base: rev, ops: [] }, 422], ["ops objeto", { base: rev, ops: { a: 1 } }, 422], ["op sem v", { base: rev, ops: [{ k: "dpCompensacao" }] }, 422], ["base em texto", { base: "0", ops: [{ k: "dpCompensacao", v: "sim" }] }, 422], ["base negativa", { base: -1, ops: [{ k: "dpCompensacao", v: "sim" }] }, 422], ["chave repetida", { base: rev, ops: [{ k: "dpCompensacao", v: "sim" }, { k: "dpCompensacao", v: "nao" }] }, 422], ["não é JSON", "{{{", 422], ["vazio", "", 422], ["aninhado demais", "[".repeat(100) + "]".repeat(100), 422], ["3001 ops", { base: rev, ops: Array.from({ length: 3001 }, () => ({ k: "x", v: 1 })) }, 413], ["corpo de 5 MB", JSON.stringify({ x: "a".repeat(5e6) }), 413]]) { r = await api(M, "POST", "gravar", c); ok(r.c === http, "pedido recusado: " + n, [r.c, r.j]); }
ok((await ler(M)).rev === rev, "nenhum pedido ruim mudou o banco");
r = await gravar(M, rev, [["dpCompensacao", "sim"]], "<b>oi</b>\u0000 " + "é".repeat(400)); h = await hist(M); ok(r.c === 200 && !/[<>]/.test(h.eventos[0].msg) && [...h.eventos[0].msg].length <= 200, "a frase é limpa e cortada", h.eventos[0].msg);
r = await srv.pedir("POST", "/api/escala.php?acao=gravar", { cab: { cookie: "ce_escala=" + M, "content-type": "application/json" }, corpo: "{}" }); ok(r.c === 403, "POST sem X-Requested-With: 403");
r = await api(M, "GET", "gravar"); ok(r.c === 405, "gravar por GET: 405"); r = await api(M, "POST", "itens", {}); ok(r.c === 405, "ler por POST: 405"); r = await api(M, "GET", "outra"); ok(r.c === 404, "ação desconhecida: 404"); r = await srv.pedir("GET", "/api/escala.php?acao[]=eu", { cab: { cookie: "ce_escala=" + M } }); ok(r.c === 404, "ação em lista: 404", r.c);
r = await srv.pedir("GET", "/api/escala.php?acao=historico&setor[]=x&antes=abc&quem=-1", { cab: { cookie: "ce_escala=" + M } }); ok(r.c === 200, "filtros estranhos não quebram", r.t.slice(0, 200));

// ---------- volume ----------
rev = (await ler(M)).rev; const dias = Array.from({ length: 250 }, (_, i) => new Date(Date.UTC(2028, 0, 1 + i)).toISOString().slice(0, 10));
const eq = Object.fromEntries(Array.from({ length: 9 }, (_, i) => ["equipe/v" + i, { nome: "V" + i, cargo: "atd" }])); await gravar(M, rev, Object.entries(eq)); rev++;
const muitos = Array.from({ length: 9 }, (_, i) => dias.map((d, k) => [`ajustes/v${i}|${d}`, k % 7 > 4 ? "f" : "t"])).flat().slice(0, 2200);
let t0 = performance.now(); r = await gravar(A, rev, muitos, "Fixou"); const ms = Math.round(performance.now() - t0); ok(r.c === 200 && Object.keys(r.j.itens).length === 2200, "2.200 dias fixados de uma vez", r.j.erro); ok(ms < 5000, "em tempo razoável", ms);
t0 = performance.now(); r = await gravar(F, rev, muitos, "Fixou igual"); const ms2 = Math.round(performance.now() - t0); ok(r.c === 200 && r.j.rev === rev + 1, "outra pessoa fixar os mesmos 2.200 não é conflito", r.j.erro);
t0 = performance.now(); await ler(A); const ms3 = Math.round(performance.now() - t0); t0 = performance.now(); await ler(A, rev + 1); const ms4 = Math.round(performance.now() - t0);
console.log(`tempo (WebAssembly): gravar 2.200 = ${ms} ms; repetir os 2.200 = ${ms2} ms; ler tudo = ${ms3} ms; checar novidade = ${ms4} ms`);

// ---------- revisão da supervisão ----------
const revM = async () => (await ler(M)).rev;
// 1: trocar t por f, ou tirar, muda a folga de alguém
rev = await revM(); await gravar(R, rev, [["ajustes/edu|2027-06-01", "t"], ["ajustes/edu|2027-06-02", "f"]], "Fixou");
await gravar(R, rev + 1, [["ajustes/edu|2027-06-01", "f"], ["ajustes/edu|2027-06-02", null]], "Trocou fixados"); h = await hist(M);
ok(h.eventos[0].msg === "Trocou fixados" && h.eventos[0].auto === false && h.eventos[0].fixados === 0 && h.eventos[0].mudancas.length === 2 && h.eventos[0].mudancas[0].de === "t" && h.eventos[0].mudancas[1].para === null, "t por f e t/f apagado aparecem no histórico", h.eventos[0]);
ok(h.eventos[1].msg !== "Fixou" && (await hist(M, "&auto=1")).eventos[1].mudancas.map((m) => m.k).join() === "ajustes/edu|2027-06-01,ajustes/edu|2027-06-02", "o primeiro preenchimento só com auto=1, com pessoa e dia");
ok((await hist(A, "&auto=1&pessoa=edu")).eventos.length >= 2 && !(await hist(A, "&pessoa=edu")).eventos.some((x) => x.msg === "Fixou"), "filtro por pessoa respeita o automático");

// 2 e 3: trancar alguém de propósito, IPv6 e entrada certa
await soltar(); const apDe = (x) => /ce_escala_ap=([^;"]+)/.exec(JSON.stringify(x.h["set-cookie"] || ""))?.[1];
r = await entrar("Rita", "segunda feira", { ip: "10.1.0.1" }); const ap = apDe(r), ckR2 = r.ck; ok(ap && /ce_escala_ap=[^"]*HttpOnly/i.test(JSON.stringify(r.h["set-cookie"])), "o aparelho fica conhecido, em cookie HttpOnly");
r = await srv.pedir("GET", "/api/escala.php?acao=eu", { cab: { cookie: "ce_escala_ap=" + ap } }); ok(r.c === 401, "o cookie do aparelho não dá acesso");
await srv.codigo("for ($i = 0; $i < 20; $i++) escContarTentativa($db, ['p|rita' => 99]);");
r = await entrar("Rita", "segunda feira", { ip: "10.1.0.1" }); ok(r.c === 429, "de fora, a pessoa está trancada", r.c);
r = await entrar("Rita", "segunda feira", { ip: "10.1.0.1", cab: { cookie: "ce_escala_ap=" + ap } }); ok(r.ck, "do aparelho dela, entra mesmo assim", r.c);
await srv.codigo("for ($i = 0; $i < 20; $i++) escContarTentativa($db, ['p|rita' => 99, 'p|hiago' => 99]);");
r = await entrar("Hiago", PIN, { ip: "10.1.0.2", cab: { cookie: "ce_escala_ap=" + ap } }); ok(r.c === 429, "o aparelho de uma pessoa não vale para outra", r.c);
r = await entrar("Rita", "segunda feira", { ip: "10.1.0.2", cab: { cookie: "ce_escala_ap=" + ap.replace(/.$/, (x) => (x === "0" ? "1" : "0")) } }); ok(r.c === 429, "aparelho falsificado não vale", r.c);
for (let i = 0; i < 10; i++) r = await entrar("Rita", "errada" + i, { ip: "10.1.1." + i, cab: { cookie: "ce_escala_ap=" + ap } }); ok(r.c === 401, "10 erros no aparelho conhecido");
r = await entrar("Rita", "segunda feira", { ip: "10.1.1.99", cab: { cookie: "ce_escala_ap=" + ap } }); ok(r.c === 429, "o aparelho conhecido também tem limite", r.c);
await soltar(); for (let i = 0; i < 5; i++) await entrar("Rita", "errada", { ip: `2001:db8:1:2::${i}` });
r = await entrar("Rita", "segunda feira", { ip: "2001:db8:1:2:ffff::9" }); ok(r.c === 429, "IPv6: a mesma rede /64 conta como um endereço só", r.c);
r = await entrar("Rita", "segunda feira", { ip: "2001:db8:1:3::1" }); ok(r.ck, "outra rede IPv6 entra");
await soltar(); await srv.codigo("for ($i = 0; $i < 28; $i++) escContarTentativa($db, ['i|10.6.6.6' => 99]);");
for (let i = 0; i < 4; i++) r = await entrar("Rita", "segunda feira", { ip: "10.6.6.6" }); ok(r.ck, "entradas certas não gastam o limite do endereço", r.c);
await entrar("Rita", "errada", { ip: "10.6.6.6" }); await entrar("Rita", "errada", { ip: "10.6.6.6" }); r = await entrar("Rita", "segunda feira", { ip: "10.6.6.6" }); ok(r.c === 429, "e também não zeram os erros dos outros", r.c);
await soltar();

// 4: a frase do RH
rev = await revM(); await gravar(R, rev, [["ajustes/ana|2027-07-01", "F"], ["ajustes/edu|2027-07-01", "F"]], "Folga da Ana e do Edu");
h = await hist(A, "&pessoa=ana"); ok(h.eventos[0].msg === "Folga da Ana e do Edu" && h.eventos[0].mudancas.length === 1, "filtrar por pessoa não troca uma frase que o gestor pode ver", h.eventos[0]);
await gravar(R, rev + 1, [["ajustes/ana|2027-07-02", "F"], ["ajustes/f1|2027-07-02", "t"], ["equipe/f1", { nome: "Fiscal Um", cargo: "fis" }]], "Ana e Fiscal Um");
ok((await hist(A)).eventos[0].msg === "Mudou dados do seu setor", "frase escondida quando a gravação tem gente de outro setor");
await gravar(R, rev + 2, [["ajustes/ana|2027-07-03", "F"], ["ajustes/f1|2027-07-03", "t"]], "Ana e fixou Fiscal Um"); ok((await hist(A)).eventos[0].msg === "Mudou dados do seu setor", "mesmo que seja só um dia fixado pelo programa");
await gravar(R, rev + 3, [["ajustes/ana|2027-07-04", "F"]], "Ana; Fiscal Um mudou junto", { efeitos: [{ id: "f1", de: "2027-07-04", para: "2027-07-05" }] }); h = await hist(A); ok(h.eventos[0].msg === "Mudou dados do seu setor" && h.eventos[0].efeitos.length === 0, "ou só um efeito do cálculo", h.eventos[0]);

// 5: tirar alguém com algo que outro acabou de lançar
rev = await revM(); await gravar(R, rev, [["ausencias/nv", { e: "gil", de: "2027-08-01", ate: "2027-08-05", tipo: "Atestado" }]]);
r = await gravar(A, rev, [["equipe/gil", null]]); ok(r.c === 409 && r.j.quem === "Rita" && r.j.itens["ausencias/nv"]?.v?.tipo === "Atestado" && (await ler(M)).itens["equipe/gil"], "tirar a pessoa com ausência nova de outro: 409 e nada muda", r.j);
r = await gravar(A, rev + 1, [["equipe/gil", null, 1]]); ok(r.c === 200 && r.j.itens["ausencias/nv"].v === null, "com a tela em dia, tira e leva junto (a base do item pode ser antiga)", r.j);

// 7: salário não chega ao gestor nem atrapalha
rev = (await ler(A)).rev; const edu = (await ler(R)).itens["equipe/edu"].v, revEdu = (await ler(A)).itens["equipe/edu"].rev;
await gravar(R, rev, [["equipe/edu", { ...edu, salario: 4321 }], ["cargos/atd", { nome: "Atendimento", piso: 2345, ordem: 0 }]]);
t = await ler(A, rev); ok(t.rev === rev + 1 && Object.keys(t.itens).length === 0 && (await ler(A)).itens["equipe/edu"].rev === revEdu, "mudança só de salário ou piso não reenvia nada ao gestor", t);
r = await gravar(A, rev, [["equipe/edu", { nome: "Édu Lima", cargo: "atd", carga: 40, art386: false }]]); ok(r.c === 200 && (await ler(M)).itens["equipe/edu"].v.salario === 4321, "nem gera conflito, e o salário novo fica", r.j);
r = await gravar(R, rev + 1, [["equipe/edu", { ...edu, salario: 1 }]]); ok(r.c === 409, "para o RH continua sendo conflito");
await gravar(R, await revM(), [["equipe/edu", { ...edu, nome: "Édu L." }]]); r = await gravar(A, rev + 2, [["equipe/edu", { nome: "Edu", cargo: "atd" }]]); ok(r.c === 409, "mudança de nome continua sendo conflito para o gestor");

// 8: a foto que o RH tirou antes não volta
rev = await revM(); await gravar(R, rev, [["fotos/ana", FOTO]]); await gravar(R, rev + 1, [["fotos/ana", null]]);
await gravar(A, rev + 2, [["equipe/ana", null]]); r = await gravar(A, rev + 3, [["equipe/ana", { nome: "Ana Paula", cargo: "atd" }]]); ok(r.c === 200 && !(await ler(M)).itens["fotos/ana"], "desfazer não traz a foto que o RH já tinha tirado", r.j);
r = await gravar(A, rev + 4, [["fotos/ana", FOTO]]); ok(r.c === 403, "nem o gestor consegue mandá-la de volta");

// 9: acesso mudado entre a conferência da sessão e a leitura
ok((await srv.codigo(`$u = escUsuario($db, ${idF}); $db->exec("UPDATE usuarios SET ativo = 0 WHERE id = ${idF}"); try { escItens($db, $u, 0); echo 'leu'; } catch (EscErro $e) { echo $e->http; } $db->exec("UPDATE usuarios SET ativo = 1 WHERE id = ${idF}"); $u['papel'] = 'rh'; echo ' ', strpos(json_encode(escItens($db, $u, 0)), 'salario') === false ? 'limpo' : 'vazou';`)) === "401 limpo", "a leitura confere o acesso de novo, com o banco parado");

// 10: caractere de controle
r = await entrar("Rita", "segunda\u0000feira"); ok(r.c === 422, "senha com caractere de controle na entrada: 422", r.c);
const cz = (await api(M, "POST", "acesso_criar", { nome: "Zoe", papel: "rh" })).j.codigo; for (const x of ["\u0000", "\t", "\u007f"]) { r = await form({ acao: "criar_senha", codigo: cz, senha: "senha boa" + x }); ok(r.c === 422 && r.t.includes("Crie sua senha"), "e na criação: 422", r.c); }

// E: hash de custo antigo
await srv.codigo(`$db->prepare("UPDATE meta SET valor = ? WHERE chave = 'hash_falso'")->execute([password_hash('x', PASSWORD_BCRYPT, ['cost' => 5])]); $h = password_hash('segunda feira', PASSWORD_BCRYPT, ['cost' => 5]); $db->prepare("UPDATE usuarios SET senha = ? WHERE nome = 'Rita'")->execute([$h]); $db->prepare("UPDATE sessoes SET selo = ? WHERE usuario_id = (SELECT id FROM usuarios WHERE nome = 'Rita')")->execute([hash('sha256', 'escala|' . $h)]);`);
await entrar("Ninguém", "qualquer coisa"); r = await entrar("Rita", "segunda feira"); ok(r.ck && (await api(ckR2, "GET", "eu")).c === 200, "senha com hash antigo entra e não derruba as outras sessões");
ok((await srv.codigo("echo password_needs_rehash(escMeta($db, 'hash_falso'), PASSWORD_DEFAULT) ? 'velho' : 'novo', ' ', password_needs_rehash($db->query(\"SELECT senha FROM usuarios WHERE nome = 'Rita'\")->fetchColumn(), PASSWORD_DEFAULT) ? 'velho' : 'novo';")) === "novo novo", "o hash falso e o da pessoa são refeitos");
await soltar();

// ---------- cargo da pessoa ("funcao"; "cargo" é o setor) ----------
const txtBanco = (k) => srv.codigo(`$s = $db->prepare('SELECT valor FROM itens WHERE chave = ?'); $s->execute(['${k}']); echo $s->fetchColumn();`);
const daBase = async (ck, k) => (await ler(ck)).itens[k]?.v;
rev = await revM(); r = await gravar(R, rev, [["equipe/k1", { nome: "Kiko", cargo: "atd", salario: 2600 }], ["equipe/k2", { nome: "Lia", cargo: "fis", funcao: "  Analista Fiscal " }], ["equipe/k3", { nome: "Leo", cargo: "atd", funcao: "" }]], "Entraram");
ok(r.c === 200 && r.j.itens["equipe/k2"].v.funcao === "Analista Fiscal" && !("funcao" in r.j.itens["equipe/k1"].v) && !("funcao" in r.j.itens["equipe/k3"].v), "o cargo entra aparado, e só quando não é vazio", r.j);
ok(!/funcao/.test((await txtBanco("equipe/k1")) + (await txtBanco("equipe/k3"))), "sem cargo, o texto guardado é o de antes", await txtBanco("equipe/k3"));
rev = r.j.rev; r = await gravar(R, rev, [["equipe/k1", { ...(await daBase(R, "equipe/k1")), funcao: "" }], ["equipe/k2", await daBase(R, "equipe/k2")]]); ok(r.c === 200 && r.j.rev === rev, "vazio em quem não tem, ou o mesmo cargo, não é mudança", r.j);
const kiko = { nome: "Kiko", cargo: "atd", carga: 40, art386: false };
r = await gravar(A, rev, [["equipe/k1", { ...kiko, funcao: "Assistente" }]], "Cargo do Kiko"); ok(r.c === 200 && r.j.itens["equipe/k1"].v.funcao === "Assistente" && !("salario" in r.j.itens["equipe/k1"].v), "gestor muda o cargo de quem é do setor dele", r.j);
ok((await daBase(M, "equipe/k1")).salario === 2600, "e o salário fica");
h = await hist(A); ok(h.eventos[0].msg === "Cargo do Kiko" && !("funcao" in h.eventos[0].mudancas[0].de) && h.eventos[0].mudancas[0].para.funcao === "Assistente", "o cargo aparece no histórico, com o antes e o depois", h.eventos[0]);
r = await gravar(R, rev, [["equipe/k1", { ...kiko, funcao: "Auxiliar" }]]); ok(r.c === 409 && r.j.quem === "José Ângelo" && r.j.itens["equipe/k1"].v.funcao === "Assistente", "dois mudando o cargo: conflito, com o valor de agora", r.j);
rev = await revM(); await gravar(R, rev, [["equipe/k1", { ...kiko, funcao: "Auxiliar" }]], "RH trocou o cargo"); t = await ler(A, rev); ok(t.itens["equipe/k1"]?.v.funcao === "Auxiliar", "a troca do RH chega ao gestor", t);
ok((await hist(A)).eventos[0].msg === "RH trocou o cargo", "com a frase, porque nada foi escondido");
r = await gravar(A, rev, [["equipe/k1", { ...kiko, nome: "Kiko Reis" }]]); ok(r.c === 409, "e é conflito para o gestor que ainda não viu");
rev = await revM(); r = await gravar(A, rev, [["equipe/k1", { ...kiko, nome: "Kiko Reis" }]]); ok(r.c === 200 && r.j.itens["equipe/k1"].v.funcao === "Auxiliar", "página antiga, sem o campo, não apaga o cargo", r.j);
rev = await revM(); await gravar(R, rev, [["equipe/k1", { ...(await daBase(R, "equipe/k1")), salario: 2700 }]]); t = await ler(A, rev); ok(Object.keys(t.itens).length === 0, "com cargo, mudar só o salário continua sem aparecer para o gestor", t);
await gravar(A, rev + 1, [["equipe/k1", null]]); r = await gravar(A, rev + 2, [["equipe/k1", { ...kiko, nome: "Kiko Reis" }]]); ok(r.j.itens?.["equipe/k1"]?.v?.funcao === "Auxiliar" && (await daBase(M, "equipe/k1")).salario === 2700, "desfazer a retirada devolve o cargo, mesmo sem mandar", r.j);
r = await gravar(A, await revM(), [["equipe/k1", { ...kiko, nome: "Kiko Reis", funcao: "" }]]); ok(r.c === 200 && !("funcao" in r.j.itens["equipe/k1"].v) && !/funcao/.test(await txtBanco("equipe/k1")), "vazio apaga o cargo", r.j);
h = await hist(M); ok(h.eventos[0].mudancas[0].de.funcao === "Auxiliar" && !("funcao" in h.eventos[0].mudancas[0].para), "apagar o cargo fica no histórico", h.eventos[0]);
rev = await revM(); r = await gravar(A, rev, [["equipe/k2", { nome: "Lia", cargo: "fis", funcao: "Outra" }]]); ok(r.c === 403 && !/Lia|Analista/.test(r.t), "gestor não muda o cargo de outro setor, nem fica sabendo dele", r.j); ok(!/Analista Fiscal/.test(JSON.stringify(await ler(A)) + JSON.stringify(await hist(A))), "nem vê");
for (const [n, f] of [["com HTML", "<b>Chefe"], ["com quebra de linha", "Analista\nFiscal"], ["que não é texto", ["a"]], ["em número", 5], ["com 61 letras", "é".repeat(61)]]) { r = await gravar(M, rev, [["equipe/k2", { nome: "Lia", cargo: "fis", funcao: f }]]); ok(r.c === 422, "cargo recusado: " + n, r.j); }
r = await gravar(M, rev, [["equipe/k2", { nome: "Lia", cargo: "fis", funcao: "é".repeat(60) }]]); ok(r.c === 200, "60 letras com acento cabem", r.j);

// ---------- muitas fotos de uma vez ----------
// PNG de verdade com enchimento depois do fim: cada uma diferente e do tamanho pedido
const fotoDe = (kb) => "data:image/png;base64," + Buffer.concat([Buffer.from(FOTO.split(",")[1], "base64"), randomBytes(Math.floor(kb * 768) - 90)]).toString("base64");
const gente = Array.from({ length: 60 }, (_, i) => "g" + i); await gravar(R, await revM(), gente.map((g, i) => ["equipe/" + g, { nome: "Pessoa " + i, cargo: i % 2 ? "fis" : "atd" }]));
const lote = (kb) => gente.map((g) => ["fotos/" + g, fotoDe(kb)]), nFotos = async () => Object.keys((await ler(M)).itens).filter((k) => /^fotos\/g\d/.test(k)).length;
let L = lote(40); rev = await revM(); const maxEv = (await hist(M)).eventos[0].id;
r = await gravar(A, rev, L); ok(r.c === 403, "gestor não manda fotos", r.j.erro); r = await gravar(A, rev, [L[0]]); ok(r.c === 403, "nem uma só, do setor dele", r.j.erro);
r = await gravar(R, rev, [...L.slice(0, 59), ["fotos/ninguem", L[59][1]]]); ok(r.c === 422 && /não está na equipe/.test(r.j.erro), "uma pessoa inexistente recusa o lote", r.j.erro);
r = await gravar(R, rev, [...L.slice(0, 59), ["fotos/g59", FOTO.replace("png", "jpeg")]]); ok(r.c === 422 && /foto/.test(r.j.erro), "uma foto inválida também", r.j.erro);
r = await gravar(R, rev, [...L.slice(0, 59), ["fotos/g59", fotoDe(201)]]); ok(r.c === 422 && /200 KB/.test(r.j.erro), "e uma grande demais", r.j.erro);
r = await gravar(R, rev, lote(70)); ok(r.c === 413, "lote acima de 4 MB: 413", r.j.erro);
ok((await nFotos()) === 0 && (await revM()) === rev && (await hist(M, "&auto=1")).eventos[0].id === maxEv, "nenhum lote recusado gravou parte, nem no histórico");
let tf = performance.now(); r = await gravar(R, rev, L, "Enviou 60 fotos"); const msF = Math.round(performance.now() - tf);
t = await ler(M); ok(r.c === 200 && r.j.rev === rev + 1 && L.every(([k, v]) => t.itens[k]?.v === v), "RH grava 60 fotos de uma vez, sem mudar nenhuma", r.j.erro); ok(msF < 5000, "60 fotos em tempo razoável", msF);
h = await hist(M); e = h.eventos[0]; ok(h.eventos[1].id === maxEv && e.msg === "Enviou 60 fotos" && e.total === 60 && e.mudancas.length === 60 && e.mudancas.every((m) => m.de === null && m.para === true && /^Pessoa \d+$/.test(m.nome)), "um registro só no histórico, com o nome de cada pessoa", [e.msg, e.total]);
ok(!JSON.stringify(h).includes("base64") && +(await srv.codigo("echo $db->query(\"SELECT MAX(LENGTH(COALESCE(de, '')) + LENGTH(COALESCE(para, ''))) FROM mudancas WHERE chave LIKE 'fotos/%'\")->fetchColumn();")) <= 8, "sem as imagens, nem no banco");
t = await ler(A, rev); ok(Object.keys(t.itens).length === 30 && t.itens["fotos/g0"].v === L[0][1] && !t.itens["fotos/g1"], "o gestor recebe só as do setor dele", Object.keys(t.itens).length);
r = await gravar(R, rev, L, "De novo"); ok(r.c === 200 && r.j.rev === rev + 1, "mandar o mesmo lote de novo (rede que caiu) não vira outra mudança", r.j.erro);
L = lote(50); r = await gravar(M, rev, L, "Trocou as fotos"); ok(r.c === 409 && r.j.quem === "Rita", "trocar fotos sem ter visto as do RH é conflito", r.j.erro);
r = await gravar(M, rev + 1, L, "Trocou as fotos"); e = (await hist(M)).eventos[0]; ok(r.c === 200 && e.total === 60 && e.mudancas.every((m) => m.de === true && m.para === true), "master troca as 60 (3 MB)", r.j.erro);
// memória do pedido inteiro no pior caso: corpo de quase 4 MB, trocando fotos que já existem
const mem = +(await srv.codigo(`$ops = []; for ($i = 0; $i < 60; $i++) $ops[] = ['k' => 'fotos/g' . $i, 'v' => 'data:image/png;base64,' . base64_encode(base64_decode('${FOTO.split(",")[1]}') . random_bytes(48000))]; $t = json_encode(['ops' => $ops], ESC_JSON); unset($ops); $in = json_decode($t, true, 12); $r = json_encode(escGravar($db, escUsuario($db, 1), escRev($db), $in['ops'], 'Memória')); echo round(memory_get_peak_usage(true) / 1048576);`));
ok(mem > 0 && mem < 64, "memória do pedido bem abaixo dos 128 MB comuns em hospedagem", mem);
console.log(`60 fotos de 40 KB (WebAssembly): ${msF} ms; pico de memória com 3,8 MB: ${mem} MB`);
r = await gravar(R, await revM(), gente.map((g) => ["equipe/" + g, null]), "Tirou"); ok(r.c === 200 && (await nFotos()) === 0, "tirar as pessoas leva as fotos", r.j.erro);

// ---------- segunda revisão ----------
// ausências: só os motivos da tela
rev = await revM(); const aus = (tipo, x = {}) => ({ e: "edu", de: "2027-09-01", ate: "2027-09-02", ...(tipo === undefined ? {} : { tipo }), ...x });
r = await gravar(A, rev, ["Férias", "Atestado", "Falta", "Outro", "entrou", "saiu", undefined].map((x, i) => ["ausencias/m" + i, aus(x)])); ok(r.c === 200 && r.j.itens["ausencias/m6"].v.tipo === "Férias", "todos os motivos da tela valem", r.j); rev = r.j.rev;
for (const x of ['F"onpointermove="alert(1)', "férias", "Férias ", "", 0, true, ["Férias"], "Folga"]) { r = await gravar(M, rev, [["ausencias/m0", aus(x)]]); ok(r.c === 422, "motivo recusado: " + JSON.stringify(x), r.j); }
await srv.codigo(`$db->prepare("UPDATE itens SET valor = ?, ultimo = ? WHERE chave = 'ausencias/m1'")->execute(array_fill(0, 2, '{"e":"edu","de":"2027-09-01","ate":"2027-09-02","tipo":"x\\"onclick=\\"y"}'));`);
for (const [n, ck] of [["master", M], ["gestor", A]]) { t = await ler(ck); ok(t.itens["ausencias/m1"].v.tipo === "Outro" && !/onclick/.test(JSON.stringify(t)), "motivo antigo fora da lista sai como Outro: " + n, t.itens["ausencias/m1"]); }
r = await gravar(A, rev, [["ausencias/m0", aus("Falta")], ["ajustes/edu|2027-09-05", "F"]]); ok(r.c === 200, "e não impede gravar o resto", r.j);
r = await gravar(A, r.j.rev, [["ausencias/m1", aus("Outro", { ate: "2027-09-09" })]]); ok(r.c === 200 && !/onclick/.test(JSON.stringify([await hist(M), await hist(A)])), "nem mudar as datas dela; o texto antigo não sai no histórico", r.j);

// outra conta entrou no mesmo navegador
const comQuem = (ck, id, m, q, b) => api(ck, m, q, b, { cab: { "x-escala-quem": String(id) } }); rev = await revM(); const evs = async () => +(await srv.codigo("echo $db->query('SELECT COUNT(*) FROM eventos')->fetchColumn(), 0;"));
const nEvs = await evs();
for (const [m, q, b] of [["GET", "eu"], ["GET", "itens&desde=0"], ["GET", "historico"], ["GET", "acessos"], ["GET", "nada"], ["POST", "gravar", { base: rev, msg: "x", ops: [{ k: "dpCompensacao", v: "nao" }] }], ["POST", "semear", { itens: inicial }], ["POST", "historico_visto", { id: 1 }], ["POST", "acesso_criar", { nome: "Intrusa", papel: "rh" }], ["POST", "acesso_codigo", { id: idA }], ["POST", "acesso_mudar", { id: idA, ativo: false }], ["POST", "sair", {}]]) {
  r = await comQuem(M, idA, m, q, b); ok(r.c === 409 && r.j.trocou === true && r.j.ok === false && r.j.erro === "Outra conta entrou neste navegador. Atualize a página." && Object.keys(r.j).sort().join() === "erro,ok,trocou,versao", "conta trocada: nada em " + q, [r.c, r.j]);
}
ok((await evs()) === nEvs && (await revM()) === rev, "conta trocada: nada foi gravado, e a sessão continua");
for (const x of ["", "01", "1 OR 1=1", "abc"]) { r = await comQuem(M, x, "GET", "eu"); ok(r.c === 409, "id estranho também: " + x, r.c); }
r = await comQuem(M, 1, "GET", "eu"); ok(r.c === 200 && r.j.eu.id === 1, "a mesma conta passa", r.j); r = await comQuem(M, 1, "POST", "gravar", { base: rev, msg: "x", ops: [{ k: "minimo/5/atd", v: 4 }] }); ok(r.c === 200, "e grava", r.j);
r = await comQuem("0".repeat(64), 1, "GET", "eu"); ok(r.c === 401 && !r.j.trocou, "sem sessão continua 401", r.j);

// versão da página
const v0 = (await api(M, "GET", "eu")).j.versao; ok(/^[0-9a-f]{12}$/.test(v0), "versao curta, sem data nem tamanho à vista", v0);
for (const [n, p] of [["itens", api(A, "GET", "itens")], ["historico", api(R, "GET", "historico")], ["gravar", gravar(M, await revM(), [["minimo/5/atd", 5]])], ["403", api(R, "GET", "acessos")], ["404", api(M, "GET", "nada")], ["405", api(M, "GET", "gravar")], ["409", gravar(M, 99999, [["minimo/5/atd", 6]])], ["413", api(M, "POST", "gravar", "x".repeat(4194305))], ["422", api(M, "POST", "gravar", "{")]]) { const x = await p; ok(x.j.versao === v0 && (!+n || x.c === +n), "versao em " + n, [x.c, x.j.versao]); }
r = await api(null, "GET", "eu"); ok(r.c === 401 && !("versao" in r.j), "sem sessão não sai versao", r.j);
pagina(PAGINA + "<!-- nova -->"); const v1 = (await api(M, "GET", "eu")).j.versao; ok(v1 !== v0 && /^[0-9a-f]{12}$/.test(v1), "página nova: outra versao", [v0, v1]); pagina(PAGINA);

// nome novo de quem foi para outro setor na mesma gravação
await gravar(R, await revM(), [["equipe/t1", { nome: "Tina", cargo: "atd" }], ["equipe/t2", { nome: "Vera Oculta", cargo: "fis" }], ["fotos/t1", FOTO], ["ausencias/t1", aus("Férias", { e: "t1" })], ["ausencias/t2", aus("Férias", { e: "t1" })]]);
await gravar(R, await revM(), [["equipe/t1", { nome: "Tina Renomeada", cargo: "fis" }], ["fotos/t1", null], ["ausencias/t1", aus("Atestado", { e: "t1" })], ["ausencias/t2", aus("Férias", { e: "t2" })]], "Tina Renomeada foi para o Fiscal");
h = await hist(A); e = h.eventos[0]; ok(e.mudancas.length === 4 && e.mudancas.every((m) => m.nome === "Tina") && !/Renomeada|Oculta|fis/.test(JSON.stringify(e)), "o gestor do setor antigo vê o nome que conhecia, em todas as linhas", e);
ok(!/Renomeada|Oculta/.test(JSON.stringify([await hist(A, "&pessoa=t1"), await hist(A, "&auto=1"), await ler(A)])), "com filtro também");
await api(M, "POST", "acesso_mudar", { id: idF, setores: ["fis"] }); h = await hist(F); ok(h.eventos[0].mudancas.some((m) => m.k === "equipe/t1" && m.nome === "Tina Renomeada" && m.de === null) && !/"Tina"/.test(JSON.stringify(h.eventos[0])), "o do setor novo vê o nome novo", h.eventos[0]); await api(M, "POST", "acesso_mudar", { id: idF, setores: ["atd", "fis"] });
e = (await hist(M)).eventos.find((x) => x.tipo === "escala"); ok(e.msg.includes("Renomeada") && e.mudancas.find((m) => m.k === "equipe/t1").nome === "Tina Renomeada", "o master vê tudo como foi gravado", e);

// política de conteúdo (o navegador de verdade confere em tests/escala/csp.mjs)
const csps = []; for (const [n, p] of [["entrada", srv.pedir("GET", "/")], ["código", srv.pedir("GET", "/?codigo")], ["senha errada", entrar("Rita", "errada", { ip: "10.77.0.1" })], ["programa", srv.pedir("GET", "/", { cab: { cookie: "ce_escala=" + M } })]]) { const x = await p, c = [x.h["content-security-policy"]].flat(); csps.push(c[0]); ok(c.length === 1 && /default-src 'none'/.test(c[0]) && /frame-ancestors 'none'/.test(c[0]) && /base-uri 'none'/.test(c[0]) && !/unsafe-eval|\*/.test(c[0]), "CSP: " + n, c); ok(/SAMEORIGIN/.test(x.h["x-frame-options"]) && /nosniff/.test(x.h["x-content-type-options"]) && /same-origin/.test(x.h["referrer-policy"]), "e os cabeçalhos de antes: " + n); }
const deFora = [...readFileSync(path.join(RAIZ, "public/escala.html"), "utf8").matchAll(/\.src\s*=\s*"(https?:[^"]+)"/g)].map((m) => m[1]); ok(deFora.length > 0 && deFora.every((u) => csps[0].includes(" " + u + ";")), "todo script de fora da página real está liberado na CSP, pelo endereço exato", deFora);

// ---------- sair e desligar ----------
r = await api(R, "POST", "sair", {}); ok(r.c === 200 && (await api(R, "GET", "eu")).c === 401, "sair encerra a sessão no servidor");
await soltar(); r = await api(M, "POST", "acesso_mudar", { id: idA, ativo: false }); ok(r.j.acesso.ativo === false && (await api(A, "GET", "eu")).c === 401, "desligar derruba a sessão na hora");
r = await srv.pedir("GET", "/", { cab: { cookie: "ce_escala=" + A } }); ok(r.c === 401, "e o portão fecha");
r = await entrar("José Ângelo", "folga na sexta"); ok(r.c === 401 && !r.ck && r.t.includes(erroSenha), "conta desligada: mesma mensagem");
r = await api(M, "POST", "acesso_codigo", { id: idA }); ok(r.c === 422, "sem código para conta desligada");
await api(M, "POST", "acesso_mudar", { id: idA, ativo: true }); r = await entrar("José Ângelo", "folga na sexta"); ok(r.ck, "ligada de novo, entra");
const c2 = (await api(M, "POST", "acesso_codigo", { id: idA })).j.codigo; ok((await api(r.ck, "GET", "eu")).c === 200, "gerar código não derruba quem está usando"); await form({ acao: "criar_senha", codigo: c2, senha: "senha trocada" }); ok((await api(r.ck, "GET", "eu")).c === 401, "trocar a senha derruba as sessões antigas");
await srv.codigo("$db->exec('UPDATE sessoes SET expira = 1000 WHERE usuario_id = " + idF + "');"); ok((await api(F, "GET", "eu")).c === 401, "sessão vencida: 401");
// senha do dono igual à das apresentações: ninguém entra com ela. A do onboard abre só a conta do dono, e só na fase de teste
const gravarSenha = (a, pin) => { const sal = "s".repeat(32); writeFileSync(path.join(dados, a), `<?php return ["sal" => "${sal}", "hash" => "${createHmac("sha256", sal).update(pin).digest("hex")}"];`); };
for (const igual of [true, false]) {
  const a = "apresentacao-portao-config.php"; gravarSenha(a, igual ? PIN : PIN + "9"); r = await entrar("Hiago", PIN, { ip: "10.44.0.1" });
  ok(igual ? !r.ck && r.c === 403 && r.t.includes("bloqueada por segurança") : !!r.ck, `${a} com senha ${igual ? "igual: dono não entra" : "diferente: dono entra"}`, r.c); rmSync(path.join(dados, a));
}
{
  const TESTE = /const ESC_FASE_TESTE = true;/.test(readFileSync(path.join(RAIZ, "public/api/_escala.php"), "utf8")), OB = "4321";
  r = await entrar("Hiago", OB, { ip: "10.44.0.2" }); ok(r.c === 401 && !r.ck, "sem a senha do onboard no servidor, ela não entra", r.c);
  gravarSenha("onboard-config.php", OB);
  r = await entrar("Hiago", OB, { ip: "10.44.0.2" }); ok(TESTE ? !!r.ck : r.c === 401 && !r.ck, "senha do onboard abre a conta do dono só na fase de teste", r.c);
  if (r.ck) ok((await api(r.ck, "GET", "eu")).c === 200, "e a sessão funciona");
  r = await entrar("Hiago", OB + "x", { ip: "10.44.0.2" }); ok(r.c === 401 && !r.ck, "com letra junto não entra", r.c);
  r = await entrar("Hiago", "43210", { ip: "10.44.0.2" }); ok(r.c === 401 && !r.ck, "senha errada não entra", r.c);
  r = await entrar("José Ângelo", OB, { ip: "10.44.0.3" }); ok(r.c === 401 && !r.ck, "nas outras contas a senha do onboard não entra", r.c);
  r = await entrar("Hiago", PIN, { ip: "10.44.0.4" }); ok(!!r.ck, "a senha do calendário continua entrando", r.c);
  gravarSenha("onboard-config.php", PIN); r = await entrar("Hiago", PIN, { ip: "10.44.0.5" }); ok(TESTE ? !!r.ck : r.c === 403, "calendário e onboard com a mesma senha", r.c);
  rmSync(path.join(dados, "onboard-config.php"));
}
gravarConfig(dados, "555444"); ok((await api(M, "GET", "eu")).c === 401, "trocar a senha do calendário derruba a sessão do master");

// 11: cópia diária e banco perdido
const pc = path.join(dados, "escala-copias"), banco = path.join(dados, "escala.sqlite"); let cop = existsSync(pc) ? readdirSync(pc) : [];
ok(cop.length === 1 && /^escala-\d{4}-\d\d-\d\d\.sqlite$/.test(cop[0]) && existsSync(path.join(dados, "escala-existe.txt")), "uma cópia por dia e o marcador", cop);
for (let i = 10; i < 30; i++) writeFileSync(path.join(pc, `escala-2020-01-${i}.sqlite`), "x");
rmSync(path.join(pc, cop[0])); await srv.codigo("$db->exec(\"UPDATE meta SET valor = '0' WHERE chave = 'copia_tentada'\");"); await srv.pedir("GET", "/"); const hoje = cop[0]; cop = readdirSync(pc).sort();
ok(cop.length === 14 && cop.includes(hoje) && cop[0] === "escala-2020-01-17.sqlite", "ficam as 14 mais novas", cop);
ok(+(await srv.codigo(`echo (new PDO('sqlite:/dados/escala-copias/${hoje}'))->query('SELECT COUNT(*) FROM itens')->fetchColumn();`)) > 2000, "a cópia abre e tem os dados");
const semBanco = () => { for (const f of ["", "-wal", "-shm"]) rmSync(banco + f, { force: true }); };
semBanco(); r = await srv.pedir("GET", "/api/escala.php?acao=eu", { cab: { cookie: "ce_escala=" + M } }); ok(r.c === 503 && /última cópia/.test(r.t) && !existsSync(banco), "banco sumiu: erro claro e nada é recriado", [r.c, r.t]);
r = await srv.pedir("GET", "/"); ok(r.c === 503 && r.t.includes("última cópia"), "o portão também avisa", r.c);
writeFileSync(banco, ""); r = await srv.pedir("GET", "/"); ok(r.c === 503 && statSync(banco).size === 0, "banco zerado: erro", r.c);
copyFileSync(path.join(pc, hoje), banco); gravarConfig(dados, PIN); r = await entrar("Hiago", PIN); ok(r.ck && Object.keys((await ler(r.ck)).itens).length > 2000, "voltar a cópia funciona", r.c);
// banco da versão anterior (sem rev_g)
semBanco(); rmSync(path.join(dados, "escala-existe.txt")); await srv.codigo("$db->exec('ALTER TABLE itens RENAME TO x'); $db->exec('CREATE TABLE itens (chave TEXT PRIMARY KEY, valor TEXT, ultimo TEXT, rev INTEGER NOT NULL, rev_ini INTEGER NOT NULL, quando INTEGER NOT NULL, quem_id INTEGER NOT NULL, tipo TEXT NOT NULL, pessoa TEXT NOT NULL DEFAULT \\'\\', setor TEXT NOT NULL DEFAULT \\'\\')'); $db->exec(\"INSERT INTO itens VALUES ('dpCompensacao', '\\\"sim\\\"', NULL, 7, 7, 1, 1, 'dpCompensacao', '', '')\"); $db->exec('PRAGMA user_version=1');");
ok((await srv.codigo("echo $db->query('SELECT rev_g FROM itens')->fetchColumn();")) === "7", "banco da versão anterior é atualizado");

console.log(`PHP ${versao}: ${total - falhas} de ${total} passaram`);
try { rmSync(tmp, { recursive: true, force: true }); } catch {}
process.exit(falhas ? 1 : 0);

// Teste de ponta a ponta do /onboard-teste (e do /onboard de sempre) num navegador de verdade (Playwright), contra o site já construído.
// Antes: npm run build   ·   Rodar: node tests/onboard/e2e.mjs
// Sobe um servidor PHP local com o site pronto (dist/), pasta de dados temporária e senha 4444. Nomes de cliente são inventados.
import { spawn } from "node:child_process";
import { mkdtempSync, mkdirSync, writeFileSync, rmSync, existsSync, readFileSync, copyFileSync, writeFileSync as gravar } from "node:fs";
import { createHmac, randomBytes } from "node:crypto";
import { tmpdir } from "node:os";
import { join, resolve } from "node:path";
import { pathToFileURL } from "node:url";

const raiz = resolve(import.meta.dirname, "../..");
const php = join(raiz, ".ferramentas/php82/php.exe");
const { chromium } = await import(pathToFileURL("C:/Users/User/.claude/skills/reanimate/scripts/node_modules/playwright/index.mjs").href);
if (!existsSync(join(raiz, "dist/onboard-teste.html"))) { console.error("Rode npm run build antes."); process.exit(2); }

const tmp = mkdtempSync(join(tmpdir(), "onb-e2e-"));
const sal = randomBytes(16).toString("hex");
writeFileSync(join(tmp, "onboard-config.php"), `<?php return ['sal' => '${sal}', 'hash' => '${createHmac("sha256", sal).update("4444").digest("hex")}'];`);
// pasta /equipe/ de mentira (gente inventada, imagem de 1 pixel): o servidor de teste não lê a pasta real dos colaboradores
const equipeTmp = join(tmp, "equipe"); mkdirSync(join(equipeTmp, "fotos"), { recursive: true });
writeFileSync(join(equipeTmp, "colaboradores.json"), JSON.stringify([{ nome: "Fulana Teste", setor: "Fiscal", foto: "fulana-teste.webp" }, { nome: "Beltrano Teste", setor: "Contábil", foto: "beltrano-teste.webp" }, { nome: "Ludmila", setor: "Fiscal", foto: "ludmila.webp" }, { nome: "Sicrana Teste", setor: "Marketing", foto: "sicrana-teste.webp" }, { nome: "Arquivo Ruim", setor: "Fiscal", foto: "../segredo.png" }]));
const umPixel = Buffer.from("UklGRhoAAABXRUJQVlA4TA0AAAAvAAAAEAcQERGIiP4HAA==", "base64");
writeFileSync(join(equipeTmp, "fulana-teste.webp"), umPixel);
const porta = 9100 + Math.floor(Math.random() * 90); // longe da 8931, usada no servidor local de conferência
const servidor = spawn(php, ["-S", `127.0.0.1:${porta}`, "-t", join(raiz, "dist"), join(raiz, "tests/onboard/roteador.php")], { env: { ...process.env, ONBOARD_TESTE: tmp, ONBOARD_EQUIPE: equipeTmp }, stdio: "ignore" });
const base = `http://127.0.0.1:${porta}`;
for (let i = 0; i < 50; i++) { try { await fetch(base + "/onboard-teste"); break; } catch { await new Promise((r) => setTimeout(r, 100)); } }

const fotos = process.env.ONBOARD_SHOTS; // pasta para guardar capturas de tela (opcional)
const foto = async (pg, nome) => { if (fotos) await pg.screenshot({ path: join(fotos, nome + ".png") }); };
/** [largura, altura] de um JPEG (lê o cabeçalho SOF) */
function tamanhoJpeg(b) {
  let i = 2;
  while (i < b.length) {
    if (b[i] !== 0xff) { i++; continue; }
    const m = b[i + 1];
    if (m >= 0xc0 && m <= 0xcf && m !== 0xc4 && m !== 0xc8 && m !== 0xcc) return [b.readUInt16BE(i + 7), b.readUInt16BE(i + 5)];
    i += 2 + b.readUInt16BE(i + 2);
  }
  return [0, 0];
}
/** capturas de todas as telas de uma apresentação (só com ONBOARD_SHOTS) */
async function capturarTelas(pg, prefixo, n) {
  if (!fotos) return;
  await pg.keyboard.press("Home");
  for (let i = 1; i <= n; i++) {
    await pg.waitForTimeout(1300);
    await foto(pg, `${prefixo}-${String(i).padStart(2, "0")}`);
    if (await pg.locator(".slide.ativa [data-resposta]").count()) { await pg.keyboard.press("ArrowRight"); await pg.waitForTimeout(900); await foto(pg, `${prefixo}-${String(i).padStart(2, "0")}-resposta`); }
    await pg.keyboard.press("ArrowRight");
  }
}
let falhas = 0, total = 0;
const ok = (c, msg) => { total++; if (!c) { falhas++; console.log("FALHOU: " + msg); } };
const browser = await chromium.launch();
try {
  const ctx = await browser.newContext({ viewport: { width: 1366, height: 768 } });
  const p = await ctx.newPage();
  const erros = [];
  p.on("pageerror", (e) => erros.push(String(e)));
  if (process.env.ONBOARD_DEBUG) p.on("response", (r) => { if (r.status() >= 400) console.log("[http]", r.status(), r.url()); });
  if (process.env.ONBOARD_DEBUG) p.on("console", (m) => console.log("[console]", m.type(), m.text()));

  const entrar = async () => {
    await p.goto(base + "/onboard-teste");
    await p.fill("input[name=pin]", "4444");
    await p.click("button[type=submit]");
    await p.waitForSelector("#central:not([hidden])");
  };
  await entrar();
  // o caminho de quem usa: Salvar volta para a lista; na lista, o cartão abre a ficha e o botão da frente apresenta
  const salvar = async (duplo = false) => { await (duplo ? p.dblclick("[data-salvar]") : p.click("[data-salvar]")); await p.waitForSelector("[data-central-aviso]:has-text('Ficha salva')"); };
  const abrir = async (nome) => { await p.locator(".cl-card", { hasText: nome }).click(); await p.waitForSelector("[data-historico] li"); };
  const apresentar = async (nome) => { await p.locator(".cl-lista li", { hasText: nome }).locator(".cl-apresentar").click(); await p.waitForSelector("html.apresentando"); };

  // ---- parte 1: lista, ficha, histórico, inativar
  ok(await p.locator("[data-novo]").isVisible(), "botão Novo cliente aparece");
  await p.waitForSelector("[data-sem-clientes]:not([hidden])");
  ok(/Nenhum cliente/i.test(await p.locator("[data-sem-clientes]").innerText()), "lista vazia avisa que não há cliente");
  await p.selectOption("[data-quem]", "Marina");

  await p.click("[data-novo]");
  await p.fill("input[name=nome]", "Padaria Teste");
  await p.check("input[name=regime][value=simples]");
  await p.check("input[name=funcionarios][value=sim]");
  await p.check("input[name=atividade][value=comercio]");
  await salvar();
  ok(await p.locator('[data-view="lista"]').isVisible() && !(await p.locator("html.apresentando").count()), "Salvar guarda e volta para a lista, sem apresentar");
  ok(await p.locator("[data-ficha] button", { hasText: "Apresentar" }).count() === 0, "dentro da ficha não há Apresentar");
  ok(await p.locator("input[name=bloco]").count() > 0 && await p.locator("input[name=bloco]:not(:checked)").count() === 0, "ficha nova nasce com todos os blocos ligados (nada em blocosOff)");
  await p.waitForSelector(".cl-card");
  const card = p.locator(".cl-card", { hasText: "Padaria Teste" });
  ok(await card.count() === 1, "cliente aparece na lista");
  ok(/falta a logo/i.test(await card.innerText()), "cliente sem logo mostra 'falta a logo'");

  await foto(p, "central-lista");
  await abrir("Padaria Teste");
  ok(/ficha criada por Marina/i.test(await p.locator("[data-historico]").innerText()), "histórico: ficha criada por Marina");
  await p.check("input[name=regime][value=presumido]");
  await salvar(); await abrir("Padaria Teste");
  ok(/regime: simples → presumido/i.test(await p.locator("[data-historico]").innerText()), "histórico mostra a mudança de regime");
  // clique duplo em Salvar: o segundo clique espera o primeiro, sem falso conflito
  await p.fill("input[name=diaEnvio]", "7");
  await salvar(true);
  await p.waitForTimeout(400);
  ok((await p.locator("[data-erro]").textContent()) === "", "clique duplo em Salvar não mostra falso conflito");
  ok(await p.locator("[data-historico] li:has-text('dia de envio: — → 7')").count() === 1, "clique duplo em Salvar grava uma vez só");
  await abrir("Padaria Teste");

  if (fotos) { await p.setViewportSize({ width: 1366, height: 1750 }); await p.waitForTimeout(300); await foto(p, "central-ficha-inteira"); await p.setViewportSize({ width: 1366, height: 768 }); }
  await foto(p, "central-ficha");
  // sair sem salvar pede confirmação (cancelar continua na ficha)
  await p.fill("input[name=diaEnvio]", "9");
  let pergunta = ""; p.once("dialog", (d) => { pergunta = d.message(); d.dismiss(); });
  await p.click("[data-voltar]");
  ok(/não foram salvas/.test(pergunta) && await p.locator("[data-ficha]").isVisible(), "mudança não salva: Voltar pergunta antes de sair");
  await p.fill("input[name=diaEnvio]", "7");
  let perguntaRemover = ""; p.once("dialog", (d) => { perguntaRemover = d.message(); d.accept(); });
  await p.click("[data-estado=inativo]");
  await p.waitForSelector(".cl-card", { state: "detached" });
  ok(/Remover “Padaria Teste”/.test(perguntaRemover) && await p.locator(".cl-card").count() === 0, "Remover, dentro da ficha, pergunta e tira da lista");
  await p.check("[data-inativos]");
  await p.waitForSelector(".cl-card");
  ok(await p.locator(".cl-card", { hasText: "Padaria Teste" }).count() === 1, "Mostrar removidos traz o cliente");
  // o mesmo pela lista: Devolver, Remover com Cancelar e Remover de verdade
  const linhaPadaria = p.locator(".cl-lista li", { hasText: "Padaria Teste" });
  ok(await linhaPadaria.locator(".cl-apresentar, .cl-remover").count() === 0, "removido: sem Apresentar nem Remover, só Devolver");
  await linhaPadaria.locator(".cl-devolver").click(); await p.waitForSelector("[data-central-aviso]:has-text('voltou para a lista')");
  await p.uncheck("[data-inativos]"); await p.waitForSelector(".cl-remover");
  await foto(p, "central-remover");
  p.once("dialog", (d) => d.dismiss()); await linhaPadaria.locator(".cl-remover").click(); await p.waitForTimeout(200);
  ok(await linhaPadaria.count() === 1, "Remover e depois Cancelar: o cliente continua na lista");
  p.once("dialog", (d) => d.accept()); await linhaPadaria.locator(".cl-remover").click();
  await p.waitForSelector(".cl-card", { state: "detached" });
  ok(/“Padaria Teste” saiu da lista/.test(await p.locator("[data-central-aviso]").textContent()), "Remover, na lista, tira o cliente e diz como trazer de volta");
  await p.check("[data-inativos]"); await p.waitForSelector(".cl-card");
  await abrir("Padaria Teste");
  ok(await p.locator("[data-historico] li:has-text('removido da lista por Marina')").count() === 2 && await p.locator("[data-historico] li:has-text('devolvido para a lista por Marina')").count() === 1 && await p.locator("[data-salvar]").isDisabled(), "a ficha do removido fica guardada, com o histórico, sem deixar editar");
  await p.click("[data-voltar]");
  await p.uncheck("[data-inativos]");

  // ---- texto do servidor nunca vira HTML
  await p.click("[data-novo]");
  const NOME_RUIM = "<img src=x onerror=window.__x=1;alert(1)> & \"aspas\"";
  await p.fill("input[name=nome]", NOME_RUIM);
  await p.check("input[name=regime][value=mei]");
  await p.check("input[name=funcionarios][value=nao]");
  await p.check("input[name=atividade][value=comercio]");
  await p.check("input[name=logoTipo][value=nome]");
  await salvar();
  ok(await p.locator(".cl-card img").count() === 0, "nome com <img> não vira imagem na lista");
  ok((await p.locator(".cl-card").first().innerText()).includes("<img src=x"), "o nome aparece como texto");
  ok(await p.evaluate(() => window.__x === undefined), "nada foi executado");

  // ---- parte 2: a apresentação se molda pela ficha
  let alerta = false;
  let aceitarConfirmacao = false;
  p.on("dialog", (d) => { if (d.type() === "confirm" && aceitarConfirmacao) { d.accept(); return; } alerta = true; d.dismiss(); });
  const numeroDeTelasEm = async (pg) => Number(/de (\d+):/.exec((await pg.locator("#anuncio").textContent()) ?? "")?.[1] ?? 0);
  const numeroDeTelas = async () => Number(/de (\d+):/.exec((await p.locator("#anuncio").textContent()) ?? "")?.[1] ?? 0);
  const voltarDaApresentacao = async () => { await p.keyboard.press("l"); await p.waitForSelector("#central", { state: "visible" }); };
  const baseDeTelas = await p.evaluate(() => document.querySelectorAll("#palco .slide:not([data-bloco])").length);

  // com ?rascunho=0 e todos os blocos ainda não aprovados: só as telas de sempre
  ok(await p.locator("[data-rascunho]").isChecked(), "os textos em revisão vêm ligados: Apresentar já sai completo");
  await p.goto(base + "/onboard-teste?rascunho=0"); await p.waitForSelector(".cl-card"); await p.selectOption("[data-quem]", "Marina");
  await apresentar("<img src=x");
  ok(await numeroDeTelas() === baseDeTelas - 1, `sem rascunho e sem funcionários: as ${baseDeTelas} telas de sempre menos o Departamento Pessoal`);
  ok((await p.locator("#palco .dep.contabil .rotulo").textContent()) === "(DEPARTAMENTO 03)", "sem o Departamento Pessoal, a numeração não pula");
  await p.keyboard.press("c");
  ok(await p.locator("#capitulos").isHidden(), "com um capítulo só, a tecla C não abre nada");
  ok(await p.locator("#palco .slide.no-roteiro").count() === 0, "nenhuma tela nova entra sem aprovação");
  ok((await p.locator(".capa .cliente-nome").textContent()) === NOME_RUIM, "a capa mostra o nome do cliente como texto");
  ok(await p.locator(".capa .cliente-nome img").count() === 0 && !alerta, "nome malicioso não vira HTML nem dispara alerta");
  await voltarDaApresentacao();

  // com ?rascunho=1: MEI sem funcionários
  await p.goto(base + "/onboard-teste?rascunho=1");
  await p.waitForSelector(".cl-card");
  await p.selectOption("[data-quem]", "Marina");
  ok(await p.locator("[data-rascunho]").isChecked(), "?rascunho=1 mantém os textos em revisão");
  await apresentar("<img src=x");
  const nMei = await numeroDeTelas();
  ok(nMei > baseDeTelas, "com rascunho entram as telas novas");
  await capturarTelas(p, "mei", nMei);
  ok(await p.locator('#palco .slide.no-roteiro[data-contrata="sim"], #palco .slide.no-roteiro [data-func="sim"], #palco .slide.no-roteiro [data-contrata="sim"]').count() === 0, "MEI sem funcionários: nada de folha/DP nas telas novas");
  const comQuem = await p.locator('#palco [data-tela="com-quem-falo"]').textContent();
  ok(!/Departamento Pessoal|Funcion/i.test(comQuem) && /Fiscal/.test(comQuem), "Com quem eu falo do MEI não lista o Departamento Pessoal");
  ok(await p.locator('#palco .slide.no-roteiro[data-tela^="regime-em-1-minuto"]').count() === 1, "só a tela do regime do cliente");
  ok(/Ludmila/.test(comQuem), "a gestora do Fiscal aparece em Com quem eu falo");
  await p.keyboard.press("End");
  await voltarDaApresentacao();
  await abrir("<img src=x");
  await p.waitForSelector("[data-historico] li:has-text('apresentada por Marina')");
  ok(true, "chegar na última tela grava 'apresentada' no histórico");

  // Presumido com funcionários: mais telas que o MEI
  await p.click("[data-voltar]");
  await p.click("[data-novo]");
  await p.fill("input[name=nome]", "Loja Teste");
  await p.check("input[name=regime][value=presumido]");
  await p.check("input[name=funcionarios][value=sim]");
  await p.check("input[name=atividade][value=comercio]");
  await p.check("input[name=estoque]");
  await p.fill("textarea[name=combinados]", "Enviar extratos até o dia 5\nAvisar contratações antes do primeiro dia");
  // quem atende: o padrão é a gestora; dá para trocar por alguém dos cinco departamentos (pasta /equipe/)
  ok(/Ludmila · gestora/.test(await p.locator('[data-atend-botao="fiscal"]').textContent()), "quem atende: sem escolha, mostra a gestora do departamento");
  await p.click('[data-atend-botao="fiscal"]');
  await p.waitForSelector("dialog.ft-seletor[open]");
  ok(await p.locator(".ft-seletor-pessoa", { hasText: "Fulana Teste" }).count() === 1 && await p.locator(".ft-seletor-pessoa", { hasText: "Beltrano Teste" }).count() === 1, "o seletor lista os colaboradores da pasta /equipe/");
  ok(await p.locator(".ft-seletor-pessoa", { hasText: "Arquivo Ruim" }).count() === 0, "colaborador com nome de arquivo fora do padrão não entra");
  ok(await p.locator(".ft-seletor-pessoa", { hasText: /Sicrana|Vanessa/ }).count() === 0, "quem não é dos cinco departamentos (Marketing, Geral) não aparece no seletor");
  ok((await p.locator(".ft-seletor-grupo h3").allTextContents()).join() === "Fiscal,Gestoras,Contábil", "a equipe do próprio setor vem primeiro no seletor");
  ok(await p.locator(".ft-seletor-grupo h3", { hasText: "Gestoras" }).count() === 1 && await p.locator(".ft-seletor-pessoa", { hasText: /^Ludmila$/ }).count() === 1, "a gestora aparece uma vez só, no grupo das gestoras");
  await p.fill(".ft-seletor input[type=search]", "fulan");
  ok(await p.locator(".ft-seletor-pessoa:not([hidden])").count() === 1, "a busca do seletor filtra pelo nome");
  await p.click(".ft-seletor-pessoa:not([hidden])");
  ok(await p.waitForSelector("dialog.ft-seletor", { state: "detached", timeout: 2000 }).then(() => true, () => false), "escolher uma pessoa fecha o seletor");
  ok((await p.locator('[data-atend-botao="fiscal"]').textContent()).includes("Fulana Teste"), "o botão mostra a pessoa escolhida");
  ok(await p.locator("input[name=cargo-fiscal]").isVisible() && !(await p.locator("input[name=cargo-contabil]").isVisible()), "o campo do cargo só aparece no setor em que a gestora foi trocada");
  ok(/^Equipe · /.test(await p.locator("input[name=cargo-fiscal]").getAttribute("placeholder")), "sem cargo escrito, vale o setor da pessoa");
  await p.fill("input[name=cargo-fiscal]", "Analista de teste");
  await p.fill("input[name=diaEnvio]", "5");
  await p.fill("input[name=dataReuniao]", "2027-01-10");
  ok((await p.inputValue("input[name=proximoAcompanhamento]")) === "2027-02-09", "próximo acompanhamento: sugere 30 dias depois da reunião");
  await p.fill("input[name=dataReuniao]", "2027-01-11");
  ok((await p.inputValue("input[name=proximoAcompanhamento]")) === "2027-02-10", "a sugestão acompanha a mudança da data");
  await p.fill("input[name=proximoAcompanhamento]", "2027-03-01"); await p.fill("input[name=dataReuniao]", "2027-01-12");
  ok((await p.inputValue("input[name=proximoAcompanhamento]")) === "2027-03-01", "a data escolhida pela pessoa não é trocada");
  await p.fill("input[name=dataReuniao]", ""); await p.fill("input[name=proximoAcompanhamento]", "");
  ok(await p.locator("[name=ramo]").count() === 0, "a ficha não pede ramo");
  const prometidas = Number(/terá (\d+) telas/.exec(await p.locator("[data-contagem]").textContent())?.[1]);
  await salvar(); await apresentar("Loja Teste");
  const setor = p.locator('#palco [data-quem-atende="fiscal"]');
  ok(/Fulana Teste/.test(await setor.textContent()) && !/Ludmila|Gestora/.test(await setor.textContent()), "a tela do Fiscal mostra quem vai no lugar da gestora, sem o título de gestora");
  ok(/Analista de teste/.test(await setor.textContent()), "a tela do setor mostra o cargo de quem substitui");
  ok(await setor.locator('img[src="/equipe/grandes/fulana-teste.webp"], img[src="/equipe/fotos/fulana-teste.webp"]').count() === 1, "a tela do setor usa a foto da pessoa escolhida");
  ok(/Naiara/.test(await p.locator('#palco [data-quem-atende="pessoal"]').textContent()), "setor sem troca continua com a gestora");
  ok(/até o dia 5/.test(await p.locator('#palco [data-tela="o-que-enviar"]').textContent()), "O que enviar mostra o dia combinado da ficha");
  const nPres = await numeroDeTelas();
  ok(prometidas === nPres, `a ficha promete ${prometidas} telas e a apresentação tem ${nPres}`);
  // nada pode encostar no nome do capítulo, no canto de baixo (vale para todas as telas novas)
  const encosta = (pg) => pg.evaluate(() => {
    // onde o texto e os cartões realmente estão (parados, sem a animação de entrada): nada embaixo do nome do capítulo nem fora da tela
    const parado = document.createElement("style"); parado.textContent = ".e, .teste-resposta { transform: none !important; transition: none !important; }"; document.head.append(parado);
    const cap = document.querySelector(".cap-atual"), cr = cap.getBoundingClientRect(), pr = document.getElementById("palco").getBoundingClientRect();
    const topo = cr.top + (8 * cr.height) / cap.offsetHeight, dir = pr.left + pr.width * 0.35, maus = new Set(); // 8 px: a folga de dentro do botão
    for (const s of document.querySelectorAll("#palco .slide.no-roteiro")) {
      const ver = (r, o) => { if (!r.width || !r.height) return; if (r.bottom > topo + 1 && r.left < dir) maus.add(`${s.dataset.tela}: ${o} (capítulo)`); if (r.bottom > pr.bottom + 1 || r.right > pr.right + 1 || r.top < pr.top - 1) maus.add(`${s.dataset.tela}: ${o} (fora da tela)`); };
      s.querySelectorAll("li, button").forEach((e) => ver(e.getBoundingClientRect(), e.textContent.trim().slice(0, 30)));
      const w = document.createTreeWalker(s, NodeFilter.SHOW_TEXT);
      while (w.nextNode()) { const t = w.currentNode.data.trim(); if (!t || w.currentNode.parentElement.closest("svg")) continue; const r = document.createRange(); r.selectNodeContents(w.currentNode); for (const c of r.getClientRects()) ver(c, t.slice(0, 30)); }
      // textos que passam por cima de outros (coluna que estourou): dois irmãos com texto não podem se cruzar
      const blocos = [...s.querySelectorAll(":scope > :not(.pessoa, .teste-resposta, .teste-dica), .lado > *")].filter((e) => e.offsetHeight);
      for (let i = 1; i < blocos.length; i++) { const a = blocos[i - 1].getBoundingClientRect(), b = blocos[i].getBoundingClientRect(); if (blocos[i - 1].parentElement === blocos[i].parentElement && a.left < b.right - 2 && b.left < a.right - 2 && a.top < b.bottom - 2 && b.top < a.bottom - 2) maus.add(`${s.dataset.tela}: ${blocos[i - 1].className} cruza com ${blocos[i].className}`); }
    }
    // respiro e linhas: subtítulo longe do conteúdo, pé longe do conteúdo, nenhuma linha em cima do primeiro item, nada mais grosso que 700
    for (const s of document.querySelectorAll("#palco .slide.no-roteiro.novo")) {
      const z = s.getBoundingClientRect().height / 1080, t = s.dataset.tela;
      const filhos = [...s.querySelectorAll(":scope > :not(.pessoa, .lado, .teste-resposta, .teste-dica, .cena, .teste-passo, .teste-opcoes)")].filter((e) => e.offsetHeight);
      for (let i = 1; i < filhos.length; i++) {
        const a = filhos[i - 1], b = filhos[i], pe = b.matches(".nv-rodape") ? 20 * z : 0, vao = (b.getBoundingClientRect().top + pe - a.getBoundingClientRect().bottom) / z;
        const min = b.matches("ul") ? (a.matches("ul") ? 36 : 44) : b.matches(".nv-rodape") ? 42 : 0;
        if (vao < min) maus.add(`${t}: ${a.className} a só ${Math.round(vao)}px de ${b.className}`);
      }
      s.querySelectorAll("ul > li:first-child").forEach((e) => { if (parseFloat(getComputedStyle(e).borderTopWidth)) maus.add(`${t}: linha em cima do primeiro item`); });
      s.querySelectorAll("*").forEach((e) => { if (e.textContent.trim() && getComputedStyle(e).fontWeight > 700) maus.add(`${t}: letra mais grossa que 700 em ${e.tagName}`); });
    }
    parado.remove();
    return [...maus];
  });
  const encostam = await encosta(p);
  ok(encostam.length === 0, "nenhuma tela encosta no nome do capítulo " + encostam.join(", "));
  // capítulos
  await p.keyboard.press("c");
  const nomesCap = await p.locator("#capitulos button span").allTextContents();
  ok(nomesCap.join("|") === "Quem somos|Sua empresa|Seu mês|Cuidados|Combinados", "a tecla C lista os cinco capítulos: " + nomesCap.join(", "));
  await foto(p, "capitulos");
  await p.keyboard.press("ArrowDown"); await p.keyboard.press("ArrowDown"); await p.keyboard.press("Enter");
  ok(await p.locator('.slide.ativa[data-tela="notas-e-vendas"]').count() === 1 && await p.locator("#capitulos").isHidden(), "escolher Seu mês pula para a primeira tela dele e fecha a lista");
  ok((await p.locator(".cap-atual").textContent()) === "Seu mês", "o canto mostra o capítulo atual");
  await p.click(".cap-atual"); await p.locator("#capitulos button", { hasText: "Sua empresa" }).click();
  ok(await p.locator('.slide.ativa[data-tela="quem-faz-o-que"]').count() === 1, "com o mouse também pula, sem avançar uma tela a mais");
  for (let i = 0; i < 4; i++) await p.keyboard.press("ArrowRight");
  ok(await p.locator('.slide.ativa[data-tela="lucro-exemplo"]').count() === 1, "o lucro vem logo depois de dinheiro da empresa e das retiradas");
  await p.keyboard.press("Home");
  ok(nPres > nMei, `Presumido com funcionários tem mais telas (${nPres}) que o MEI sem (${nMei})`);
  ok(await p.locator('#palco .slide.no-roteiro[data-contrata="sim"]').count() > 0, "funcionários: a tela de contratação entra");
  const comQuemPres = await p.locator('#palco [data-tela="com-quem-falo"]').textContent();
  ok(/Departamento Pessoal/.test(comQuemPres) && /Naiara/.test(comQuemPres), "Com quem eu falo traz o DP e a Naiara");
  ok(/Ludmila/.test(comQuemPres) && !/Fulana Teste/.test(comQuemPres), "Com quem eu falo mantém a gestora, mesmo com outra pessoa na reunião");
  ok((await p.locator('#palco [data-bloco="notas-e-vendas"].no-roteiro').allTextContents().then((l) => l.join(" "))).match(/estoque|internet/gi)?.every((x) => /estoque/i.test(x)), "linhas de estoque entram; as de internet saem");
  await capturarTelas(p, "pres", nPres);
  // F5 no meio volta para a mesma tela
  await p.keyboard.press("ArrowRight"); await p.keyboard.press("ArrowRight");
  const antes = await p.locator("#anuncio").textContent();
  // a logo única da abertura antiga responde devagar e com outro nome: não pode passar por cima da ficha em apresentação
  await p.route("**/onboard-logo.php*", async (r) => { await new Promise((ok) => setTimeout(ok, 1500)); r.fulfill({ status: 200, contentType: "application/json", body: JSON.stringify({ nome: "Empresa Errada", fundo: "claro" }) }); });
  await p.reload();
  await p.waitForSelector("html.apresentando");
  ok((await p.locator("#anuncio").textContent()) === antes, "F5 volta para a mesma tela da mesma ficha");
  ok(await p.waitForSelector('#palco [data-quem-atende="fiscal"] img[src^="/equipe/"]', { state: "attached", timeout: 3000 }).then(() => true, () => false), "F5: a foto da pessoa escolhida volta mesmo se a lista chegar depois");
  await p.waitForTimeout(2500);
  ok(!(await p.locator("#palco").textContent()).includes("Empresa Errada"), "F5: a logo única antiga, que chega depois, não troca a logo do cliente");
  await p.unroute("**/onboard-logo.php*");
  await voltarDaApresentacao();
  ok(!/#\d+$/.test(p.url()), "ao voltar para a abertura o endereço perde o #tela");

  // ---- parte 3: ficha-resumo em JPG e PDF (ficha aberta: Loja Teste, Presumido com funcionários)
  await p.waitForSelector(".cl-card");
  await p.locator(".cl-card", { hasText: "Loja Teste" }).click();
  await p.waitForSelector("[data-historico] li");
  await p.evaluate(() => { window.print = () => { window.__imprimiu = true; }; }); // o diálogo de impressão não existe aqui
  const [dl] = await Promise.all([p.waitForEvent("download"), p.click("[data-jpg]")]);
  ok(/^ficha-loja-teste-\d{4}-\d{2}-\d{2}\.jpg$/.test(dl.suggestedFilename()), "JPG sai com o nome ficha-<cliente>-<data>.jpg (veio " + dl.suggestedFilename() + ")");
  const caminhoJpg = join(tmp, dl.suggestedFilename());
  await dl.saveAs(caminhoJpg);
  const [lw, la] = tamanhoJpeg(readFileSync(caminhoJpg));
  ok(lw === 1588 && la === 2246, `JPG tem o tamanho de uma A4 em 2x (${lw}×${la})`);
  ok(readFileSync(caminhoJpg).length > 80000, `JPG não está em branco (${readFileSync(caminhoJpg).length} bytes)`);
  if (fotos) copyFileSync(caminhoJpg, join(fotos, "resumo.jpg"));
  await p.click("[data-pdf]");
  await p.waitForFunction(() => window.__imprimiu === true);
  const pdf = await p.pdf({ preferCSSPageSize: true, printBackground: true });
  ok((pdf.toString("latin1").match(/\/Type\s*\/Page[^s]/g) ?? []).length === 1, "PDF tem uma única página");
  if (fotos) gravar(join(fotos, "resumo.pdf"), pdf);
  const listar = await p.evaluate(() => fetch("/api/onboard-clientes.php?acao=listar", { headers: { "X-Requested-With": "fetch" } }).then((r) => r.json()));
  const idLoja = listar.clientes.find((c) => c.nome === "Loja Teste").id;
  const ver = await p.evaluate((id) => fetch("/api/onboard-clientes.php?acao=ver&id=" + id, { headers: { "X-Requested-With": "fetch" } }).then((r) => r.json()), idLoja);
  const acoes = ver.historico.map((h) => h.acao);
  ok(acoes.includes("resumo-jpg") && acoes.includes("resumo-pdf"), "cada download entra no histórico");

  // ---- parte 4: ficha mínima, estados e duas pessoas na mesma ficha
  await p.click("[data-voltar]");
  await p.click("[data-novo]");
  await p.fill("input[name=nome]", "Mini Teste");
  await p.check("input[name=regime][value=real]");
  await p.check("input[name=funcionarios][value=nao]");
  await p.check("input[name=atividade][value=comercio]");
  await salvar(); await apresentar("Mini Teste");
  const nMini = await numeroDeTelas();
  const textoPalco = await p.locator("#palco .slide:not([data-bloco]), #palco .slide.no-roteiro").evaluateAll((l) => l.map((e) => e.textContent).join(" "));
  ok(nMini > baseDeTelas && !/undefined|null|NaN/.test(textoPalco), "ficha mínima: nenhuma tela mostra undefined/null/NaN");
  ok(await p.locator(".capa .cliente-nome").evaluate((e) => e.hidden), "sem logo nem nome escolhido a capa mostra a logo da Contábil, sem cartão vazio");
  await voltarDaApresentacao(); await abrir("Mini Teste");
  await p.evaluate(() => { window.__imprimiu = false; });
  await p.click("[data-pdf]");
  await p.waitForFunction(() => window.__imprimiu === true);
  ok(!/undefined|null|NaN/.test(await p.locator("#resumo").textContent()) && (await p.locator("#resumo").textContent()).includes("Mini Teste"), "ficha mínima: o resumo não mostra undefined/null/NaN");

  // ---- parte 5: do cadastro ao Apresentar da lista (o caminho de todo dia), com a logo guardada na ficha
  await p.click("[data-voltar]");
  await p.click("[data-novo]");
  await p.fill("input[name=nome]", "Oficina Teste");
  await p.check("input[name=regime][value=mei]");
  await p.check("input[name=funcionarios][value=vai]");
  await p.click("[data-salvar]");
  ok(/mais faz/.test(await p.locator("[data-erro]").innerText()), "sem dizer o que a empresa faz, a ficha pede a resposta");
  await p.check("input[name=atividade][value=industria]");
  ok(await p.locator("input[name=estoque]").isChecked(), "indústria já marca Tem estoque");
  await p.check("input[name=atividade][value=servico]");
  ok(!(await p.locator("input[name=estoque]").isChecked()), "serviço desmarca, se ninguém mexeu na caixa");
  ok(await p.locator("[data-rascunho-ficha]").isChecked() && /Pelas respostas, entram: .*Departamento Pessoal.*Seu regime: MEI.*Antes de contratar/.test(await p.locator("[data-contagem]").textContent()), "a ficha diz quais telas entram pelas respostas");
  await p.uncheck("[data-rascunho-ficha]");
  ok(/em revisão e não vão aparecer/.test(await p.locator("[data-contagem]").textContent()) && !(await p.locator("[data-rascunho]").isChecked()), "desligar os textos em revisão na ficha vale para a lista também, e a ficha avisa");
  await p.check("[data-rascunho-ficha]");
  await p.check("input[name=logoTipo][value=arquivo]"); await p.check("input[name=logoFundo][value=escuro]");
  await p.setInputFiles("[data-logo-arquivo-input]", { name: "logo.png", mimeType: "image/png", buffer: Buffer.from("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==", "base64") });
  await p.waitForSelector("[data-aviso]:has-text('Logo salva')");
  ok(await p.locator("input[name=logoFundo][value=escuro]").isChecked() && await p.locator("input[name=funcionarios][value=vai]").isChecked(), "cliente novo: enviar a logo já salva a ficha, com o fundo escolhido");
  await p.click("[data-voltar]");
  const naLista = p.locator(".cl-lista li", { hasText: "Oficina Teste" });
  await foto(p, "lista-apresentar");
  const [cx, bx] = [await naLista.locator(".cl-card").boundingBox(), await naLista.locator(".cl-apresentar").boundingBox()];
  ok(bx.x >= cx.x + cx.width && Math.abs(bx.y + bx.height / 2 - cx.y - cx.height / 2) < 4, "o Apresentar fica na frente do cliente, na mesma linha");
  await apresentar("Oficina Teste");
  ok(await p.locator('.capa .cliente img[src^="/onboard-logo/c"]').count() === 1, "Apresentar direto da lista já traz a logo do cliente");
  ok(await p.waitForFunction(() => { const i = document.querySelector(".capa .cliente img"); return i && i.complete && i.naturalWidth > 0; }, null, { timeout: 3000 }).then(() => true, () => false), "a imagem da logo carrega de verdade na capa");
  const nOficina = await numeroDeTelas();
  await capturarTelas(p, "oficina", nOficina);
  const tela = (t) => p.locator(`#palco [data-tela="${t}"].no-roteiro`).textContent();
  ok(await p.locator('#palco [data-tela="contratacao"].no-roteiro').count() === 1 && !/folha/i.test(await tela("quem-faz-o-que")), "vai contratar: entra Antes de contratar, sem as linhas de folha");
  ok(/R\$ 6\.000/.test(await tela("lucro-exemplo")) && /Materiais e terceiros/.test(await tela("lucro-exemplo")) && !/50\.000|Mercadorias/.test(await tela("lucro-exemplo")), "MEI de serviço: exemplo de lucro do tamanho dele");
  ok(/R\$ 6 mil/.test(await tela("dinheiro-da-empresa")) && !/50 mil/.test(await tela("dinheiro-da-empresa")), "MEI: a frase de abertura também muda");
  ok(/cada serviço/.test(await tela("notas-e-vendas")) && !/cada venda/.test(await tela("notas-e-vendas")), "serviço: nota de cada serviço");
  ok((await p.locator('#palco .slide.no-roteiro[data-bloco="teste-rapido"]').count()) === 6, "teste rápido traz as seis perguntas do esboço");
  // o jogo: tocar no palpite mostra a resposta sem passar a tela; a seta passa para a próxima pergunta
  await p.keyboard.press("c"); await p.locator("#capitulos button", { hasText: "Combinados" }).click();
  for (let i = 0; i < 12 && !(await p.locator('.slide.ativa[data-tela="teste-rapido-1"]').count()); i++) await p.keyboard.press("ArrowRight");
  ok(/Pergunta 1 de 6/.test(await p.locator(".slide.ativa [data-teste-passo]").textContent()) && await p.locator(".slide.ativa .teste-passo i.on").count() === 1, "o teste rápido diz em que pergunta está");
  await p.locator(".slide.ativa [data-palpite]").first().click();
  ok(await p.locator('.slide.ativa.mostrar[data-tela="teste-rapido-1"] .palpite').count() === 1, "tocar no palpite (mesmo do lado esquerdo) mostra a resposta sem mudar de tela");
  await p.keyboard.press("Enter");
  ok(await p.locator('.slide.ativa[data-tela="teste-rapido-2"]:not(.mostrar)').count() === 1, "depois da resposta, a tecla passa para a próxima pergunta");
  await p.keyboard.press("ArrowLeft");
  ok(await p.locator('.slide.ativa[data-tela="teste-rapido-1"]:not(.mostrar)').count() === 1 && await p.locator(".palpite").count() === 0, "ao voltar, a pergunta está limpa de novo");
  ok(/R\$ 222/.test(await tela("custo-funcionario")) && /A combinar/.test(await tela("calendario")), "sem valores na ficha, o custo mostra o exemplo e o calendário mostra A combinar");
  ok(await p.locator('#palco .no-roteiro[data-precisa], #palco .no-roteiro[data-tela="retiradas"]').count() === 0, "MEI sem dados preenchidos: não entram telas vazias nem a de pró-labore");
  const encOficina = await encosta(p); ok(encOficina.length === 0, "nada encosta no nome do capítulo " + encOficina.join(", "));
  await voltarDaApresentacao();
  ok(await p.locator('[data-view="lista"]').isVisible(), "ao sair da apresentação, volta para a lista");
  await abrir("Mini Teste");

  // ---- os dados do cliente no limite do que cabe na TV: todas as telas do esboço entram e nada passa da tela
  await p.check("input[name=funcionarios][value=sim]"); await p.check("input[name=estoque]"); await p.check("input[name=internet]");
  ok(/Ficam de fora até você preencher os dados: .*honorários.*sua empresa/i.test(await p.locator("[data-contagem]").textContent()), "a ficha diz quais telas esperam dados");
  const DADOS = { "emp-cnpj": "12345678000190", "emp-atividades": "Comércio varejista de artigos do vestuário e acessórios, com venda pela internet", "emp-limite": "4800000", "emp-reserva": "850", "emp-licencas": Array(4).fill("Certificado de vistoria dos bombeiros").join("\n"), "hon-incluidos": Array(6).fill("Apuração dos impostos do mês").join("\n"), "hon-aparte": Array(6).fill("Alteração do contrato social").join("\n"), diaEnvio: "5", "dia-impostos": "20", "dia-honorarios": "10", "dia-folha": "28", "dia-salarios": "5", canalEnvio: "Portal do cliente, em PDF", "custo-salario": "2400", "custo-encargos": "300", "custo-beneficios": "200", "resp-envio": "Fulana de Teste da Silva Sauro", "resp-pagamento": "Beltrano de Teste", "resp-autorizados": "Fulana de Teste da Silva Sauro\nBeltrano de Teste\nSicrano de Teste" };
  for (const [n, v] of Object.entries(DADOS)) await p.fill(`[name="${n}"]`, v);
  await salvar(); await abrir("Mini Teste");
  for (const [n, v] of Object.entries(DADOS)) if (n !== "emp-cnpj" && (await p.inputValue(`[name="${n}"]`)) !== v) ok(false, `o campo ${n} não voltou igual`);
  ok((await p.inputValue("[name=emp-cnpj]")) === "12.345.678/0001-90", "os dados do cliente voltam ao abrir a ficha");
  await p.click("[data-voltar]"); await apresentar("Mini Teste");
  const nCheia = await numeroDeTelas(); await capturarTelas(p, "cheia", nCheia);
  ok(await p.locator("#palco .slide[data-bloco]:not(.no-roteiro)").evaluateAll((l) => l.every((s) => /^regime-em-1-minuto/.test(s.dataset.tela))), "com os dados preenchidos entram todas as telas do esboço");
  ok(/R\$ 850/.test(await tela("reserva-impostos")) && /R\$ 9\.150/.test(await tela("reserva-impostos")) && /R\$ 3\.367/.test(await tela("custo-funcionario")) && /Todo dia 28/.test(await tela("calendario")), "os valores do cliente aparecem nas telas");
  const cheias = await encosta(p); ok(cheias.length === 0, "com tudo preenchido nada passa da tela: " + cheias.join(", "));
  // nenhum texto passa por baixo da logo do canto
  const naLogo = await p.evaluate(() => {
    const m = document.querySelector(".marca[data-configurar] img").getBoundingClientRect(), maus = new Set();
    for (const s of document.querySelectorAll("#palco .slide.no-roteiro")) {
      const w = document.createTreeWalker(s, NodeFilter.SHOW_TEXT);
      while (w.nextNode()) { if (!w.currentNode.data.trim()) continue; const r = document.createRange(); r.selectNodeContents(w.currentNode); for (const c of r.getClientRects()) if (c.right > m.left && c.left < m.right && c.bottom > m.top && c.top < m.bottom) maus.add(s.dataset.tela + ": " + w.currentNode.data.trim()); }
    }
    return [...maus];
  });
  ok(naLogo.length === 0, "nenhum texto passa por baixo da logo: " + naLogo.join(" | "));
  await voltarDaApresentacao(); await abrir("Mini Teste");

  // muitos combinados e pendências longos: nada pode sair da tela da TV nem da folha A4 (nem o rodapé com os canais)
  const longo = (n, t) => Array.from({ length: n }, (_, i) => `${t} ${i + 1}: ` + "combinado com bastante texto para ocupar linhas ".repeat(2)).join("\n");
  await p.fill("textarea[name=combinados]", longo(8, "Combinado"));
  await p.fill("textarea[name=pendencias]", longo(4, "Pendência"));
  await salvar(); await apresentar("Mini Teste");
  await p.keyboard.press("End"); await p.keyboard.press("ArrowLeft");
  await p.waitForSelector('.slide.ativa[data-tela="combinados"]');
  await p.waitForTimeout(1200);
  const tv = await p.locator('.slide.ativa[data-tela="combinados"]').evaluate((s) => Math.max(...Array.from(s.children).map((e) => e.offsetTop + e.offsetHeight)));
  ok(tv <= 1080, `TV: combinados longos cabem na tela de 1080 px (mais baixo: ${tv}px)`);
  const longos = await encosta(p);
  ok(longos.length === 0, "combinados longos não encostam no nome do capítulo " + longos.join(", "));
  await voltarDaApresentacao(); await abrir("Mini Teste");
  await p.evaluate(() => { window.__imprimiu = false; });
  await p.click("[data-pdf]");
  await p.waitForFunction(() => window.__imprimiu === true);
  const folha = await p.locator("#resumo").evaluate((r) => ({ sobra: r.scrollHeight - r.clientHeight, pe: r.querySelector(".rs-pe").getBoundingClientRect().bottom - r.getBoundingClientRect().bottom }));
  ok(folha.sobra <= 0 && folha.pe <= 0, `ficha-resumo: combinados longos não cortam o rodapé (sobra ${folha.sobra}px)`);

  // enviar a logo não pode apagar o que foi digitado e ainda não foi salvo
  await p.fill("textarea[name=combinados]", "Digitado e ainda sem salvar");
  const png = join(tmp, "logo-teste.png");
  gravar(png, Buffer.from("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==", "base64"));
  await p.setInputFiles("[data-logo-arquivo-input]", png);
  await p.waitForSelector("[data-aviso]:has-text('Logo salva')");
  ok((await p.inputValue("textarea[name=combinados]")) === "Digitado e ainda sem salvar", "enviar a logo mantém o que foi digitado e ainda não foi salvo");
  await salvar(); await abrir("Mini Teste");

  // duas pessoas na mesma ficha: a segunda gravação recebe aviso e não apaga a primeira
  const p3 = await ctx.newPage();
  await p3.goto(base + "/onboard-teste");
  await p3.waitForSelector(".cl-card");
  await p3.locator(".cl-card", { hasText: "Mini Teste" }).click();
  await p3.waitForSelector("[data-historico] li");
  await p.fill("input[name=nome]", "Mini Teste Um");
  await salvar();
  await p3.selectOption("[data-quem]", "Hiago");
  await p3.fill("input[name=nome]", "Mini Teste Dois");
  await p3.click("[data-salvar]");
  await p3.waitForSelector("[data-erro]:has-text('Outra pessoa salvou')");
  ok(await p3.locator("[data-erro] button").isVisible(), "conflito: aparece o botão para recarregar a versão atual");
  await p3.click("[data-erro] button");
  await p3.waitForFunction(() => document.querySelector("[data-ficha] input[name=nome]").value === "Mini Teste Um");
  ok(true, "recarregar traz a versão que a primeira pessoa salvou");
  await p3.close();

  // API cai no meio do trabalho: nada é dado como salvo
  await abrir("Mini Teste Um");
  await p.route("**/api/onboard-clientes.php*", (r) => r.abort());
  await p.click("[data-salvar]");
  await p.waitForSelector("[data-erro]:has-text('Sem conexão')");
  ok(true, "sem API no meio, gravar avisa 'Sem conexão', continua na ficha e não diz que salvou");
  await p.unroute("**/api/onboard-clientes.php*");

  // anonimizado: some da lista e não tem como apresentar
  aceitarConfirmacao = true; // anonimizar pede confirmação
  await p.click("[data-estado=anonimizado]");
  await p.waitForSelector(".cl-card:has-text('Mini Teste Um')", { state: "detached" });
  ok(await p.locator(".cl-card", { hasText: "Mini Teste Um" }).count() === 0, "anonimizado some da lista");
  await p.check("[data-inativos]");
  ok(await p.locator(".cl-lista li", { hasText: "Mini Teste Um" }).locator(".cl-apresentar").count() === 0, "anonimizado: sem Apresentar na lista");
  await p.locator(".cl-card", { hasText: "Mini Teste Um" }).click();
  await p.waitForSelector("[data-historico] li");
  ok(await p.locator("[data-jpg]").isHidden() && await p.locator("[data-salvar]").isDisabled(), "anonimizado: sem baixar e sem salvar");
  await p.click("[data-voltar]");
  await p.uncheck("[data-inativos]");

  // ---- sem o servidor: aviso e apresentação básica
  const p2 = await ctx.newPage();
  await p2.route("**/api/onboard-clientes.php*", (r) => r.abort());
  await p2.goto(base + "/onboard-teste");
  await p2.waitForSelector("[data-basica]");
  ok(/Sem conexão com o servidor/.test(await p2.locator("#central").innerText()), "sem API: mostra o aviso");
  await p2.click("[data-basica]");
  ok(await p2.locator("#abertura").isVisible() && await p2.locator("#central").isHidden(), "Apresentação básica abre a abertura antiga");
  await p2.click(".ab-botao");
  await p2.waitForSelector("html.apresentando");
  ok(await numeroDeTelasEm(p2) === baseDeTelas, `a apresentação básica inicia as ${baseDeTelas} telas de sempre`);

  // ---- a página de sempre (/onboard) continua como antes; a de teste não lê nem grava a logo dela
  const pedidosLogo = [];
  const teste = await ctx.newPage();
  teste.on("request", (r) => { if (r.url().includes("onboard-logo.php")) pedidosLogo.push(r.method()); });
  await teste.route("**/api/onboard-clientes.php*", (r) => r.abort());
  await teste.goto(base + "/onboard-teste");
  await teste.click("[data-basica]");
  await teste.click("input[name=tipo][value=nome] + span");
  await teste.fill("[data-ab-nome]", "So No Teste");
  ok(await teste.locator("[data-ab-salvar]").isHidden() && pedidosLogo.length === 0, "teste: não mexe na logo salva no servidor (pedidos: " + pedidosLogo.join(",") + ")");
  await teste.close();

  const antiga = await ctx.newPage();
  antiga.on("pageerror", (e) => erros.push(String(e)));
  await antiga.addInitScript(() => localStorage.setItem("contabil-onboard-tutorial", "1"));
  await antiga.goto(base + "/onboard");
  await antiga.waitForSelector("#abertura");
  ok(await antiga.locator("#central").count() === 0 && !/TESTE/.test(await antiga.title()), "/onboard: abre direto na logo, sem a lista de clientes");
  ok(await antiga.locator("#palco .slide").count() === baseDeTelas, `/onboard: só as ${baseDeTelas} telas de sempre`);
  await antiga.click("input[name=tipo][value=nome] + span");
  await antiga.fill("[data-ab-nome]", "Oficina Teste");
  await antiga.click("[data-ab-salvar]");
  await antiga.waitForSelector("[data-ab-aviso]:has-text('Salvo para todos')");
  ok(true, "/onboard: o nome salva no servidor");
  await antiga.click(".ab-botao");
  await antiga.waitForSelector("html.apresentando");
  ok(await numeroDeTelasEm(antiga) === baseDeTelas && (await antiga.locator(".capa .cliente-nome").textContent()) === "Oficina Teste", "/onboard: apresenta com o nome do cliente");
  await antiga.close();

  ok(erros.length === 0, "sem erros de JavaScript: " + erros.join(" | "));
} finally {
  await browser.close();
  servidor.kill();
  try { rmSync(tmp, { recursive: true, force: true }); } catch {}
}
console.log(falhas === 0 ? `OK (${total} verificacoes)` : `${falhas} FALHA(S) de ${total}`);
process.exit(falhas === 0 ? 0 : 1);

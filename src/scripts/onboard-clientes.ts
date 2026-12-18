// /onboard — central dos clientes novos: lista, ficha e histórico. Fala com /api/onboard-clientes.php.
// Todo texto que vem do servidor entra com textContent (nunca innerHTML). Quem apresenta, baixa o resumo ou edita
// é pedido em "Quem é você?" e vai junto em cada gravação, para o histórico.
import { validarFicha, DEPARTAMENTOS } from "../lib/onboard-regras.ts";
import type { Ficha, Fundo } from "../lib/onboard-regras.ts";

type Resumo = { id: number; nome: string; regime: string; status: string; dataReuniao: string | null; apresentadaEm: string | null; temLogo: boolean; pronta: boolean };
type Evento = { quando: string; quem: string; acao: string; detalhe: string };
type Bloco = { id: string; titulo: string; aprovado: boolean };

const html = document.documentElement;
const central = document.getElementById("central") as HTMLElement | null;
if (central && html.classList.contains("modo-central")) iniciarCentral(central);

function iniciarCentral(raiz: HTMLElement) {
  const q = <T extends HTMLElement>(s: string) => raiz.querySelector<T>(s)!;
  const API = "/api/onboard-clientes.php";
  const CHAVE_QUEM = "contabil-onboard-quem";
  const blocos: Bloco[] = JSON.parse(raiz.dataset.blocos || "[]");
  const equipe: { nome: string; departamento: string }[] = JSON.parse(raiz.dataset.equipe || "[]");
  const NOMES_REGIME: Record<string, string> = { mei: "MEI", simples: "Simples Nacional", presumido: "Lucro Presumido", real: "Lucro Real" };
  const NOMES_DEP: Record<string, string> = { legalizacao: "Legalização", fiscal: "Fiscal", pessoal: "Departamento Pessoal", contabil: "Contábil", atendimento: "Atendimento" };

  const selQuem = q<HTMLSelectElement>("[data-quem]");
  const avisoCentral = q<HTMLElement>("[data-central-aviso]");
  const viewLista = q<HTMLElement>('[data-view="lista"]');
  const viewFicha = q<HTMLElement>('[data-view="ficha"]');
  const lista = q<HTMLElement>("[data-lista]");
  const vazio = q<HTMLElement>("[data-sem-clientes]");
  const busca = q<HTMLInputElement>("[data-busca]");
  const chkInativos = q<HTMLInputElement>("[data-inativos]");
  const chkRascunho = q<HTMLInputElement>("[data-rascunho]");
  const form = q<HTMLFormElement>("[data-ficha]");
  const aviso = q<HTMLElement>("[data-aviso]");
  const erro = q<HTMLElement>("[data-erro]");
  const historico = q<HTMLElement>("[data-historico]");

  let usuarios: string[] = [];
  let clientes: Resumo[] = [];
  let ficha: (Ficha & { id?: number; versao?: number }) | null = null; // a que está aberta (null = nova)
  let arquivoLogo: string | undefined;                                 // arquivo da logo já guardado no servidor

  const el = <K extends keyof HTMLElementTagNameMap>(tag: K, classe?: string, texto?: string) => {
    const e = document.createElement(tag);
    if (classe) e.className = classe;
    if (texto !== undefined) e.textContent = texto;
    return e;
  };
  const mostrar = (e: HTMLElement, t: string) => { e.textContent = t; e.hidden = !t; };

  // ---------- rede ----------
  async function api(acao: string, opc: { json?: unknown; form?: FormData; extra?: string } = {}) {
    const post = opc.json !== undefined || opc.form !== undefined;
    const r = await fetch(`${API}?acao=${acao}${opc.extra ?? ""}`, {
      method: post ? "POST" : "GET",
      headers: post ? { "X-Requested-With": "fetch", ...(opc.json !== undefined ? { "Content-Type": "application/json" } : {}) } : { "X-Requested-With": "fetch" },
      body: opc.form ?? (opc.json !== undefined ? JSON.stringify(opc.json) : undefined),
      cache: "no-store",
    });
    const j = await r.json().catch(() => ({}));
    return { status: r.status, j };
  }
  const quem = () => selQuem.value;
  function exigirQuem(): boolean {
    if (quem()) return true;
    mostrar(erro, "Escolha seu nome em “Quem é você?” (no alto da página) antes de salvar.");
    mostrar(avisoCentral, "Escolha seu nome em “Quem é você?” para gravar.");
    selQuem.focus();
    return false;
  }

  // ---------- datas ----------
  const dataBR = (iso?: string | null) => (iso && /^\d{4}-\d{2}-\d{2}/.test(iso) ? `${iso.slice(8, 10)}/${iso.slice(5, 7)}/${iso.slice(0, 4)}` : "");
  const dataHora = (s: string) => `${s.slice(8, 10)}/${s.slice(5, 7)} ${s.slice(11, 16)}`;
  const semAcento = (s: string) => s.normalize("NFD").replace(/[̀-ͯ]/g, "").toLowerCase();

  // ---------- lista ----------
  async function carregarLista(): Promise<boolean> {
    try {
      const { status, j } = await api("listar", { extra: chkInativos.checked ? "&inativos=1" : "" });
      if (status === 401) { mostrar(avisoCentral, "Sua entrada expirou. Recarregue a página e digite a senha do onboard."); return false; }
      if (status !== 200 || !j.ok) return false;
      clientes = j.clientes as Resumo[];
      usuarios = (j.usuarios as string[]) ?? [];
      if (selQuem.options.length <= 1) {
        usuarios.forEach((u) => { const o = el("option", "", u); o.value = u; selQuem.append(o); });
        try { const guardado = localStorage.getItem(CHAVE_QUEM); if (guardado && usuarios.includes(guardado)) selQuem.value = guardado; } catch {}
      }
      desenharLista();
      return true;
    } catch { return false; }
  }

  function situacao(c: Resumo): { texto: string; tom: string } {
    if (c.status === "inativo") return { texto: "inativo", tom: "cinza" };
    if (c.status === "anonimizado") return { texto: "anonimizado", tom: "cinza" };
    if (!c.temLogo) return { texto: "falta a logo", tom: "alerta" };
    if (!c.dataReuniao) return { texto: "falta a data da reunião", tom: "alerta" };
    return { texto: "pronta", tom: "ok" };
  }

  function desenharLista() {
    const termo = semAcento(busca.value.trim());
    const itens = clientes.filter((c) => !termo || semAcento(c.nome).includes(termo));
    lista.replaceChildren();
    vazio.hidden = itens.length > 0;
    vazio.textContent = clientes.length === 0 ? "Nenhum cliente por aqui. Clique em “Novo cliente” para começar." : "Nenhum cliente com esse nome.";
    for (const c of itens) {
      const li = el("li");
      const b = el("button", "cl-card"); b.type = "button";
      const topo = el("span", "cl-topo");
      topo.append(el("strong", "cl-nome", c.nome), el("span", "cl-regime", NOMES_REGIME[c.regime] ?? c.regime));
      const s = situacao(c);
      const base = el("span", "cl-base");
      base.append(el("span", `cl-selo ${s.tom}`, s.texto));
      base.append(el("span", "cl-data", c.dataReuniao ? `reunião em ${dataBR(c.dataReuniao)}` : "sem data de reunião"));
      if (c.apresentadaEm) base.append(el("span", "cl-data", `apresentada em ${dataBR(c.apresentadaEm)}`));
      b.append(topo, base);
      b.addEventListener("click", () => abrirFicha(c.id));
      li.append(b);
      lista.append(li);
    }
  }

  // ---------- ficha: ler e escrever o formulário ----------
  const campo = (n: string) => form.elements.namedItem(n) as HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement;
  const radio = (n: string) => form.querySelector<HTMLInputElement>(`input[name=${n}]:checked`)?.value ?? "";
  const marcarRadio = (n: string, v: string) => { const r = form.querySelector<HTMLInputElement>(`input[name=${n}][value="${v}"]`); if (r) r.checked = true; };
  const linhas = (t: string) => t.split(/\r?\n/).map((x) => x.trim()).filter(Boolean);

  function montarBlocos() {
    const caixa = q<HTMLElement>("[data-blocos]");
    caixa.replaceChildren();
    for (const b of blocos) {
      const l = el("label", "ft-marcar");
      const i = el("input"); i.type = "checkbox"; i.name = "bloco"; i.value = b.id; i.defaultChecked = true; // defaultChecked: form.reset() devolve marcado
      l.append(i, document.createTextNode(` ${b.titulo}`));
      if (!b.aprovado) l.append(el("em", "ft-revisao", "em revisão"));
      caixa.append(l);
    }
    if (blocos.some((b) => !b.aprovado)) q<HTMLElement>("[data-rascunho-label]").hidden = false;
  }

  function montarAtendimento() {
    const caixa = q<HTMLElement>("[data-atendimento]");
    caixa.replaceChildren();
    for (const dep of DEPARTAMENTOS) {
      const l = el("label", "ft-campo", NOMES_DEP[dep]);
      const s = el("select"); s.name = `atend-${dep}`;
      const o0 = el("option", "", "Gestora do departamento"); o0.value = ""; s.append(o0);
      for (const p of equipe) { const o = el("option", "", p.nome); o.value = p.nome; s.append(o); }
      l.append(s);
      caixa.append(l);
    }
  }

  function limparFormulario() {
    form.reset();
    marcarRadio("logoTipo", "nenhuma");
    marcarRadio("logoFundo", "claro");
    arquivoLogo = undefined;
    ficha = null;
    historico.replaceChildren();
    atualizarLogo();
    mostrar(aviso, ""); mostrar(erro, "");
  }

  function preencher(f: Ficha & { id?: number; versao?: number }, hist: Evento[]) {
    ficha = f;
    campo("nome").value = f.nome;
    campo("cnpj").value = f.cnpj ?? "";
    marcarRadio("regime", f.regime);
    marcarRadio("funcionarios", f.funcionarios ? "sim" : "nao");
    campo("ramo").value = f.ramo ?? "";
    (campo("internet") as HTMLInputElement).checked = !!f.internet;
    (campo("estoque") as HTMLInputElement).checked = !!f.estoque;
    campo("dataReuniao").value = f.dataReuniao ?? "";
    campo("contatoNome").value = f.contato?.nome ?? "";
    campo("contatoPapel").value = f.contato?.papel ?? "";
    campo("diaEnvio").value = f.diaEnvio ? String(f.diaEnvio) : "";
    campo("combinados").value = (f.combinados ?? []).join("\n");
    campo("pendencias").value = (f.pendencias ?? []).join("\n");
    campo("proximoAcompanhamento").value = f.proximoAcompanhamento ?? "";
    for (const dep of DEPARTAMENTOS) campo(`atend-${dep}`).value = f.atendimento?.[dep] ?? "";
    form.querySelectorAll<HTMLInputElement>("input[name=bloco]").forEach((i) => (i.checked = !f.blocosOff?.includes(i.value)));
    arquivoLogo = f.logo && "arquivo" in f.logo ? f.logo.arquivo : undefined;
    marcarRadio("logoTipo", f.logo ? ("arquivo" in f.logo ? "arquivo" : "nome") : "nenhuma");
    marcarRadio("logoFundo", f.logo?.fundo ?? "claro");
    atualizarLogo();
    desenharHistorico(hist);
    const ativo = (f.status ?? "ativo") === "ativo";
    q<HTMLElement>('[data-estado="inativo"]').hidden = f.status !== "ativo";
    q<HTMLElement>('[data-estado="ativo"]').hidden = f.status !== "inativo";
    q<HTMLElement>('[data-estado="anonimizado"]').hidden = f.status === "anonimizado";
    form.querySelectorAll<HTMLElement>("input, select, textarea, [data-salvar], [data-apresentar]").forEach((e) => ((e as HTMLInputElement).disabled = !ativo));
    raiz.querySelectorAll<HTMLElement>("[data-apresentar], [data-pdf], [data-jpg]").forEach((b) => (b.hidden = !ativo)); // inativo ou anonimizado não se apresenta
    q<HTMLElement>("[data-ficha-titulo]").textContent = f.nome;
    if (f.status && f.status !== "ativo") mostrar(aviso, f.status === "inativo" ? "Este cliente está inativo: reative para editar ou apresentar." : "Cliente anonimizado: contato e logo foram apagados e a ficha não pode mais ser editada.");
  }

  function coletar(): { ficha: Record<string, unknown>; erro?: string } {
    const f: Record<string, unknown> = {
      nome: campo("nome").value, cnpj: campo("cnpj").value, regime: radio("regime"),
      funcionarios: radio("funcionarios") === "sim" ? true : radio("funcionarios") === "nao" ? false : undefined,
      ramo: campo("ramo").value || undefined,
      internet: (campo("internet") as HTMLInputElement).checked, estoque: (campo("estoque") as HTMLInputElement).checked,
      dataReuniao: campo("dataReuniao").value || undefined, proximoAcompanhamento: campo("proximoAcompanhamento").value || undefined,
      diaEnvio: campo("diaEnvio").value || undefined,
      contato: campo("contatoNome").value.trim() ? { nome: campo("contatoNome").value, papel: campo("contatoPapel").value } : undefined,
      combinados: linhas(campo("combinados").value), pendencias: linhas(campo("pendencias").value),
      blocosOff: Array.from(form.querySelectorAll<HTMLInputElement>("input[name=bloco]")).filter((i) => !i.checked).map((i) => i.value),
    };
    const atend: Record<string, string> = {};
    for (const dep of DEPARTAMENTOS) if (campo(`atend-${dep}`).value) atend[dep] = campo(`atend-${dep}`).value;
    if (Object.keys(atend).length) f.atendimento = atend;
    const fundo = (radio("logoFundo") || "claro") as Fundo;
    const tipo = radio("logoTipo");
    if (tipo === "nome") f.logo = { nomeNoLugar: true, fundo };
    else if (tipo === "arquivo" && arquivoLogo) f.logo = { arquivo: arquivoLogo, fundo };
    const v = validarFicha(f);
    if (!v.ok) return { ficha: f, erro: v.erro };
    // o que o servidor pede para editar: identificação e versão da ficha aberta
    return { ficha: { ...v.ficha, ...(ficha?.id ? { id: ficha.id, versao: ficha.versao } : {}) } };
  }

  // prévia da logo / nome
  function atualizarLogo() {
    const tipo = radio("logoTipo");
    const fundo = (radio("logoFundo") || "claro") as Fundo;
    q<HTMLElement>("[data-logo-arquivo]").hidden = tipo !== "arquivo";
    const salvo = !!ficha?.id;
    (q<HTMLInputElement>("[data-logo-arquivo-input]")).disabled = !salvo || ficha?.status !== "ativo";
    q<HTMLElement>("[data-logo-dica]").textContent = salvo ? "PNG, JPG ou WEBP, até 2,5 MB. Vale na hora e fica guardada com a ficha." : "Salve a ficha antes de enviar a logo (PNG, JPG ou WEBP, até 2,5 MB).";
    const prev = q<HTMLElement>("[data-cliente-previa]");
    const img = q<HTMLImageElement>("[data-previa-img]");
    const nome = q<HTMLElement>("[data-previa-nome]");
    const vazioP = q<HTMLElement>("[data-previa-vazio]");
    prev.dataset.fundo = fundo;
    img.hidden = nome.hidden = true; vazioP.hidden = false;
    if (tipo === "arquivo" && arquivoLogo) { img.src = `/onboard-logo/${arquivoLogo}`; img.hidden = false; vazioP.hidden = true; }
    else if (tipo === "nome" && campo("nome").value.trim()) { nome.textContent = campo("nome").value.trim(); nome.hidden = false; vazioP.hidden = true; }
  }
  form.addEventListener("change", (ev) => { const n = (ev.target as HTMLInputElement).name; if (n === "logoTipo" || n === "logoFundo") atualizarLogo(); });
  campo("nome").addEventListener("input", () => { if (radio("logoTipo") === "nome") atualizarLogo(); });

  // ---------- histórico ----------
  function frase(e: Evento): string {
    const por = `por ${e.quem}`;
    switch (e.acao) {
      case "criada": return `ficha criada ${por}`;
      case "editada": return `ficha editada ${por}${e.detalhe ? `: ${e.detalhe}` : ""}`;
      case "apresentada": return `apresentada ${por}${e.detalhe ? ` (${e.detalhe})` : ""}`;
      case "resumo-pdf": return `ficha-resumo em PDF gerada ${por}`;
      case "resumo-jpg": return `ficha-resumo em JPG gerada ${por}`;
      case "inativada": return `cliente inativado ${por}`;
      case "reativada": return `cliente reativado ${por}`;
      case "anonimizada": return `cliente anonimizado ${por}`;
      default: return `${e.acao} ${por}`;
    }
  }
  function desenharHistorico(h: Evento[]) {
    historico.replaceChildren();
    for (const e of h) {
      const li = el("li");
      li.append(el("time", "", dataHora(e.quando)), document.createTextNode(` · ${frase(e)}`));
      historico.append(li);
    }
  }

  // ---------- navegação entre lista e ficha ----------
  function ver(qual: "lista" | "ficha") { viewLista.hidden = qual !== "lista"; viewFicha.hidden = qual !== "ficha"; raiz.scrollTop = 0; }

  async function abrirFicha(id?: number) {
    mostrar(avisoCentral, "");
    limparFormulario();
    q<HTMLElement>("[data-ficha-titulo]").textContent = "Novo cliente";
    q<HTMLElement>('[data-estado="inativo"]').hidden = true; q<HTMLElement>('[data-estado="ativo"]').hidden = true; q<HTMLElement>('[data-estado="anonimizado"]').hidden = true;
    form.querySelectorAll<HTMLElement>("input, select, textarea, [data-salvar], [data-apresentar]").forEach((e) => ((e as HTMLInputElement).disabled = false));
    raiz.querySelectorAll<HTMLElement>("[data-apresentar], [data-pdf], [data-jpg]").forEach((b) => (b.hidden = false));
    if (id) {
      const { status, j } = await api("ver", { extra: `&id=${id}` });
      if (status !== 200 || !j.ok) { mostrar(avisoCentral, j.erro || "Não deu para abrir a ficha."); await carregarLista(); return; }
      preencher(j.ficha, j.historico);
    } else atualizarLogo();
    ver("ficha");
  }

  async function recarregarFicha() {
    if (!ficha?.id) return;
    const { status, j } = await api("ver", { extra: `&id=${ficha.id}` });
    if (status === 200 && j.ok) preencher(j.ficha, j.historico);
  }

  // ---------- gravar ----------
  // clique duplo (ou Salvar + Apresentar juntos): o segundo pedido espera o primeiro em vez de sair com a versão velha e dar falso conflito
  let salvando: Promise<boolean> | null = null;
  function salvar(): Promise<boolean> {
    if (salvando) return salvando;
    const botao = q<HTMLButtonElement>("[data-salvar]");
    botao.disabled = true;
    salvando = gravar().finally(() => { salvando = null; if (!ficha || (ficha.status ?? "ativo") === "ativo") botao.disabled = false; });
    return salvando;
  }
  async function gravar(): Promise<boolean> {
    mostrar(aviso, ""); mostrar(erro, "");
    if (!exigirQuem()) return false;
    const c = coletar();
    if (c.erro) { mostrar(erro, c.erro); return false; }
    const { status, j } = await api("salvar", { json: { quem: quem(), ficha: c.ficha } }).catch(() => ({ status: 0, j: {} as Record<string, string> }));
    if (status === 200 && j.ok) { await aposSalvar(j.ficha.id); mostrar(aviso, "Ficha salva."); return true; }
    if (status === 409 && j.atual) {
      mostrar(erro, "Outra pessoa salvou esta ficha antes de você.");
      const b = el("button", "ct-link", "Recarregar a versão atual"); b.type = "button";
      b.addEventListener("click", () => abrirFicha(ficha?.id));
      erro.append(" ", b);
      return false;
    }
    mostrar(erro, status === 0 ? "Sem conexão com o servidor. Nada foi salvo." : j.erro || "Não deu para salvar.");
    return false;
  }
  async function aposSalvar(id: number) {
    const { j } = await api("ver", { extra: `&id=${id}` });
    if (j.ok) preencher(j.ficha, j.historico);
  }
  /** depois de enviar a logo: atualiza só versão, logo e histórico; o que foi digitado e não salvo continua na tela */
  async function aposLogo(id: number) {
    const { j } = await api("ver", { extra: `&id=${id}` });
    if (!j.ok) return;
    const f = j.ficha as Ficha & { id?: number; versao?: number };
    ficha = f;
    arquivoLogo = f.logo && "arquivo" in f.logo ? f.logo.arquivo : undefined;
    marcarRadio("logoTipo", f.logo ? ("arquivo" in f.logo ? "arquivo" : "nome") : "nenhuma");
    marcarRadio("logoFundo", f.logo?.fundo ?? "claro");
    atualizarLogo();
    desenharHistorico(j.historico);
  }
  q("[data-salvar]").addEventListener("click", salvar);
  form.addEventListener("submit", (ev) => { ev.preventDefault(); salvar(); });

  // logo: envia o arquivo e a ficha já volta com ela
  q<HTMLInputElement>("[data-logo-arquivo-input]").addEventListener("change", async (ev) => {
    const input = ev.target as HTMLInputElement;
    const f = input.files?.[0]; input.value = "";
    if (!f || !ficha?.id) return;
    mostrar(erro, ""); mostrar(aviso, "");
    if (!exigirQuem()) return;
    const d = new FormData();
    d.append("id", String(ficha.id)); d.append("versao", String(ficha.versao)); d.append("quem", quem());
    d.append("fundo", radio("logoFundo") || "claro"); d.append("arquivo", f);
    mostrar(aviso, "Enviando a logo…");
    try {
      const { status, j } = await api("logo", { form: d });
      if (status === 200 && j.ok) { await aposLogo(j.ficha.id); mostrar(aviso, "Logo salva."); }
      else { mostrar(aviso, ""); mostrar(erro, status === 409 ? "Outra pessoa salvou esta ficha antes de você. Recarregue a ficha." : j.erro || "Não deu para enviar a logo."); }
    } catch { mostrar(aviso, ""); mostrar(erro, "Sem conexão com o servidor. A logo não foi enviada."); }
  });

  // inativar, reativar, anonimizar
  raiz.querySelectorAll<HTMLButtonElement>("[data-estado]").forEach((b) => b.addEventListener("click", async () => {
    if (!ficha?.id || !exigirQuem()) return;
    const novo = b.dataset.estado!;
    if (novo === "anonimizado" && !confirm("Anonimizar apaga o contato e a logo deste cliente e não pode ser desfeito. Continuar?")) return;
    const { status, j } = await api("estado", { json: { id: ficha.id, estado: novo, quem: quem() } });
    if (status !== 200 || !j.ok) { mostrar(erro, j.erro || "Não deu para mudar o estado."); return; }
    if (novo === "ativo") { await recarregarFicha(); mostrar(aviso, "Cliente reativado."); return; }
    await carregarLista();
    ver("lista");
  }));

  // apresentar e resumo: o roteiro e a ficha-resumo ouvem estes eventos (Tasks 7 e 8)
  async function fichaSalva(): Promise<(Ficha & { id: number }) | null> {
    if (!ficha?.id) { mostrar(erro, "Salve a ficha antes."); return null; }
    if (!(await salvar())) return null;
    return ficha as Ficha & { id: number };
  }
  q("[data-apresentar]").addEventListener("click", async () => {
    const f = await fichaSalva();
    if (f) document.dispatchEvent(new CustomEvent("onboard:apresentar", { detail: { ficha: f, rascunho: chkRascunho.checked, quem: quem() } }));
  });
  for (const [sel, formato] of [["[data-pdf]", "pdf"], ["[data-jpg]", "jpg"]] as const) {
    q(sel).addEventListener("click", async () => {
      const f = await fichaSalva();
      if (f) document.dispatchEvent(new CustomEvent("onboard:baixar-resumo", { detail: { ficha: f, formato, rascunho: chkRascunho.checked, quem: quem() } }));
    });
  }

  // ---------- topo da lista ----------
  q("[data-novo]").addEventListener("click", () => abrirFicha());
  q("[data-voltar]").addEventListener("click", async () => { await carregarLista(); ver("lista"); mostrar(avisoCentral, ""); });
  busca.addEventListener("input", desenharLista);
  chkInativos.addEventListener("change", carregarLista);
  selQuem.addEventListener("change", () => { try { localStorage.setItem(CHAVE_QUEM, selQuem.value); } catch {} if (selQuem.value) { mostrar(avisoCentral, ""); mostrar(erro, ""); } });
  chkRascunho.checked = new URLSearchParams(location.search).get("rascunho") === "1";

  // a ficha-resumo não saiu (JPG que falhou, imagem que não carregou): avisa na tela em vez de ficar parado
  document.addEventListener("onboard:resumo-erro", () => mostrar(erro, "Não deu para gerar a ficha-resumo agora. Tente de novo; se continuar, use o PDF (ou o JPG, se o PDF falhou)."));

  // voltou da apresentação (tecla L ou logo do canto): a ficha ganhou a linha "apresentada" no histórico
  document.addEventListener("onboard:voltar", () => { if (viewFicha.hidden) carregarLista(); else recarregarFicha(); });

  // ---------- partida ----------
  montarBlocos();
  montarAtendimento();
  mostrar(avisoCentral, "Carregando os clientes…");
  raiz.hidden = false;
  carregarLista().then((deu) => {
    if (deu) { mostrar(avisoCentral, ""); return; }
    // sem servidor (ou sem internet na sala): a apresentação básica continua funcionando
    viewLista.hidden = true;
    avisoCentral.replaceChildren(document.createTextNode("Sem conexão com o servidor: só a apresentação básica. "));
    const b = el("button", "ct-botao laranja", "Apresentação básica"); b.type = "button"; b.dataset.basica = "";
    b.addEventListener("click", () => { html.classList.remove("modo-central"); raiz.hidden = true; });
    avisoCentral.append(b);
    avisoCentral.hidden = false;
  });
}

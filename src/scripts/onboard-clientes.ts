// /onboard — central dos clientes novos: lista, ficha e histórico. Fala com /api/onboard-clientes.php.
// Todo texto que vem do servidor entra com textContent (nunca innerHTML). Quem apresenta, baixa o resumo ou edita
// é pedido em "Quem é você?" e vai junto em cada gravação, para o histórico.
import { validarFicha, maisDias, temDados, visivel, DEPARTAMENTOS, DIAS_AGENDA, MAX_CARGO } from "../lib/onboard-regras.ts";
import { regraDe, telasDaFicha } from "../lib/onboard-telas.ts";
import type { BlocoInfo } from "../lib/onboard-telas.ts";
import type { Ficha, Fundo } from "../lib/onboard-regras.ts";
import { carregarColaboradores, cargoPadrao, fotoDe, gruposDoSeletor, mesmoNome, NOMES_DEP } from "../lib/onboard-equipe.ts";
import type { Colaborador } from "../lib/onboard-equipe.ts";

type Resumo = { id: number; nome: string; regime: string; status: string; dataReuniao: string | null; apresentadaEm: string | null; temLogo: boolean; pronta: boolean };
type Evento = { quando: string; quem: string; acao: string; detalhe: string };

const html = document.documentElement;
const central = document.getElementById("central") as HTMLElement | null;
if (central && html.classList.contains("modo-central")) iniciarCentral(central);

function iniciarCentral(raiz: HTMLElement) {
  const q = <T extends HTMLElement>(s: string) => raiz.querySelector<T>(s)!;
  const API = "/api/onboard-clientes.php";
  const CHAVE_QUEM = "contabil-onboard-quem";
  const blocos: BlocoInfo[] = JSON.parse(raiz.dataset.blocos || "[]");
  const equipe: { nome: string; departamento: string }[] = JSON.parse(raiz.dataset.equipe || "[]");
  const NOMES_REGIME: Record<string, string> = { mei: "MEI", simples: "Simples Nacional", presumido: "Lucro Presumido", real: "Lucro Real" };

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
  let estoqueMexido = false;                                           // a pessoa já marcou ou desmarcou "Tem estoque"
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
  const SEM_REDE = () => ({ status: 0, j: { erro: "Sem conexão com o servidor. Tente de novo." } as Record<string, any> });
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
    if (c.status === "inativo") return { texto: "removido", tom: "cinza" };
    if (c.status === "anonimizado") return { texto: "anonimizado", tom: "cinza" };
    if (c.apresentadaEm) return { texto: "apresentada", tom: "ok" };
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
      if (c.status === "ativo") { // com a ficha pronta, basta escolher o cliente e clicar aqui
        const a = el("button", "ct-botao laranja cl-apresentar", "Apresentar"); a.type = "button"; a.setAttribute("aria-label", `Apresentar ${c.nome}`);
        a.addEventListener("click", () => apresentarDaLista(c.id, a));
        const r = el("button", "ct-link cl-remover", "Remover"); r.type = "button"; r.setAttribute("aria-label", `Remover ${c.nome} da lista`);
        r.addEventListener("click", () => mudarDaLista(c, "inativo", r));
        li.append(a, r);
      } else if (c.status === "inativo") {
        const v = el("button", "ct-botao claro cl-devolver", "Devolver"); v.type = "button"; v.setAttribute("aria-label", `Devolver ${c.nome} para a lista`);
        v.addEventListener("click", () => mudarDaLista(c, "ativo", v));
        li.append(v);
      }
      lista.append(li);
    }
  }

  // "remover" só tira da lista (estado inativo): a ficha fica guardada e volta com Devolver
  const confirmaRemover = (nome: string) => confirm(`Remover “${nome}” da lista? A ficha fica guardada: para trazer de volta, marque “Mostrar removidos”.`);
  async function mudarDaLista(c: Resumo, estado: "ativo" | "inativo", botao: HTMLButtonElement) {
    if (!exigirQuem() || (estado === "inativo" && !confirmaRemover(c.nome))) return;
    botao.disabled = true;
    const { status, j } = await api("estado", { json: { id: c.id, estado, quem: quem() } }).catch(SEM_REDE);
    botao.disabled = false;
    if (status !== 200 || !j.ok) { mostrar(avisoCentral, j.erro || "Não deu para mudar o cliente agora. Tente de novo."); return; }
    await carregarLista();
    mostrar(avisoCentral, estado === "inativo" ? `“${c.nome}” saiu da lista. Para trazer de volta, marque “Mostrar removidos”.` : `“${c.nome}” voltou para a lista.`);
  }

  async function apresentarDaLista(id: number, botao: HTMLButtonElement) {
    if (!exigirQuem()) return;
    botao.disabled = true;
    const { status, j } = await api("ver", { extra: `&id=${id}` }).catch(SEM_REDE);
    botao.disabled = false;
    if (status !== 200 || !j.ok) { mostrar(avisoCentral, j.erro || "Não deu para abrir a ficha."); return; }
    mostrar(avisoCentral, "");
    document.dispatchEvent(new CustomEvent("onboard:apresentar", { detail: { ficha: j.ficha, rascunho: chkRascunho.checked, quem: quem() } }));
  }

  // ---------- ficha: ler e escrever o formulário ----------
  const campo = (n: string) => form.elements.namedItem(n) as HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement;
  const radio = (n: string) => form.querySelector<HTMLInputElement>(`input[name=${n}]:checked`)?.value ?? "";
  const marcarRadio = (n: string, v: string) => { const r = form.querySelector<HTMLInputElement>(`input[name=${n}][value="${v}"]`); if (r) r.checked = true; };
  const linhas = (t: string) => t.split(/\r?\n/).map((x) => x.trim()).filter(Boolean);

  function montarBlocos() {
    const caixa = q<HTMLElement>("[data-blocos]");
    caixa.replaceChildren();
    let capitulo = "";
    for (const b of blocos) {
      if (b.capitulo !== capitulo) { capitulo = b.capitulo; caixa.append(el("p", "ft-capitulo", capitulo)); }
      const l = el("label", "ft-marcar");
      const i = el("input"); i.type = "checkbox"; i.name = "bloco"; i.value = b.id; i.defaultChecked = true; // defaultChecked: form.reset() devolve marcado
      l.append(i, document.createTextNode(` ${b.titulo}`));
      if (!b.aprovado) l.append(el("em", "ft-revisao", "em revisão"));
      caixa.append(l);
    }
    if (blocos.some((b) => !b.aprovado)) q<HTMLElement>("[data-rascunho-label]").hidden = q<HTMLElement>("[data-rascunho-ficha-label]").hidden = false;
  }

  // ---------- quantas telas a reunião terá (a mesma conta da apresentação) ----------
  const contagem = q<HTMLElement>("[data-contagem]");
  const telas = Array.from(document.querySelectorAll<HTMLElement>("#palco .slide"));
  const aprovados = Object.fromEntries(blocos.map((b) => [b.id, b.aprovado]));
  const chkRascunhoFicha = q<HTMLInputElement>("[data-rascunho-ficha]"); // a mesma opção da lista, repetida na ficha
  function contarTelas() {
    chkRascunhoFicha.checked = chkRascunho.checked;
    const regime = radio("regime"), func = radio("funcionarios");
    if (!regime || !func) { contagem.textContent = "Escolha o regime e se tem funcionários para ver quantas telas a reunião terá."; return; }
    const f = coletar().ficha as unknown as Ficha; // a mesma ficha que vai ser salva
    const valem = (rascunho: boolean) => telasDaFicha(telas, f, blocos, { rascunho, aprovados });
    const mostradas = valem(chkRascunho.checked), agora = mostradas.length, emRevisao = valem(true).length - agora;
    // as telas que estão ali por causa das respostas (regime e funcionários), para a Marina ver o efeito na hora
    const porResposta = mostradas.filter((s) => (s.dataset.regimes || s.dataset.contrata === "sim") && s.dataset.bloco !== "teste-rapido").map((s) => s.getAttribute("aria-label"));
    // telas que ficaram de fora só porque faltam os dados deste cliente
    const semDados = [...new Set(telas.filter((s) => { const r = regraDe(s); return r.precisa && !temDados(r.precisa, f) && visivel({ ...r, precisa: undefined }, f, { rascunho: chkRascunho.checked, aprovados }); }).map((s) => s.getAttribute("aria-label")))];
    contagem.textContent = `Esta reunião terá ${agora} telas.` + (emRevisao > 0 ? ` Outras ${emRevisao} estão em revisão e não vão aparecer: para mostrar, ligue a opção acima.` : "") + (porResposta.length ? ` Pelas respostas, entram: ${porResposta.join(", ").replace(/\?/g, "")}.` : "") + (semDados.length ? ` Ficam de fora até você preencher os dados: ${semDados.join(", ")}.` : "");
  }
  /** campos de folha e de custo só para quem tem (ou vai ter) funcionários; no MEI o imposto é uma guia fixa */
  function ajustarCampos() {
    const func = radio("funcionarios");
    form.querySelectorAll<HTMLElement>("[data-so-func]").forEach((e) => (e.hidden = func !== "sim"));
    form.querySelectorAll<HTMLElement>("[data-so-contrata]").forEach((e) => (e.hidden = func !== "sim" && func !== "vai"));
    q<HTMLElement>("[data-rotulo-reserva]").textContent = radio("regime") === "mei" ? "Valor da guia de cada mês (R$)" : "De cada R$ 10 mil, separar para impostos (R$)";
  }
  form.addEventListener("change", contarTelas);
  form.addEventListener("change", ajustarCampos);
  chkRascunho.addEventListener("change", contarTelas);
  chkRascunhoFicha.addEventListener("change", (ev) => { ev.stopPropagation(); chkRascunho.checked = chkRascunhoFicha.checked; contarTelas(); });

  // comércio e indústria quase sempre têm estoque: já marca, a não ser que a pessoa tenha mexido na caixa
  form.addEventListener("change", (ev) => {
    const n = (ev.target as HTMLInputElement).name;
    if (n === "estoque") estoqueMexido = true;
    if (n === "atividade" && !estoqueMexido) (campo("estoque") as HTMLInputElement).checked = radio("atividade") !== "servico";
  });

  // ---------- próximo acompanhamento: sugere 30 dias depois da reunião, sem mexer no que a pessoa escolheu ----------
  let sugerida = "";
  function sugerirAcompanhamento() {
    const c = campo("proximoAcompanhamento");
    if (c.value && c.value !== sugerida) return;
    c.value = sugerida = maisDias(campo("dataReuniao").value, 30);
  }

  // ---------- quem participa: padrão = gestora do setor; se ela não puder ir, dá para pôr alguém dos cinco departamentos (/equipe/) ----------
  let colaboradores: Colaborador[] = [];

  /** foto pequena de quem foi escolhido: gestora (já está na página) ou colaborador (pasta /equipe/) */
  function fotoPequena(nome: string): HTMLElement | null {
    const colab = colaboradores.find((c) => c.nome === nome);
    if (colab) { const i = el("img"); i.src = fotoDe(colab); i.alt = ""; i.width = 44; i.height = 55; i.loading = "lazy"; i.onerror = () => i.parentElement?.remove(); return i; }
    const foto = document.querySelector<HTMLElement>(`#pessoas [data-pessoa="${CSS.escape(nome)}"] picture, #pessoas [data-pessoa="${CSS.escape(nome)}"] img`);
    return foto ? (foto.cloneNode(true) as HTMLElement) : null;
  }

  function pintarAtendimento(dep: string) {
    const b = q<HTMLButtonElement>(`[data-atend-botao="${dep}"]`);
    const nome = campo(`atend-${dep}`).value;
    const gestora = equipe.find((p) => p.departamento === dep)?.nome; // sem escolha, vale a gestora do departamento
    const mostra = nome || gestora || "";
    b.replaceChildren();
    const foto = mostra ? fotoPequena(mostra) : null;
    if (foto) { const c = el("span", "ft-pessoa-foto"); c.append(foto); b.append(c); }
    b.append(el("span", "ft-pessoa-nome", nome || (gestora ? `${gestora} · gestora` : "Gestora do departamento")), el("span", "ft-pessoa-trocar", "Trocar"));
    b.classList.toggle("padrao", !nome);
    // cargo: só para quem vai no lugar da gestora; em branco, a TV mostra o setor da pessoa (o que está em cinza no campo)
    const c = campo(`cargo-${dep}`) as HTMLInputElement;
    c.parentElement!.hidden = !nome;
    if (!nome) c.value = "";
    c.placeholder = nome ? cargoPadrao(nome, equipe, colaboradores) : "";
    b.setAttribute("aria-label", `${NOMES_DEP[dep]}: ${mostra || "gestora do departamento"}. Trocar`); // o leitor de tela diz de qual setor é o botão
  }

  function definirAtendimento(dep: string, nome: string) {
    if (campo(`atend-${dep}`).value !== nome) campo(`cargo-${dep}`).value = ""; // trocou a pessoa: o cargo da anterior não vale
    campo(`atend-${dep}`).value = nome === equipe.find((p) => p.departamento === dep)?.nome ? "" : nome; // escolheu a própria gestora = padrão
    pintarAtendimento(dep);
  }

  let seletor: HTMLDialogElement | null = null;
  function abrirSeletor(dep: string) {
    seletor?.remove();
    const d = el("dialog", "ft-seletor");
    d.setAttribute("aria-label", `Quem representa o setor ${NOMES_DEP[dep]}`);
    seletor = d;
    const escolher = (nome: string) => { definirAtendimento(dep, nome); d.close(); };
    const topo = el("div", "ft-seletor-topo");
    const fechar = el("button", "ct-link", "Fechar"); fechar.type = "button"; fechar.addEventListener("click", () => d.close());
    topo.append(el("h2", "", `Quem representa: ${NOMES_DEP[dep]}`), fechar);
    const busca = el("input"); busca.type = "search"; busca.placeholder = "Buscar pelo nome"; busca.autocomplete = "off"; busca.maxLength = 40;
    const padrao = el("button", "ct-botao claro", "Voltar para a gestora do departamento"); padrao.type = "button"; padrao.addEventListener("click", () => escolher(""));
    const corpo = el("div", "ft-seletor-corpo");

    for (const g of gruposDoSeletor(dep, equipe, colaboradores)) {
      const sec = el("section", "ft-seletor-grupo");
      sec.append(el("h3", "", g.titulo));
      const grade = el("div", "ft-seletor-grade");
      for (const nome of g.nomes) {
        const b = el("button", "ft-seletor-pessoa"); b.type = "button"; b.dataset.nome = semAcento(nome);
        const foto = fotoPequena(nome);
        if (foto) { const c = el("span", "ft-pessoa-foto"); c.append(foto); b.append(c); }
        const texto = el("span", "ft-seletor-texto"); texto.append(el("span", "", nome));
        const cargo = colaboradores.find((c) => mesmoNome(c.nome, nome))?.cargo;
        if (cargo) texto.append(el("small", "", cargo));
        b.append(texto);
        if (campo(`atend-${dep}`).value === nome) b.classList.add("atual");
        b.addEventListener("click", () => escolher(nome));
        grade.append(b);
      }
      sec.append(grade);
      corpo.append(sec);
    }
    if (colaboradores.length === 0) corpo.append(el("p", "ft-dica", "A lista da equipe ainda não está no servidor: aqui aparecem só as gestoras."));
    const semResultado = el("p", "ft-dica", "Ninguém com esse nome."); semResultado.hidden = true;
    busca.addEventListener("input", () => {
      const t = semAcento(busca.value.trim());
      let achou = 0;
      corpo.querySelectorAll<HTMLElement>(".ft-seletor-pessoa").forEach((b) => { const ok = !t || b.dataset.nome!.includes(t); b.hidden = !ok; if (ok) achou++; });
      corpo.querySelectorAll<HTMLElement>(".ft-seletor-grupo").forEach((g) => { g.hidden = !g.querySelector(".ft-seletor-pessoa:not([hidden])"); });
      semResultado.hidden = achou > 0;
    });
    d.append(topo, busca, padrao, corpo, semResultado);
    d.addEventListener("close", () => d.remove());
    d.addEventListener("click", (e) => { if (e.target === d) d.close(); }); // clique fora fecha
    raiz.append(d);
    d.showModal();
    busca.focus();
  }

  function montarAtendimento() {
    const caixa = q<HTMLElement>("[data-atendimento]");
    caixa.replaceChildren();
    for (const dep of DEPARTAMENTOS) {
      const linha = el("div", "ft-campo", NOMES_DEP[dep]);
      const h = el("input"); h.type = "hidden"; h.name = `atend-${dep}`; // vazio = gestora do departamento
      const b = el("button", "ft-pessoa"); b.type = "button"; b.dataset.atendBotao = dep;
      b.addEventListener("click", () => abrirSeletor(dep));
      const rotulo = el("label", "ft-cargo", "Cargo que aparece na TV");
      const cargo = el("input"); cargo.type = "text"; cargo.name = `cargo-${dep}`; cargo.maxLength = MAX_CARGO;
      rotulo.append(cargo); rotulo.hidden = true;
      linha.append(h, b, rotulo);
      caixa.append(linha);
      pintarAtendimento(dep);
    }
  }
  const pintarTodosAtendimentos = () => DEPARTAMENTOS.forEach(pintarAtendimento);

  function limparFormulario() {
    form.reset();
    pintarTodosAtendimentos();
    marcarRadio("logoTipo", "nenhuma");
    marcarRadio("logoFundo", "claro");
    arquivoLogo = undefined;
    ficha = null;
    sugerida = ""; estoqueMexido = false;
    historico.replaceChildren();
    atualizarLogo();
    ajustarCampos();
    contarTelas();
    mostrar(aviso, ""); mostrar(erro, "");
  }

  function preencher(f: Ficha & { id?: number; versao?: number }, hist: Evento[]) {
    ficha = f;
    campo("nome").value = f.nome;
    marcarRadio("regime", f.regime);
    marcarRadio("funcionarios", f.funcionarios ? "sim" : f.vaiContratar ? "vai" : "nao");
    form.querySelectorAll<HTMLInputElement>("input[name=atividade]").forEach((i) => (i.checked = i.value === f.atividade)); // ficha antiga: nenhuma marcada
    estoqueMexido = true; // vale o que foi salvo
    (campo("internet") as HTMLInputElement).checked = !!f.internet;
    (campo("estoque") as HTMLInputElement).checked = !!f.estoque;
    campo("dataReuniao").value = f.dataReuniao ?? "";
    campo("contatoNome").value = f.contato?.nome ?? "";
    campo("contatoPapel").value = f.contato?.papel ?? "";
    campo("diaEnvio").value = f.diaEnvio ? String(f.diaEnvio) : "";
    const txt = (n: string, v?: string | number | string[]) => { campo(n).value = Array.isArray(v) ? v.join("\n") : v === undefined ? "" : String(v); };
    txt("canalEnvio", f.canalEnvio);
    for (const k of ["cnpj", "atividades", "limite", "reserva", "licencas"] as const) txt(`emp-${k}`, f.empresa?.[k]);
    for (const k of ["incluidos", "aparte"] as const) txt(`hon-${k}`, f.honorarios?.[k]);
    for (const k of ["salario", "encargos", "beneficios"] as const) txt(`custo-${k}`, f.custo?.[k]);
    for (const k of DIAS_AGENDA) txt(`dia-${k}`, f.agenda?.[k]);
    for (const k of ["envio", "pagamento", "autorizados"] as const) txt(`resp-${k}`, f.responsaveis?.[k]);
    campo("combinados").value = (f.combinados ?? []).join("\n");
    campo("pendencias").value = (f.pendencias ?? []).join("\n");
    campo("proximoAcompanhamento").value = f.proximoAcompanhamento ?? "";
    sugerida = maisDias(f.dataReuniao ?? "", 30); // mudou a data da reunião? a sugestão acompanha, a escolha da pessoa não
    for (const dep of DEPARTAMENTOS) { definirAtendimento(dep, f.atendimento?.[dep] ?? ""); campo(`cargo-${dep}`).value = f.cargos?.[dep] ?? ""; }
    form.querySelectorAll<HTMLInputElement>("input[name=bloco]").forEach((i) => (i.checked = !f.blocosOff?.includes(i.value)));
    arquivoLogo = f.logo && "arquivo" in f.logo ? f.logo.arquivo : undefined;
    marcarRadio("logoTipo", f.logo ? ("arquivo" in f.logo ? "arquivo" : "nome") : "nenhuma");
    marcarRadio("logoFundo", f.logo?.fundo ?? "claro");
    atualizarLogo();
    ajustarCampos();
    contarTelas();
    desenharHistorico(hist);
    const ativo = (f.status ?? "ativo") === "ativo";
    q<HTMLElement>('[data-estado="inativo"]').hidden = f.status !== "ativo";
    q<HTMLElement>('[data-estado="ativo"]').hidden = f.status !== "inativo";
    q<HTMLElement>('[data-estado="anonimizado"]').hidden = f.status === "anonimizado";
    form.querySelectorAll<HTMLElement>("input, select, textarea, [data-atend-botao], [data-salvar]").forEach((e) => ((e as HTMLInputElement).disabled = !ativo));
    raiz.querySelectorAll<HTMLElement>("[data-pdf], [data-jpg]").forEach((b) => (b.hidden = !ativo)); // inativo ou anonimizado não gera ficha-resumo
    q<HTMLElement>("[data-ficha-titulo]").textContent = f.nome;
    if (f.status && f.status !== "ativo") mostrar(aviso, f.status === "inativo" ? "Este cliente foi removido da lista: devolva para a lista antes de editar ou apresentar." : "Cliente anonimizado: contato e logo foram apagados e a ficha não pode mais ser editada.");
  }

  function coletar(): { ficha: Record<string, unknown>; erro?: string } {
    const v = (n: string) => campo(n).value.trim() || undefined; // em branco = sem o dado
    const f: Record<string, unknown> = {
      nome: campo("nome").value, regime: radio("regime"),
      funcionarios: radio("funcionarios") === "sim" ? true : radio("funcionarios") ? false : undefined,
      vaiContratar: radio("funcionarios") === "vai", atividade: radio("atividade") || undefined,
      internet: (campo("internet") as HTMLInputElement).checked, estoque: (campo("estoque") as HTMLInputElement).checked,
      dataReuniao: campo("dataReuniao").value || undefined, proximoAcompanhamento: campo("proximoAcompanhamento").value || undefined,
      diaEnvio: campo("diaEnvio").value || undefined,
      contato: campo("contatoNome").value.trim() ? { nome: campo("contatoNome").value, papel: campo("contatoPapel").value } : undefined,
      combinados: linhas(campo("combinados").value), pendencias: linhas(campo("pendencias").value),
      canalEnvio: campo("canalEnvio").value,
      empresa: { cnpj: v("emp-cnpj"), atividades: v("emp-atividades"), limite: v("emp-limite"), reserva: v("emp-reserva"), licencas: linhas(campo("emp-licencas").value) },
      honorarios: { incluidos: linhas(campo("hon-incluidos").value), aparte: linhas(campo("hon-aparte").value) },
      custo: { salario: v("custo-salario"), encargos: v("custo-encargos"), beneficios: v("custo-beneficios") },
      agenda: Object.fromEntries(DIAS_AGENDA.map((k) => [k, v(`dia-${k}`)])),
      responsaveis: { envio: v("resp-envio"), pagamento: v("resp-pagamento"), autorizados: linhas(campo("resp-autorizados").value) },
      blocosOff: Array.from(form.querySelectorAll<HTMLInputElement>("input[name=bloco]")).filter((i) => !i.checked).map((i) => i.value),
    };
    const atend: Record<string, string> = {};
    for (const dep of DEPARTAMENTOS) if (campo(`atend-${dep}`).value) atend[dep] = campo(`atend-${dep}`).value;
    if (Object.keys(atend).length) f.atendimento = atend;
    f.cargos = Object.fromEntries(DEPARTAMENTOS.map((dep) => [dep, campo(`cargo-${dep}`).value]));
    const fundo = (radio("logoFundo") || "claro") as Fundo;
    const tipo = radio("logoTipo");
    if (tipo === "nome") f.logo = { nomeNoLugar: true, fundo };
    else if (tipo === "arquivo" && arquivoLogo) f.logo = { arquivo: arquivoLogo, fundo };
    const r = validarFicha(f);
    if (!r.ok) return { ficha: f, erro: r.erro };
    if (!r.ficha.atividade) return { ficha: f, erro: "Escolha o que a empresa mais faz: serviço, comércio ou indústria." };
    // o que o servidor pede para editar: identificação e versão da ficha aberta
    return { ficha: { ...r.ficha, ...(ficha?.id ? { id: ficha.id, versao: ficha.versao } : {}) } };
  }

  // prévia da logo / nome
  function atualizarLogo() {
    const tipo = radio("logoTipo");
    const fundo = (radio("logoFundo") || "claro") as Fundo;
    q<HTMLElement>("[data-logo-arquivo]").hidden = tipo !== "arquivo";
    const salvo = !!ficha?.id;
    (q<HTMLInputElement>("[data-logo-arquivo-input]")).disabled = salvo && ficha?.status !== "ativo";
    q<HTMLElement>("[data-logo-dica]").textContent = salvo ? "PNG, JPG ou WEBP, até 2,5 MB. Vale na hora e fica guardada com a ficha." : "PNG, JPG ou WEBP, até 2,5 MB. A ficha é salva junto.";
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
  campo("dataReuniao").addEventListener("input", sugerirAcompanhamento);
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
      case "inativada": return `removido da lista ${por}`;
      case "reativada": return `devolvido para a lista ${por}`;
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
    form.querySelectorAll<HTMLElement>("input, select, textarea, [data-atend-botao], [data-salvar]").forEach((e) => ((e as HTMLInputElement).disabled = false));
    raiz.querySelectorAll<HTMLElement>("[data-pdf], [data-jpg]").forEach((b) => (b.hidden = false));
    if (id) {
      const { status, j } = await api("ver", { extra: `&id=${id}` }).catch(SEM_REDE);
      if (status !== 200 || !j.ok) { mostrar(avisoCentral, j.erro || "Não deu para abrir a ficha."); await carregarLista(); return; }
      preencher(j.ficha, j.historico);
    } else atualizarLogo();
    ver("ficha");
    marcarSalvo();
  }

  // ---------- mudanças não salvas: sair da ficha sem salvar pede confirmação ----------
  let salvoComo = "", salvoSemLogo = "";
  const retrato = (semLogo = false) => JSON.stringify(Array.from(new FormData(form).entries()).filter(([k, v]) => typeof v === "string" && !(semLogo && k.startsWith("logo"))));
  const marcarSalvo = () => { salvoComo = retrato(); salvoSemLogo = retrato(true); };
  const temMudanca = () => !viewFicha.hidden && (ficha?.status ?? "ativo") === "ativo" && retrato() !== salvoComo;
  addEventListener("beforeunload", (ev) => { if (temMudanca() && !html.classList.contains("apresentando")) ev.preventDefault(); });

  async function recarregarFicha() {
    if (!ficha?.id) return;
    const { status, j } = await api("ver", { extra: `&id=${ficha.id}` }).catch(SEM_REDE);
    if (status === 200 && j.ok) { preencher(j.ficha, j.historico); marcarSalvo(); }
  }

  // ---------- gravar ----------
  // clique duplo (ou Salvar + Baixar juntos): o segundo pedido espera o primeiro em vez de sair com a versão velha e dar falso conflito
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
    const { status, j } = await api("salvar", { json: { quem: quem(), ficha: c.ficha } }).catch(SEM_REDE);
    if (status === 200 && j.ok) { await aposSalvar(j.ficha); mostrar(aviso, "Ficha salva."); return true; }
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
  async function aposSalvar(gravada: Ficha & { id: number; versao: number }) {
    const { j } = await api("ver", { extra: `&id=${gravada.id}` }).catch(SEM_REDE);
    preencher(j.ok ? j.ficha : gravada, j.ok ? j.historico : []); // a internet caiu logo depois de salvar: vale o que o servidor já devolveu
    marcarSalvo();
  }
  /** depois de enviar a logo: atualiza só versão, logo e histórico; o que foi digitado e não salvo continua na tela */
  async function aposLogo(id: number) {
    const { j } = await api("ver", { extra: `&id=${id}` }).catch(SEM_REDE);
    if (!j.ok) return;
    const tinhaMudanca = retrato(true) !== salvoSemLogo; // a logo em si acabou de ser salva: não conta
    const f = j.ficha as Ficha & { id?: number; versao?: number };
    ficha = f;
    arquivoLogo = f.logo && "arquivo" in f.logo ? f.logo.arquivo : undefined;
    marcarRadio("logoTipo", f.logo ? ("arquivo" in f.logo ? "arquivo" : "nome") : "nenhuma");
    marcarRadio("logoFundo", f.logo?.fundo ?? "claro");
    atualizarLogo();
    if (!tinhaMudanca) marcarSalvo();
    desenharHistorico(j.historico);
  }
  /** botão Salvar: guardou, volta para a lista, que é onde se escolhe o cliente e se clica em Apresentar */
  async function salvarEVoltar() {
    if (!(await salvar())) return; // com erro, continua na ficha para corrigir
    await carregarLista();
    ver("lista");
    mostrar(avisoCentral, "Ficha salva. Na hora da reunião, clique em Apresentar na frente do cliente.");
  }
  q("[data-salvar]").addEventListener("click", salvarEVoltar);
  form.addEventListener("submit", (ev) => { ev.preventDefault(); salvarEVoltar(); });

  // logo: envia o arquivo e a ficha já volta com ela
  q<HTMLInputElement>("[data-logo-arquivo-input]").addEventListener("change", async (ev) => {
    const input = ev.target as HTMLInputElement;
    const f = input.files?.[0]; input.value = "";
    if (!f) return;
    mostrar(erro, ""); mostrar(aviso, "");
    if (!exigirQuem()) return;
    const fundo = radio("logoFundo") || "claro"; // salvar refaz o formulário: guarda a escolha antes
    if (!ficha?.id && !(await salvar())) return; // cliente novo: enviar a logo já salva a ficha
    if (!ficha?.id) return;
    const d = new FormData();
    d.append("id", String(ficha.id)); d.append("versao", String(ficha.versao)); d.append("quem", quem());
    d.append("fundo", fundo); d.append("arquivo", f);
    mostrar(aviso, "Enviando a logo…");
    try {
      const { status, j } = await api("logo", { form: d });
      if (status === 200 && j.ok) { await aposLogo(j.ficha.id); mostrar(aviso, "Logo salva."); }
      else { mostrar(aviso, ""); mostrar(erro, status === 409 ? "Outra pessoa salvou esta ficha antes de você. Recarregue a ficha." : j.erro || "Não deu para enviar a logo."); }
    } catch { mostrar(aviso, ""); mostrar(erro, "Sem conexão com o servidor. A logo não foi enviada."); }
  });

  // remover da lista, devolver, anonimizar
  raiz.querySelectorAll<HTMLButtonElement>("[data-estado]").forEach((b) => b.addEventListener("click", async () => {
    if (!ficha?.id || !exigirQuem()) return;
    const novo = b.dataset.estado!;
    if (novo === "inativo" && !confirmaRemover(ficha.nome)) return;
    if (novo === "anonimizado" && !confirm("Anonimizar apaga o contato e a logo deste cliente e não pode ser desfeito. Continuar?")) return;
    const { status, j } = await api("estado", { json: { id: ficha.id, estado: novo, quem: quem() } }).catch(SEM_REDE);
    if (status !== 200 || !j.ok) { mostrar(erro, j.erro || "Não deu para mudar o estado."); return; }
    if (novo === "ativo") { await recarregarFicha(); mostrar(aviso, "Cliente devolvido para a lista."); return; }
    await carregarLista();
    ver("lista");
  }));

  // ficha-resumo: quem monta o PDF e o JPG ouve este evento
  async function fichaSalva(): Promise<(Ficha & { id: number }) | null> {
    if (!(await salvar())) return null; // cliente novo: Baixar já salva a ficha
    return ficha as Ficha & { id: number };
  }
  for (const [sel, formato] of [["[data-pdf]", "pdf"], ["[data-jpg]", "jpg"]] as const) {
    q(sel).addEventListener("click", async () => {
      const f = await fichaSalva();
      if (f) document.dispatchEvent(new CustomEvent("onboard:baixar-resumo", { detail: { ficha: f, formato, rascunho: chkRascunho.checked, quem: quem() } }));
    });
  }

  // ---------- topo da lista ----------
  q("[data-novo]").addEventListener("click", () => abrirFicha());
  q("[data-voltar]").addEventListener("click", async () => {
    if (temMudanca() && !confirm("Esta ficha tem mudanças que não foram salvas. Sair sem salvar?")) return;
    await carregarLista(); ver("lista"); mostrar(avisoCentral, "");
  });
  busca.addEventListener("input", desenharLista);
  chkInativos.addEventListener("change", carregarLista);
  selQuem.addEventListener("change", () => { try { localStorage.setItem(CHAVE_QUEM, selQuem.value); } catch {} if (selQuem.value) { mostrar(avisoCentral, ""); mostrar(erro, ""); } });
  chkRascunho.checked = new URLSearchParams(location.search).get("rascunho") !== "0"; // ligado: Apresentar já sai completo (?rascunho=0 mostra só o aprovado)

  // a ficha-resumo não saiu (JPG que falhou, imagem que não carregou): avisa na tela em vez de ficar parado
  document.addEventListener("onboard:resumo-erro", () => mostrar(erro, "Não deu para gerar a ficha-resumo agora. Tente de novo; se continuar, use o PDF (ou o JPG, se o PDF falhou)."));

  // voltou da apresentação (tecla L ou logo do canto): a ficha ganhou a linha "apresentada" no histórico
  document.addEventListener("onboard:voltar", () => { if (viewFicha.hidden) carregarLista(); else recarregarFicha(); });

  // ---------- partida ----------
  montarBlocos();
  montarAtendimento();
  void carregarColaboradores().then((c) => { colaboradores = c; pintarTodosAtendimentos(); }); // fotos das pessoas escolhidas fora das gestoras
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

// /painel — monta a página a partir dos dados do período (vindos do painel.php) e
// atualiza o bloco "ao vivo" a cada 5 s com /api/ao-vivo.php (mesmo login, cookie ce_painel).
(() => {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const nf = (n, d = 0) => (n == null || !isFinite(n) ? '—' : Number(n).toLocaleString('pt-BR', { minimumFractionDigits: d, maximumFractionDigits: d }));
  const INTERVALO = 5000, META_WHATS = 15, NS = 'http://www.w3.org/2000/svg';
  const D = JSON.parse($('#dados').textContent);
  const fmtDia = (d) => { const [, m, dd] = d.split('-'); return dd + '/' + m; };

  // ---------------- textos ----------------
  const nomePagina = (p) => {
    const s = String(p || '/').split('?')[0];
    if (s === '/' || s === '') return 'Início';
    if (s === '/noticia') return 'Notícia';
    const t = s.replace(/^\/+|\/+$/g, '').split('/').pop().replace(/[-_]/g, ' ');
    const n = t.charAt(0).toUpperCase() + t.slice(1);
    return n.length > 18 ? n.slice(0, 17) + '…' : n;
  };
  const nomeOrigem = (e) => (e.anuncio === 'google' ? 'anúncio Google' : e.anuncio === 'meta' ? 'anúncio Meta' : e.origem === 'direto' ? 'direto' : String(e.origem || '').replace(/^www\./, ''));
  const hora = (ts) => new Date(ts * 1000).toLocaleTimeString('pt-BR');
  function comparar(h, o) {
    if (!o) return h ? 'Primeiras visitas do dia chegando' : 'Ainda sem visitas hoje';
    const p = Math.round((h / o - 1) * 100);
    if (Math.abs(p) < 3) return 'Hoje o site está <em>igual</em> a ontem no mesmo horário';
    return `Hoje o site está <em>${Math.abs(p)}% ${p > 0 ? 'acima' : 'abaixo'}</em> de ontem no mesmo horário`;
  }
  const variacao = (a, b) => {
    if (!b) return a ? ['novo', 'sobe'] : ['—', 'neutro'];
    const v = Math.round(100 * (a - b) / b);
    return [(v > 0 ? '+' : '') + v + '%', v > 0 ? 'sobe' : v < 0 ? 'desce' : 'neutro'];
  };

  // dentro da aba "Métricas" do /calendario (painel-embutido.css)
  const EMB = document.documentElement.classList.contains('embutido');

  // ================= PERÍODO (dados do servidor, fixos na página) =================
  const k = D.k, ka = D.kAnt;
  $('#periodos').innerHTML = D.periodos.map(([n, t]) => `<a href="?dias=${n}${EMB ? '&embutido=1' : ''}" class="${n === D.dias ? 'on' : ''}"${n === D.dias ? ' aria-current="page"' : ''}>${esc(t)}</a>`).join('');
  $('#periodos-2').innerHTML = $('#periodos').innerHTML;
  $('#p-titulo').textContent = `Visitas · ${D.titulo}`;
  $('#p-intervalo').textContent = `${D.de} a ${D.ate}, comparado com os ${D.titulo} anteriores`;
  $('#p-total').textContent = nf(k.visitas);
  { const [t, c] = variacao(k.visitas, ka.visitas); const ch = $('#p-var'); ch.textContent = t; ch.className = 'chip ' + c; }
  $('#d-intervalo').textContent = `${D.de} a ${D.ate} · comparado com os ${D.titulo} anteriores`;

  // resumo do período (canto de baixo à direita)
  $('#r-titulo').textContent = `Resumo · ${D.titulo}`;
  $('#r-pares').innerHTML = [['Visitantes', 'visitantes'], ['WhatsApp', 'whatsapp'], ['Candidaturas', 'candidaturas']].map(([n, c]) => {
    const [t, cls] = variacao(k[c], ka[c]);
    return `<div><p class="sub">${n}</p><span class="num">${nf(k[c])}</span> <span class="chip ${cls}">${t}</span></div>`;
  }).join('');
  {
    const serie = D.serie, media = serie.length ? k.visitas / serie.length : 0;
    const melhor = serie.reduce((a, b) => (b.v > (a?.v || 0) ? b : a), null);
    $('#r-destaque').innerHTML = melhor && melhor.v
      ? `O dia <b>${fmtDia(melhor.dia)}</b> teve <b>${nf(melhor.v)} visitas</b>, o melhor do período${media ? `, <b>${nf(melhor.v / media, 1)}×</b> a média` : ''}.`
      : 'Ainda não há visitas neste período.';
    const itens = [];
    if (k.visitantes) itens.push(`${nf(D.taxa, 1)}% dos visitantes clicaram no WhatsApp.`);
    const o = D.listas.origens[0], to = D.listas.origens.reduce((s, x) => s + x.c, 0);
    if (o && to) itens.push(`${esc(o.n)} trouxe ${Math.round(100 * o.c / to)}% das visitas.`);
    const w = D.listas.whatsPag[0]; if (w) itens.push(`Página que mais gerou WhatsApp: ${esc(w.n)}.`);
    if (D.cookiesPct != null) itens.push(`${D.cookiesPct}% aceitaram os cookies (Google e Meta só contam esses).`);
    $('#r-itens').innerHTML = itens.map((t) => `<li>${t}</li>`).join('') || '<li>Sem dados no período.</li>';
  }

  // listas com barras
  function barras(linhas) {
    if (!linhas || !linhas.length) return '<p class="vazio">Sem dados no período.</p>';
    const max = Math.max(...linhas.map((l) => l.c)) || 1;
    return '<ul class="barras">' + linhas.map((l) => `<li><div class="rot"><span>${esc(l.n)}</span><b>${nf(l.c)}</b></div><div class="trilho"><i style="width:${(100 * l.c / max).toFixed(1)}%"></i></div></li>`).join('') + '</ul>';
  }
  document.querySelectorAll('[data-lista]').forEach((el) => { el.innerHTML = barras(D.listas[el.dataset.lista]); });
  const L = D.leitores;
  $('#leitores').textContent = `${L.ligado ? 'Quem deixou o WhatsApp para seguir lendo as notícias.' : 'O cadastro ainda está desligado no site.'} ${nf(L.t)} cadastro(s), ${nf(L.a)} aceitam os avisos importantes, ${nf(L.c)} já confirmaram no WhatsApp. O número não é verificado no cadastro: antes do primeiro aviso, cada um recebe uma pergunta (Sim/Não) e só quem responder Sim entra na lista. Os avisos saem do WhatsApp da empresa (lista de transmissão: só chega para quem salvou o número da empresa). Quem responder SAIR, tire da lista.`;
  $('#google-meta').textContent = 'Estes números contam todas as visitas, sem cookies. O Google Analytics e o Pixel da Meta só contam quem aceitou os cookies, por isso mostram números menores.' + (D.cookiesPct != null ? ` No período, ${D.cookiesPct}% aceitaram os cookies.` : '');

  // gráficos por dia (linha ou barras), com dica ao passar o mouse ou o dedo
  function grafico(g) {
    const chave = g.dataset.serie, tipo = g.dataset.tipo, cor = g.dataset.cor, compacto = g.hasAttribute('data-compacto');
    const svg = g.querySelector('svg'), dica = g.querySelector('.dica'), serie = D.serie;
    const desenhar = () => {
      svg.innerHTML = '';
      const W = Math.max(200, svg.clientWidth || 600), H = svg.clientHeight || 220, E = compacto ? 4 : 36, B = 22, T = 12;
      svg.setAttribute('viewBox', `0 0 ${W} ${H}`);
      const vals = serie.map((s) => s[chave]), max = Math.max(4, ...vals);
      const passo = Math.pow(10, Math.floor(Math.log10(max))), topo = Math.ceil(max / passo) * passo;
      const x = (i) => E + (serie.length === 1 ? (W - E) / 2 : (i * (W - E - 6)) / (serie.length - 1));
      const y = (v) => T + (H - T - B) * (1 - v / topo);
      const el = (n, a) => { const e = document.createElementNS(NS, n); for (const c in a) e.setAttribute(c, a[c]); svg.appendChild(e); return e; };
      if (!compacto) for (let i = 0; i <= 4; i++) {
        const v = (topo * i) / 4, yy = y(v);
        el('line', { x1: E, x2: W, y1: yy, y2: yy, stroke: 'rgba(255,255,255,.08)' });
        el('text', { x: E - 8, y: yy + 4, 'text-anchor': 'end', fill: 'rgba(199,199,199,.58)', 'font-size': 11, 'font-family': 'Montserrat' }).textContent = Math.round(v).toLocaleString('pt-BR');
      }
      const marcas = Math.min(serie.length, W < 420 ? 4 : W < 700 ? 6 : 8);
      for (let j = 0; j < marcas; j++) {
        const i = Math.round((j * (serie.length - 1)) / Math.max(1, marcas - 1));
        el('text', { x: x(i), y: H - 4, 'text-anchor': j === 0 && compacto ? 'start' : j === marcas - 1 && compacto ? 'end' : 'middle', fill: 'rgba(199,199,199,.58)', 'font-size': 11, 'font-family': 'Montserrat' }).textContent = fmtDia(serie[i].dia);
      }
      const id = 'g' + Math.random().toString(36).slice(2, 8);
      const defs = el('defs', {});
      defs.innerHTML = `<linearGradient id="${id}" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="${cor}" stop-opacity=".38"/><stop offset="1" stop-color="${cor}" stop-opacity="0"/></linearGradient>`;
      if (tipo === 'barra') {
        const larg = Math.max(2, Math.min(16, (W - E) / serie.length - 2));
        serie.forEach((s, i) => { if (!s[chave]) return; const yy = y(s[chave]); el('rect', { x: x(i) - larg / 2, y: yy, width: larg, height: y(0) - yy, rx: Math.min(3, larg / 2), fill: cor, opacity: i === serie.length - 1 ? 1 : 0.75 }); });
      } else {
        const pts = serie.map((s, i) => x(i) + ',' + y(s[chave])).join(' ');
        el('polygon', { points: `${x(0)},${y(0)} ${pts} ${x(serie.length - 1)},${y(0)}`, fill: `url(#${id})` });
        el('polyline', { points: pts, fill: 'none', stroke: cor, 'stroke-width': 2.2, 'stroke-linejoin': 'round', 'stroke-linecap': 'round', style: `filter:drop-shadow(0 0 6px ${cor}66)` });
        const u = serie.length - 1; el('circle', { cx: x(u), cy: y(serie[u][chave]), r: 4, fill: cor, stroke: '#000', 'stroke-width': 2 });
      }
      const mira = el('line', { y1: T, y2: y(0), stroke: 'rgba(255,255,255,.5)', 'stroke-dasharray': '3 3', opacity: 0 });
      const ponto = el('circle', { r: 5, fill: cor, stroke: '#000', 'stroke-width': 2, opacity: 0 });
      const alvo = el('rect', { x: 0, y: 0, width: W, height: H, fill: 'transparent' });
      const mover = (cx) => {
        const r = svg.getBoundingClientRect(), px = ((cx - r.left) / r.width) * W;
        const i = Math.max(0, Math.min(serie.length - 1, Math.round(((px - E) / (W - E - 6)) * (serie.length - 1)))), s = serie[i];
        mira.setAttribute('x1', x(i)); mira.setAttribute('x2', x(i)); mira.setAttribute('opacity', 1);
        ponto.setAttribute('cx', x(i)); ponto.setAttribute('cy', y(s[chave])); ponto.setAttribute('opacity', 1);
        dica.style.display = 'block'; dica.style.left = Math.min(92, Math.max(8, (x(i) / W) * 100)) + '%'; dica.style.top = (y(s[chave]) / H) * r.height + 'px';
        dica.innerHTML = `<b>${fmtDia(s.dia)}</b> · ${nf(s[chave])} ${chave === 'v' ? 'visitas' : 'cliques'}`;
      };
      const sair = () => { mira.setAttribute('opacity', 0); ponto.setAttribute('opacity', 0); dica.style.display = 'none'; };
      alvo.addEventListener('pointermove', (e) => mover(e.clientX));
      alvo.addEventListener('pointerdown', (e) => mover(e.clientX));
      alvo.addEventListener('pointerleave', sair);
    };
    desenhar();
    new ResizeObserver(() => desenhar()).observe(g);
  }
  document.querySelectorAll('.grafico').forEach(grafico);
  new ResizeObserver(() => { if (S.ultimo) medidor(S.ultimo); }).observe($('.centro'));
  $('#tabela-sr').innerHTML = D.serie.map((s) => `<tr><td>${esc(s.dia)}</td><td>${s.v}</td><td>${s.w}</td></tr>`).join('');

  // ================= MAPA: de onde acessam (período), com zoom =================
  const UFN = { AC: 'Acre', AL: 'Alagoas', AP: 'Amapá', AM: 'Amazonas', BA: 'Bahia', CE: 'Ceará', DF: 'Distrito Federal', ES: 'Espírito Santo', GO: 'Goiás',
    MA: 'Maranhão', MT: 'Mato Grosso', MS: 'Mato Grosso do Sul', MG: 'Minas Gerais', PA: 'Pará', PB: 'Paraíba', PR: 'Paraná', PE: 'Pernambuco', PI: 'Piauí',
    RJ: 'Rio de Janeiro', RN: 'Rio Grande do Norte', RS: 'Rio Grande do Sul', RO: 'Rondônia', RR: 'Roraima', SC: 'Santa Catarina', SP: 'São Paulo', SE: 'Sergipe', TO: 'Tocantins' };
  const dms = (v, pos, neg) => { const a = Math.abs(v), d = Math.floor(a), m = Math.floor((a - d) * 60), s = ((a - d) * 60 - m) * 60; return `${d}°${String(m).padStart(2, '0')}'${s.toFixed(1).padStart(4, '0')}"${v < 0 ? neg : pos}`; };
  const visitas = (n) => `${nf(n)} visita${n === 1 ? '' : 's'}`;
  async function mapa() {
    const M = D.mapa || { uf: {}, cidades: [] };
    const lista = M.cidades || [];
    const ufs = Object.entries(M.uf || {}).sort((a, b) => b[1] - a[1]);
    const total = ufs.reduce((t, [, c]) => t + c, 0);
    const cids = lista.filter((c) => c[3] != null);
    const top = ufs[0], c0 = cids[0];
    $('#m-nota').textContent = M.desde
      ? `Contando desde ${M.desde}.${M.semLocal ? ` ${nf(M.semLocal)} visita(s) sem localização (fora do Brasil ou provedor desconhecido).` : ''} No celular (4G), a cidade costuma aparecer como a capital ou a sede da operadora.`
      : 'A localização das visitas passa a ser registrada a partir de agora; o mapa vai se preenchendo com as próximas visitas.';
    $('#m-hud-total').textContent = nf(total);
    $('#m-hud-per').textContent = D.titulo;

    // lado: cidades do Brasil todo ou só do estado escolhido no mapa
    const Z = { uf: null };
    function lado() {
      const doUF = Z.uf ? lista.filter((c) => c[1] === Z.uf) : lista;
      $('#m-cidades').innerHTML = barras(doUF.slice(0, Z.uf ? 12 : 8).map((c) => ({ n: `${c[0]} · ${c[1]}`, c: c[2] })));
      $('#m-estados').innerHTML = barras(ufs.slice(0, 6).map(([u, c]) => ({ n: UFN[u] || u, c })));
      $('#m-h-cid').textContent = Z.uf ? `Cidades de ${UFN[Z.uf] || Z.uf}` : 'Cidades';
      $('#m-chip').textContent = !total ? 'sem dados ainda' : Z.uf ? `${Z.uf} · ${nf(doUF.length)} cidade${doUF.length === 1 ? '' : 's'}` : `${nf(lista.length)} cidade${lista.length === 1 ? '' : 's'}`;
      const u = Z.uf ? [Z.uf, M.uf?.[Z.uf] || 0] : top;
      $('#m-hud-uf').innerHTML = u ? `SETOR ${esc(u[0])}<br>${total ? Math.round(100 * u[1] / total) : 0}% DAS VISITAS<br>${esc((UFN[u[0]] || '').toUpperCase())}` : 'AGUARDANDO<br>DADOS';
    }
    lado();
    $('#m-hud-coord').innerHTML = c0 ? `${dms(c0[3], 'N', 'S')}<br>${dms(c0[4], 'E', 'W')}` : `15°47'38.0"S<br>47°52'58.0"W`;

    let G; try { G = await (await fetch('/painel-arquivos/mapa-brasil.json?v=1')).json(); } catch { return; }
    const svg = $('#mapa-svg'), area = $('#mapa'), [LON0, LAT0, K, KX] = G.proj;
    const xy = (lat, lon) => [(lon - LON0) * KX * K, (LAT0 - lat) * K];
    const VX = -70, VY = -40, VW = G.w + 140, VH = G.h + 80;
    svg.setAttribute('viewBox', `${VX} ${VY} ${VW} ${VH}`);
    const maxU = top ? top[1] : 1, maxC = cids.length ? Math.max(...cids.map((c) => c[2])) : 1;
    const pts = cids.map((c) => { const [x, y] = xy(c[3], c[4]); return { c, x, y, r: 3 + 13 * Math.sqrt(c[2] / maxC) }; });

    let h = `<defs><radialGradient id="m-brilho"><stop offset="0" stop-color="#ffb489" stop-opacity=".9"/><stop offset=".35" stop-color="#fb5d02" stop-opacity=".45"/><stop offset="1" stop-color="#fb5d02" stop-opacity="0"/></radialGradient>
      <filter id="m-luz" x="-20%" y="-20%" width="140%" height="140%"><feGaussianBlur stdDeviation="3" result="b"/><feMerge><feMergeNode in="b"/><feMergeNode in="SourceGraphic"/></feMerge></filter></defs>`;
    // grade de setores (fica parada: é o "visor")
    const passo = G.w / 6;
    h += '<g class="m-grade">';
    for (let i = -6; i <= 13; i++) { const x = VX + 20 + i * passo; h += `<line x1="${x.toFixed(1)}" y1="${VY - 3000}" x2="${x.toFixed(1)}" y2="${VY + VH + 3000}"${(i + 6) % 3 === 1 ? ' class="forte"' : ''}/>`; }
    for (let j = -6; j <= 13; j++) { const y = VY + 30 + j * passo; h += `<line x1="${VX - 3000}" y1="${y.toFixed(1)}" x2="${VX + VW + 3000}" y2="${y.toFixed(1)}"${(j + 6) % 3 === 2 ? ' class="forte"' : ''}/>`; }
    h += '</g><g class="m-cruz">';
    [[1, 2], [4, 1], [5, 4], [2, 5], [6, 6], [0, 4]].forEach(([i, j]) => { const x = VX + 20 + i * passo + passo / 2, y = VY + 30 + j * passo + passo / 2; h += `<path d="M${x - 7},${y}h14M${x},${y - 7}v14"/>`; });
    h += '</g>';
    // o Brasil (estados, textura, contorno) dentro de um grupo que aproxima e arrasta
    h += '<g id="m-vista"><g class="m-ufs">' + Object.entries(G.uf).map(([u, d]) => {
      const n = (M.uf || {})[u] || 0, a = n ? 0.1 + 0.55 * Math.pow(n / maxU, 0.6) : 0.025;
      return `<path d="${d}" data-uf="${u}" fill="rgba(251,93,2,${a.toFixed(3)})"><title>${esc(UFN[u] || u)}: ${visitas(n)}</title></path>`;
    }).join('') + '</g>';
    h += `<image href="/painel-arquivos/mapa-textura.webp" x="0" y="0" width="${G.w}" height="${G.h}" class="m-textura"/><g id="m-mun"></g>`;
    h += `<path class="m-contorno" d="${G.contorno}"/></g>`;
    // cidades e nomes por cima, em tamanho fixo na tela (redesenhados a cada zoom)
    h += '<g id="m-sobre"></g>';
    svg.innerHTML = h;
    const vista = $('#m-vista'), sobre = $('#m-sobre'), contorno = svg.querySelector('.m-contorno');

    // ----- câmera: ponto do mapa (x, y) aparece em (tx + s·x, ty + s·y) -----
    const S0 = { s: 1, tx: 0, ty: 0 }, cam = { ...S0 }, SMAX = 16;
    const prende = () => {
      cam.s = Math.min(SMAX, Math.max(1, cam.s));
      const cx = cam.tx + cam.s * G.w / 2, cy = cam.ty + cam.s * G.h / 2; // o centro do Brasil não sai muito do visor
      const mx = cam.s * G.w / 2, my = cam.s * G.h / 2;
      cam.tx += Math.min(Math.max(cx, VX + VW / 2 - mx), VX + VW / 2 + mx) - cx;
      cam.ty += Math.min(Math.max(cy, VY + VH / 2 - my), VY + VH / 2 + my) - cy;
      if (cam.s === 1) { cam.tx = 0; cam.ty = 0; }
    };
    let quadro = 0;
    const aplica = () => {
      vista.setAttribute('transform', `translate(${cam.tx.toFixed(2)},${cam.ty.toFixed(2)}) scale(${cam.s.toFixed(4)})`);
      if (cam.s < 1.5) contorno.setAttribute('filter', 'url(#m-luz)'); else contorno.removeAttribute('filter');
      area.classList.toggle('perto', cam.s > 1.01);
      $('#m-zoom').textContent = cam.s > 1.01 ? `${nf(cam.s, 1)}×` : '';
      if (cam.s >= 2) carregaMunicipios();
      if (!quadro) quadro = requestAnimationFrame(() => { quadro = 0; desenhaCidades(); });
    };
    let munPedido = false;
    async function carregaMunicipios() {
      if (munPedido) return; munPedido = true;
      try { const j = await (await fetch('/painel-arquivos/mapa-municipios.json?v=1')).json(); $('#m-mun').innerHTML = `<path class="m-municipios" d="${j.d}"/>`; area.classList.add('com-municipios'); } catch { munPedido = false; }
    }
    // anima até um destino (botões, clique em estado)
    let anim = 0;
    const reduzido = matchMedia('(prefers-reduced-motion: reduce)').matches;
    function vaiPara(alvo) {
      cancelAnimationFrame(anim);
      const de = { ...cam }, t0 = performance.now(), dur = reduzido ? 0 : 420;
      const passo = (t) => {
        const k = dur ? Math.min(1, (t - t0) / dur) : 1, e = 1 - Math.pow(1 - k, 3);
        const s = Math.exp(Math.log(de.s) + (Math.log(alvo.s) - Math.log(de.s)) * e);
        Object.assign(cam, { s, tx: de.tx + (alvo.tx - de.tx) * e, ty: de.ty + (alvo.ty - de.ty) * e });
        aplica(); if (k < 1) anim = requestAnimationFrame(passo);
      };
      anim = requestAnimationFrame(passo);
    }
    // zoom mantendo parado o ponto (px, py) do visor
    const zoomEm = (fator, px, py, animado) => {
      const s = Math.min(SMAX, Math.max(1, cam.s * fator)), f = s / cam.s;
      const alvo = { s, tx: px - (px - cam.tx) * f, ty: py - (py - cam.ty) * f };
      if (animado) { const salva = { ...cam }; Object.assign(cam, alvo); prende(); const fim = { ...cam }; Object.assign(cam, salva); vaiPara(fim); }
      else { Object.assign(cam, alvo); prende(); aplica(); }
    };
    const enquadra = (b, folga = 1.25) => {
      const s = Math.min(SMAX, Math.max(1, Math.min(VW / (b.width * folga), VH / (b.height * folga))));
      const salva = { ...cam }; Object.assign(cam, { s, tx: VX + VW / 2 - s * (b.x + b.width / 2), ty: VY + VH / 2 - s * (b.y + b.height / 2) }); prende();
      const fim = { ...cam }; Object.assign(cam, salva); vaiPara(fim);
    };
    const doVisor = (ev) => { const p = svg.createSVGPoint(); p.x = ev.clientX; p.y = ev.clientY; const q = p.matrixTransform(svg.getScreenCTM().inverse()); return [q.x, q.y]; };
    const centro = () => [VX + VW / 2, VY + VH / 2];

    // cidades: ponto em tamanho fixo; nomes sem sobrepor, mais nomes quanto mais perto
    function desenhaCidades() {
      const tela = (p) => [cam.tx + cam.s * p.x, cam.ty + cam.s * p.y];
      const vb = (() => { const inv = svg.getScreenCTM()?.inverse(), r = svg.getBoundingClientRect(); if (!inv || !r.width) return [VX, VY, VX + VW, VY + VH]; const a = new DOMPoint(r.left, r.top).matrixTransform(inv), b = new DOMPoint(r.right, r.bottom).matrixTransform(inv); return [a.x, a.y, b.x, b.y]; })();
      const dentro = ([x, y]) => x > vb[0] - 40 && x < vb[2] + 40 && y > vb[1] - 40 && y < vb[3] + 40;
      const rz = cam.s > 1.01 ? Math.min(1, 0.55 + 0.15 * Math.log2(cam.s)) : 1; // pontos um pouco menores de perto, para separar cidades vizinhas
      let o = '';
      const vis = [];
      for (let i = pts.length - 1; i >= 0; i--) {
        const p = pts[i], q = tela(p); if (!dentro(q)) continue;
        const r = Math.max(3, p.r * (cam.s > 1.01 ? Math.max(rz, 0.5) : 1)), prim = p.c === c0;
        vis.push([p, q, r]);
        o += `<g class="m-cidade" data-i="${i}" transform="translate(${q[0].toFixed(1)},${q[1].toFixed(1)})"><circle r="${(r * 2.6).toFixed(1)}" fill="url(#m-brilho)"/>${prim ? `<circle class="m-pulso" r="${(r + 4).toFixed(1)}"/>` : ''}<circle class="m-ponto" r="${r.toFixed(1)}"/><title>${esc(p.c[0])} · ${esc(p.c[1])}: ${visitas(p.c[2])}</title></g>`;
      }
      // nomes: em ordem de visitas; a 1ª ganha o nome grande só com o Brasil inteiro
      // caixas: pontos (cada nome só desvia dos pontos de cidades com mais visitas), nomes já postos e os textos dos cantos
      const caixas = vis.map(([p, q, r]) => [q[0] - r - 3, q[1] - r - 3, q[0] + r + 3, q[1] + r + 3, p]);
      const inv = svg.getScreenCTM()?.inverse();
      if (inv) area.querySelectorAll('.mapa-hud .hud, .mapa-ctl').forEach((el) => {
        const r = el.getBoundingClientRect(); if (!r.width) return;
        const a = new DOMPoint(r.left - 6, r.top - 6).matrixTransform(inv), b = new DOMPoint(r.right + 6, r.bottom + 6).matrixTransform(inv);
        caixas.push([a.x, a.y, b.x, b.y, 'hud']);
      });
      const bate = (b, eu) => caixas.some((x) => x[4] !== eu && (typeof x[4] !== 'object' || !x[4] || x[4].c[2] >= eu.c[2]) && b[0] < x[2] && b[2] > x[0] && b[1] < x[3] && b[3] > x[1]);
      const rr = svg.getBoundingClientRect(), ppu = rr.width ? Math.min(rr.width / VW, rr.height / VH) : 0.72;
      const F = Math.min(3, Math.max(1, 0.72 / ppu)); // nomes com tamanho legível também na tela pequena
      const maxNomes = cam.s > 1.01 ? Math.round((10 + 8 * Math.log2(cam.s)) / (F > 1.5 ? 2 : 1)) : 5;
      let feitos = 0;
      const ordem = vis.slice().sort((a, b) => b[0].c[2] - a[0].c[2]);
      for (const [p, q] of ordem) {
        if (feitos >= maxNomes) break;
        if (cam.s <= 1.01 && p.c === c0) continue;
        const nome = p.c[0].toUpperCase(), larg = (22 + Math.max(nome.length * 10.5, 90)) * F;
        const dir = [q[0] + 4, q[1] - 30 * F, q[0] + 4 + larg, q[1] + 8 * F], esq = [q[0] - 4 - larg, q[1] - 30 * F, q[0] - 4, q[1] + 8 * F];
        const lado = !bate(dir, p) ? 1 : !bate(esq, p) ? -1 : 0;
        if (!lado) continue;
        caixas.push([...(lado > 0 ? dir : esq), null]); feitos++;
        const ta = lado > 0 ? '' : ' text-anchor="end"';
        o += `<g class="m-etq" transform="translate(${(q[0] + 10 * lado).toFixed(1)},${(q[1] - 10 * F).toFixed(1)}) scale(${F.toFixed(2)})"><path d="M${-6 * lado},8L${6 * lado},-4H${14 * lado}"/><text x="${18 * lado}" y="-1"${ta}>${esc(nome)}</text><text x="${18 * lado}" y="15" class="n"${ta}>${visitas(p.c[2]).toUpperCase()}</text></g>`;
      }
      if (c0 && cam.s <= 1.01) {
        const [x, y] = tela(pts[0]);
        o += `<g class="m-rotulo"><text x="${VX + 30}" y="${(y - 14).toFixed(1)}" class="grande">${esc(c0[0].toUpperCase())}</text><line x1="${VX + 30}" y1="${y.toFixed(1)}" x2="${(x - 6).toFixed(1)}" y2="${y.toFixed(1)}"/><circle cx="${VX + 30}" cy="${y.toFixed(1)}" r="4"/></g>`;
      }
      sobre.innerHTML = o;
    }

    // ----- controles -----
    area.insertAdjacentHTML('beforeend', `<div class="mapa-ctl"><button type="button" data-z="mais" aria-label="Aproximar">+</button><button type="button" data-z="menos" aria-label="Afastar">−</button><button type="button" data-z="brasil" class="txt">Brasil</button><span id="m-zoom" aria-live="polite"></span></div><p class="mapa-dica" id="m-dica"></p>`);
    const dica = $('#m-dica');
    const mostraDica = (t) => { dica.textContent = t; dica.classList.add('ver'); clearTimeout(mostraDica.t); mostraDica.t = setTimeout(() => dica.classList.remove('ver'), 1600); };
    const brasil = () => { Z.uf = null; lado(); svg.querySelectorAll('.m-ufs path.sel').forEach((p) => p.classList.remove('sel')); vaiPara(S0); };
    area.querySelector('.mapa-ctl').addEventListener('click', (ev) => {
      const b = ev.target.closest('button'); if (!b) return;
      const [cx, cy] = centro();
      if (b.dataset.z === 'mais') zoomEm(2, cx, cy, true); else if (b.dataset.z === 'menos') { if (cam.s / 2 <= 1.01) brasil(); else zoomEm(0.5, cx, cy, true); } else brasil();
    });

    // roda do mouse: com Ctrl, ou depois de clicar no mapa (para não prender a rolagem da página)
    let ativo = false;
    area.addEventListener('pointerdown', () => { ativo = true; area.classList.add('ativo'); });
    area.addEventListener('mouseleave', () => { ativo = false; area.classList.remove('ativo'); });
    svg.addEventListener('wheel', (ev) => {
      if (!ativo && !ev.ctrlKey) { mostraDica('Clique no mapa (ou segure Ctrl) para aproximar com a roda do mouse'); return; }
      ev.preventDefault();
      const [px, py] = doVisor(ev);
      zoomEm(Math.exp(-ev.deltaY * (ev.deltaMode === 1 ? 0.05 : 0.0018)), px, py, false);
    }, { passive: false });
    svg.addEventListener('dblclick', (ev) => { ev.preventDefault(); const [px, py] = doVisor(ev); zoomEm(ev.shiftKey ? 0.5 : 2, px, py, true); });

    // arrastar (mouse, ou um dedo quando já está aproximado) e pinça com dois dedos
    const dedos = new Map(); let arrasto = null, moveu = false;
    svg.addEventListener('pointerdown', (ev) => {
      if (ev.pointerType === 'touch' && cam.s <= 1.01 && dedos.size === 0) { dedos.set(ev.pointerId, doVisor(ev)); return; }
      dedos.set(ev.pointerId, doVisor(ev)); moveu = false;
      if (dedos.size === 1 && (ev.pointerType !== 'touch' || cam.s > 1.01)) { arrasto = { p: doVisor(ev), tx: cam.tx, ty: cam.ty }; svg.setPointerCapture(ev.pointerId); }
      if (dedos.size === 2) { const [a, b] = [...dedos.values()]; arrasto = { pinca: Math.hypot(a[0] - b[0], a[1] - b[1]), meio: [(a[0] + b[0]) / 2, (a[1] + b[1]) / 2], cam: { ...cam } }; }
      cancelAnimationFrame(anim);
    });
    svg.addEventListener('pointermove', (ev) => {
      if (!dedos.has(ev.pointerId)) return;
      dedos.set(ev.pointerId, doVisor(ev));
      if (!arrasto) return;
      if (arrasto.pinca && dedos.size === 2) {
        const [a, b] = [...dedos.values()], d = Math.hypot(a[0] - b[0], a[1] - b[1]), m = [(a[0] + b[0]) / 2, (a[1] + b[1]) / 2];
        const c = arrasto.cam, s = Math.min(SMAX, Math.max(1, c.s * d / arrasto.pinca)), f = s / c.s;
        Object.assign(cam, { s, tx: m[0] - (arrasto.meio[0] - c.tx) * f, ty: m[1] - (arrasto.meio[1] - c.ty) * f }); prende(); aplica(); moveu = true;
      } else if (!arrasto.pinca) {
        const p = doVisor(ev), dx = p[0] - arrasto.p[0], dy = p[1] - arrasto.p[1];
        if (Math.hypot(dx, dy) > 4) moveu = true;
        if (moveu && cam.s > 1.01) { cam.tx = arrasto.tx + dx; cam.ty = arrasto.ty + dy; prende(); aplica(); area.classList.add('arrastando'); }
      }
    });
    const solta = (ev) => { dedos.delete(ev.pointerId); if (dedos.size < 2 && arrasto?.pinca) arrasto = null; if (!dedos.size) { arrasto = null; area.classList.remove('arrastando'); } };
    svg.addEventListener('pointerup', solta); svg.addEventListener('pointercancel', solta);

    // clique num estado: aproxima nele e a lista mostra as cidades de lá
    svg.addEventListener('click', (ev) => {
      if (moveu) { moveu = false; return; }
      const alvo = document.elementFromPoint(ev.clientX, ev.clientY) || ev.target; // com o arrasto, o clique chega no svg inteiro
      const cid = alvo.closest('.m-cidade');
      const p = cid ? svg.querySelector(`.m-ufs path[data-uf="${pts[+cid.dataset.i].c[1]}"]`) : alvo.closest('.m-ufs path');
      if (p && ev.detail === 1) {
        clearTimeout(svg._clique);
        svg._clique = setTimeout(() => {
          svg.querySelectorAll('.m-ufs path.sel').forEach((x) => x.classList.remove('sel'));
          p.classList.add('sel'); Z.uf = p.dataset.uf; lado(); enquadra(p.getBBox());
        }, 220);
      }
    });
    svg.addEventListener('dblclick', () => clearTimeout(svg._clique));
    area.addEventListener('keydown', (ev) => {
      const [cx, cy] = centro(), passo = 60;
      const m = { '+': () => zoomEm(1.6, cx, cy, true), '=': () => zoomEm(1.6, cx, cy, true), '-': () => zoomEm(1 / 1.6, cx, cy, true), '0': brasil, Escape: brasil,
        ArrowLeft: () => { cam.tx += passo; prende(); aplica(); }, ArrowRight: () => { cam.tx -= passo; prende(); aplica(); },
        ArrowUp: () => { cam.ty += passo; prende(); aplica(); }, ArrowDown: () => { cam.ty -= passo; prende(); aplica(); } }[ev.key];
      if (m && (cam.s > 1.01 || !ev.key.startsWith('Arrow'))) { ev.preventDefault(); m(); }
    });
    area.tabIndex = 0;
    new ResizeObserver(() => { if (!quadro) quadro = requestAnimationFrame(() => { quadro = 0; desenhaCidades(); }); }).observe(area);
    aplica();
  }
  mapa();

  // ================= AO VIVO (a cada 5 s) =================
  const S = { ultimoId: 0, feed: [], timer: null, erro: false, ultimo: null };

  function estado(tipo) {
    const selo = $('#selo'), est = $('#estado');
    if (tipo === 'ok') { selo.className = ''; selo.innerHTML = '<i class="led"></i>ao vivo'; est.innerHTML = '<span class="led"></span>Ao vivo'; }
    else if (tipo === 'erro') { selo.className = 'erro'; selo.innerHTML = '<i class="led vermelho"></i>sem conexão'; est.innerHTML = '<span class="led vermelho"></span>Sem conexão · tentando de novo'; }
    else { selo.className = 'ex'; selo.innerHTML = '<i class="led amarelo"></i>carregando'; est.innerHTML = '<span class="led amarelo"></span>Carregando…'; }
  }

  function radar(paginas) {
    const svg = $('#radar');
    const lista = paginas.slice(0, 6).map((p) => ({ nome: nomePagina(p.nome), n: p.n }));
    while (lista.length < 3) lista.push({ nome: '', n: 0 });
    const cx = 130, cy = 128, R = 88, n = lista.length, m = Math.max(1, ...lista.map((p) => p.n));
    const pt = (i, r) => { const a = -Math.PI / 2 + i * 2 * Math.PI / n; return [cx + r * Math.cos(a), cy + r * Math.sin(a)]; };
    let h = '';
    [0.25, 0.5, 0.75, 1].forEach((f) => (h += `<polygon points="${lista.map((_, i) => pt(i, R * f).join(',')).join(' ')}" fill="none" stroke="rgba(255,255,255,.12)"/>`));
    lista.forEach((_, i) => { const [x, y] = pt(i, R); h += `<line x1="${cx}" y1="${cy}" x2="${x}" y2="${y}" stroke="rgba(255,255,255,.1)"/>`; });
    h += `<polygon points="${lista.map((p, i) => pt(i, R * p.n / m).join(',')).join(' ')}" fill="rgba(251,93,2,.28)" stroke="#fb5d02" stroke-width="2" stroke-linejoin="round"/>`;
    lista.forEach((p, i) => {
      const [x, y] = pt(i, R * p.n / m); h += `<circle cx="${x}" cy="${y}" r="3.5" fill="#ff8a4a"/>`;
      if (p.nome) { const [lx, ly] = pt(i, R + 20); h += `<text x="${lx}" y="${ly}" fill="#c7c7c7" font-size="11" font-family="Montserrat" text-anchor="middle" dominant-baseline="middle">${esc(p.nome)} · ${p.n}</text>`; }
    });
    if (!paginas.length) h += `<text x="${cx}" y="${cy + 4}" fill="rgba(199,199,199,.58)" font-size="11.5" font-family="Montserrat" text-anchor="middle">sem visitas hoje</text>`;
    svg.innerHTML = h;
  }

  // medidor de pessoas agora, com as origens de hoje em órbita (tudo dentro do SVG: escala junto com a tela)
  function medidor(d) {
    const svg = $('#arcos'), cx = 320, cy = 440, ativos = d.ativos || 0;
    // tela estreita: só o medidor, mais de perto, e as origens viram lista embaixo
    const caixa = svg.parentElement, compacto = (caixa.parentElement.clientWidth || 800) < 560;
    caixa.classList.toggle('compacto', compacto);
    svg.setAttribute('viewBox', compacto ? '100 225 440 245' : '-80 110 800 360');
    const escala = ativos <= 10 ? 10 : ativos <= 25 ? 25 : ativos <= 50 ? 50 : Math.ceil(ativos / 50) * 50;
    let h = '<defs><linearGradient id="ga" x1="0" x2="1"><stop offset="0" stop-color="#fb5d02"/><stop offset="1" stop-color="#ffb07a"/></linearGradient><radialGradient id="rg" cx=".5" cy="1" r=".9"><stop offset="0" stop-color="rgba(251,93,2,.22)"/><stop offset="1" stop-color="rgba(251,93,2,0)"/></radialGradient></defs>';
    const rf = compacto ? 212 : 300; // brilho de fundo do tamanho do anel que aparece (no compacto, o de 300 vazava como meio-círculo)
    h += `<path d="M ${cx - rf} ${cy} A ${rf} ${rf} 0 0 1 ${cx + rf} ${cy}" fill="url(#rg)"/>`;
    (compacto ? [205] : [300, 250, 205]).forEach((r, i, arr) => (h += `<path d="M ${cx - r} ${cy} A ${r} ${r} 0 0 1 ${cx + r} ${cy}" fill="none" stroke="rgba(255,255,255,${compacto ? 0.13 : 0.07 + i * 0.03})" stroke-width="${i === 0 && !compacto ? 26 : 1}" ${i === 1 ? 'stroke-dasharray="2 5"' : ''}/>`));
    for (let a = 0; a <= 180; a += 3) { const t = Math.PI - a * Math.PI / 180, r1 = 160, r2 = a % 15 ? 166 : 172; h += `<line x1="${cx + r1 * Math.cos(t)}" y1="${cy - r1 * Math.sin(t)}" x2="${cx + r2 * Math.cos(t)}" y2="${cy - r2 * Math.sin(t)}" stroke="rgba(255,255,255,.25)"/>`; }
    const r = 140, frac = Math.min(1, ativos / escala), t = Math.PI - Math.max(0.01, frac) * Math.PI;
    h += `<path d="M ${cx - r} ${cy} A ${r} ${r} 0 0 1 ${cx + r} ${cy}" fill="none" stroke="rgba(255,255,255,.08)" stroke-width="14"/>`;
    h += `<path d="M ${cx - r} ${cy} A ${r} ${r} 0 0 1 ${cx + r * Math.cos(t)} ${cy - r * Math.sin(t)}" fill="none" stroke="url(#ga)" stroke-width="14" stroke-linecap="round" style="filter:drop-shadow(0 0 8px rgba(251,93,2,.7))"/>`;
    h += `<text x="${cx - r}" y="${cy + 18}" fill="rgba(199,199,199,.58)" font-size="11" font-family="Montserrat" text-anchor="middle">0</text><text x="${cx + r}" y="${cy + 18}" fill="rgba(199,199,199,.58)" font-size="11" font-family="Montserrat" text-anchor="middle">${escala}</text>`;
    const origens = (d.origens || []).slice(0, 6), total = origens.reduce((s, o) => s + o.n, 0) || 1;
    $('#origens-lista').innerHTML = origens.map((o) => `<li><b>${Math.round(o.n / total * 100)}%</b>${esc(o.nome)}</li>`).join('');
    if (compacto) { svg.innerHTML = h; return; }
    origens.forEach((o, i) => {
      const a = Math.PI - (0.1 + i * (0.8 / Math.max(1, origens.length - 1))) * Math.PI, R = 250;
      const px = cx + R * Math.cos(a), py = cy - R * Math.sin(a), lx = cx + (R + 50) * Math.cos(a), ly = cy - (R + 44) * Math.sin(a);
      h += `<circle cx="${px}" cy="${py}" r="5" fill="#fb5d02" stroke="#000" stroke-width="2"/>`;
      h += `<text x="${lx}" y="${ly - 4}" text-anchor="middle" font-family="Montserrat"><tspan fill="#fff" font-size="21" font-weight="400">${Math.round(o.n / total * 100)}</tspan><tspan fill="rgba(199,199,199,.58)" font-size="11" dx="2">%</tspan></text>`;
      h += `<text x="${lx}" y="${ly + 13}" text-anchor="middle" fill="#c7c7c7" font-size="12" font-family="Montserrat">${esc(o.nome)}</text>`;
    });
    if (!origens.length) h += `<text x="${cx}" y="${cy - 318}" text-anchor="middle" fill="rgba(199,199,199,.58)" font-size="12" font-family="Montserrat">As origens das visitas de hoje aparecem aqui</text>`;
    svg.innerHTML = h;
  }

  function pintar(d) {
    const t = (id, v) => { const x = document.getElementById(id); if (x) x.textContent = v; };
    t('agora', nf(d.ativos)); t('k-agora', nf(d.ativos)); t('k-visitas', nf(d.hoje?.visitas));
    t('visitantes', nf(d.hoje?.visitantes)); t('wa', nf(d.hoje?.whatsapp)); t('wa-ontem', nf(d.ontem?.whatsapp));
    $('#frase').innerHTML = comparar(d.hoje?.visitas || 0, d.ontem?.visitas || 0);
    $('#wa-marca').style.left = Math.min(98, (d.hoje?.whatsapp || 0) / META_WHATS * 100) + '%';
    t('atual', 'atualizado ' + new Date().toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit', second: '2-digit' }));
    const pm = d.porMinuto || [], mx = Math.max(4, ...pm);
    $('#porminuto').innerHTML = pm.map((v, i) => `<i style="height:${(v / mx) * 100}%" title="${v} visita(s) ${i === 59 ? 'neste minuto' : `há ${59 - i} min`}"></i>`).join('');
    const ap = d.aparelhos || {}, tot = (ap.celular || 0) + (ap.computador || 0) + (ap.tablet || 0);
    $('#aparelhos').innerHTML = [['celular', 'Celular'], ['computador', 'Computador'], ['tablet', 'Tablet']]
      .map(([c, n], i) => `<div><span><span class="ponto">${i + 1}</span>${n}</span><b>${tot ? Math.round((ap[c] || 0) / tot * 100) + '%' : '—'}</b></div>`).join('');
    radar(d.paginas || []); medidor(d);
  }

  function pintarFeed(animar) {
    const ul = $('#feed');
    if (!S.feed.length) { ul.innerHTML = '<li class="vazio">Nenhum acesso ainda. Assim que alguém abrir o site, aparece aqui.</li>'; return; }
    const ja = new Set([...ul.querySelectorAll('li[data-id]')].map((l) => +l.dataset.id));
    ul.innerHTML = S.feed.map((e) => {
      const wa = e.tipo === 'whatsapp', cand = e.tipo === 'candidatura';
      const titulo = wa ? `💬 WhatsApp · ${esc(e.pagina)}` : cand ? `📄 Candidatura · ${esc(e.pagina)}` : esc(e.pagina);
      return `<li class="cel${wa ? ' wa' : ''}${animar && !ja.has(e.id) ? ' novo' : ''}" data-id="${e.id}"><span class="h">${hora(e.ts)}</span><span><span class="p">${titulo}</span><span class="o">${e.cidade ? esc(e.cidade + (e.uf ? '/' + e.uf : '')) + ' · ' : ''}${esc(nomeOrigem(e))} · ${esc(e.aparelho)}</span></span><span class="chip ${wa || cand ? 'sobe' : 'neutro'}">${wa ? 'clique' : cand ? 'envio' : 'visita'}</span></li>`;
    }).join('');
  }

  async function ciclo() {
    clearTimeout(S.timer);
    try {
      const r = await fetch('/api/ao-vivo.php?desde=' + S.ultimoId, { credentials: 'same-origin', cache: 'no-store' });
      if (r.status === 401) { location.reload(); return; }
      const d = await r.json();
      if (!d.ok) throw new Error(d.erro || 'erro');
      const primeira = !S.ultimo;
      S.ultimo = d; S.erro = false;
      if (d.eventos?.length) { S.feed = [...d.eventos.slice().reverse(), ...S.feed].slice(0, 12); }
      S.ultimoId = d.ultimoId || S.ultimoId;
      pintar(d); pintarFeed(!primeira); estado('ok');
    } catch (e) {
      S.erro = true; estado('erro');
    }
    if (!document.hidden) S.timer = setTimeout(ciclo, INTERVALO);
  }
  document.addEventListener('visibilitychange', () => { if (!document.hidden) ciclo(); else clearTimeout(S.timer); });

  // no tablet/celular, a tela não apaga enquanto o painel está aberto (o navegador libera sozinho ao trocar de aba)
  let travaTela = null;
  async function telaAcesa() {
    if (!('wakeLock' in navigator) || !matchMedia('(pointer: coarse)').matches || document.hidden) return;
    try { if (!travaTela || travaTela.released) travaTela = await navigator.wakeLock.request('screen'); } catch { /* sem permissão ou bateria fraca: segue normal */ }
  }
  if (!EMB) { document.addEventListener('visibilitychange', telaAcesa); telaAcesa(); }

  // embutido: a moldura (iframe) cresce do tamanho do painel, então quem rola é a página do calendário (sem barra dentro de barra);
  // e o tema acompanha o botão claro/escuro do calendário
  if (EMB) {
    let quadro = null, raiz = null;
    try { quadro = window.frameElement; raiz = parent.document.documentElement; } catch { /* aberto sozinho */ }
    if (quadro) {
      const medir = () => { const alt = Math.ceil(document.querySelector('.moldura').getBoundingClientRect().height); if (alt && quadro.style.height !== alt + 'px') quadro.style.height = alt + 'px'; };
      new ResizeObserver(medir).observe(document.querySelector('.moldura'));
      addEventListener('load', medir); medir();
    }
    if (raiz) new MutationObserver(() => { const t = raiz.getAttribute('data-tema'); if (t) document.documentElement.setAttribute('data-tema', t); }).observe(raiz, { attributes: true, attributeFilter: ['data-tema'] });
  }

  estado('carregando');
  pintar({ ativos: 0, hoje: {}, ontem: {}, porMinuto: [], paginas: [], origens: [], aparelhos: {} });
  ['agora', 'k-agora', 'k-visitas', 'visitantes', 'wa', 'wa-ontem'].forEach((id) => { document.getElementById(id).textContent = '—'; });
  $('#frase').textContent = 'Carregando…';
  pintarFeed(false);
  ciclo();
})();

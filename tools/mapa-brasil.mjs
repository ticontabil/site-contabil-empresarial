// Gera o mapa do Brasil do /painel a partir das malhas do IBGE (uso livre com citação da fonte):
//   estados:    https://servicodados.ibge.gov.br/api/v3/malhas/paises/BR?formato=application/json&intrarregiao=UF&qualidade=minima
//   municípios: https://servicodados.ibge.gov.br/api/v3/malhas/paises/BR?formato=application/json&intrarregiao=municipio&qualidade=minima
// uso: node tools/mapa-brasil.mjs <uf.json> <municipios.json> [pasta de saída = public/painel-arquivos]
// Saída:
//   mapa-brasil.json   { w, h, proj: [lon0, lat0, k, kx], uf: { GO: "M…", … }, contorno: "M…" }  (vetores leves, desenhados por cima)
//   mapa-textura.svg   todas as divisas de municípios; vira public/painel-arquivos/mapa-textura.webp (traço #ffb489 0,45, rasterizado em 1600 px)
//   mapa-municipios.json { d: "M…" } as mesmas divisas em vetor mais fino, carregadas só quando a pessoa aproxima o mapa
import fs from 'node:fs';
import path from 'node:path';

const [arqUF, arqMun, saida = 'public/painel-arquivos'] = process.argv.slice(2);
if (!arqUF || !arqMun) { console.error('uso: node tools/mapa-brasil.mjs <uf.json> <municipios.json> [saída]'); process.exit(1); }
const UF = { 11: 'RO', 12: 'AC', 13: 'AM', 14: 'RR', 15: 'PA', 16: 'AP', 17: 'TO', 21: 'MA', 22: 'PI', 23: 'CE', 24: 'RN', 25: 'PB', 26: 'PE', 27: 'AL', 28: 'SE', 29: 'BA',
  31: 'MG', 32: 'ES', 33: 'RJ', 35: 'SP', 41: 'PR', 42: 'SC', 43: 'RS', 50: 'MS', 51: 'MT', 52: 'GO', 53: 'DF' };

// projeção equirretangular corrigida pela latitude média do Brasil (fica parecida com os mapas do IBGE)
const LON0 = -74.2, LAT0 = 5.5, KX = Math.cos(-15 * Math.PI / 180), W = 1000;
const K = W / ((-34.6 - LON0) * KX);
const H = Math.round((LAT0 - -34.0) * K);
const px = (lon, lat) => [(lon - LON0) * KX * K, (LAT0 - lat) * K];

function arcos(topo) {
  const [sx, sy] = topo.transform.scale, [tx, ty] = topo.transform.translate;
  return topo.arcs.map((a) => { let x = 0, y = 0; return a.map(([dx, dy]) => { x += dx; y += dy; return px(x * sx + tx, y * sy + ty); }); });
}
// tira pontos a menos de "tol" px do último guardado (o mapa é pequeno; ninguém vê a diferença)
const simples = (pts, tol) => pts.filter((p, i) => i === 0 || i === pts.length - 1 || Math.hypot(p[0] - pts[i - 1][0], p[1] - pts[i - 1][1]) >= tol);
const d = (pts) => 'M' + pts.map(([x, y]) => x.toFixed(1) + ',' + y.toFixed(1)).join('L');

// ---- estados (vetor) ----
const topoUF = JSON.parse(fs.readFileSync(arqUF, 'utf8'));
const arcUF = arcos(topoUF);
const anel = (idxs) => { const out = []; idxs.forEach((i) => { const a = i < 0 ? arcUF[~i].slice().reverse() : arcUF[i]; out.push(...(out.length ? a.slice(1) : a)); }); return out; };
const uso = new Map();
const uf = {};
for (const g of Object.values(topoUF.objects)[0].geometries) {
  const sigla = UF[+g.properties.codarea];
  const polys = g.type === 'Polygon' ? [g.arcs] : g.arcs;
  uf[sigla] = polys.map((p) => p.map((r) => { r.forEach((i) => { const k = i < 0 ? ~i : i; uso.set(k, (uso.get(k) || 0) + 1); }); return d(simples(anel(r), 0.6)) + 'Z'; }).join('')).join('');
}
// contorno do país = arcos usados por um só estado
const contorno = arcUF.filter((_, i) => uso.get(i) === 1).map((a) => d(simples(a, 0.6))).join('');

// ---- municípios (só para a textura) ----
const arcMun = arcos(JSON.parse(fs.readFileSync(arqMun, 'utf8')));
const linhasMun = arcMun.map((a) => d(simples(a, 0.35))).join('');

fs.mkdirSync(saida, { recursive: true });
fs.writeFileSync(path.join(saida, 'mapa-brasil.json'), JSON.stringify({ w: W, h: H, proj: [LON0, LAT0, K, KX], uf, contorno, fonte: 'Malhas: IBGE' }));
fs.writeFileSync(path.join(saida, 'mapa-municipios.json'), JSON.stringify({ d: arcMun.map((a) => d(simples(a, 0.2))).join('') }));
fs.writeFileSync(path.join(saida, 'mapa-textura.svg'),
  `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${W} ${H}" width="${W * 2}" height="${H * 2}"><path d="${linhasMun}" fill="none" stroke="#fff" stroke-width=".35" stroke-linejoin="round"/></svg>`);
console.log({ w: W, h: H, kbJson: Math.round(fs.statSync(path.join(saida, 'mapa-brasil.json')).size / 1024), kbTextura: Math.round(fs.statSync(path.join(saida, 'mapa-textura.svg')).size / 1024) });

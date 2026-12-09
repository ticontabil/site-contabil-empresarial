// Monta a base de localização só do Brasil para o contador do site (api/coleta.php).
// Fonte: DB-IP "IP to City Lite" (CC BY 4.0, https://db-ip.com), CSV mensal:
//   https://download.db-ip.com/free/dbip-city-lite-AAAA-MM.csv.gz
// uso: node tools/geo-brasil.mjs <arquivo.csv.gz> [pasta de saída = public/api/_geo]
// Saída:
//   cidades.json  [[cidade, UF, lat, lon], ...]  (índice = posição)
//   br4.bin       registros de 10 bytes: início IPv4 (u32 BE), fim IPv4 (u32 BE), índice da cidade (u16 BE)
//   br6.bin       registros de 18 bytes: início e fim dos primeiros 64 bits do IPv6 (u64 BE cada), índice (u16 BE)
// Os registros saem ordenados pelo início, para busca binária no PHP.
import fs from 'node:fs';
import path from 'node:path';
import zlib from 'node:zlib';
import readline from 'node:readline';

const [entrada, saida = 'public/api/_geo'] = process.argv.slice(2);
if (!entrada) { console.error('uso: node tools/geo-brasil.mjs <dbip-city-lite.csv.gz> [saída]'); process.exit(1); }

const UF = {
  'Acre': 'AC', 'Alagoas': 'AL', 'Amapa': 'AP', 'Amazonas': 'AM', 'Bahia': 'BA', 'Ceara': 'CE', 'Federal District': 'DF', 'Distrito Federal': 'DF',
  'Espirito Santo': 'ES', 'Goias': 'GO', 'Maranhao': 'MA', 'Mato Grosso': 'MT', 'Mato Grosso do Sul': 'MS', 'Minas Gerais': 'MG', 'Para': 'PA',
  'Paraiba': 'PB', 'Parana': 'PR', 'Pernambuco': 'PE', 'Piaui': 'PI', 'Rio de Janeiro': 'RJ', 'Rio Grande do Norte': 'RN', 'Rio Grande do Sul': 'RS',
  'Rondonia': 'RO', 'Roraima': 'RR', 'Santa Catarina': 'SC', 'Sao Paulo': 'SP', 'Sergipe': 'SE', 'Tocantins': 'TO',
};
const semAcento = (s) => s.normalize('NFD').replace(/[̀-ͯ]/g, '');

// CSV simples: campos entre aspas podem ter vírgula
function campos(linha) {
  const out = []; let cur = '', q = false;
  for (let i = 0; i < linha.length; i++) {
    const c = linha[i];
    if (q) { if (c === '"') { if (linha[i + 1] === '"') { cur += '"'; i++; } else q = false; } else cur += c; }
    else if (c === '"') q = true; else if (c === ',') { out.push(cur); cur = ''; } else cur += c;
  }
  out.push(cur); return out;
}
const ip4 = (s) => s.split('.').reduce((a, b) => a * 256 + Number(b), 0);
function ip6pre(s) { // primeiros 64 bits como BigInt
  let [a, b] = s.split('::');
  const pa = a ? a.split(':') : [], pb = b !== undefined ? (b ? b.split(':') : []) : [];
  const grupos = b !== undefined ? [...pa, ...Array(8 - pa.length - pb.length).fill('0'), ...pb] : pa;
  return grupos.slice(0, 4).reduce((acc, g) => (acc << 16n) | BigInt(parseInt(g || '0', 16)), 0n);
}

const cidades = [], idx = new Map(), r4 = [], r6 = [];
const semUF = new Set();
const rl = readline.createInterface({ input: fs.createReadStream(entrada).pipe(zlib.createGunzip()), crlfDelay: Infinity });
for await (const linha of rl) {
  if (!linha.includes(',BR,')) continue;
  const [ini, fim, , pais, regiao, cidade, lat, lon] = campos(linha);
  if (pais !== 'BR') continue;
  const uf = UF[semAcento(regiao)] || '';
  if (!uf) semUF.add(regiao);
  const chave = cidade + '|' + uf;
  let i = idx.get(chave);
  if (i === undefined) { i = cidades.length; idx.set(chave, i); cidades.push([cidade, uf, +(+lat).toFixed(3), +(+lon).toFixed(3)]); }
  if (ini.includes(':')) r6.push([ip6pre(ini), ip6pre(fim), i]); else r4.push([ip4(ini), ip4(fim), i]);
}
if (cidades.length > 65535) throw new Error('cidades demais para u16: ' + cidades.length);
r4.sort((a, b) => a[0] - b[0]);
r6.sort((a, b) => (a[0] < b[0] ? -1 : a[0] > b[0] ? 1 : 0));
// IPv6: vários intervalos podem cair no mesmo prefixo de 64 bits; junta os vizinhos iguais
const r6j = [];
for (const r of r6) { const u = r6j[r6j.length - 1]; if (u && r[0] <= u[1] && r[2] === u[2]) { if (r[1] > u[1]) u[1] = r[1]; } else if (u && r[0] <= u[1]) { /* sobreposto com outra cidade: fica o primeiro */ } else r6j.push(r); }

fs.mkdirSync(saida, { recursive: true });
const b4 = Buffer.alloc(r4.length * 10);
r4.forEach(([a, b, c], n) => { b4.writeUInt32BE(a, n * 10); b4.writeUInt32BE(b, n * 10 + 4); b4.writeUInt16BE(c, n * 10 + 8); });
const b6 = Buffer.alloc(r6j.length * 18);
r6j.forEach(([a, b, c], n) => { b6.writeBigUInt64BE(a, n * 18); b6.writeBigUInt64BE(b, n * 18 + 8); b6.writeUInt16BE(c, n * 18 + 16); });
fs.writeFileSync(path.join(saida, 'br4.bin'), b4);
fs.writeFileSync(path.join(saida, 'br6.bin'), b6);
fs.writeFileSync(path.join(saida, 'cidades.json'), JSON.stringify(cidades));
fs.writeFileSync(path.join(saida, 'LEIA-ME.txt'), `Base de localização do Brasil para o contador do site (só cidade e estado; o IP não é guardado).\nFonte: IP Geolocation by DB-IP (https://db-ip.com), licença CC BY 4.0 (https://creativecommons.org/licenses/by/4.0/).\nArquivo de origem: ${path.basename(entrada)}. Gerado por tools/geo-brasil.mjs em ${new Date().toISOString().slice(0, 10)}.\n`);
console.log(JSON.stringify({ cidades: cidades.length, ipv4: r4.length, ipv6: r6j.length, kb4: Math.round(b4.length / 1024), kb6: Math.round(b6.length / 1024), semUF: [...semUF] }));

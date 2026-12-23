<?php
/**
 * /pedidos — página onde quem trabalha na empresa pede um serviço ao marketing (arte, vídeo, foto, apresentação…).
 * Aberta, sem senha (o link é passado só para a equipe; fora do Google pelo noindex e pelo robots.txt).
 * Cada pedido vira uma OS numerada (ex.: 2026-014) e cai em "Pedidos" no /calendario do Hiago.
 * Quem pediu acompanha pelo link da OS (?os=TOKEN). Regras e banco em api/_pedidos.php; gravação em api/pedidos.php.
 */
declare(strict_types=1);

require __DIR__ . '/api/_pedidos.php';
require __DIR__ . '/api/_calendario_push.php';

header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');

$chave = '';
try { $chave = pushChaves()['publica']; } catch (Throwable $e) { error_log('pedidos: sem chave de aviso: ' . $e->getMessage()); }
$dados = ['servicos' => OS_SERVICOS, 'projetos' => OS_PROJETOS, 'chave' => $chave,
  'arq' => ['max' => OS_ARQ_MAX, 'limite' => OS_ARQ_LIMITE, 'tipos' => '.' . implode(',.', array_keys(OS_ARQ_TIPOS))]];
?><!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#fbeee3" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#0e0906" media="(prefers-color-scheme: dark)">
<title>Pedidos ao Marketing · Contábil Empresarial</title>
<link rel="icon" href="/favicon.ico">
<link rel="apple-touch-icon" href="/site-novo-icone-180.png">
<style>
  :root{
    --fonte:-apple-system,BlinkMacSystemFont,"SF Pro Text","SF Pro Display","Segoe UI Variable","Segoe UI",Roboto,system-ui,sans-serif;
    --bg:#fbeee3; --txt:#2a1c12; --mudo:#6b5848; --linha:rgba(120,70,30,.16); --linha2:rgba(120,70,30,.32);
    --tile:rgba(255,255,255,.6); --tile-h:rgba(255,255,255,.9); --borda:rgba(255,255,255,.9); --borda-tile:rgba(120,70,30,.1);
    --campo:rgba(255,255,255,.75); --sombra:0 18px 50px rgba(190,90,20,.12);
    --fundo:radial-gradient(60rem 38rem at 88% -8%,rgba(255,140,50,.3),transparent 62%),radial-gradient(52rem 38rem at -8% 108%,rgba(255,170,90,.26),transparent 62%),linear-gradient(160deg,#fff3e8,#fbe6d6);
    --acc:#f25a00; --acc-t:#b84200; --acc-fundo:rgba(242,90,0,.12); --acc-fill:#cc4a00; --sobre-acc:#fff;
    --ok:#1a7f37; --ok-fundo:rgba(26,127,55,.12); --aviso:#8f5200; --aviso-fundo:rgba(255,159,10,.16); --perigo:#d70015; --perigo-fundo:rgba(215,0,21,.09); --foco:#0a84ff;
  }
  @media (prefers-color-scheme:dark){:root{
    --bg:#0e0906; --txt:#f8f0e9; --mudo:#c0af9f; --linha:rgba(255,255,255,.11); --linha2:rgba(255,255,255,.24);
    --tile:rgba(255,255,255,.055); --tile-h:rgba(255,255,255,.1); --borda:rgba(255,255,255,.13); --borda-tile:rgba(255,255,255,.08);
    --campo:rgba(255,255,255,.07); --sombra:0 24px 70px rgba(0,0,0,.5);
    --fundo:radial-gradient(58rem 36rem at 90% -10%,rgba(255,107,26,.26),transparent 62%),radial-gradient(48rem 36rem at -8% 110%,rgba(255,150,60,.16),transparent 62%),linear-gradient(160deg,#1c120c,#0c0806);
    --acc:#ff6b1a; --acc-t:#ff9a5c; --acc-fundo:rgba(255,107,26,.18); --acc-fill:#ff6b1a; --sobre-acc:#000;
    --ok:#32d74b; --ok-fundo:rgba(50,215,75,.14); --aviso:#ffb340; --aviso-fundo:rgba(255,179,64,.14); --perigo:#ff6961; --perigo-fundo:rgba(255,105,97,.12); --foco:#64a8ff;
  }}
  *{box-sizing:border-box;margin:0;padding:0}
  html{-webkit-text-size-adjust:100%;color-scheme:light dark}
  /* sem barra de rolagem visível (a rolagem continua funcionando) */
  html,body,*{scrollbar-width:none;-ms-overflow-style:none}
  *::-webkit-scrollbar{display:none;width:0;height:0}
  body{min-height:100vh;min-height:100dvh;background:var(--bg);color:var(--txt);font-family:var(--fonte);font-size:1rem;line-height:1.45;-webkit-font-smoothing:antialiased}
  body::before{content:"";position:fixed;inset:0;z-index:-1;background:var(--fundo)}
  button,input,select,textarea{font:inherit;color:inherit}
  button{cursor:pointer}
  a{color:var(--acc-t)}
  :focus-visible{outline:2px solid var(--foco);outline-offset:2px}
  [hidden]{display:none!important}
  .pagina{width:min(46rem,100% - 2rem);margin:0 auto;padding:max(1.2rem,env(safe-area-inset-top)) 0 calc(3rem + env(safe-area-inset-bottom))}
  header{display:flex;flex-direction:column;align-items:flex-start;gap:.9rem;margin-bottom:1.6rem;padding-top:3.2rem}
  header .logo{position:relative;display:block;height:3.6rem}
  header .logo img{display:block;height:100%;width:auto}
  header h1{font-size:1.25rem;letter-spacing:-.01em}
  header p{color:var(--mudo);font-size:.88rem}
  /* NATAL (dez/2026): gorro do Papai Noel na logo, igual ao topo do site (src/styles/natal.css). Para tirar: apagar este bloco e o padding-top do header */
  .natal::before{content:"";position:absolute;z-index:2;pointer-events:none;left:57.9%;bottom:81.5%;translate:-50% 0;aspect-ratio:300/230;height:111%;
    background:url("/natal/gorro-claro.webp") center/contain no-repeat;transform-origin:40% 88%;filter:drop-shadow(0 4px 6px rgba(0,0,0,.35));
    opacity:0;animation:natal-cai 1s cubic-bezier(.3,0,.3,1) .4s forwards,natal-balanca 7s ease-in-out 3s infinite}
  .natal:hover::before{animation:natal-pulo .6s cubic-bezier(.34,1.56,.64,1);opacity:1}
  @keyframes natal-cai{0%{opacity:0;transform:translateY(-70%) rotate(-18deg)}35%{opacity:1}60%{transform:translateY(4%) rotate(3deg) scale(1.04,.94)}78%{transform:translateY(-6%) rotate(-2deg) scale(.98,1.03)}100%{opacity:1;transform:none}}
  @keyframes natal-balanca{0%,82%,100%{transform:none}87%{transform:rotate(-5deg)}92%{transform:rotate(3deg)}96%{transform:rotate(-1deg)}}
  @keyframes natal-pulo{0%{transform:none}40%{transform:translateY(-14%) rotate(-7deg)}100%{transform:none}}
  @media (prefers-reduced-motion:reduce){.natal::before{animation:none!important;opacity:1}}
  h2{font-size:1.45rem;letter-spacing:-.015em;margin-bottom:.3rem}
  .sub{color:var(--mudo);font-size:.95rem}
  .areas{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.7rem;margin-top:1.3rem}
  .area{min-height:9.5rem;padding:1.05rem 1.05rem 1rem;gap:.3rem}
  .area b{font-size:1.06rem;margin-top:.55rem}
  .ico{display:inline-grid;place-items:center;width:2.6rem;height:2.6rem;border-radius:12px;background:var(--acc-fundo);color:var(--acc-t);flex:none}
  .outra{display:block;width:100%;text-align:left;margin-top:.7rem;background:none;border:1px dashed var(--linha2);border-radius:14px;padding:.8rem 1rem;color:var(--mudo);font-size:.88rem}
  .outra b{color:var(--txt)}
  .outra:hover{background:var(--tile)}
  @media (max-width:520px){ .area{min-height:8.6rem;padding:.9rem .85rem} .area b{font-size:.98rem} .area span{font-size:.8rem} }
  .cartoes{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,13.5rem),1fr));gap:.6rem}
  .cartao{text-align:left;background:var(--tile);border:1px solid var(--borda-tile);border-radius:18px;padding:.85rem .95rem;display:flex;flex-direction:column;gap:.2rem;min-height:4.9rem;transition:background .15s,border-color .15s,transform .1s;-webkit-backdrop-filter:blur(18px);backdrop-filter:blur(18px)}
  .cartao b{font-size:.98rem}
  .cartao span{color:var(--mudo);font-size:.83rem;line-height:1.35}
  .cartao:hover{background:var(--tile-h);border-color:var(--linha2)}
  .cartao:active{transform:scale(.98)}
  .bloco{background:var(--tile);border:1px solid var(--borda-tile);border-radius:22px;padding:1.2rem;box-shadow:var(--sombra);-webkit-backdrop-filter:blur(20px);backdrop-filter:blur(20px)}
  .escolhido{display:flex;align-items:center;gap:.8rem;margin-bottom:1.1rem}
  .escolhido .selo{background:var(--acc-fundo);color:var(--acc-t);font-weight:700;font-size:.78rem;padding:.25rem .6rem;border-radius:999px;white-space:nowrap}
  .escolhido b{font-size:1.15rem;flex:1;min-width:0}
  .escolhido>div{display:flex;flex-direction:column;gap:.1rem;min-width:0}
  .escolhido small{color:var(--mudo);font-size:.84rem}
  form{display:flex;flex-direction:column;gap:1rem}
  .dupla{display:grid;grid-template-columns:1fr 1fr;gap:1rem}
  label{display:flex;flex-direction:column;gap:.35rem;font-size:.78rem;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:var(--mudo)}
  label small{font-weight:500;text-transform:none;letter-spacing:0}
  input,select,textarea{width:100%;background:var(--campo);border:1px solid var(--linha);border-radius:12px;padding:.7rem .8rem;font-size:1rem;color:var(--txt);text-transform:none;letter-spacing:0;font-weight:400;min-height:2.9rem}
  textarea{min-height:7.5rem;resize:vertical;line-height:1.45}
  input:focus,select:focus,textarea:focus{outline:none;border-color:var(--acc)}
  .seg{display:flex;flex-wrap:wrap;gap:.4rem}
  .seg button{border:1px solid var(--linha);background:var(--campo);border-radius:999px;padding:.5rem .9rem;font-size:.9rem;font-weight:600}
  .seg button[aria-pressed=true]{background:var(--acc-fill);border-color:var(--acc-fill);color:var(--sobre-acc)}
  fieldset{border:0;display:flex;flex-direction:column;gap:.35rem}
  legend{font-size:.78rem;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:var(--mudo);margin-bottom:.35rem}
  .grav{background:var(--acc-fundo);border-radius:16px;padding:1rem;display:flex;flex-direction:column;gap:1rem}
  .grav p{font-size:.88rem;color:var(--acc-t);font-weight:600}
  .grav p small{display:block;font-weight:400;color:var(--mudo);margin-top:.15rem}
  .escondido{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden}
  .btn{border:0;border-radius:999px;padding:.75rem 1.3rem;font-weight:700;font-size:1rem;min-height:3rem;background:var(--tile);border:1px solid var(--borda);color:var(--txt);text-decoration:none;display:inline-flex;align-items:center;justify-content:center;gap:.4rem}
  .btn.cheio{background:var(--acc-fill);border-color:var(--acc-fill);color:var(--sobre-acc);box-shadow:0 10px 26px rgba(204,74,0,.28)}
  .btn.peq{min-height:2.3rem;padding:.4rem .9rem;font-size:.88rem}
  .btn:disabled{opacity:.55;cursor:default}
  .acoes{display:flex;gap:.6rem;flex-wrap:wrap;justify-content:flex-end;margin-top:.3rem}
  .erro{background:var(--perigo-fundo);color:var(--perigo);border-radius:12px;padding:.7rem .9rem;font-size:.92rem}
  .feito{text-align:center;display:flex;flex-direction:column;align-items:center;gap:.6rem;padding:1.6rem 1.2rem}
  .feito .num{font-size:2rem;font-weight:700;letter-spacing:-.02em}
  .feito .link{display:flex;gap:.5rem;width:100%;max-width:30rem}
  .feito .link input{font-size:.85rem}
  .meus{margin-top:2rem}
  .meus h3{font-size:.72rem;letter-spacing:.12em;text-transform:uppercase;color:var(--mudo);margin-bottom:.55rem}
  .linha-os{display:flex;align-items:center;gap:.7rem;padding:.7rem .9rem;background:var(--tile);border:1px solid var(--borda-tile);border-radius:14px;text-decoration:none;color:inherit;margin-bottom:.45rem}
  .linha-os b{flex:1;min-width:0;font-size:.95rem;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
  .linha-os small{color:var(--mudo);font-variant-numeric:tabular-nums}
  .linha-os .prev{font-weight:400;font-size:.82rem}
  .linha-os.novo{border-color:var(--acc)}
  .selo-novo{font-size:.7rem;font-weight:700;padding:.18rem .5rem;border-radius:999px;background:var(--acc);color:#fff;white-space:nowrap}
  .previsao{display:flex;flex-direction:column;gap:.1rem;margin:1rem 0;padding:.85rem 1rem;border-radius:14px;background:var(--acc-fundo)}
  .previsao small{font-size:.74rem;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:var(--acc-t)}
  .previsao b{font-size:1.35rem}
  /* fila: só o número de pedidos na frente (nada dos outros pedidos aparece aqui) */
  .fila{display:flex;flex-direction:column;gap:.1rem;margin:1rem 0;padding:.85rem 1rem;border-radius:14px;background:var(--tile);border:1px solid var(--borda-tile)}
  .fila small{font-size:.74rem;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:var(--mudo)}
  .fila b{font-size:1.2rem}
  /* urgência: pedida com justificativa, o Hiago decide */
  .urg{display:flex;flex-direction:column;gap:.8rem;padding:.9rem 1rem;border-radius:16px;background:var(--tile);border:1px solid var(--borda-tile)}
  .urg .check{display:flex;gap:.65rem;align-items:flex-start;cursor:pointer}
  .urg .check input{width:1.15rem;height:1.15rem;margin-top:.15rem;accent-color:var(--acc);flex:none}
  .urg .check span{display:flex;flex-direction:column}
  .urg .check small{color:var(--mudo);font-size:.84rem}
  .urgencia{display:flex;align-items:center;gap:.5rem;margin:1rem 0;font-size:.95rem;font-weight:600}
  .urgencia::before{content:"";width:.55rem;height:.55rem;border-radius:50%;background:var(--aviso);flex:none}
  .urgencia.aceita::before{background:var(--perigo)} .urgencia.negada::before{background:var(--mudo)}
  .urg-form{display:flex;flex-direction:column;gap:.7rem;margin:1rem 0}
  .aviso-caixa{display:flex;flex-direction:column;gap:.6rem;margin:1.1rem 0;padding:.9rem 1rem;border-radius:14px;background:var(--tile);border:1px solid var(--borda-tile);text-align:left}
  .aviso-caixa p{color:var(--mudo);font-size:.88rem;margin-top:.15rem}
  .aviso-caixa .btn{align-self:flex-start}
  .aviso-ok{color:var(--mudo);font-size:.86rem;margin:1rem 0}
  .arq{display:flex;flex-direction:column;gap:.45rem}
  .arq-rot{font-size:.78rem;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:var(--mudo)}
  .arq-rot small{display:block;text-transform:none;letter-spacing:0;font-weight:400;margin-top:.1rem}
  .arq-input{position:absolute;width:1px;height:1px;opacity:0;pointer-events:none}
  .arq-botao{display:flex;align-items:center;justify-content:center;min-height:3.2rem;border:1.5px dashed var(--linha2);border-radius:14px;background:var(--campo,transparent);font-weight:700;cursor:pointer;color:var(--acc-t);text-transform:none;letter-spacing:0;font-size:.95rem}
  .arq-botao:hover{background:var(--tile-h)}
  .arq:has(.arq-input:focus-visible) .arq-botao{outline:2px solid var(--acc);outline-offset:2px}
  .arq-lista{list-style:none;display:flex;flex-direction:column;gap:.35rem;padding:0;margin:0}
  .arq-lista li{display:flex;align-items:center;gap:.6rem;padding:.45rem .5rem .45rem .8rem;border-radius:10px;background:var(--tile);font-size:.88rem}
  .arq-lista li span{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
  .arq-lista small{color:var(--mudo);white-space:nowrap}
  .arq-tira{border:0;background:none;color:var(--mudo);width:2rem;height:2rem;border-radius:8px;cursor:pointer}
  .arq-tira:hover{background:var(--tile-h);color:var(--txt)}
  .estado{font-size:.78rem;font-weight:700;padding:.22rem .6rem;border-radius:999px;white-space:nowrap;background:var(--acc-fundo);color:var(--acc-t)}
  .estado.entregue{background:var(--ok-fundo);color:var(--ok)}
  .estado.aguardando{background:var(--aviso-fundo);color:var(--aviso)}
  .estado.recusada{background:var(--perigo-fundo);color:var(--perigo)}
  .os-topo{display:flex;align-items:flex-start;gap:.8rem;margin-bottom:1rem}
  .os-topo div{flex:1;min-width:0}
  .os-topo small{color:var(--mudo);font-weight:700;letter-spacing:.06em}
  .os-topo h2{margin:.1rem 0 0}
  .dados{display:grid;grid-template-columns:auto 1fr;gap:.35rem .9rem;font-size:.92rem;margin:.6rem 0 1rem}
  .dados dt{color:var(--mudo)}
  .descricao{white-space:pre-wrap;background:var(--campo);border-radius:12px;padding:.8rem .9rem;font-size:.95rem}
  .recado{border-radius:14px;padding:.85rem 1rem;margin:1rem 0;font-size:.95rem;background:var(--aviso-fundo)}
  .recado b{display:block;font-size:.78rem;letter-spacing:.06em;text-transform:uppercase;margin-bottom:.2rem;color:var(--aviso)}
  .recado.entregue{background:var(--ok-fundo)} .recado.entregue b{color:var(--ok)}
  .recado.recusada{background:var(--perigo-fundo)} .recado.recusada b{color:var(--perigo)}
  .tempo{list-style:none;margin-top:1.2rem;display:flex;flex-direction:column;gap:.55rem}
  .tempo li{display:flex;gap:.7rem;align-items:baseline;font-size:.92rem}
  .tempo li::before{content:"";width:.55rem;height:.55rem;border-radius:50%;background:var(--acc);flex:none;transform:translateY(-.05rem)}
  .tempo small{color:var(--mudo);font-variant-numeric:tabular-nums;margin-left:auto;white-space:nowrap}
  .volta{display:inline-flex;align-items:center;gap:.3rem;font-weight:600;font-size:.92rem;margin-bottom:1rem;background:none;border:0;color:var(--acc-t);padding:.3rem 0}
  .nota{color:var(--mudo);font-size:.8rem;margin-top:2rem;text-align:center}
  @media (max-width:560px){
    .pagina{width:calc(100% - 1.6rem)}
    h2{font-size:1.3rem}
    .dupla{grid-template-columns:1fr}
    .bloco{padding:1rem;border-radius:20px}
    .acoes .btn{flex:1}
    .feito .link{flex-direction:column}
  }
  @media (prefers-reduced-motion:reduce){*{transition:none!important}}
</style>
  <script src="/natal/gorro-fim.js"></script>
</head>
<body>
<div class="pagina">
  <header>
    <span class="logo natal"><picture><source srcset="/logo-negative.png" media="(prefers-color-scheme: dark)"><img src="/logo.png" alt="Contábil Empresarial" width="568" height="229"></picture></span>
    <div><h1>Pedidos ao Marketing</h1><p>Contábil Empresarial · Capacita · Nexxo BPO</p></div>
  </header>
  <main id="tela" aria-live="polite"></main>
  <p class="nota">Cada pedido ganha um número e um link para acompanhar. Dúvida? Fale com o marketing.</p>
</div>
<script type="application/json" id="dados"><?= json_encode($dados, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<script>
(function(){
"use strict";
var D = JSON.parse(document.getElementById("dados").textContent);
var tela = document.getElementById("tela");
var inicio = Date.now();
// ícones das áreas (traço simples, mesma linha do logo)
var ICONES = {
  design: '<path d="M12 19l7-7 3 3-7 7-3-3z"/><path d="M18 13l-1.5-7.5L2 2l3.5 14.5L13 18l5-5z"/><path d="M2 2l7.586 7.586"/><circle cx="11" cy="11" r="2"/>',
  captacao: '<path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/>',
  endomarketing: '<rect x="2" y="7" width="20" height="13" rx="2.5"/><path d="M8 2.5l4 4.5 4-4.5"/><path d="M8 23h8"/>',
  web: '<rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/>'
};
function icone(id){ var s = h("span", { class: "ico", "aria-hidden": "true" }); s.innerHTML = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' + (ICONES[id] || "") + "</svg>"; return s; }
function $(s, r){ return (r || document).querySelector(s); }
function h(tag, props){
  var e = document.createElement(tag), k, v;
  for (k in (props || {})) { v = props[k]; if (v == null || v === false) continue;
    if (k === "class") e.className = v; else if (k === "text") e.textContent = v; else if (k.slice(0, 2) === "on") e.addEventListener(k.slice(2), v); else e.setAttribute(k, v === true ? "" : v); }
  for (var i = 2; i < arguments.length; i++) add(e, arguments[i]);
  return e;
}
function add(e, c){ if (c == null || c === false) return; if (Array.isArray(c)) { c.forEach(function(x){ add(e, x); }); return; } e.append(c.nodeType ? c : document.createTextNode(String(c))); }
function trocar(){ tela.replaceChildren(); add(tela, [].slice.call(arguments)); window.scrollTo(0, 0); }
function ler(k, p){ try { var v = localStorage.getItem(k); return v ? JSON.parse(v) : p; } catch (e) { return p; } }
function guardar(k, v){ try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) {} }
function dataBR(s){ if (!s) return ""; var p = s.split("-"); return p[2] + "/" + p[1] + "/" + p[0]; }
function quando(ts){ var d = new Date(ts * 1000); return String(d.getDate()).padStart(2, "0") + "/" + String(d.getMonth() + 1).padStart(2, "0") + " " + String(d.getHours()).padStart(2, "0") + ":" + String(d.getMinutes()).padStart(2, "0"); }
function hoje(){ var d = new Date(); d.setMinutes(d.getMinutes() - d.getTimezoneOffset()); return d.toISOString().slice(0, 10); }
function api(acao, corpo){
  var op = corpo ? { method: "POST", headers: { "Content-Type": "application/json", "X-Requested-With": "fetch" }, body: JSON.stringify(corpo) } : {};
  return fetch("/api/pedidos.php?acao=" + acao + (corpo ? "" : ""), op).then(function(r){ return r.json().catch(function(){ return { ok: false, erro: "Erro no servidor. Tente de novo." }; }); })
    .catch(function(){ return { ok: false, erro: "Sem conexão. Confira a internet e tente de novo." }; });
}
function servico(id){ return D.servicos.filter(function(s){ return s.id === id; })[0]; }
function mb(n){ return n < 1048576 ? Math.max(1, Math.round(n / 1024)) + " KB" : (n / 1048576).toFixed(1).replace(".", ",") + " MB"; }
function previsaoBR(s){ if (!s) return ""; var p = s.split("-"), d = new Date(+p[0], +p[1] - 1, +p[2]); return ["dom", "seg", "ter", "qua", "qui", "sex", "sáb"][d.getDay()] + ", " + p[2] + "/" + p[1]; }
/* o que a pessoa já viu de cada pedido: muda a etapa ou o prazo → aparece "Novidade" */
function chaveVisto(p){ return p.estado + "|" + (p.previsao || "") + (p.urgencia && p.urgencia !== "pedida" ? "|" + p.urgencia : ""); }
function marcaVisto(token, p){ var v = ler("ped-visto", {}); v[token] = chaveVisto(p); guardar("ped-visto", v); }
function temNovidade(token, p){ var v = ler("ped-visto", {})[token]; return v !== undefined && v !== chaveVisto(p); }

/* ---------- aviso no aparelho de quem pediu (Web Push) ---------- */
function podeAvisar(){ return !!D.chave && "serviceWorker" in navigator && "PushManager" in window && "Notification" in window; }
function chaveBytes(b64){ var s = atob(b64.replace(/-/g, "+").replace(/_/g, "/") + "=".repeat((4 - b64.length % 4) % 4)); return Uint8Array.from(s, function(c){ return c.charCodeAt(0); }); }
function ligarAviso(token){
  return Notification.requestPermission().then(function(p){
    if (p !== "granted") throw new Error(p === "denied" ? "As notificações estão bloqueadas neste navegador. Libere nas configurações do site e tente de novo." : "Sem permissão para avisar.");
    return navigator.serviceWorker.register("/pedidos-sw.js", { scope: location.pathname.indexOf("/pedidos") === 0 ? "/pedidos" : "/" }).then(function(){ return navigator.serviceWorker.ready; });
  }).then(function(r){
    return r.pushManager.getSubscription().then(function(s){ return s || r.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: chaveBytes(D.chave) }); });
  }).then(function(s){ return api("avisar", { os: token, inscricao: s.toJSON() }); })
    .then(function(r){ if (!r.ok) throw new Error(r.erro); guardar("ped-aviso-" + token, 1); });
}
function blocoAviso(token){
  var ligado = ler("ped-aviso-" + token, 0) && "Notification" in window && Notification.permission === "granted";
  if (ligado) return h("p", { class: "aviso-ok", text: "Avisos ligados neste aparelho: você recebe uma notificação quando o marketing iniciar, definir o prazo ou entregar." });
  if (!podeAvisar()) return h("p", { class: "aviso-ok", text: "Guarde o link: o prazo e as novidades aparecem quando você abrir esta página." });
  var erro = h("p", { class: "erro", role: "alert", hidden: true });
  var bt = h("button", { class: "btn cheio", type: "button", text: "Me avise neste aparelho" });
  var caixa = h("div", { class: "aviso-caixa" }, h("div", null, h("b", { text: "Quer receber um aviso?" }), h("p", { text: "Você recebe uma notificação quando o marketing iniciar seu pedido e definir o prazo, e quando entregar." })), bt, erro);
  bt.onclick = function(){
    bt.disabled = true; bt.textContent = "Ligando…"; erro.hidden = true;
    ligarAviso(token).then(function(){ caixa.replaceWith(blocoAviso(token)); }, function(e){ erro.textContent = e.message || "Não consegui ligar o aviso."; erro.hidden = false; bt.disabled = false; bt.textContent = "Me avise neste aparelho"; });
  };
  return caixa;
}

/* ---------- 1. escolher o serviço ---------- */
function telaInicio(){
  var meus = ler("ped-meus", []), outro = servico("outro");
  trocar(
    h("h2", { text: "O que você precisa?" }),
    h("p", { class: "sub", text: "Escolha a área. Depois você conta qual é o serviço." }),
    h("div", { class: "areas" }, D.servicos.filter(function(s){ return s.id !== "outro"; }).map(function(s){
      return h("button", { class: "cartao area", type: "button", onclick: function(){ telaForm(s); } }, icone(s.id), h("b", { text: s.nome }), h("span", { text: s.dica }));
    })),
    outro ? h("button", { class: "outra", type: "button", onclick: function(){ telaForm(outro); } }, h("b", { text: outro.nome + "?" }), " " + outro.dica.replace(/^Não sabe/, "Não sabe")) : null,
    meus.length ? h("section", { class: "meus", id: "meus" }, h("h3", { text: "Seus pedidos neste aparelho" })) : null
  );
  if (meus.length) carregarMeus(meus);
}
function carregarMeus(meus){
  var caixa = $("#meus");
  meus.slice(0, 10).forEach(function(m){
    var a = h("a", { class: "linha-os", href: "?os=" + m.os }, h("small", { text: m.numero }), h("b", { text: m.servico }), h("span", { class: "estado", text: "…" }));
    caixa.append(a);
    api("ver&os=" + encodeURIComponent(m.os)).then(function(r){
      var st = a.querySelector(".estado");
      if (!r.ok) { a.remove(); return; }
      st.textContent = r.pedido.rotulo; st.className = "estado " + r.pedido.estado;
      if (r.pedido.previsao) a.querySelector("b").append(h("small", { class: "prev", text: " · entrega " + previsaoBR(r.pedido.previsao) }));
      if (temNovidade(m.os, r.pedido)) { a.classList.add("novo"); a.insertBefore(h("span", { class: "selo-novo", text: "Novidade" }), st); }
    });
  });
}

/* ---------- 2. detalhes do pedido ---------- */
function telaForm(s){
  var eu = ler("ped-eu", {});
  var projeto = D.projetos[0];
  var erro = h("p", { class: "erro", role: "alert", hidden: true });
  var campo = function(rot, el, extra){ return h("label", null, rot, extra ? h("small", { text: extra }) : null, el); };
  var nome = h("input", { name: "nome", required: true, maxlength: 80, autocomplete: "name", value: eu.nome || "" });
  var setor = h("input", { name: "setor", required: true, maxlength: 60, placeholder: "Ex.: Fiscal, DP, Comercial", value: eu.setor || "" });
  var desc = h("textarea", { name: "descricao", required: true, maxlength: 4000, placeholder: s.exemplo, style: "min-height:8rem" });
  var uso = h("input", { name: "uso", maxlength: 200, placeholder: "Ex.: Instagram, recepção, reunião com cliente" });
  var prazo = h("input", { name: "prazo", type: "date", min: hoje() });
  var links = h("textarea", { name: "links", maxlength: 1500, placeholder: "Link do Drive, fotos, exemplo que você gostou… um por linha", style: "min-height:4.5rem" });
  var contato = h("input", { name: "contato", maxlength: 100, placeholder: "Ramal ou e-mail da empresa", value: eu.contato || "" });
  var gData = h("input", { name: "grav_data", type: "date", min: hoje() });
  var gHora = h("input", { name: "grav_hora", type: "time" });
  var gLocal = h("input", { name: "grav_local", maxlength: 160, placeholder: "Ex.: sala de reunião, endereço do cliente" });
  var robo = h("input", { name: "site", tabindex: "-1", autocomplete: "off" });
  var urgente = h("input", { type: "checkbox", name: "urgente" });
  var urgMotivo = h("textarea", { name: "urgencia_motivo", maxlength: 500, placeholder: "Ex.: o evento é na segunda-feira; o cliente pediu para hoje", style: "min-height:4.5rem" });
  var urgCampo = h("label", { hidden: true }, "Por que é urgente? *", urgMotivo);
  urgente.addEventListener("change", function(){ urgCampo.hidden = !urgente.checked; if (urgente.checked) urgMotivo.focus(); });
  var blocoUrg = h("div", { class: "urg" },
    h("label", { class: "check" }, urgente, h("span", null, h("b", { text: "É urgente?" }), h("small", { text: "Conte o porquê. O Hiago avalia e decide se entra como urgente." }))), urgCampo);
  var arqs = [];
  var arqLista = h("ul", { class: "arq-lista" });
  var arqInput = h("input", { type: "file", name: "arquivos", multiple: true, accept: D.arq.tipos, class: "arq-input", id: "arqInput" });
  function desenharArqs(){
    arqLista.replaceChildren.apply(arqLista, arqs.map(function(f, i){
      return h("li", null, h("span", { text: f.name }), h("small", { text: mb(f.size) }), h("button", { type: "button", class: "arq-tira", "aria-label": "Tirar " + f.name, text: "✕", onclick: function(){ arqs.splice(i, 1); desenharArqs(); } }));
    }));
  }
  arqInput.addEventListener("change", function(){
    erro.hidden = true;
    Array.prototype.forEach.call(arqInput.files, function(f){
      if (arqs.length >= D.arq.max) { erro.textContent = "No máximo " + D.arq.max + " arquivos. Se tiver mais, junte num ZIP ou mande o link do Drive."; erro.hidden = false; return; }
      if (f.size > D.arq.limite) { erro.textContent = "\u201c" + f.name + "\u201d passa de " + Math.round(D.arq.limite / 1048576) + " MB. Mande o link do Drive no campo de referências."; erro.hidden = false; return; }
      arqs.push(f);
    });
    arqInput.value = ""; desenharArqs();
  });
  var blocoArq = s.arquivos ? h("div", { class: "arq" },
    h("span", { class: "arq-rot", text: "Anexos" }, h("small", { text: "(opcional) logo, foto, texto, referência · até " + D.arq.max + " arquivos de " + Math.round(D.arq.limite / 1048576) + " MB" })),
    h("label", { class: "arq-botao", for: "arqInput" }, "＋ Escolher arquivos"), arqInput, arqLista) : null;
  var botoesProjeto = D.projetos.map(function(p){
    return h("button", { type: "button", "aria-pressed": p === projeto ? "true" : "false", onclick: function(){
      projeto = p; botoesProjeto.forEach(function(b){ b.setAttribute("aria-pressed", b.textContent === p ? "true" : "false"); });
    } }, p);
  });
  var enviar = h("button", { class: "btn cheio", type: "submit", text: "Enviar pedido" });
  var form = h("form", { novalidate: true, onsubmit: function(ev){
      ev.preventDefault();
      erro.hidden = true;
      var falta = [nome, setor, desc].filter(function(i){ return !i.value.trim(); })[0];
      if (falta) { erro.textContent = "Preencha os campos obrigatórios."; erro.hidden = false; falta.focus(); return; }
      if (urgente.checked && !urgMotivo.value.trim()) { erro.textContent = "Escreva por que é urgente."; erro.hidden = false; urgMotivo.focus(); return; }
      enviar.disabled = true; enviar.textContent = "Enviando…";
      var corpo = { servico: s.id, projeto: projeto, nome: nome.value, setor: setor.value, contato: contato.value, descricao: desc.value, uso: uso.value,
        prazo: prazo.value, links: links.value, grav_data: gData.value, grav_hora: gHora.value, grav_local: gLocal.value, urgente: urgente.checked, urgencia_motivo: urgente.checked ? urgMotivo.value : "", site: robo.value, tempo: Date.now() - inicio };
      var envio;
      if (arqs.length) {
        var fd = new FormData(); fd.append("dados", JSON.stringify(corpo));
        arqs.forEach(function(f){ fd.append("arquivos[]", f, f.name); });
        enviar.textContent = "Enviando os arquivos…";
        envio = fetch("/api/pedidos.php?acao=enviar", { method: "POST", headers: { "X-Requested-With": "fetch" }, body: fd })
          .then(function(r){ return r.json().catch(function(){ return { ok: false, erro: r.status === 413 ? "Os arquivos passam do tamanho que o servidor aceita. Mande o link do Drive." : "Erro no servidor. Tente de novo." }; }); })
          .catch(function(){ return { ok: false, erro: "Sem conexão. Confira a internet e tente de novo." }; });
      } else envio = api("enviar", corpo);
      envio.then(function(r){
        if (!r.ok) { erro.textContent = r.erro; erro.hidden = false; enviar.disabled = false; enviar.textContent = "Enviar pedido"; erro.scrollIntoView({ block: "center" }); return; }
        guardar("ped-eu", { nome: nome.value.trim(), setor: setor.value.trim(), contato: contato.value.trim() });
        var tok = (r.link.split("os=")[1] || "");
        if (tok) { var meus = ler("ped-meus", []); meus.unshift({ os: tok, numero: r.numero, servico: s.nome }); guardar("ped-meus", meus.slice(0, 30)); marcaVisto(tok, { estado: "nova" }); }
        telaFeito(r, s);
      });
    } },
    h("div", { class: "dupla" }, campo("Seu nome *", nome), campo("Setor *", setor)),
    h("fieldset", null, h("legend", { text: "Para qual empresa" }), h("div", { class: "seg" }, botoesProjeto)),
    campo(s.id === "outro" ? "O que você precisa *" : "Qual é o serviço e o que você precisa *", desc),
    s.grav ? h("div", { class: "grav" }, h("p", { text: "Vai precisar gravar ou fotografar? Diga quando e onde." }, h("small", { text: "Se for só edição de um vídeo já gravado, deixe em branco." })),
      h("div", { class: "dupla" }, campo("Dia", gData), campo("Horário", gHora)), campo("Local", gLocal)) : null,
    h("div", { class: "dupla" }, campo("Onde vai ser usado", uso, "(opcional)"), campo("Para quando você precisa", prazo, "(opcional)")),
    blocoUrg,
    blocoArq,
    campo(s.arquivos ? "Links de referência" : "Arquivos e referências", links, "(opcional)"),
    campo("Como falar com você", contato, "(opcional)"),
    h("label", { class: "escondido", "aria-hidden": "true" }, "Não preencha", robo),
    erro,
    h("div", { class: "acoes" }, h("button", { class: "btn", type: "button", text: "Voltar", onclick: telaInicio }), enviar)
  );
  trocar(
    h("button", { class: "volta", type: "button", onclick: telaInicio }, "← Trocar a área"),
    h("div", { class: "bloco" }, h("div", { class: "escolhido" }, s.id !== "outro" ? icone(s.id) : null, h("div", null, h("b", { text: s.nome }), h("small", { text: s.dica }))), form)
  );
  (nome.value ? desc : nome).focus({ preventScroll: true });
}

/* ---------- 3. pedido enviado ---------- */
function telaFeito(r, s){
  var url = new URL(r.link, location.href).href; // r.link é relativo (?os=…)
  var caixa = h("input", { readonly: true, value: url, "aria-label": "Link para acompanhar o pedido", onfocus: function(){ this.select(); } });
  var copiar = h("button", { class: "btn peq", type: "button", text: "Copiar link", onclick: function(){
    (navigator.clipboard ? navigator.clipboard.writeText(url) : Promise.reject()).then(function(){ copiar.textContent = "Copiado"; }, function(){ caixa.select(); document.execCommand("copy"); copiar.textContent = "Copiado"; });
  } });
  trocar(h("div", { class: "bloco feito" },
    h("p", { class: "sub", text: "Pedido enviado" }),
    h("div", { class: "num", text: "OS " + r.numero }),
    h("p", { text: s.nome }),
    h("p", { class: "sub", text: "O marketing já recebeu. Guarde este link para acompanhar o andamento:" }),
    h("div", { class: "link" }, caixa, copiar),
    (function(){ var t = (r.link.split("os=")[1] || ""); return t ? blocoAviso(t) : null; })(),
    h("div", { class: "acoes", style: "justify-content:center" },
      h("a", { class: "btn", href: r.link, text: "Acompanhar" }),
      h("button", { class: "btn cheio", type: "button", text: "Fazer outro pedido", onclick: function(){ inicio = Date.now(); telaInicio(); } }))
  ));
}

/* ---------- acompanhar uma OS (link ?os=) ---------- */
function telaOS(token){
  trocar(h("p", { class: "sub", text: "Carregando o pedido…" }));
  api("ver&os=" + encodeURIComponent(token)).then(function(r){
    if (!r.ok) { trocar(h("div", { class: "bloco" }, h("h2", { text: "Pedido não encontrado" }), h("p", { class: "sub", text: r.erro }), h("div", { class: "acoes" }, h("a", { class: "btn cheio", href: location.pathname, text: "Fazer um pedido" })))); return; }
    desenharOS(token, r.pedido);
  });
}
function textoFila(p){
  if (p.frente === 0) return p.estado === "nova" ? "Seu pedido é o próximo da fila" : "Seu pedido está sendo feito agora";
  return "Na sua frente: " + p.frente + (p.frente === 1 ? " pedido" : " pedidos");
}
var URG_TEXTO = { pedida: "Urgência pedida · o Hiago vai avaliar", aceita: "Entrou como urgente", negada: "Segue na fila normal" };
function blocoUrgencia(token, p){
  if (p.estado === "entregue" || p.estado === "recusada") return null;
  if (p.urgencia) return h("p", { class: "urgencia " + p.urgencia, text: URG_TEXTO[p.urgencia] || "" });
  var caixa = h("div");
  var abrir = h("button", { class: "btn peq", type: "button", text: "Pedir urgência", onclick: function(){
    var txt = h("textarea", { maxlength: 500, placeholder: "Por que é urgente? Ex.: o evento é na segunda-feira" });
    var erro = h("p", { class: "erro", role: "alert", hidden: true });
    var bt = h("button", { class: "btn cheio", type: "submit", text: "Enviar pedido de urgência" });
    caixa.replaceChildren(h("form", { class: "urg-form", onsubmit: function(ev){
      ev.preventDefault();
      if (!txt.value.trim()) { erro.textContent = "Escreva por que é urgente."; erro.hidden = false; txt.focus(); return; }
      bt.disabled = true; bt.textContent = "Enviando…";
      api("urgencia", { os: token, motivo: txt.value }).then(function(r){
        if (!r.ok) { erro.textContent = r.erro; erro.hidden = false; bt.disabled = false; bt.textContent = "Enviar pedido de urgência"; return; }
        desenharOS(token, r.pedido);
      });
    } }, h("label", null, "Por que é urgente? *", txt), h("small", { class: "sub", text: "Só dá para pedir uma vez. O Hiago avalia e você vê a resposta aqui." }), erro,
      h("div", { class: "acoes" }, h("button", { class: "btn", type: "button", text: "Cancelar", onclick: function(){ caixa.replaceChildren(abrir); } }), bt)));
    txt.focus();
  } });
  caixa.append(abrir);
  return caixa;
}
function desenharOS(token, p){
  marcaVisto(token, p);
  var dados = [["Serviço", p.servico], ["Empresa", p.projeto], ["Pedido por", p.nome + (p.setor ? " · " + p.setor : "")]];
  if (p.prazo) dados.push(["Você pediu para", dataBR(p.prazo)]);
  if (p.arquivos && p.arquivos.length) dados.push(["Anexos", p.arquivos.join(", ")]);
  if (p.grav_data) dados.push(["Gravação", dataBR(p.grav_data) + (p.grav_hora ? " às " + p.grav_hora : "") + (p.grav_local ? " · " + p.grav_local : "")]);
  var titRecado = { aguardando: "O marketing precisa saber", recusada: "Motivo", entregue: "Recado do marketing" }[p.estado];
  var resposta = null;
  if (p.estado === "aguardando") {
    var txt = h("textarea", { maxlength: 2000, placeholder: "Escreva aqui a resposta" });
    var erro = h("p", { class: "erro", role: "alert", hidden: true });
    var bt = h("button", { class: "btn cheio", type: "submit", text: "Enviar resposta" });
    resposta = h("form", { onsubmit: function(ev){
      ev.preventDefault();
      if (!txt.value.trim()) { erro.textContent = "Escreva a resposta."; erro.hidden = false; return; }
      bt.disabled = true; bt.textContent = "Enviando…";
      api("complementar", { os: token, texto: txt.value }).then(function(r){
        if (!r.ok) { erro.textContent = r.erro; erro.hidden = false; bt.disabled = false; bt.textContent = "Enviar resposta"; return; }
        desenharOS(token, r.pedido);
      });
    } }, h("label", null, "Sua resposta", txt), erro, h("div", { class: "acoes" }, bt));
  }
  trocar(
    h("a", { class: "volta", href: location.pathname }, "← Fazer outro pedido"),
    h("div", { class: "bloco" },
      h("div", { class: "os-topo" }, h("div", null, h("small", { text: "OS " + p.numero }), h("h2", { text: p.servico })), h("span", { class: "estado " + p.estado, text: p.rotulo })),
      (p.recado || p.entrega) && titRecado ? h("div", { class: "recado " + p.estado }, h("b", { text: titRecado }), p.recado ? h("p", { text: p.recado }) : null,
        p.entrega ? h("p", { style: "margin-top:.6rem" }, h("a", { class: "btn peq cheio", href: p.entrega, target: "_blank", rel: "noopener noreferrer", text: "Abrir o que foi entregue ↗" })) : null) : null,
      p.previsao ? h("div", { class: "previsao" }, h("small", { text: "Previsão de entrega" }), h("b", { text: previsaoBR(p.previsao) })) : null,
      p.frente !== null && p.frente !== undefined ? h("div", { class: "fila" }, h("small", { text: "Fila do marketing" }), h("b", { text: textoFila(p) })) : null,
      blocoUrgencia(token, p),
      resposta,
      p.estado !== "entregue" && p.estado !== "recusada" ? blocoAviso(token) : null,
      h("dl", { class: "dados" }, dados.map(function(d){ return [h("dt", { text: d[0] }), h("dd", { text: d[1] })]; })),
      h("div", { class: "descricao", text: p.descricao }),
      h("ul", { class: "tempo", "aria-label": "Andamento" }, p.linha.map(function(l){ return h("li", null, l.texto, h("small", { text: quando(l.ts) })); }))
    )
  );
}

var q = new URLSearchParams(location.search);
if (q.get("os")) telaOS(q.get("os")); else telaInicio();
})();
</script>
</body>
</html>

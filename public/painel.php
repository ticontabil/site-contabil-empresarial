<?php
/**
 * /painel — Painel de Marketing do site: bloco ao vivo (api/ao-vivo.php, a cada 5 s) + acessos do período.
 * Dados do próprio servidor, sem cookies de visitantes. Visual e gráficos em /painel-arquivos (painel.css, painel.js).
 * Senha: painel-config.php (sal + HMAC, gerado no envio). Se não existir, usa a mesma senha da apresentação.
 */
declare(strict_types=1);
require __DIR__ . '/api/_comum.php';
require __DIR__ . '/api/_leitores.php';

header('X-Robots-Tag: noindex, nofollow');
// pode abrir dentro do próprio site (aba "Métricas" do /calendario), nunca em site de fora
header('X-Frame-Options: SAMEORIGIN');
header("Content-Security-Policy: frame-ancestors 'self'");
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');

const COOKIE_PAINEL = 'ce_painel';
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

function configSenha(): array {
  foreach ([__DIR__ . '/painel-config.php', __DIR__ . '/apresentacao-portao-config.php'] as $a) {
    if (is_file($a)) { $c = include $a; if (is_array($c) && strlen((string) ($c['sal'] ?? '')) >= 16 && preg_match('/^[a-f0-9]{64}$/', (string) ($c['hash'] ?? ''))) return $c; }
  }
  return [];
}
function assinar(int $exp, array $c): string { return hash_hmac('sha256', 'painel|' . $exp, salServidor() . $c['hash']); }
function logado(array $c): bool {
  if (!$c || !preg_match('/^(\d{10})\.([a-f0-9]{64})$/', (string) ($_COOKIE[COOKIE_PAINEL] ?? ''), $m)) return false;
  return (int) $m[1] > time() && hash_equals(assinar((int) $m[1], $c), $m[2]);
}
function tentativas(): array {
  $a = @json_decode((string) @file_get_contents(pastaDados() . '/painel-tentativas-' . hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . salServidor()) . '.json'), true);
  return array_values(array_filter(is_array($a) ? $a : [], fn($t) => is_int($t) && $t > time() - 900));
}
function erro(): int {
  $a = tentativas(); $a[] = time();
  @file_put_contents(pastaDados() . '/painel-tentativas-' . hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . salServidor()) . '.json', json_encode($a));
  return 5 - count($a);
}
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');

$cfg = configSenha();
$msg = $cfg ? '' : 'Senha do painel ainda não configurada.';
// quem entrou no /calendario como master (Hiago) já está dentro: ganha o cookie do painel sem digitar outra senha
if ($cfg && !logado($cfg) && !isset($_GET['sair'])) {
  require_once __DIR__ . '/api/_calendario.php';
  if (calPapelAtual() === 'master') {
    $exp = time() + 30 * 86400; $v = $exp . '.' . assinar($exp, $cfg);
    setcookie(COOKIE_PAINEL, $v, ['expires' => $exp, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
    $_COOKIE[COOKIE_PAINEL] = $v;
  }
}
if (isset($_GET['sair'])) { setcookie(COOKIE_PAINEL, '', ['expires' => time() - 3600, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']); header('Location: /painel', true, 303); exit; }
if ($cfg && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['pin'])) {
  if (count(tentativas()) >= 5) $msg = 'Muitas tentativas. Tente de novo em 15 minutos.';
  elseif (hash_equals($cfg['hash'], hash_hmac('sha256', preg_replace('/\D/', '', (string) $_POST['pin']), $cfg['sal']))) {
    $exp = time() + 30 * 86400;
    setcookie(COOKIE_PAINEL, $exp . '.' . assinar($exp, $cfg), ['expires' => $exp, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
    header('Location: /painel', true, 303); exit;
  } else { usleep(400000); $r = erro(); $msg = $r > 0 ? "Senha incorreta. Restam {$r} tentativa(s)." : 'Muitas tentativas. Tente de novo em 15 minutos.'; }
}

if (!logado($cfg)) {
  http_response_code(401);
  $v = @filemtime(__DIR__ . '/painel-arquivos/painel.css') ?: 1;
  ?><!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">
<title>Painel de Marketing · Contábil Empresarial</title><link rel="icon" href="/favicon.ico"><link rel="stylesheet" href="/painel-arquivos/painel.css?v=<?= $v ?>">
<style>body{display:grid;place-items:center;padding:20px}.entrar{width:min(400px,100%);padding:clamp(24px,5vw,36px);display:flex;flex-direction:column;gap:20px;text-align:center}
.entrar img{width:170px;height:auto;margin:0 auto}.entrar h1{font-size:12px;letter-spacing:.24em;text-transform:uppercase;color:var(--cinza)}
.entrar input{width:100%;font:500 26px 'Montserrat',sans-serif;letter-spacing:.4em;text-align:center;padding:14px;border-radius:16px;background:rgba(0,0,0,.4);border:1.5px solid rgba(255,255,255,.2);color:#fff;outline:none}
.entrar input:focus{border-color:var(--laranja)}.entrar button{width:100%;padding:15px;border-radius:999px;background:var(--laranja);color:#fff;font-weight:700;font-size:15px;box-shadow:0 10px 30px rgba(251,93,2,.35)}
.entrar .erro{color:var(--ruim);font-size:13.5px}</style></head>
<body><div class="fundo" aria-hidden="true"><span class="f1"></span><span class="f2"></span><span class="f3"></span></div>
<main class="bloco entrar"><img src="/logo-negative.png" alt="Contábil Empresarial"><h1>Painel de Marketing</h1><?php if ($msg) echo '<p class="erro" role="alert">' . $h($msg) . '</p>'; ?>
<form method="post" autocomplete="off" style="display:grid;gap:14px"><input name="pin" type="password" inputmode="numeric" pattern="[0-9]*" aria-label="Senha" autofocus required><button>Entrar</button></form></main></body></html><?php
  exit;
}

// ---------------- leitores das notícias: planilha (CSV) para os avisos ----------------
if (($_GET['baixar'] ?? '') === 'leitores') {
  // desde 01/12/2026 o cadastro pede o WhatsApp; só entra quem aceitou os avisos (a caixinha é obrigatória)
  $linhas = bancoLeitoresWhats()->query('SELECT whatsapp, nome, criado, visto, confirmado FROM leitores_whats WHERE avisos = 1 ORDER BY criado')->fetchAll(PDO::FETCH_ASSOC);
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="leitores-noticias-whatsapp-' . agoraBrasilia()->format('Y-m-d') . '.csv"');
  $f = fopen('php://output', 'w');
  fwrite($f, "\xEF\xBB\xBF"); // acentos certos no Excel
  fputcsv($f, ['WhatsApp', 'Nome', 'Link para conversar', 'Cadastro', 'Último acesso', 'Confirmou no WhatsApp'], ';');
  $fmt = fn($t) => $t ? (new DateTime('@' . $t))->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('d/m/Y H:i') : '';
  $cel = fn($v) => preg_match('/^[=+\-@]/', (string) $v) ? "'" . $v : $v; // evita fórmula no Excel
  foreach ($linhas as $l) {
    fputcsv($f, [whatsLegivel($l['whatsapp']), $cel($l['nome']), 'https://wa.me/' . $l['whatsapp'], $fmt((int) $l['criado']), $fmt((int) $l['visto']), $l['confirmado'] ? 'sim' : 'ainda não'], ';');
  }
  exit;
}

// ---------------- prévia do e-mail de aviso (modelo; nada é enviado) ----------------
if (($_GET['previa'] ?? '') === 'aviso') {
  $cache = json_decode((string) @file_get_contents(pastaDados() . '/noticias.json'), true);
  $exemplo = array_slice($cache['itens'] ?? [], 0, 2);
  header('Content-Type: text/html; charset=utf-8');
  echo str_replace('{{SAIR}}', '#', htmlAviso(
    'Exemplo: prazo importante muda em janeiro',
    "Este é um exemplo de como fica o aviso que mandamos só quando o assunto é importante.

Aqui vai o texto do aviso, em poucas linhas: o que mudou, quem é afetado e até quando é preciso agir.",
    $exemplo));
  exit;
}

// ---------------- dados ----------------
$dias = in_array((int) ($_GET['dias'] ?? 30), [7, 30, 90, 365], true) ? (int) ($_GET['dias'] ?? 30) : 30;
$fim = agoraBrasilia();
$ini = (clone $fim)->modify('-' . ($dias - 1) . ' days')->format('Y-m-d');
$iniAnt = (clone $fim)->modify('-' . (2 * $dias - 1) . ' days')->format('Y-m-d');
$db = banco();
$um = function (string $sql, array $p = []) use ($db) { $q = $db->prepare($sql); $q->execute($p); return $q->fetchColumn(); };
$lista = function (string $sql, array $p = []) use ($db) { $q = $db->prepare($sql); $q->execute($p); return $q->fetchAll(PDO::FETCH_ASSOC); };

$kpi = function (string $de, string $ate) use ($um) {
  return [
    'visitas' => (int) $um("SELECT COUNT(*) FROM eventos WHERE tipo='visita' AND dia BETWEEN ? AND ?", [$de, $ate]),
    'visitantes' => (int) $um("SELECT COUNT(*) FROM (SELECT DISTINCT dia, visitante FROM eventos WHERE tipo='visita' AND dia BETWEEN ? AND ?)", [$de, $ate]),
    'whatsapp' => (int) $um("SELECT COUNT(*) FROM eventos WHERE tipo='whatsapp' AND dia BETWEEN ? AND ?", [$de, $ate]),
    'candidaturas' => (int) $um("SELECT COUNT(*) FROM eventos WHERE tipo='candidatura' AND dia BETWEEN ? AND ?", [$de, $ate]),
  ];
};
$hojeStr = $fim->format('Y-m-d');
$fimAnt = (clone $fim)->modify("-{$dias} days")->format('Y-m-d');
$k = $kpi($ini, $hojeStr);
$kAnt = $kpi($iniAnt, $fimAnt);
$hoje = $kpi($hojeStr, $hojeStr);
$taxa = $k['visitantes'] ? round(100 * $k['whatsapp'] / $k['visitantes'], 1) : 0;

// série diária (dias sem dado = 0)
$porDia = [];
foreach ($lista("SELECT dia, SUM(tipo='visita') v, SUM(tipo='whatsapp') w FROM eventos WHERE dia BETWEEN ? AND ? GROUP BY dia", [$ini, $hojeStr]) as $r) $porDia[$r['dia']] = $r;
$serie = [];
for ($d = new DateTime($ini); $d->format('Y-m-d') <= $hojeStr; $d->modify('+1 day')) {
  $x = $d->format('Y-m-d');
  $serie[] = ['dia' => $x, 'v' => (int) ($porDia[$x]['v'] ?? 0), 'w' => (int) ($porDia[$x]['w'] ?? 0)];
}
$p = [$ini, $hojeStr];
$paginas = $lista("SELECT pagina n, COUNT(*) c FROM eventos WHERE tipo='visita' AND dia BETWEEN ? AND ? GROUP BY pagina ORDER BY c DESC LIMIT 10", $p);
$origens = $lista("SELECT CASE WHEN anuncio='google' THEN 'Google Ads' WHEN anuncio='meta' THEN 'Meta Ads' WHEN origem LIKE '%google.%' THEN 'Google (busca)' WHEN origem LIKE '%instagram%' THEN 'Instagram' WHEN origem LIKE '%facebook%' THEN 'Facebook' WHEN origem='direto' THEN 'Direto / WhatsApp / favoritos' ELSE origem END n, COUNT(*) c FROM eventos WHERE tipo='visita' AND dia BETWEEN ? AND ? GROUP BY n ORDER BY c DESC LIMIT 10", $p);
$campanhas = $lista("SELECT utm_source || ' / ' || utm_campaign n, COUNT(*) c FROM eventos WHERE tipo='visita' AND utm_source <> '' AND dia BETWEEN ? AND ? GROUP BY n ORDER BY c DESC LIMIT 10", $p);
$aparelhos = $lista("SELECT aparelho n, COUNT(*) c FROM eventos WHERE tipo='visita' AND dia BETWEEN ? AND ? GROUP BY aparelho ORDER BY c DESC", $p);
$botoes = $lista("SELECT CASE WHEN rotulo='' THEN '(sem texto)' ELSE rotulo END n, COUNT(*) c FROM eventos WHERE tipo='whatsapp' AND dia BETWEEN ? AND ? GROUP BY n ORDER BY c DESC LIMIT 10", $p);
$whatsPag = $lista("SELECT pagina n, COUNT(*) c FROM eventos WHERE tipo='whatsapp' AND dia BETWEEN ? AND ? GROUP BY pagina ORDER BY c DESC LIMIT 6", $p);
$rotas = $lista("SELECT rotulo n, COUNT(*) c FROM eventos WHERE tipo='rota' AND dia BETWEEN ? AND ? GROUP BY rotulo ORDER BY c DESC", $p);
$cookies = $lista("SELECT tipo n, COUNT(*) c FROM eventos WHERE tipo IN ('cookies-aceitos','cookies-recusados') AND dia BETWEEN ? AND ? GROUP BY tipo", $p);

// de onde acessam: cidade e estado aproximados (gravados desde 12/2026, ver geoCidade em api/_comum.php)
$geoUF = array_column($lista("SELECT uf n, COUNT(*) c FROM eventos WHERE tipo='visita' AND uf <> '' AND dia BETWEEN ? AND ? GROUP BY uf", $p), 'c', 'n');
$geoCid = $lista("SELECT cidade n, uf, COUNT(*) c FROM eventos WHERE tipo='visita' AND cidade <> '' AND dia BETWEEN ? AND ? GROUP BY cidade, uf ORDER BY c DESC LIMIT 400", $p);
$semLocal = (int) $um("SELECT COUNT(*) FROM eventos WHERE tipo='visita' AND uf = '' AND dia BETWEEN ? AND ? AND dia >= COALESCE((SELECT MIN(dia) FROM eventos WHERE uf <> ''), '9999')", $p);
$coord = [];
if ($geoCid) {
  $base = json_decode((string) @file_get_contents(__DIR__ . '/api/_geo/cidades.json'), true) ?: [];
  $quero = array_flip(array_map(fn($r) => $r['n'] . '|' . $r['uf'], $geoCid));
  foreach ($base as $c) { $ch = $c[0] . '|' . $c[1]; if (isset($quero[$ch])) $coord[$ch] = [$c[2], $c[3]]; }
}
$mapa = [
  'uf' => array_map('intval', $geoUF),
  'cidades' => array_map(fn($r) => [(string) $r['n'], (string) $r['uf'], (int) $r['c'], $coord[$r['n'] . '|' . $r['uf']][0] ?? null, $coord[$r['n'] . '|' . $r['uf']][1] ?? null], $geoCid),
  'semLocal' => $semLocal,
  'desde' => ($x = $um("SELECT MIN(dia) FROM eventos WHERE uf <> ''")) ? date('d/m/Y', strtotime((string) $x)) : null,
];

$nomePagina = function (string $p) {
  $m = ['/' => 'Página inicial', '/trabalheconosco' => 'Trabalhe Conosco', '/noticias' => 'Notícias', '/privacidade' => 'Política de Privacidade'];
  if (isset($m[$p])) return $m[$p];
  if (strpos($p, '/noticia?') === 0 || $p === '/noticia') return 'Notícia aberta no site';
  return $p;
};
$nc = fn(array $linhas, ?callable $nome = null) => array_map(fn($l) => ['n' => $nome ? $nome((string) $l['n']) : (string) $l['n'], 'c' => (int) $l['c']], $linhas);
$ac = 0; $rc = 0; foreach ($cookies as $c) { if ($c['n'] === 'cookies-aceitos') $ac = (int) $c['c']; else $rc = (int) $c['c']; }
$lt = bancoLeitoresWhats()->query('SELECT COUNT(*) t, SUM(avisos) a, SUM(confirmado IS NOT NULL) c FROM leitores_whats')->fetch(PDO::FETCH_ASSOC);
$titulosDias = [7 => '7 dias', 30 => '30 dias', 90 => '90 dias', 365 => '12 meses'];
$dados = [
  'dias' => $dias, 'titulo' => $titulosDias[$dias], 'periodos' => array_map(null, array_keys($titulosDias), array_values($titulosDias)),
  'de' => date('d/m', strtotime($ini)), 'ate' => $fim->format('d/m/Y'),
  'k' => $k, 'kAnt' => $kAnt, 'hoje' => $hoje, 'taxa' => $taxa, 'serie' => $serie,
  'listas' => [
    'origens' => $nc($origens), 'paginas' => $nc($paginas, $nomePagina), 'botoes' => $nc($botoes), 'whatsPag' => $nc($whatsPag, $nomePagina),
    'aparelhos' => $nc(array_map(fn($a) => ['n' => ucfirst((string) $a['n']), 'c' => $a['c']], $aparelhos)), 'rotas' => $nc($rotas), 'campanhas' => $nc($campanhas),
  ],
  'mapa' => $mapa,
  'cookiesPct' => ($ac + $rc) ? (int) round(100 * $ac / ($ac + $rc)) : null,
  'leitores' => ['t' => (int) $lt['t'], 'a' => (int) $lt['a'], 'c' => (int) $lt['c'], 'ligado' => LEITORES_LIGADO],
];
$v = @filemtime(__DIR__ . '/painel-arquivos/painel.js') ?: 1;
$emb = isset($_GET['embutido']); // dentro da aba "Métricas" do /calendario: sem fundo próprio, cores e tema do calendário
?><!doctype html>
<html lang="pt-BR"<?= $emb ? ' class="embutido" data-tema="claro"' : '' ?>>
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><meta name="robots" content="noindex, nofollow">
<title>Painel de Marketing · Contábil Empresarial</title><link rel="icon" href="/favicon.ico">
<link rel="manifest" href="/painel-arquivos/painel.webmanifest"><link rel="apple-touch-icon" href="/site-novo-icone-180.png">
<meta name="theme-color" content="#000000"><meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-status-bar-style" content="black-translucent"><meta name="apple-mobile-web-app-title" content="Painel">
<link rel="preload" href="/painel-arquivos/montserrat.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="/painel-arquivos/painel.css?v=<?= $v ?>">
<?php if ($emb): ?><link rel="stylesheet" href="/painel-arquivos/painel-embutido.css?v=<?= @filemtime(__DIR__ . '/painel-arquivos/painel-embutido.css') ?: 1 ?>">
<script>/* mesmo tema do calendário (claro/escuro), já antes de desenhar */try{var t=parent.document.documentElement.getAttribute('data-tema');if(t)document.documentElement.setAttribute('data-tema',t)}catch(e){}</script><?php endif; ?>
</head>
<!--CASCA-->
<body>
<div class="fundo" aria-hidden="true"><span class="f1"></span><span class="f2"></span><span class="f3"></span></div>
<div class="moldura">

  <!-- ============ BLOCO AO VIVO ============ -->
  <section class="bloco" aria-label="Site ao vivo">
    <div class="barra">
      <div class="marca"><img src="/logo-negative.png" alt="Contábil Empresarial" width="100" height="26">Painel de Marketing</div>
      <div class="kpis" aria-live="polite">
        <div><span class="led"></span>No site agora <b id="k-agora">—</b></div>
        <div>Visitas hoje <b id="k-visitas">—</b></div>
        <div class="frase" id="frase">Carregando…</div>
      </div>
      <div class="direita"><span class="estado" id="estado"></span><a class="sair" href="?sair=1">Sair</a></div>
    </div>
    <div class="hero">
      <div class="col">
        <h1 class="titulo">Site ao vivo <small id="selo"></small></h1>
        <h3 style="margin-top:18px">Páginas mais vistas</h3>
        <p class="sub">Visitas de hoje em cada página</p>
        <svg id="radar" viewBox="-30 0 320 250" role="img" aria-label="Páginas mais vistas hoje"></svg>
      </div>
      <div class="centro">
        <div class="medidor">
          <svg id="arcos" viewBox="-80 110 800 360" role="img" aria-label="Pessoas no site agora e de onde vieram as visitas de hoje"></svg>
          <div class="miolo"><div class="num" id="agora">—</div><div class="sub">pessoas no site agora</div><div class="sub" style="color:var(--apagado);font-size:12px">últimos 5 minutos</div></div>
        </div>
        <ul class="origens-lista" id="origens-lista" aria-label="De onde vieram as visitas de hoje"></ul>
      </div>
      <div class="col">
        <nav class="periodos" id="periodos" aria-label="Período"></nav>
        <div class="cel total"><div><span class="num" id="p-total">—</span> <span class="sub">visitas</span></div><span class="chip neutro" id="p-var">—</span></div>
        <h3 style="margin-top:18px" id="p-titulo">Visitas</h3>
        <p class="sub" id="p-intervalo"></p>
        <div class="grafico" data-serie="v" data-tipo="linha" data-cor="#fb5d02" data-compacto style="flex:1;display:flex;flex-direction:column;margin-top:8px"><svg style="flex:1;min-height:150px" role="img" aria-label="Visitas por dia no período"></svg><div class="dica"></div></div>
      </div>
    </div>
  </section>

  <div class="baixo">
    <div class="pilha">
      <section class="bloco">
        <div class="cab"><h3>Cliques no WhatsApp</h3><span class="chip neutro">meta 15/dia</span></div>
        <div style="display:flex;align-items:baseline;gap:10px;flex-wrap:wrap"><span class="num" id="wa" style="font-size:30px">—</span><span class="sub">hoje</span><span class="sub" style="margin-left:auto">ontem até agora <b style="color:#fff" id="wa-ontem">—</b></span></div>
        <div class="grad"><i id="wa-marca" style="left:0%"></i></div>
        <div class="escala"><span>0</span><span>8</span><span>15+</span></div>
      </section>
      <section class="bloco">
        <div class="cab"><h3>Visitas por minuto</h3><span class="sub">última hora</span></div>
        <div class="porminuto" id="porminuto"></div>
      </section>
    </div>
    <section class="bloco chegando">
      <div class="cab"><h3>Chegando agora</h3><span class="chip neutro" id="atual">—</span></div>
      <div class="feedw">
        <div class="resumo">
          <div><p class="sub">Visitantes hoje</p><div class="num" style="font-size:40px;margin-top:6px" id="visitantes">—</div><p class="sub">pessoas diferentes</p></div>
          <div class="linhas" id="aparelhos"></div>
        </div>
        <ul class="feed" id="feed" aria-live="polite"></ul>
      </div>
    </section>
    <section class="bloco">
      <div class="cab"><h3 id="r-titulo">Resumo</h3><span class="sub">comparado ao período anterior</span></div>
      <div class="pares" id="r-pares"></div>
      <div class="cel alerta" id="r-destaque"></div>
      <ul class="pontos" id="r-itens"></ul>
    </section>
  </div>

  <!-- ============ DETALHES DO PERÍODO ============ -->
  <div class="secao">
    <div><h2>Detalhes do período</h2><p class="sub" id="d-intervalo"></p></div>
    <nav class="periodos" id="periodos-2" aria-label="Período"></nav>
  </div>
  <section class="bloco mapa-bloco" aria-labelledby="m-titulo">
    <div class="mapa-area" id="mapa">
      <svg id="mapa-svg" role="img" aria-label="Mapa do Brasil com as visitas do período por estado e cidade"></svg>
      <div class="mapa-hud" aria-hidden="true">
        <span class="hud ce">REDE / CONTÁBIL<br>VISITAS · <b id="m-hud-total">—</b><br>PERÍODO · <span id="m-hud-per">—</span></span>
        <span class="hud cd" id="m-hud-uf">—</span>
        <span class="hud md" id="m-hud-coord">—</span>
        <span class="hud bd">OCEANO<br>ATLÂNTICO</span>
      </div>
    </div>
    <div class="mapa-lado">
      <div class="cab"><h3 id="m-titulo">De onde acessam</h3><span class="chip neutro" id="m-chip">—</span></div>
      <p class="sub" id="m-sub">Cidade e estado aproximados de cada visita, pelo provedor de internet. Aproxime o mapa ou clique num estado para ver as cidades.</p>
      <h4 id="m-h-cid">Cidades</h4><div id="m-cidades"></div>
      <h4>Estados</h4><div id="m-estados"></div>
      <p class="sub mapa-nota" id="m-nota"></p>
    </div>
  </section>
  <div class="grade">
    <section class="bloco"><div class="cab"><h3>Visitas por dia</h3><span class="sub">passe o mouse ou o dedo</span></div><div class="grafico" data-serie="v" data-tipo="linha" data-cor="#fb5d02"><svg role="img" aria-label="Visitas por dia"></svg><div class="dica"></div></div></section>
    <section class="bloco"><div class="cab"><h3>Cliques no WhatsApp por dia</h3><span class="sub">todos os botões</span></div><div class="grafico" data-serie="w" data-tipo="barra" data-cor="#7ee2a8"><svg role="img" aria-label="Cliques no WhatsApp por dia"></svg><div class="dica"></div></div></section>
    <section class="bloco"><h3>De onde vêm as visitas</h3><p class="sub">Busca, redes sociais, anúncios ou acesso direto</p><div data-lista="origens"></div></section>
    <section class="bloco"><h3>Páginas mais vistas</h3><div data-lista="paginas"></div></section>
    <section class="bloco"><h3>Botões de WhatsApp mais clicados</h3><div data-lista="botoes"></div></section>
    <section class="bloco"><h3>Páginas que mais geraram WhatsApp</h3><div data-lista="whatsPag"></div></section>
    <section class="bloco"><h3>Aparelhos</h3><div data-lista="aparelhos"></div></section>
    <section class="bloco"><h3>Rotas abertas no Waze</h3><p class="sub">Cliques nas unidades da página inicial</p><div data-lista="rotas"></div></section>
    <section class="bloco"><h3>Campanhas (links com utm)</h3><p class="sub">Origem / campanha dos links usados nos anúncios</p><div data-lista="campanhas"></div></section>
    <section class="bloco largo"><h3>Leitores cadastrados nas notícias</h3><p class="sub" id="leitores"></p>
      <div class="links"><a href="/painel?baixar=leitores">Baixar planilha dos leitores (WhatsApp)</a><a href="/painel?previa=aviso" target="_blank" rel="noopener">Ver o modelo do e-mail de aviso</a></div></section>
    <section class="bloco largo"><h3>Google e Meta</h3><p class="sub" id="google-meta"></p>
      <div class="links"><a href="https://analytics.google.com/" target="_blank" rel="noopener">Abrir Google Analytics ↗</a><a href="https://business.facebook.com/events_manager" target="_blank" rel="noopener">Abrir Gerenciador de Eventos da Meta ↗</a><a href="https://ads.google.com/" target="_blank" rel="noopener">Abrir Google Ads ↗</a></div></section>
  </div>
  <p class="nota">Sem IP e sem cookies: cada visitante vira um código que muda todo dia, e da localização fica só a cidade e o estado aproximados. Os dados ficam no servidor do site por 13 meses. Localização: IP Geolocation by <a href="https://db-ip.com" target="_blank" rel="noopener">DB-IP</a> (CC BY 4.0). Mapa: malhas do IBGE.</p>
</div>
<div class="sr"><table><caption>Visitas e cliques no WhatsApp por dia</caption><thead><tr><th>Dia</th><th>Visitas</th><th>WhatsApp</th></tr></thead><tbody id="tabela-sr"></tbody></table></div>
<script type="application/json" id="dados"><?= json_encode($dados, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<script src="/painel-arquivos/painel.js?v=<?= $v ?>" defer></script>
</body>
<!--/CASCA-->
</html>

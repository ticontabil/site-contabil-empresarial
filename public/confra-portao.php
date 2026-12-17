<?php
/**
 * Portão das fotos da confraternização (Hostgator / Apache + PHP).
 * O .htaccess manda para cá os pedidos de /confra e de /fotos-confra/*. Sem a senha, nem a página nem as fotos saem do servidor.
 * Com a senha certa, o aparelho recebe um cookie assinado que vale 60 dias.
 *
 * Senha PRÓPRIA, separada da senha das apresentações (/integracao, /escala, /comercial): esta vai para todo mundo da empresa,
 * e a do /escala protege salários. A senha não fica no código: o envio pelo GitHub (deploy-hostgator-ftp.yml) lê o secret
 * CONFRA_SENHA e grava confra-portao-config.php no servidor só com o sal e o HMAC-SHA256 da senha.
 * Sem esse arquivo, ninguém entra. Trocar a senha = trocar o secret e enviar de novo (derruba os acessos já liberados).
 * A senha é comparada sem diferenciar maiúsculas, acentos e espaços ("Tardezinha 2026" = "tardezinha2026").
 */
declare(strict_types=1);

$config = is_file(__DIR__ . '/confra-portao-config.php') ? include __DIR__ . '/confra-portao-config.php' : null;
define('SENHA_SAL', is_array($config) ? (string) ($config['sal'] ?? '') : '');
define('SENHA_HASH', is_array($config) ? (string) ($config['hash'] ?? '') : '');
// SEM SENHA desde 08/12/2026, a pedido: a página e as fotos abrem para quem tiver o link. O portão continua servindo os
// arquivos (só os permitidos, vídeo em partes e sem indexar no Google). Para voltar a pedir senha: ABERTO = false.
const ABERTO = true;
const COOKIE = 'ce_confra';
const VALIDADE = 5184000;      // 60 dias
const TENTATIVAS = 8;          // erros permitidos...
const JANELA = 900;            // ...a cada 15 minutos, por endereço IP

$raiz = __DIR__;
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

function cabecalhosBase(): void {
  header('X-Robots-Tag: noindex, nofollow, noarchive');
  header('X-Content-Type-Options: nosniff');
  header('Referrer-Policy: same-origin');
  header('X-Frame-Options: SAMEORIGIN');
}

/** Mesmo jeito de escrever a senha no envio (deploy) e aqui: minúsculas, sem acento, só letras e números. */
function normalizar(string $s): string {
  $s = function_exists('mb_strtolower') ? mb_strtolower(trim($s), 'UTF-8') : strtolower(trim($s));
  $s = strtr($s, ['á'=>'a','à'=>'a','â'=>'a','ã'=>'a','ä'=>'a','é'=>'e','ê'=>'e','è'=>'e','ë'=>'e','í'=>'i','ì'=>'i','î'=>'i','ï'=>'i',
    'ó'=>'o','ò'=>'o','ô'=>'o','õ'=>'o','ö'=>'o','ú'=>'u','ù'=>'u','û'=>'u','ü'=>'u','ç'=>'c','ñ'=>'n']);
  return preg_replace('/[^a-z0-9]/', '', $s);
}

function configurado(): bool {
  return strlen(SENHA_SAL) >= 16 && (bool) preg_match('/^[a-f0-9]{64}$/', SENHA_HASH);
}

/** Chave secreta do servidor para assinar o cookie: criada na primeira vez, fica fora do alcance do navegador. */
function chave(): string {
  $arq = __DIR__ . '/.confra-chave.php';
  if (is_file($arq)) {
    $k = include $arq;
    if (is_string($k) && strlen($k) >= 32) return $k;
  }
  $k = bin2hex(random_bytes(32));
  if (@file_put_contents($arq, "<?php return '" . $k . "';\n", LOCK_EX) === false) {
    $k = hash('sha256', SENHA_HASH . __DIR__ . php_uname() . (string) @filemtime(__FILE__));
  }
  return $k;
}

function assinatura(int $expira): string {
  return hash_hmac('sha256', 'confra' . $expira, chave() . SENHA_HASH);
}

function liberado(): bool {
  if (!configurado()) return false;
  $c = $_COOKIE[COOKIE] ?? '';
  if (!preg_match('/^(\d{10})\.([a-f0-9]{64})$/', $c, $m)) return false;
  $expira = (int) $m[1];
  return $expira > time() && hash_equals(assinatura($expira), $m[2]);
}

function gravarCookie(string $valor, int $expira, bool $https): void {
  setcookie(COOKIE, $valor, ['expires' => $expira, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
}

// ---------- tentativas (contra quem tenta adivinhar a senha) ----------
function arquivoTentativas(): string {
  $ip = $_SERVER['REMOTE_ADDR'] ?? '0';
  return sys_get_temp_dir() . '/ce-confra-' . hash('sha256', $ip . SENHA_SAL) . '.json';
}
function tentativasRecentes(): array {
  $a = @json_decode((string) @file_get_contents(arquivoTentativas()), true);
  $agora = time();
  return array_values(array_filter(is_array($a) ? $a : [], fn($t) => is_int($t) && $t > $agora - JANELA));
}
function registrarErro(): array {
  $a = tentativasRecentes();
  $a[] = time();
  @file_put_contents(arquivoTentativas(), json_encode($a), LOCK_EX);
  return $a;
}
function limparTentativas(): void { @unlink(arquivoTentativas()); }

// ---------- pedido ----------
// Só a página e as fotos (miniatura .webp e foto .jpg). Qualquer outra coisa: 404.
$pedido = trim(str_replace('\\', '/', (string) ($_GET['arquivo'] ?? 'confra')), '/');
if (!preg_match('#^(confra(\.html)?|fotos-confra/(mini/IMG_[0-9]{3,5}\.webp|foto/IMG_[0-9]{3,5}\.jpg|video/[a-z-]{1,40}\.(mp4|jpg)))$#', $pedido)) {
  http_response_code(404);
  exit;
}
$ehPagina = strpos($pedido, 'confra') === 0;

if (isset($_GET['sair'])) {
  gravarCookie('', time() - 3600, $https);
  header('Location: ' . (stripos((string) ($_SERVER['HTTP_HOST'] ?? ''), 'confra.') === 0 ? '/' : '/confra'), true, 303);
  exit;
}

$erro = '';
if (!configurado()) $erro = 'Acesso ainda não configurado.';
if (configurado() && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['senha'])) {
  $recentes = tentativasRecentes();
  if (count($recentes) >= TENTATIVAS) {
    $espera = (int) ceil(($recentes[0] + JANELA - time()) / 60);
    $erro = "Muitas tentativas. Tente de novo em {$espera} min.";
  } elseif (hash_equals(SENHA_HASH, hash_hmac('sha256', normalizar((string) $_POST['senha']), SENHA_SAL))) {
    limparTentativas();
    $expira = time() + VALIDADE;
    gravarCookie($expira . '.' . assinatura($expira), $expira, $https);
    header('Location: ' . (stripos((string) ($_SERVER['HTTP_HOST'] ?? ''), 'confra.') === 0 ? '/' : '/confra'), true, 303);
    exit;
  } else {
    usleep(400000);
    $restam = TENTATIVAS - count(registrarErro());
    $erro = $restam > 0 ? "Senha incorreta. Restam {$restam} tentativa(s)." : 'Muitas tentativas. Tente de novo em 15 min.';
  }
}

if (!ABERTO && !liberado()) {
  cabecalhosBase();
  header('Cache-Control: no-store');
  http_response_code(401);
  if ($ehPagina) mostrarPortao($erro);
  exit;
}

// ---------- liberado: entrega o arquivo pedido ----------
// O vídeo pode estar no servidor inteiro (confra.mp4) ou em partes (confra.mp4.parte00, parte01...): foi enviado
// em partes porque o envio pelo navegador aceita até 10 MB por vez. As partes são entregues como um arquivo só.
$base = realpath($raiz) . DIRECTORY_SEPARATOR;
$caminho = $raiz . '/' . ($pedido === 'confra' ? 'confra.html' : $pedido);
$partes = [];
$real = realpath($caminho);
if ($real && is_file($real) && strpos($real, $base) === 0) {
  $partes = [$real];
} elseif (substr($pedido, -4) === '.mp4') {
  foreach ((glob($caminho . '.parte[0-9][0-9]') ?: []) as $p) {
    $rp = realpath($p);
    if ($rp && is_file($rp) && strpos($rp, $base) === 0) $partes[] = $rp;
  }
  sort($partes, SORT_STRING);
}
if (!$partes) { http_response_code(404); cabecalhosBase(); exit; }
$tamanhos = array_map('filesize', $partes);
$tamanho = array_sum($tamanhos);
$ext = strtolower(pathinfo($pedido === 'confra' ? 'confra.html' : $pedido, PATHINFO_EXTENSION));
$tipos = ['html' => 'text/html; charset=utf-8', 'jpg' => 'image/jpeg', 'webp' => 'image/webp', 'mp4' => 'video/mp4'];
cabecalhosBase();
header('Content-Type: ' . $tipos[$ext]);
header('Cache-Control: ' . ($ext === 'html' ? 'private, no-cache' : 'private, max-age=604800'));
if ($ext === 'mp4') header('Content-Disposition: inline');
header('Accept-Ranges: bytes');

// pedaços do arquivo (o vídeo é pedido assim, principalmente no iPhone)
$inicio = 0;
$fim = $tamanho - 1;
if (isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $r)) {
  if ($r[1] === '' && $r[2] !== '') { $inicio = max(0, $tamanho - (int) $r[2]); }
  else { $inicio = (int) $r[1]; if ($r[2] !== '') $fim = min((int) $r[2], $tamanho - 1); }
  if ($inicio > $fim || $inicio >= $tamanho) {
    http_response_code(416);
    header("Content-Range: bytes */{$tamanho}");
    exit;
  }
  http_response_code(206);
  header("Content-Range: bytes {$inicio}-{$fim}/{$tamanho}");
}
header('Content-Length: ' . ($fim - $inicio + 1));
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') exit;

$pos = 0;
foreach ($partes as $n => $arq) {
  $t = $tamanhos[$n];
  if ($pos + $t <= $inicio) { $pos += $t; continue; }
  if ($pos > $fim) break;
  $f = fopen($arq, 'rb');
  $de = max(0, $inicio - $pos);
  fseek($f, $de);
  $falta = min($t - 1, $fim - $pos) - $de + 1;
  while ($falta > 0 && !feof($f)) {
    $bloco = fread($f, (int) min(65536, $falta));
    echo $bloco;
    $falta -= strlen($bloco);
    if (connection_aborted()) { fclose($f); exit; }
  }
  fclose($f);
  $pos += $t;
}
exit;

// ---------- página da senha ----------
function mostrarPortao(string $erro): void {
  $erroHtml = $erro !== '' ? '<p class="erro" role="alert">' . htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') . '</p>' : '';
  echo <<<HTML
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#000000">
<title>Fotos da confra · Contábil Empresarial</title>
<link rel="icon" href="/favicon.ico">
<style>
  *{box-sizing:border-box;margin:0;padding:0}
  html,body{height:100%;background:#000;color:#fff;font-family:Montserrat,Inter,system-ui,-apple-system,"Segoe UI",sans-serif}
  body{display:grid;place-items:center;overflow:hidden;padding:24px}
  .luz{position:fixed;left:50%;top:50%;width:120vmax;height:120vmax;margin:-60vmax 0 0 -60vmax;border-radius:50%;
    background:radial-gradient(closest-side,rgba(251,93,2,.18),rgba(143,53,1,.06) 45%,transparent 70%);pointer-events:none}
  main{position:relative;width:min(400px,100%);display:flex;flex-direction:column;align-items:center;gap:22px;text-align:center}
  img{width:200px;height:auto}
  .rot{font-size:12px;font-weight:700;letter-spacing:.26em;color:#ff8a3d;text-transform:uppercase}
  h1{font-size:34px;font-weight:700;letter-spacing:-.02em;margin-top:-12px}
  p.t{color:#9a9a9a;font-size:15px;margin-top:-10px}
  form{width:100%;display:flex;flex-direction:column;gap:14px;margin-top:4px}
  input{width:100%;font:600 20px/1 inherit;text-align:center;padding:18px 14px;border-radius:16px;
    background:#141414;color:#fff;border:1.5px solid #2c2c2c;outline:none}
  input:focus{border-color:#fb5d02}
  button{font:700 17px inherit;padding:17px;border-radius:999px;border:0;background:#fb5d02;color:#fff;cursor:pointer}
  .erro{color:#ff6b5a;font-size:15px;font-weight:600}
  small{color:#6a6a6a;font-size:13px;line-height:1.5}
</style>
</head>
<body>
<div class="luz"></div>
<main>
  <img src="/logo-negative.png" alt="Contábil Empresarial" width="568" height="229">
  <p class="rot">Confraternização 2026</p>
  <h1>Fotos da Tardezinha</h1>
  <p class="t">Digite a senha para ver as fotos.</p>
  {$erroHtml}
  <form method="post" autocomplete="off">
    <input name="senha" type="password" placeholder="Senha" aria-label="Senha" autocapitalize="off" autocorrect="off" spellcheck="false" autofocus required>
    <button type="submit">Ver as fotos</button>
  </form>
  <small>Uso interno da Contábil Empresarial.</small>
</main>
</body>
</html>
HTML;
}

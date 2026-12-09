<?php
/**
 * Logo do cliente do /onboard, guardada no servidor: quem sobe uma logo troca para todos os computadores,
 * e ela fica até alguém subir outra (ou tirar).
 *
 *   GET  /onboard-logo.php                      → {"src": "/onboard-logo/logo-…png", "fundo": "escuro", "versao": 123} ou {"vazio": true}
 *   POST /onboard-logo.php  pin, acao=salvar, arquivo (PNG/JPG/WEBP até 2,5 MB; SVG não), fundo
 *   POST /onboard-logo.php  pin, acao=fundo, fundo
 *   POST /onboard-logo.php  pin, acao=tirar
 *
 * Ver a apresentação não pede senha; TROCAR a logo pede a mesma senha das apresentações (secret APRESENTACAO_PIN,
 * conferida pelo apresentacao-portao-config.php), para um estranho com o link não trocar a logo do cliente.
 * Quem já entrou nas apresentações neste aparelho (cookie ce_apresentacao, o mesmo do apresentacao-portao.php)
 * não precisa digitar de novo; e quem digita a senha certa aqui fica logado por 30 dias, como no portão.
 * Os arquivos ficam em public_html/onboard-logo/ (o envio pelo GitHub não mexe nessa pasta).
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('X-Content-Type-Options: nosniff');

const PASTA = __DIR__ . '/onboard-logo';
const ESTADO = PASTA . '/estado.json';
const MAX_BYTES = 2621440;  // 2,5 MB
const TENTATIVAS = 5;       // erros de senha permitidos...
const JANELA = 900;         // ...a cada 15 minutos, por endereço IP
const FUNDOS = ['claro', 'escuro', 'nenhum'];

function responder(int $status, array $dados): void {
  http_response_code($status);
  echo json_encode($dados, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
  exit;
}

function estado(): ?array {
  $e = @json_decode((string) @file_get_contents(ESTADO), true);
  if (!is_array($e) || !is_string($e['arquivo'] ?? null) || !is_file(PASTA . '/' . basename($e['arquivo']))) return null;
  return $e;
}

function publico(?array $e): array {
  if (!$e) return ['vazio' => true];
  return ['src' => '/onboard-logo/' . basename($e['arquivo']), 'fundo' => in_array($e['fundo'] ?? '', FUNDOS, true) ? $e['fundo'] : 'claro', 'versao' => (int) ($e['versao'] ?? 0)];
}

// ---------- login das apresentações (mesma conta do apresentacao-portao.php) ----------
$config = is_file(__DIR__ . '/apresentacao-portao-config.php') ? include __DIR__ . '/apresentacao-portao-config.php' : null;
$sal = is_array($config) ? (string) ($config['sal'] ?? '') : '';
$hash = is_array($config) ? (string) ($config['hash'] ?? '') : '';
$configurado = strlen($sal) >= 16 && (bool) preg_match('/^[a-f0-9]{64}$/', $hash);

/** Mesma chave do portão (apresentacao-portao.php → chave()); sem o arquivo dela, ninguém está logado ainda. */
function chavePortao(string $hash): ?string {
  $arq = __DIR__ . '/.portao-chave.php';
  if (is_file($arq)) { $k = include $arq; if (is_string($k) && strlen($k) >= 32) return $k; }
  return null;
}
function logado(string $hash, bool $configurado): bool {
  if (!$configurado || !($k = chavePortao($hash))) return false;
  if (!preg_match('/^(\d{10})\.([a-f0-9]{64})$/', (string) ($_COOKIE['ce_apresentacao'] ?? ''), $m)) return false;
  return (int) $m[1] > time() && hash_equals(hash_hmac('sha256', $m[1], $k . $hash), $m[2]);
}
function logar(string $hash): void {
  if (!($k = chavePortao($hash))) return;
  $expira = time() + 2592000; // 30 dias, como no portão
  $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
  setcookie('ce_apresentacao', $expira . '.' . hash_hmac('sha256', (string) $expira, $k . $hash), ['expires' => $expira, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
}
$jaLogado = logado($hash, $configurado);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') responder(200, publico(estado()) + ['logado' => $jaLogado]);

// ---------- senha (só para quem ainda não entrou) ----------
if (!$configurado) responder(503, ['erro' => 'A senha das apresentações não está configurada no servidor.']);

$arqTentativas = sys_get_temp_dir() . '/ce-onboard-logo-' . hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '0') . $sal) . '.json';
$recentes = array_values(array_filter((array) (@json_decode((string) @file_get_contents($arqTentativas), true) ?: []), fn($t) => is_int($t) && $t > time() - JANELA));
if (!$jaLogado) {
  if (count($recentes) >= TENTATIVAS) responder(429, ['erro' => 'Muitas tentativas com a senha errada. Espere 15 minutos.']);
  if (!hash_equals($hash, hash_hmac('sha256', preg_replace('/\D/', '', (string) ($_POST['pin'] ?? '')), $sal))) {
    $recentes[] = time();
    @file_put_contents($arqTentativas, json_encode($recentes), LOCK_EX);
    responder(403, ['erro' => 'Senha errada.']);
  }
  logar($hash); // senha certa: este aparelho fica logado, e da próxima vez não pede de novo
}

// ---------- pasta ----------
if (!is_dir(PASTA) && !@mkdir(PASTA, 0755, true)) responder(500, ['erro' => 'Não deu para criar a pasta da logo no servidor.']);
// a pasta só entrega imagens, sem listar nada e sem rodar script
@file_put_contents(PASTA . '/.htaccess', "Options -Indexes\n<FilesMatch \"\\.(php|phtml|phar|json)$\">\n  Require all denied\n</FilesMatch>\n<IfModule mod_headers.c>\n  Header always set Content-Security-Policy \"default-src 'none'; style-src 'unsafe-inline'; img-src data:\"\n  Header always set X-Content-Type-Options nosniff\n  Header always set X-Robots-Tag \"noindex, nofollow, noarchive\"\n</IfModule>\n", LOCK_EX);

$acao = (string) ($_POST['acao'] ?? '');
$fundo = in_array($_POST['fundo'] ?? '', FUNDOS, true) ? $_POST['fundo'] : 'claro';
$atual = estado();

function apagarAntigos(?string $manter): void {
  foreach (glob(PASTA . '/logo-*') ?: [] as $f) if (basename($f) !== $manter) @unlink($f);
}

function gravarEstado(array $e): void {
  if (@file_put_contents(ESTADO, json_encode($e), LOCK_EX) === false) responder(500, ['erro' => 'Não deu para guardar a logo no servidor.']);
}

if ($acao === 'tirar') {
  @unlink(ESTADO);
  apagarAntigos(null);
  responder(200, ['vazio' => true]);
}

if ($acao === 'fundo') {
  if (!$atual) responder(409, ['erro' => 'Ainda não há logo salva.']);
  $atual['fundo'] = $fundo;
  $atual['versao'] = time();
  gravarEstado($atual);
  responder(200, publico($atual));
}

if ($acao !== 'salvar') responder(400, ['erro' => 'Pedido inválido.']);

$up = $_FILES['arquivo'] ?? null;
if (!is_array($up) || ($up['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($up['tmp_name'])) responder(400, ['erro' => 'O arquivo não chegou ao servidor.']);
if ($up['size'] > MAX_BYTES) responder(413, ['erro' => 'Arquivo grande demais (máximo 2,5 MB).']);
$bytes = (string) file_get_contents($up['tmp_name']);

// o tipo vem do conteúdo, não do nome
if (strncmp($bytes, "\x89PNG\r\n\x1a\n", 8) === 0) $ext = 'png';
elseif (strncmp($bytes, "\xFF\xD8\xFF", 3) === 0) $ext = 'jpg';
elseif (substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WEBP') $ext = 'webp';
else responder(415, ['erro' => 'Use uma imagem PNG, JPG ou WEBP (SVG não).']);

$versao = time();
$nome = 'logo-' . $versao . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
if (@file_put_contents(PASTA . '/' . $nome, $bytes, LOCK_EX) === false) responder(500, ['erro' => 'Não deu para guardar a logo no servidor.']);
$novo = ['arquivo' => $nome, 'fundo' => $fundo, 'versao' => $versao];
gravarEstado($novo);
apagarAntigos($nome);
responder(200, publico($novo));

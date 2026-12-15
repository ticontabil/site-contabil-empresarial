<?php
/**
 * Logo do cliente do /onboard, guardada no servidor: quem sobe uma logo troca para todos os computadores,
 * e ela fica até alguém subir outra (ou tirar).
 *
 *   GET  /onboard-logo.php                      → {"src": "/onboard-logo/logo-…png", "fundo": "escuro", "versao": 123},
 *                                                  {"nome": "Padaria Pão Quente", "fundo": "claro", "versao": 123} ou {"vazio": true}
 *   POST /onboard-logo.php  acao=salvar, arquivo (PNG/JPG/WEBP até 2,5 MB; SVG não), fundo
 *   POST /onboard-logo.php  acao=nome, nome (até 60 letras), fundo   → cliente sem logo: o nome aparece no lugar dela
 *   POST /onboard-logo.php  acao=fundo, fundo
 *   POST /onboard-logo.php  acao=tirar
 *
 * Ver a logo é aberto (a página do /onboard é que pede a senha ONBOARD_PIN, no onboard-portao.php). TROCAR a logo só deixa
 * quem já entrou (cookie ce_onboard), sem pedir a senha de novo; cada endereço IP faz poucas trocas por minuto (LIMITE/JANELA).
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
const LIMITE = 12;         // trocas permitidas...
const JANELA = 60;         // ...por minuto, por endereço IP
const FUNDOS = ['claro', 'escuro', 'nenhum'];
const MAX_NOME = 60;       // letras do nome do cliente (quando ele não tem logo)

// nome do cliente sem quebras de linha, sem caracteres de controle e sem espaços repetidos
function limparNome(string $s): string {
  $s = preg_replace('/[\p{C}]+/u', ' ', $s) ?? '';
  $s = trim(preg_replace('/\s+/u', ' ', $s) ?? '');
  return preg_match('/^.{0,' . MAX_NOME . '}/u', $s, $m) ? trim($m[0]) : ''; // corta por letra, sem depender do mbstring
}

function responder(int $status, array $dados): void {
  http_response_code($status);
  echo json_encode($dados, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
  exit;
}

function estado(): ?array {
  $e = @json_decode((string) @file_get_contents(ESTADO), true);
  if (!is_array($e)) return null;
  if (is_string($e['nome'] ?? null) && limparNome($e['nome']) !== '') return $e;
  if (!is_string($e['arquivo'] ?? null) || !is_file(PASTA . '/' . basename($e['arquivo']))) return null;
  return $e;
}

function publico(?array $e): array {
  if (!$e) return ['vazio' => true];
  $fundo = in_array($e['fundo'] ?? '', FUNDOS, true) ? $e['fundo'] : 'claro';
  if (is_string($e['nome'] ?? null)) return ['nome' => limparNome($e['nome']), 'fundo' => $fundo, 'versao' => (int) ($e['versao'] ?? 0)];
  return ['src' => '/onboard-logo/' . basename($e['arquivo']), 'fundo' => $fundo, 'versao' => (int) ($e['versao'] ?? 0)];
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') responder(200, publico(estado()));

// ---------- só troca a logo quem já entrou no /onboard (senha ONBOARD_PIN, pelo onboard-portao.php) ----------
require __DIR__ . '/api/_onboard.php';
if (!onboardLiberado()) responder(401, ['erro' => 'Sua entrada expirou. Recarregue a página e digite a senha do onboard.']);

// ---------- limite de trocas por endereço IP ----------
$arqLimite = sys_get_temp_dir() . '/ce-onboard-logo-' . hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '0') . __DIR__) . '.json';
$recentes = array_values(array_filter((array) (@json_decode((string) @file_get_contents($arqLimite), true) ?: []), fn($t) => is_int($t) && $t > time() - JANELA));
if (count($recentes) >= LIMITE) responder(429, ['erro' => 'Muitas trocas seguidas. Espere um minuto e tente de novo.']);
$recentes[] = time();
@file_put_contents($arqLimite, json_encode($recentes), LOCK_EX);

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
  if (!$atual) responder(409, ['erro' => 'Ainda não há logo nem nome salvo.']);
  $atual['fundo'] = $fundo;
  $atual['versao'] = time();
  gravarEstado($atual);
  responder(200, publico($atual));
}

if ($acao === 'nome') {
  $nome = limparNome((string) ($_POST['nome'] ?? ''));
  if ($nome === '') responder(400, ['erro' => 'Escreva o nome do cliente.']);
  $novo = ['nome' => $nome, 'fundo' => $fundo, 'versao' => time()];
  gravarEstado($novo);
  apagarAntigos(null); // a logo anterior sai: agora vale o nome
  responder(200, publico($novo));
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

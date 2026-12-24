<?php
/**
 * API das fichas dos clientes novos do /onboard. Só responde a quem entrou com a senha do onboard (cookie ce_onboard).
 * Leitura por GET (listar, ver); gravação por POST com o cabeçalho X-Requested-With: fetch (um site de fora não consegue
 * mandar esse cabeçalho): JSON em salvar/estado/apresentada/resumo e multipart no envio da logo (acao=logo).
 * Quem grava diz "quem" é (lista ONBOARD_USUARIOS): vai para o histórico. Regras e banco em _onboard_clientes.php.
 */
declare(strict_types=1);

require __DIR__ . '/_onboard.php';
require __DIR__ . '/_onboard_clientes.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');

const OC_MAX_LOGO = 2621440; // 2,5 MB, como a logo única do onboard-logo.php

function ocResponder(array $d, int $http = 200): void {
  http_response_code($http);
  echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}

function ocPastaLogos(): string {
  $t = getenv('ONBOARD_TESTE');
  return (($t !== false && $t !== '') ? $t . '/onboard-logo' : dirname(__DIR__) . '/onboard-logo');
}

/** a logo só é apagada se o nome for exatamente o que este sistema gera */
function ocApagarLogo(?string $arquivo): void {
  if (is_string($arquivo) && preg_match('/^c\d+-\d+\.(png|jpg|webp)$/', $arquivo)) @unlink(ocPastaLogos() . '/' . $arquivo);
}

if (!onboardLiberado()) ocResponder(['ok' => false, 'erro' => 'Sua entrada expirou. Recarregue a página e digite a senha do onboard.'], 401);

$acao = (string) ($_GET['acao'] ?? '');
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$leituras = ['listar', 'ver'];
$gravacoes = ['salvar', 'estado', 'apresentada', 'resumo', 'logo'];
if (!in_array($acao, array_merge($leituras, $gravacoes), true)) ocResponder(['ok' => false, 'erro' => 'Ação desconhecida.'], 404);
if (in_array($acao, $leituras, true) && $metodo !== 'GET') ocResponder(['ok' => false, 'erro' => 'Método não permitido.'], 405);
if (in_array($acao, $gravacoes, true)) {
  if ($metodo !== 'POST') ocResponder(['ok' => false, 'erro' => 'Método não permitido.'], 405);
  if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'fetch') ocResponder(['ok' => false, 'erro' => 'Pedido não permitido.'], 403);
}

$in = [];
if ($metodo === 'POST' && $acao !== 'logo') {
  $in = json_decode((string) file_get_contents('php://input'), true);
  if (!is_array($in)) ocResponder(['ok' => false, 'erro' => 'Pedido inválido.'], 400);
}

try {
  if ($acao === 'listar') {
    ocResponder(['ok' => true, 'clientes' => ocListar(($_GET['inativos'] ?? '') === '1'), 'usuarios' => ONBOARD_USUARIOS]);
  }

  if ($acao === 'ver') {
    $v = ocVer((int) ($_GET['id'] ?? 0));
    if ($v === null) ocResponder(['ok' => false, 'erro' => 'Cliente não encontrado.'], 404);
    ocResponder(['ok' => true] + $v);
  }

  // ---- gravações
  // arquivo maior que o post_max_size do PHP: o PHP descarta o pedido inteiro e $_POST chega vazio
  if ($acao === 'logo' && empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    ocResponder(['ok' => false, 'erro' => 'Arquivo grande demais (máximo 2,5 MB).'], 413);
  }
  $quem = (string) ($acao === 'logo' ? ($_POST['quem'] ?? '') : ($in['quem'] ?? ''));
  ocQuem($quem);

  if ($acao === 'salvar') {
    $ficha = is_array($in['ficha'] ?? null) ? $in['ficha'] : [];
    $antes = isset($ficha['id']) ? ocVer((int) $ficha['id']) : null;
    if (isset($ficha['id']) && $antes === null) ocResponder(['ok' => false, 'erro' => 'Cliente não encontrado.'], 404);
    $nova = ocSalvar($ficha, $quem);
    // a logo que saiu da ficha (trocada ou tirada) sai do servidor
    $velha = $antes['ficha']['logo']['arquivo'] ?? null;
    if ($velha !== null && $velha !== ($nova['logo']['arquivo'] ?? null)) ocApagarLogo($velha);
    ocResponder(['ok' => true, 'ficha' => $nova]);
  }

  $id = (int) ($acao === 'logo' ? ($_POST['id'] ?? 0) : ($in['id'] ?? 0));
  $atual = ocVer($id);
  if ($atual === null) ocResponder(['ok' => false, 'erro' => 'Cliente não encontrado.'], 404);

  if ($acao === 'estado') {
    $r = ocEstado($id, (string) ($in['estado'] ?? ''), $quem);
    if ($r['logoRemovida'] !== null) ocApagarLogo($r['logoRemovida']);
    ocResponder(['ok' => true, 'ficha' => $r['ficha']]);
  }

  if ($acao === 'apresentada') {
    ocRegistrar($id, $quem, 'apresentada', max(0, (int) ($in['telas'] ?? 0)) . ' telas');
    ocResponder(['ok' => true]);
  }

  if ($acao === 'resumo') {
    $formato = (string) ($in['formato'] ?? '');
    if (!in_array($formato, ['pdf', 'jpg'], true)) ocResponder(['ok' => false, 'erro' => 'Formato inválido.'], 400);
    ocRegistrar($id, $quem, 'resumo-' . $formato);
    ocResponder(['ok' => true]);
  }

  // ---- logo do cliente (multipart): PNG, JPG ou WEBP até 2,5 MB, conferido pelo conteúdo; SVG não
  if ($atual['ficha']['status'] !== 'ativo') ocResponder(['ok' => false, 'erro' => 'Este cliente foi removido da lista: devolva para a lista antes de trocar a logo.'], 409);
  $up = $_FILES['arquivo'] ?? null;
  if (is_array($up) && in_array($up['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) ocResponder(['ok' => false, 'erro' => 'Arquivo grande demais (máximo 2,5 MB).'], 413);
  if (!is_array($up) || ($up['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($up['tmp_name'])) ocResponder(['ok' => false, 'erro' => 'O arquivo não chegou ao servidor.'], 400);
  if ($up['size'] > OC_MAX_LOGO) ocResponder(['ok' => false, 'erro' => 'Arquivo grande demais (máximo 2,5 MB).'], 413);
  $bytes = (string) file_get_contents($up['tmp_name']);
  if (strncmp($bytes, "\x89PNG\r\n\x1a\n", 8) === 0) $ext = 'png';
  elseif (strncmp($bytes, "\xFF\xD8\xFF", 3) === 0) $ext = 'jpg';
  elseif (substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WEBP') $ext = 'webp';
  else ocResponder(['ok' => false, 'erro' => 'Use uma imagem PNG, JPG ou WEBP (SVG não).'], 415);
  // os primeiros bytes podem ser forjados: confere se o conteúdo abre como imagem do mesmo tipo
  $info = @getimagesizefromstring($bytes);
  $tiposOk = ['png' => IMAGETYPE_PNG, 'jpg' => IMAGETYPE_JPEG, 'webp' => IMAGETYPE_WEBP];
  if ($info === false || $info[0] < 1 || $info[1] < 1 || $info[0] > 8000 || $info[1] > 8000 || $info[2] !== $tiposOk[$ext]) {
    ocResponder(['ok' => false, 'erro' => 'Esse arquivo não abre como imagem. Use um PNG, JPG ou WEBP de verdade.'], 415);
  }

  $pasta = ocPastaLogos();
  if (!is_dir($pasta) && !@mkdir($pasta, 0755, true)) ocResponder(['ok' => false, 'erro' => 'Não deu para criar a pasta da logo no servidor.'], 500);
  // a pasta só entrega imagens, sem listar nada e sem rodar script (o mesmo arquivo do onboard-logo.php)
  @file_put_contents($pasta . '/.htaccess', "Options -Indexes\n<FilesMatch \"\\.(php|phtml|phar|json)$\">\n  Require all denied\n</FilesMatch>\n<IfModule mod_headers.c>\n  Header always set Content-Security-Policy \"default-src 'none'; style-src 'unsafe-inline'; img-src data:\"\n  Header always set X-Content-Type-Options nosniff\n  Header always set X-Robots-Tag \"noindex, nofollow, noarchive\"\n</IfModule>\n", LOCK_EX);
  $arquivo = 'c' . $id . '-' . (int) (microtime(true) * 1000) . '.' . $ext;
  if (@file_put_contents($pasta . '/' . $arquivo, $bytes, LOCK_EX) === false) ocResponder(['ok' => false, 'erro' => 'Não deu para guardar a logo no servidor.'], 500);

  $ficha = $atual['ficha'];
  $ficha['versao'] = (int) ($_POST['versao'] ?? 0);
  $fundo = in_array($_POST['fundo'] ?? '', OC_FUNDOS, true) ? $_POST['fundo'] : 'claro';
  $ficha['logo'] = ['arquivo' => $arquivo, 'fundo' => $fundo];
  try {
    $nova = ocSalvar($ficha, $quem);
  } catch (Throwable $e) {
    @unlink($pasta . '/' . $arquivo); // não deixa arquivo solto se a ficha não aceitou
    throw $e;
  }
  $velha = $atual['ficha']['logo']['arquivo'] ?? null;
  if ($velha !== null && $velha !== $arquivo) ocApagarLogo($velha);
  ocResponder(['ok' => true, 'ficha' => $nova]);
} catch (OcConflito $e) {
  ocResponder(['ok' => false, 'erro' => 'Outra pessoa salvou esta ficha antes. Recarregue para ver a versão atual.', 'atual' => $e->atual], 409);
} catch (InvalidArgumentException $e) {
  ocResponder(['ok' => false, 'erro' => $e->getMessage()], 400);
} catch (PDOException $e) {
  // PDOException também é RuntimeException: sem este desvio a mensagem crua do banco iria para a tela
  ocResponder(['ok' => false, 'erro' => 'O banco de fichas não respondeu agora. Tente de novo em instantes.'], 503);
} catch (RuntimeException $e) {
  ocResponder(['ok' => false, 'erro' => $e->getMessage()], 409);
} catch (Throwable $e) {
  ocResponder(['ok' => false, 'erro' => 'Não deu para concluir agora. Tente de novo.'], 500);
}

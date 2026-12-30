<?php
/**
 * API pública da página /pedidos (sem senha). Enviar um pedido, ver um pedido pelo link (token), ligar o aviso no aparelho, pedir urgência (com justificativa) e
 * responder quando o marketing pede mais informação. Gravação por POST com JSON e o cabeçalho X-Requested-With: fetch
 * (formulário de outro site não consegue mandar esse cabeçalho). Robôs: campo escondido, tempo mínimo de preenchimento e
 * limite de pedidos por endereço (ver _pedidos.php). A lista e o andamento ficam no /calendario, com senha.
 * "lembretes" é chamado de hora em hora pelo cron do cPanel: manda ao Hiago os avisos de prazo que faltam (a partir das 8h, uma vez cada)
 * e, a cada um, o lembrete do dia com os posts aprovados que falta publicar.
 * Não mostra nada e repetir não faz mal, por isso não pede o cabeçalho.
 */
declare(strict_types=1);

require __DIR__ . '/_pedidos.php';
require __DIR__ . '/_calendario_push.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');

function osResponder(array $d, int $http = 200): void {
  http_response_code($http);
  echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}

$acao = (string) ($_GET['acao'] ?? '');
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($acao, ['ver', 'enviar', 'complementar', 'avisar', 'urgencia', 'lembretes'], true)) osResponder(['ok' => false, 'erro' => 'Ação desconhecida.'], 404);
if ($acao === 'ver' && $metodo !== 'GET') osResponder(['ok' => false, 'erro' => 'Método não permitido.'], 405);
if ($acao !== 'ver' && $acao !== 'lembretes') {
  if ($metodo !== 'POST') osResponder(['ok' => false, 'erro' => 'Método não permitido.'], 405);
  if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'fetch') osResponder(['ok' => false, 'erro' => 'Pedido não permitido.'], 403);
}
$in = [];
$multipart = stripos((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data') === 0;
if ($metodo === 'POST' && $multipart) {
  // envio com anexos: os campos vêm em "dados" (JSON) e os arquivos em arquivos[]
  if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) osResponder(['ok' => false, 'erro' => 'Os arquivos passam do tamanho que o servidor aceita. Mande o link do Drive no campo de referências.'], 413);
  $in = json_decode(substr((string) ($_POST['dados'] ?? ''), 0, 64000), true);
  if (!is_array($in)) $in = [];
} elseif ($metodo === 'POST') {
  $bruto = (string) file_get_contents('php://input', false, null, 0, 64000);
  $in = json_decode($bruto, true);
  if (!is_array($in)) $in = [];
}

try {
  calSemListas($in, ['inscricao']);
  $db = calBancoPadrao();
  switch ($acao) {
    case 'lembretes':
      osEnviarLembretes($db);
      pushEnviarLembretesPublicar($db);
      // o mesmo relógio manda os avisos do Painel Geral; uma falha lá não atrapalha os pedidos
      try { require_once __DIR__ . '/_autoavaliacao.php'; aaPushEnviar(); } catch (Throwable $e) { error_log('painelgeral push: ' . $e->getMessage()); }
      osResponder(['ok' => true]);
    case 'ver':
      osEnviarLembretes($db, true);
      osResponder(['ok' => true, 'pedido' => osPublico($db, osPorToken($db, (string) ($_GET['os'] ?? '')))]);
    case 'enviar':
      // robô: preencheu o campo escondido ou mandou rápido demais. Responde "ok" sem gravar, para não ensinar o robô.
      if (trim((string) ($in['site'] ?? '')) !== '' || (int) ($in['tempo'] ?? 0) < 2500) osResponder(['ok' => true, 'numero' => '—', 'link' => '?']);
      $anexos = $multipart && $acao === 'enviar' ? osArquivosDoEnvio($_FILES) : [];
      if ($anexos && empty(osServico((string) ($in['servico'] ?? ''))['arquivos'])) throw new CalErro('Esta área não recebe arquivos. Mande o link no campo de referências.', 422);
      osConferirVolume($db, $anexos);
      $p = osCriar($db, null, $in, osIp());
      osGuardarArquivos($db, (int) $p['id'], $anexos);
      pushDepoisDeResponder($db, osMensagem(null, 'criou', $p));
      osResponder(['ok' => true, 'numero' => $p['numero'], 'link' => '?os=' . $p['token']]); // relativo: vale em pedidos.contabilempresarial.com.br/ e em /pedidos
    case 'avisar':
      osInscreverAviso($db, (string) ($in['os'] ?? ''), is_array($in['inscricao'] ?? null) ? $in['inscricao'] : []);
      osResponder(['ok' => true]);
    case 'urgencia':
      $p = osPedirUrgencia($db, (string) ($in['os'] ?? ''), (string) ($in['motivo'] ?? ''));
      pushDepoisDeResponder($db, osMensagem(null, 'urgencia', $p));
      osResponder(['ok' => true, 'pedido' => osPublico($db, $p)]);
    case 'complementar':
      $p = osComplementar($db, (string) ($in['os'] ?? ''), (string) ($in['texto'] ?? ''));
      pushDepoisDeResponder($db, osMensagem(null, 'complemento', $p, $in));
      osResponder(['ok' => true, 'pedido' => osPublico($db, $p)]);
  }
} catch (CalErro $e) {
  osResponder(['ok' => false, 'erro' => $e->getMessage()], $e->http);
} catch (Throwable $e) {
  error_log('pedidos: ' . $e->getMessage());
  osResponder(['ok' => false, 'erro' => 'Erro no servidor. Tente de novo.'], 500);
}

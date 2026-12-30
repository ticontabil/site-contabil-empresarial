<?php
/**
 * API do calendário de posts (/calendario). Só responde a quem entrou com senha (cookie assinado).
 * Leitura por GET (eu, listar, historico, exportar); gravação por POST com JSON e o cabeçalho X-Requested-With: fetch
 * (um site de fora não consegue mandar esse cabeçalho). Quem pode o quê é decidido em _calendario.php.
 */
declare(strict_types=1);

require __DIR__ . '/_calendario.php';
require __DIR__ . '/_calendario_previa.php';
require __DIR__ . '/_calendario_push.php';
require __DIR__ . '/_pedidos.php';
require __DIR__ . '/_calendario_notas.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');

function calResponder(array $d, int $http = 200): void {
  http_response_code($http);
  echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}

$papel = calPapelAtual();
if ($papel === null) calResponder(['ok' => false, 'erro' => 'Entre com a senha.'], 401);

$acao = (string) ($_GET['acao'] ?? '');
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$leituras = ['eu', 'listar', 'historico', 'exportar', 'programas', 'previa', 'push_chave', 'notas_listar', 'os_listar', 'os_historico', 'os_arquivo', 'os_exportar'];
$gravacoes = ['criar', 'criar_lote', 'editar', 'etapa', 'etapa_lote', 'apagar', 'duplicar', 'comentar', 'lido', 'nota_criar', 'nota_salvar', 'nota_apagar', 'programa_salvar', 'programas_copiar', 'visto', 'push_inscrever', 'push_cancelar', 'os_criar', 'os_acao', 'os_apagar', 'sair'];
if (!in_array($acao, array_merge($leituras, $gravacoes), true)) calResponder(['ok' => false, 'erro' => 'Ação desconhecida.'], 404);
if (in_array($acao, $leituras, true) && $metodo !== 'GET') calResponder(['ok' => false, 'erro' => 'Método não permitido.'], 405);
if (in_array($acao, $gravacoes, true)) {
  if ($metodo !== 'POST') calResponder(['ok' => false, 'erro' => 'Método não permitido.'], 405);
  if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'fetch') calResponder(['ok' => false, 'erro' => 'Pedido não permitido.'], 403);
}
$in = [];
if ($metodo === 'POST') {
  $in = json_decode((string) file_get_contents('php://input'), true);
  if (!is_array($in)) $in = [];
  try { calSemListas($in, ['posts', 'itens', 'keys']); } catch (CalErro $e) { calResponder(['ok' => false, 'erro' => $e->getMessage()], $e->http); }
}
$id = (int) ($in['id'] ?? $_GET['id'] ?? 0);
$versao = (int) ($in['versao'] ?? 0);

try {
  if ($acao === 'sair') { calSair(); calResponder(['ok' => true]); }
  $db = calBancoPadrao();
  switch ($acao) {
    case 'eu': calResponder(['ok' => true, 'papel' => $papel, 'nome' => CAL_NOMES[$papel], 'visto' => calVisto($db, $papel)]);
    case 'visto': calResponder(['ok' => true, 'visto' => calMarcarVisto($db, $papel)]);
    case 'push_chave': calResponder(['ok' => true, 'chave' => pushChaves()['publica']]);
    case 'push_inscrever': pushInscrever($db, $papel, $in); calResponder(['ok' => true]);
    case 'push_cancelar': pushCancelar($db, $papel, (string) ($in['endpoint'] ?? '')); calResponder(['ok' => true]);
    case 'criar_lote':
      $posts = calCriarLote($db, $papel, $in['posts'] ?? null, !empty($in['enviar']));
      if (!empty($in['enviar'])) pushDepoisDeResponder($db, pushMensagemEtapa($papel, 'para_aprovar', $posts));
      calResponder(['ok' => true, 'posts' => $posts]);
    case 'etapa_lote':
      $para = (string) ($in['para'] ?? ''); $motivo = (string) ($in['motivo'] ?? '');
      $posts = calMudarEtapaLote($db, $papel, $in['itens'] ?? null, $para, $motivo);
      pushDepoisDeResponder($db, pushMensagemEtapa($papel, $para, $posts, $motivo));
      calResponder(['ok' => true, 'posts' => $posts]);
    case 'listar': calResponder(['ok' => true, 'posts' => calListar($db, $papel)]);
    case 'os_listar': osLimpezaDiaria($db); osEnviarLembretes($db, true); pushEnviarLembretesPublicar($db, true); calResponder(['ok' => true, 'pedidos' => osListar($db, $papel), 'servicos' => OS_SERVICOS, 'projetos' => OS_PROJETOS]);
    case 'os_arquivo':
      $a = osArquivo($db, $papel, $id);
      header('Content-Type: ' . ($a['imagem'] ? $a['tipo'] : 'application/octet-stream'));
      header('Content-Disposition: ' . ($a['imagem'] ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode($a['nome']));
      header('Content-Length: ' . filesize($a['caminho']));
      header("Content-Security-Policy: sandbox; default-src 'none'; img-src 'self'");
      header('Cache-Control: private, max-age=0');
      readfile($a['caminho']);
      exit;
    case 'os_exportar':
      if ($papel !== 'master') throw new CalErro('Só o master baixa as O.S.', 403);
      header('Content-Disposition: attachment; filename="os-marketing-' . agoraBrasilia()->format('Y-m-d') . '.json"');
      calResponder(['ok' => true] + osExportar($db));
    case 'os_historico': calResponder(['ok' => true, 'eventos' => osHistorico($db, $papel, $id)]);
    case 'os_criar':
      $os = osCriar($db, $papel, $in);
      pushDepoisDeResponder($db, osMensagem($papel, 'criou', $os));
      calResponder(['ok' => true, 'pedido' => $os]);
    case 'os_apagar':
      osApagar($db, $papel, $id, $versao);
      calResponder(['ok' => true]);
    case 'os_acao':
      $passo = (string) ($in['passo'] ?? '');
      $antes = osPedido($db, $id);
      $os = osAcao($db, $papel, $id, $versao, $passo, $in);
      pushDepoisDeResponder($db, osMensagem($papel, $passo, $os, $in));
      osAvisarQuemPediuDepois($db, osMensagemQuemPediu($passo, $os, $antes));
      calResponder(['ok' => true, 'pedido' => $os]);
    case 'historico': calPostDe($db, $papel, $id); calResponder(['ok' => true, 'eventos' => calHistorico($db, $id)]);
    case 'exportar':
      if ($papel !== 'master') throw new CalErro('Só o master baixa a cópia.', 403);
      header('Content-Disposition: attachment; filename="calendario-copia-' . date('Y-m-d') . '.json"');
      calResponder(['ok' => true] + calExportar($db));
    case 'previa':
      calResponder(['ok' => true, 'previa' => calPreviaBuscar((string) ($_GET['url'] ?? ''))]);
    case 'programas':
      $mes = calMes((string) ($_GET['mes'] ?? ''));
      calResponder(['ok' => true, 'mes' => $mes, 'itens' => calListarProgramas($db, $mes)]);
    case 'programa_salvar':
      calResponder(['ok' => true, 'programa' => calSalvarPrograma($db, $papel, (string) ($in['mes'] ?? ''), (int) ($in['dia'] ?? 0), $versao, $in)]);
    case 'programas_copiar':
      calResponder(['ok' => true, 'itens' => calCopiarProgramas($db, $papel, (string) ($in['de'] ?? ''), (string) ($in['para'] ?? ''))]);
    case 'criar': calResponder(['ok' => true, 'post' => calCriar($db, $papel, $in)]);
    case 'editar':
      $obsAntes = (string) (calPostDe($db, $papel, $id)['obs'] ?? '');
      $post = calEditar($db, $papel, $id, $versao, $in);
      if ((string) $post['obs'] !== $obsAntes) pushDepoisDeResponder($db, pushMensagemObs($papel, $post, (string) $post['obs'], 'obs'));
      calResponder(['ok' => true, 'post' => $post]);
    case 'etapa':
      $para = (string) ($in['para'] ?? ''); $motivo = (string) ($in['motivo'] ?? '');
      $de = (string) calPostDe($db, $papel, $id)['estado'];
      $post = calMudarEtapa($db, $papel, $id, $versao, $para, $motivo);
      pushDepoisDeResponder($db, pushMensagemEtapa($papel, $para, [$post], $motivo, $de));
      calResponder(['ok' => true, 'post' => $post]);
    case 'apagar': calApagar($db, $papel, $id, $versao); calResponder(['ok' => true]);
    case 'duplicar': calResponder(['ok' => true, 'post' => calDuplicar($db, $papel, $id, (string) ($in['rede'] ?? ''))]);
    case 'comentar':
      $comentario = calComentar($db, $papel, $id, (string) ($in['texto'] ?? ''));
      pushDepoisDeResponder($db, pushMensagemObs($papel, calPostDe($db, $papel, $id), $comentario['texto'], 'comentario'));
      calResponder(['ok' => true, 'comentario' => $comentario]);
    case 'lido': calResponder(['ok' => true, 'lido' => calMarcarLido($db, $papel, $id)]);
    case 'notas_listar': calResponder(['ok' => true, 'notas' => notaListar($db, $papel)]);
    case 'nota_criar': calResponder(['ok' => true, 'nota' => notaCriar($db, $papel, $in)]);
    case 'nota_salvar': calResponder(['ok' => true, 'nota' => notaSalvar($db, $papel, $id, $in)]);
    case 'nota_apagar': notaApagar($db, $papel, $id); calResponder(['ok' => true]);
  }
} catch (CalErro $e) {
  calResponder(['ok' => false, 'erro' => $e->getMessage()], $e->http);
} catch (Throwable $e) {
  error_log('calendario: ' . $e->getMessage());
  calResponder(['ok' => false, 'erro' => 'Erro no servidor. Tente de novo.'], 500);
}

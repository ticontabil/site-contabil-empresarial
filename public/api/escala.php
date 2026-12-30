<?php
/**
 * API da escala de trabalho. Só responde a quem entrou pelo escala-portao.php (cookie de sessão).
 * Leitura por GET (eu, itens, historico, acessos); gravação por POST com JSON e o cabeçalho X-Requested-With: fetch
 * (um site de fora não consegue mandar esse cabeçalho). Quem vê e pode o quê é decidido em _escala.php.
 * A tela manda em X-Escala-Quem o id de quem a abriu: se outra conta entrou neste navegador, nada é lido nem gravado.
 * Com sessão, toda resposta (também as de erro) traz "versao", que muda quando sobe uma página nova.
 */
declare(strict_types=1);

require __DIR__ . '/_escala.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');

$versao = null; // só com sessão
function escResponder(array $d, int $http = 200): void {
  global $versao;
  if ($versao !== null) $d['versao'] = $versao;
  http_response_code($http);
  echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
  exit;
}

/** Corpo em JSON, com limite de tamanho antes de ler tudo. */
function escCorpo(int $max): array {
  $grande = new EscErro('É informação demais para gravar de uma vez.', 413);
  if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > $max) throw $grande;
  $t = (string) file_get_contents('php://input', false, null, 0, $max + 1);
  if (strlen($t) > $max) throw $grande;
  $in = json_decode($t, true, 12);
  if (!is_array($in)) throw new EscErro('Dados inválidos. Atualize a página.', 422);
  return $in;
}

try {
  $db = escBanco();
  $u = escUsuarioAtual($db);
  if ($u === null) escResponder(['ok' => false, 'erro' => 'Entre com a sua senha.'], 401);
  $versao = escVersao($db);
  $quem = $_SERVER['HTTP_X_ESCALA_QUEM'] ?? null; // página antiga aberta não manda
  if ($quem !== null && $quem !== (string) $u['id']) escResponder(['ok' => false, 'trocou' => true, 'erro' => 'Outra conta entrou neste navegador. Atualize a página.'], 409);

  $acao = is_string($_GET['acao'] ?? null) ? $_GET['acao'] : '';
  $leitura = in_array($acao, ['eu', 'itens', 'historico', 'acessos'], true);
  $gravacao = in_array($acao, ['gravar', 'semear', 'sair', 'historico_visto', 'acesso_criar', 'acesso_codigo', 'acesso_mudar'], true);
  if (!$leitura && !$gravacao) escResponder(['ok' => false, 'erro' => 'Ação desconhecida.'], 404);
  if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== ($leitura ? 'GET' : 'POST')) escResponder(['ok' => false, 'erro' => 'Método não permitido.'], 405);
  if ($gravacao && ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'fetch') escResponder(['ok' => false, 'erro' => 'Pedido não permitido.'], 403);

  switch ($acao) {
    case 'eu': escResponder(['ok' => true, 'eu' => escUsuarioSaida($u), 'vazio' => escVazio($db)] + escVisto($db, $u));
    case 'itens': escResponder(['ok' => true] + escItens($db, $u, is_string($_GET['desde'] ?? null) ? (int) $_GET['desde'] : 0));
    case 'historico': escResponder(['ok' => true] + escHistorico($db, $u, $_GET));
    case 'acessos': escResponder(['ok' => true, 'acessos' => escAcessos($db, $u)]);
    case 'gravar':
      $in = escCorpo(ESC_CORPO_MAX);
      escResponder(['ok' => true] + escGravar($db, $u, $in['base'] ?? null, $in['ops'] ?? null, $in['msg'] ?? '', $in['efeitos'] ?? null));
    case 'semear':
      if ($u['papel'] === 'gestor') throw new EscErro('Sem permissão.', 403);
      escResponder(['ok' => true] + escSemear($db, $u, escCorpo(ESC_CORPO_SEMEAR)['itens'] ?? null));
    case 'historico_visto': escResponder(['ok' => true] + escMarcarVisto($db, $u, escCorpo(65536)['id'] ?? null));
    case 'acesso_criar': escSoMaster($u); escResponder(['ok' => true] + escAcessoCriar($db, $u, escCorpo(65536)));
    case 'acesso_codigo': escSoMaster($u); escResponder(['ok' => true] + escAcessoCodigo($db, $u, escCorpo(65536)['id'] ?? null));
    case 'acesso_mudar': escSoMaster($u); escResponder(['ok' => true, 'acesso' => escAcessoMudar($db, $u, escCorpo(65536))]);
    case 'sair': escSair($db); escResponder(['ok' => true]);
  }
} catch (EscErro $e) {
  escResponder(['ok' => false, 'erro' => $e->getMessage()] + $e->extra, $e->http);
} catch (Throwable $e) {
  error_log('escala: ' . $e->getMessage());
  escResponder(['ok' => false, 'erro' => 'Erro no servidor. Tente de novo.'], 500);
}

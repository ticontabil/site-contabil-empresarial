<?php
// Testes dos alertas de observação do calendário (comentário ou campo "Observações" escrito pelo outro): php tests/calendario/avisos.php
declare(strict_types=1);
require __DIR__ . '/../../public/api/_calendario.php';
require __DIR__ . '/../../public/api/_calendario_push.php';

$falhas = 0; $total = 0;
function ok(bool $c, string $msg): void { global $falhas, $total; $total++; if (!$c) { $falhas++; echo "FALHOU: $msg\n"; } }
function erro(callable $f, int $http, string $msg): void {
  try { $f(); ok(false, "$msg (nao deu erro)"); }
  catch (CalErro $e) { ok($e->http === $http, "$msg (esperava $http, veio {$e->http}: {$e->getMessage()})"); }
}
function novoPost(PDO $db, string $papel = 'equipe', array $extra = []): array {
  return calCriar($db, $papel, $extra + ['titulo' => 'Post teste', 'rede' => 'instagram', 'formato' => 'Reels', 'data' => '2026-12-20']);
}
/** novidades de observação do ponto de vista de um papel: id do post => quantas */
function novas(PDO $db, string $papel): array {
  $r = [];
  foreach (calListar($db, $papel) as $p) if ($p['obs_novo'] > 0) $r[$p['id']] = $p['obs_novo'];
  return $r;
}
function limparPiso(PDO $db): void { $db->exec("UPDATE migracoes SET em = 0 WHERE nome = 'obs-avisos'"); }

$db = calBanco(':memory:');
limparPiso($db);

// ---- sem novidade no começo
$a = novoPost($db);
ok(novas($db, 'master') === [] && novas($db, 'equipe') === [], 'post novo, sem observação: ninguém tem aviso');
ok(array_key_exists('obs_novo', calListar($db, 'equipe')[0]), 'a lista traz obs_novo em cada post');

// ---- comentário do outro avisa; o próprio não
calComentar($db, 'master', $a['id'], 'Troque a primeira frase');
ok(novas($db, 'equipe') === [$a['id'] => 1], 'a Yasmin é avisada do comentário do Hiago');
ok(novas($db, 'master') === [], 'quem escreveu não é avisado do que escreveu');
calComentar($db, 'master', $a['id'], 'E a hora também');
ok(novas($db, 'equipe') === [$a['id'] => 2], 'dois comentários novos contam dois');

// ---- abrir o post (marcar como lido) zera só para quem leu
$t = calMarcarLido($db, 'equipe', $a['id']);
ok($t > 0 && novas($db, 'equipe') === [], 'depois de ler, o aviso some');
ok(novas($db, 'master') === [], 'ler não mexe no aviso do outro');
calComentar($db, 'equipe', $a['id'], 'Ajustado!');
ok(novas($db, 'master') === [$a['id'] => 1], 'o Hiago é avisado da resposta da Yasmin');
ok(novas($db, 'equipe') === [], 'a Yasmin não é avisada da própria resposta');

// ---- campo Observações escrito pelo outro
$b = novoPost($db, 'equipe');
$b2 = calEditar($db, 'equipe', $b['id'], $b['versao'], ['obs' => 'Usar a foto da equipe']);
ok(!isset(novas($db, 'equipe')[$b['id']]), 'quem editou as observações não é avisado');
ok((novas($db, 'master')[$b['id']] ?? 0) === 1, 'o Hiago é avisado de observação escrita pela Yasmin');
calMarcarLido($db, 'master', $b['id']);
ok(!isset(novas($db, 'master')[$b['id']]), 'o Hiago lê e o aviso some');
$b3 = calEditar($db, 'master', $b['id'], $b2['versao'], ['legenda' => 'Só a legenda mudou']);
ok(!isset(novas($db, 'equipe')[$b['id']]), 'mudar outro campo não é observação, não avisa');
$b4 = calEditar($db, 'master', $b['id'], $b3['versao'], ['obs' => 'Foto aprovada, pode seguir']);
ok((novas($db, 'equipe')[$b['id']] ?? 0) === 1, 'a Yasmin é avisada de observação escrita pelo Hiago');
$b5 = calEditar($db, 'master', $b['id'], $b4['versao'], ['obs' => '']);
ok((novas($db, 'equipe')[$b['id']] ?? 0) === 1, 'apagar a observação não cria aviso novo (continua o que já havia)');

// ---- posts do Hiago não aparecem para a Yasmin
$h = novoPost($db, 'master', ['titulo' => 'Do Hiago']);
calComentar($db, 'master', $h['id'], 'Anotação minha');
ok(!isset(novas($db, 'equipe')[$h['id']]), 'a Yasmin não recebe aviso de post que não vê');

// ---- texto do último aviso vai junto, para a lista do sino
$z = novoPost($db, 'equipe', ['titulo' => 'Para o texto']);
calComentar($db, 'master', $z['id'], 'Primeiro recado');
calComentar($db, 'master', $z['id'], 'Segundo recado');
$lz = array_values(array_filter(calListar($db, 'equipe'), fn($p) => $p['id'] === $z['id']))[0];
ok($lz['obs_novo'] === 2 && $lz['obs_novo_texto'] === 'Segundo recado', 'a lista traz o texto do aviso mais recente (obs_novo_texto)');

// ---- piso: o que já existia antes do recurso não vira aviso
$db2 = calBanco(':memory:');
$velho = novoPost($db2); calComentar($db2, 'master', $velho['id'], 'Comentário antigo');
$db2->exec("UPDATE comentarios SET ts = ts - 100"); // anterior à ativação do recurso
$db2->exec("UPDATE migracoes SET em = em + 50 WHERE nome = 'obs-avisos'");
ok(novas($db2, 'equipe') === [], 'comentário de antes do recurso não vira aviso');

// ---- marcar como lido: regras
erro(fn() => calMarcarLido($db, 'equipe', 99999), 404, 'marcar lido de post que não existe');
erro(fn() => calMarcarLido($db, 'equipe', $h['id']), 404, 'a Yasmin não marca lido post do Hiago (não existe para ela)');
erro(fn() => calMarcarLido($db, 'estranho', $a['id']), 403, 'papel desconhecido');

// ---- mensagem de push
$m = pushMensagemObs('master', ['titulo' => 'Reels de natal'] + $a, 'Troque a primeira frase do vídeo, por favor', 'comentario');
ok($m !== null && $m['destino'] === 'equipe', 'push: comentário do Hiago vai para a Yasmin');
ok(strpos($m['msg']['titulo'], 'Hiago') !== false && strpos($m['msg']['titulo'], 'Reels de natal') !== false, 'push: título diz quem e qual post');
ok(strpos($m['msg']['corpo'], 'Troque a primeira frase') !== false, 'push: corpo mostra o começo do texto');
ok(strpos($m['msg']['url'], '?post=' . $a['id']) !== false, 'push: toque abre o post');
$m = pushMensagemObs('equipe', $a, str_repeat('palavra ', 60), 'obs');
ok($m['destino'] === 'master' && mb_strlen($m['msg']['corpo'], 'UTF-8') <= 140, 'push: da Yasmin para o Hiago, texto longo é cortado');
ok(pushMensagemObs('master', ['criado_por' => 'master'] + $a, 'x', 'comentario') === null, 'push: a Yasmin não é avisada de post do Hiago');
ok(pushMensagemObs('master', $a, '   ', 'obs') === null, 'push: texto vazio não avisa');

echo $falhas === 0 ? "OK ($total verificacoes)\n" : "$falhas FALHA(S) de $total\n";
exit($falhas === 0 ? 0 : 1);

<?php
// Testes do lembrete de publicar e do "Corrigir" da Yasmin: php tests/calendario/publicar.php
declare(strict_types=1);
require __DIR__ . '/../../public/api/_calendario.php';
require __DIR__ . '/../../public/api/_calendario_push.php';

$falhas = 0; $total = 0;
function ok(bool $c, string $msg): void { global $falhas, $total; $total++; if (!$c) { $falhas++; echo "FALHOU: $msg\n"; } }
function erro(callable $f, int $http, string $msg): void {
  try { $f(); ok(false, "$msg (nao deu erro)"); }
  catch (CalErro $e) { ok($e->http === $http, "$msg (esperava $http, veio {$e->http}: {$e->getMessage()})"); }
}
function post(PDO $db, string $papel, string $titulo, string $data, string $estado = 'aprovado', array $extra = []): array {
  $p = calCriar($db, $papel, $extra + ['titulo' => $titulo, 'rede' => 'instagram', 'formato' => 'Reels', 'data' => $data]);
  if ($estado !== 'rascunho') $p = calMudarEtapa($db, 'master', $p['id'], $p['versao'], $estado === 'publicado' ? 'aprovado' : $estado);
  return $estado === 'publicado' ? calMudarEtapa($db, 'master', $p['id'], $p['versao'], 'publicado') : $p;
}
$hora = function (string $t): int { return (new DateTime($t, new DateTimeZone('America/Sao_Paulo')))->getTimestamp(); };
$por = function (array $avisos): array { $r = []; foreach ($avisos as $a) $r[$a['destino']] = $a['msg']; return $r; };

// ---------- lembrete de publicar ----------
$db = calBanco(':memory:');
ok(pushLembretesPublicar($db, $hora('2027-01-05 09:00')) === [], 'sem post aprovado não avisa ninguém');
$h1 = post($db, 'equipe', 'Dica de MEI', '2027-01-05', 'aprovado', ['hora' => '10:30']);
post($db, 'equipe', 'Rascunho de hoje', '2027-01-05', 'rascunho');
post($db, 'equipe', 'Já publicado', '2027-01-05', 'publicado');
post($db, 'equipe', 'De amanhã', '2027-01-06');
ok(pushLembretesPublicar($db, $hora('2027-01-05 07:59')) === [], 'antes das 8h não avisa');
$l = $por(pushLembretesPublicar($db, $hora('2027-01-05 08:05')));
ok(array_keys($l) === ['equipe'], 'só quem tem o que publicar recebe');
ok($l['equipe']['titulo'] === 'Publicar hoje: Dica de MEI' && $l['equipe']['corpo'] === 'às 10:30 · Reels', 'um post hoje: título, hora e formato (' . json_encode($l, JSON_UNESCAPED_UNICODE) . ')');
ok(substr($l['equipe']['url'], -strlen('?post=' . $h1['id'])) === '?post=' . $h1['id'], 'um post só: o toque abre o post');
ok(pushLembretesPublicar($db, $hora('2027-01-05 15:00')) === [], 'um lembrete por dia, não repete');
$l = $por(pushLembretesPublicar($db, $hora('2027-01-06 08:00')));
ok($l['equipe']['titulo'] === 'Publicar hoje: De amanhã' && $l['equipe']['corpo'] === 'Reels · e mais 1 atrasado', 'no dia seguinte junta o de hoje e o atrasado (' . $l['equipe']['corpo'] . ')');
ok(strpos($l['equipe']['url'], '?avisos=1') !== false, 'mais de um: o toque abre os avisos');
$l = $por(pushLembretesPublicar($db, $hora('2027-01-07 08:00')));
ok($l['equipe']['titulo'] === '2 posts atrasados', 'só atrasados: diz quantos');
ok(pushLembretesPublicar($db, $hora('2027-01-20 08:00')) === [], 'esquecido há mais de uma semana não vira lembrete todo dia');

// cada um recebe só o que criou: a Yasmin não fica sabendo dos posts do Hiago
$db = calBanco(':memory:');
post($db, 'master', 'Segredo do Hiago', '2027-01-05');
post($db, 'equipe', 'Post da Yasmin A', '2027-01-05'); post($db, 'equipe', 'Post da Yasmin B', '2027-01-05');
$l = $por(pushLembretesPublicar($db, $hora('2027-01-05 08:00')));
ok($l['master']['titulo'] === 'Publicar hoje: Segredo do Hiago', 'o Hiago é lembrado dos posts dele');
ok($l['equipe']['titulo'] === 'Publicar hoje: 2 posts' && $l['equipe']['corpo'] === 'Post da Yasmin A, Post da Yasmin B', 'a Yasmin é lembrada dos dela');
ok(strpos(json_encode($l['equipe'], JSON_UNESCAPED_UNICODE), 'Segredo') === false, 'o lembrete da Yasmin não cita post do Hiago');
$db = calBanco(':memory:'); $p = post($db, 'equipe', 'Apagado', '2027-01-05'); calApagar($db, 'master', $p['id'], $p['versao']);
ok(pushLembretesPublicar($db, $hora('2027-01-05 08:00')) === [], 'post apagado não vira lembrete');
ok(pushEnviarLembretesPublicar($db) === 0, 'enviar sem nada pendente não dá erro');

// ---------- Corrigir: a Yasmin tira da aprovação um post já aprovado ----------
$db = calBanco(':memory:');
$p = post($db, 'equipe', 'Campanha IRPF', '2027-02-01');
erro(function () use ($db, $p) { calEditar($db, 'equipe', $p['id'], $p['versao'], ['copy' => 'novo']); }, 403, 'post aprovado continua travado para a Yasmin enquanto ela não clica em Corrigir');
$q = calMudarEtapa($db, 'equipe', $p['id'], $p['versao'], 'rascunho');
ok($q['estado'] === 'rascunho', 'Corrigir volta o post a rascunho');
$q = calEditar($db, 'equipe', $q['id'], $q['versao'], ['copy' => 'texto corrigido']);
ok($q['copy'] === 'texto corrigido', 'depois de Corrigir ela edita');
ok(calListar($db, 'master')[0]['corrigindo'] === true, 'a lista do Hiago mostra que ela está corrigindo');
$h = calHistorico($db, $p['id']); $et = array_values(array_filter($h, function ($e) { return $e['acao'] === 'etapa'; }));
ok(end($et)['usuario'] === 'equipe' && end($et)['detalhe']['de'] === 'aprovado', 'fica no histórico quem tirou da aprovação');
$q = calMudarEtapa($db, 'equipe', $q['id'], $q['versao'], 'para_aprovar');
ok(calListar($db, 'master')[0]['corrigindo'] === false, 'mandou de novo: deixa de aparecer como corrigindo');
erro(function () use ($db, $q) { calMudarEtapa($db, 'equipe', $q['id'], $q['versao'], 'aprovado'); }, 403, 'a Yasmin continua sem poder aprovar');
$pub = post($db, 'equipe', 'No ar', '2027-02-01', 'publicado');
erro(function () use ($db, $pub) { calMudarEtapa($db, 'equipe', $pub['id'], $pub['versao'], 'rascunho'); }, 403, 'publicado continua travado para ela');
$doH = post($db, 'master', 'Do Hiago', '2027-02-01');
erro(function () use ($db, $doH) { calMudarEtapa($db, 'equipe', $doH['id'], $doH['versao'], 'rascunho'); }, 404, 'ela não mexe em post do Hiago');
$r = calCriar($db, 'equipe', ['titulo' => 'Só rascunho', 'rede' => 'instagram', 'formato' => 'Feed', 'data' => '2027-02-02']);
foreach (calListar($db, 'master') as $x) if ($x['id'] === $r['id']) ok($x['corrigindo'] === false, 'rascunho comum não aparece como corrigindo');
$m = pushMensagemEtapa('equipe', 'rascunho', [$p], '', 'aprovado');
ok($m['destino'] === 'master' && $m['msg']['titulo'] === 'Yasmin vai corrigir: Campanha IRPF', 'o Hiago é avisado');
ok(pushMensagemEtapa('equipe', 'rascunho', [$p], '', 'para_aprovar') === null, 'retirar antes de aprovar continua sem aviso');
ok(pushMensagemEtapa('master', 'rascunho', [$p], '', 'aprovado') === null, 'o Hiago reabrir não avisa ele mesmo');

echo $falhas ? "publicar: $falhas FALHA(S) de $total\n" : "publicar: OK ($total verificacoes)\n";
exit($falhas ? 1 : 0);

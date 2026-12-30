<?php
// php tests/autoavaliacao/regras.php  (banco temporário, gente fictícia)
declare(strict_types=1);
$dir = sys_get_temp_dir() . '/aa-' . bin2hex(random_bytes(4)); mkdir($dir);
putenv("AUTOAVALIACAO_TESTE=$dir"); putenv('AUTOAVALIACAO_HOJE=2027-01-10');
require __DIR__ . '/../../public/api/_autoavaliacao.php';
$n = 0; $f = 0;
function ok($c, string $m): void { global $n, $f; $n++; if (!$c) { $f++; echo "FALHOU: $m\n"; } }
function erro(callable $x, string $classe, string $m): void { try { $x(); ok(false, "$m (não deu erro)"); } catch (Throwable $e) { ok($e instanceof $classe, "$m: " . get_class($e) . ' ' . $e->getMessage()); } }

$ana = aaPessoaSalvar(['nome' => ' Ana  Teste ', 'cargo' => 'Recepção', 'setor' => 'Geral', 'whatsapp' => '(64) 99999-0000']);
$beto = aaPessoaSalvar(['nome' => 'Beto Teste', 'setor' => 'TI']);
ok($ana['nome'] === 'Ana Teste' && $ana['whatsapp'] === '64999990000', 'pessoa limpa');
erro(fn() => aaPessoaSalvar(['nome' => ' ']), 'InvalidArgumentException', 'nome vazio');
erro(fn() => aaPessoaSalvar(['nome' => 'X', 'whatsapp' => '123']), 'InvalidArgumentException', 'whatsapp curto');

$base = ['titulo' => 'Janeiro', 'prazo' => '2027-01-20', 'perguntas' => aaModelo(), 'pessoas' => [$ana['id'], $beto['id']]];
erro(fn() => aaRodadaCriar(['pessoas' => []] + $base), 'InvalidArgumentException', 'sem pessoas');
erro(fn() => aaRodadaCriar(['prazo' => '2027-02-31'] + $base), 'InvalidArgumentException', 'data impossível');
erro(fn() => aaRodadaCriar(['prazo' => '2027-01-09'] + $base), 'InvalidArgumentException', 'prazo no passado');
erro(fn() => aaRodadaCriar(['perguntas' => []] + $base), 'InvalidArgumentException', 'sem perguntas');
$r = aaRodadaCriar($base);
ok(count($r['envios']) === 2 && count($r['perguntas']) === 10, 'rodada com 2 pessoas e 10 perguntas');
$ea = $r['envios'][0]; $t = $ea['token'];
ok(preg_match('/^[a-f0-9]{32}$/', $t) === 1 && $t !== $r['envios'][1]['token'], 'códigos próprios');
ok($ea['estado'] === 'novo', 'começa sem abrir');
erro(fn() => aaIncluir($r['id'], $ana['id']), 'InvalidArgumentException', 'pessoa repetida');

$p = aaAbrir($t);
ok($p['nome'] === 'Ana' && aaRodada($r['id'])['envios'][0]['estado'] === 'aberto', 'abriu');
erro(fn() => aaAbrir(str_repeat('0', 32)), 'AaNaoAchei', 'código errado');
erro(fn() => aaAbrir('x'), 'AaNaoAchei', 'código malformado');

$resp = [];
foreach ($r['perguntas'] as $q) $resp[$q['id']] = $q['tipo'] === 'nota' ? 4 : ['m' => array_slice($q['opcoes'], 0, 1), 't' => "Linha 1\nLinha 2 <b>😀</b>"];
$q1 = $r['perguntas'][0]['id'];
aaResponder($t, [$q1 => 5, 'invasor' => 1], false);
ok(aaAbrir($t)['respostas'] === [$q1 => 5], 'rascunho volta, chave estranha some');
$fi = aaFicha($ea['id']);
ok($fi['estado'] === 'respondendo' && $fi['respostas'] === null, 'gestora não lê rascunho');
erro(fn() => aaRodadaSalvar($r['id'], ['perguntas' => [['tipo' => 'nota', 'texto' => 'Outra']]]), 'AaFechado', 'perguntas travadas');
ok(aaRodadaSalvar($r['id'], ['titulo' => 'Jan'])['titulo'] === 'Jan', 'título ainda muda');
erro(fn() => aaResponder($t, [$q1 => 5], true), 'InvalidArgumentException', 'envio incompleto');
erro(fn() => aaResponder($t, [$q1 => 6], false), 'InvalidArgumentException', 'nota 6');
erro(fn() => aaResponder($t, [$q1 => '5'], false), 'InvalidArgumentException', 'nota em texto');

aaFichaSalvar($ea['id'], ['anotacoes' => 'SEGREDO', 'notas' => [$q1 => 3], 'fortes' => 'Atenção', 'conversa_em' => '2027-01-14']);
aaResponder($t, $resp, true);
$fi = aaFicha($ea['id']);
$aberta = $r['perguntas'][6]['id'];
ok($fi['respostas'][$aberta]['t'] === "Linha 1\nLinha 2 <b>😀</b>", 'texto guardado igual');
ok($fi['anotacoes'] === 'SEGREDO' && $fi['notas'] === [$q1 => 3], 'anotações da gestora');
$j = json_encode(aaAbrir($t), JSON_UNESCAPED_UNICODE);
ok(strpos($j, 'SEGREDO') === false && strpos($j, 'Beto') === false && strpos($j, 'Atenção') === false && strpos($j, '"notas"') === false, 'nada privado no link');
erro(fn() => aaResponder($t, $resp, true), 'AaFechado', 'segundo envio');
erro(fn() => aaTirar($ea['id']), 'AaFechado', 'não tira quem respondeu');
aaFichaSalvar($ea['id'], ['desenvolver' => 'Prazos']);
ok(aaFicha($ea['id'])['anotacoes'] === 'SEGREDO', 'salvar um campo não apaga outro');
erro(fn() => aaFichaSalvar($ea['id'], ['notas' => ['zz' => 3]]), 'InvalidArgumentException', 'nota de pergunta inexistente');

$c = aaCombinadoSalvar(['envio_id' => $ea['id'], 'texto' => 'Organizar a agenda', 'prazo' => '2027-02-10']);
$c2 = aaCombinadoSalvar(['envio_id' => $ea['id'], 'texto' => 'Curso']);
aaCombinadoSalvar(['id' => $c2['id'], 'feito' => true]);
ok(aaFicha($ea['id'])['combinados'][1]['feito'] === true && aaFicha($ea['id'])['combinados'][1]['texto'] === 'Curso', 'combinado feito mantém o texto');

$r2 = aaRodadaCriar(['titulo' => 'Abril'] + $base);
$f2 = aaFicha($r2['envios'][0]['id']);
ok(count($f2['pendentes']) === 1 && $f2['pendentes'][0]['id'] === $c['id'], 'combinado aberto aparece na rodada seguinte');
ok($f2['anterior']['titulo'] === 'Jan' && $f2['anterior']['respostas'][$q1] === 4, 'rodada anterior');
ok(aaFicha($ea['id'])['anterior'] === null, 'primeira rodada não tem anterior');

aaReabrir($ea['id']);
ok(aaFicha($ea['id'])['respostas'] === null && aaAbrir($t)['respostas'][$q1] === 4, 'reabrir devolve o rascunho');
putenv('AUTOAVALIACAO_HOJE=2027-01-20'); ok(aaAbrir($t)['fechada'] === false, 'vale até o fim do dia do prazo');
putenv('AUTOAVALIACAO_HOJE=2027-01-21'); ok(aaAbrir($t)['fechada'] === true, 'prazo passou');
erro(fn() => aaResponder($t, $resp, true), 'AaFechado', 'envio fora do prazo');
aaRodadaSalvar($r['id'], ['prazo' => '2027-01-25']); ok(aaAbrir($t)['fechada'] === false, 'prazo ampliado');
aaRodadaSalvar($r['id'], ['encerrada' => true]); ok(aaAbrir($t)['fechada'] === true, 'encerrada à mão');
aaTirar($r2['envios'][1]['id']); ok(count(aaRodada($r2['id'])['envios']) === 1, 'tira quem não respondeu');

$_SERVER = ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => 'localhost:8795']; ok(aaLiberado(), 'local liberado');
$_SERVER['REMOTE_ADDR'] = '10.0.0.5'; ok(!aaLiberado(), 'outro aparelho bloqueado');
$_SERVER = ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => 'autoavaliacao.contabilempresarial.com.br']; ok(!aaLiberado(), 'endereço público bloqueado');
putenv('AUTOAVALIACAO_TESTE'); $_SERVER['HTTP_HOST'] = 'localhost'; ok(!aaLiberado(), 'sem a variável bloqueado');
echo ($n - $f) . "/$n\n"; exit($f ? 1 : 0);

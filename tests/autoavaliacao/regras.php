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

// ---------- central: aniversários, férias e anotações ----------
putenv('AUTOAVALIACAO_HOJE=2027-01-10');
ok(aaPessoaSalvar(['id' => $ana['id'], 'aniversario' => '29/02'])['aniversario'] === '02-29', 'aniversário em 29/02');
ok(aaPessoaSalvar(['id' => $ana['id'], 'cargo' => 'X'])['aniversario'] === '02-29', 'mudar o cargo mantém o aniversário');
ok(aaPessoaSalvar(['id' => $beto['id'], 'aniversario' => '5/1'])['aniversario'] === '01-05', 'dia e mês sem zero');
foreach (['31/04', '00/10', 'abc'] as $x) erro(fn() => aaPessoaSalvar(['id' => $beto['id'], 'aniversario' => $x]), 'InvalidArgumentException', "aniversário $x");
$fe = aaFeriasSalvar(['pessoa_id' => $ana['id'], 'inicio' => '2027-02-20', 'dias' => 20]);
ok($fe['fim'] === '2027-03-11' && $fe['confirmada'] === false, 'fim calculado, conta o primeiro dia');
erro(fn() => aaFeriasSalvar(['pessoa_id' => $ana['id'], 'inicio' => '2027-03-11', 'dias' => 5]), 'InvalidArgumentException', 'mesma pessoa, datas cruzadas');
ok(aaFeriasSalvar(['pessoa_id' => $ana['id'], 'inicio' => '2027-03-12', 'dias' => 5])['id'] > 0, 'período seguinte encostado');
ok(aaFeriasSalvar(['pessoa_id' => $beto['id'], 'inicio' => '2027-02-25', 'dias' => 10])['id'] > 0, 'outra pessoa nas mesmas datas é permitido');
ok(aaFeriasSalvar(['id' => $fe['id'], 'confirmada' => true])['fim'] === '2027-03-11', 'confirmar não muda as datas');
erro(fn() => aaFeriasSalvar(['id' => $fe['id'], 'inicio' => '2027-02-21']), 'InvalidArgumentException', 'mover para cima do outro período');
foreach ([0, 61, '10'] as $x) erro(fn() => aaFeriasSalvar(['pessoa_id' => $beto['id'], 'inicio' => '2027-06-01', 'dias' => $x]), 'InvalidArgumentException', 'dias inválidos');
erro(fn() => aaFeriasSalvar(['pessoa_id' => 999, 'inicio' => '2027-06-01', 'dias' => 10]), 'AaNaoAchei', 'férias de ninguém');
$an = aaAnotacaoSalvar(['texto' => "Comprar bolo <b>\n2ª linha", 'pessoa_id' => $ana['id'], 'dia' => '2027-02-28']);
ok($an['texto'] === "Comprar bolo <b>\n2ª linha" && $an['pessoa_id'] === $ana['id'] && !$an['feita'], 'anotação');
ok(aaAnotacaoSalvar(['id' => $an['id'], 'feita' => true])['dia'] === '2027-02-28', 'concluir mantém a data');
ok(aaAnotacaoSalvar(['id' => $an['id'], 'pessoa_id' => null, 'dia' => ''])['pessoa_id'] === null, 'tirar a pessoa');
erro(fn() => aaAnotacaoSalvar(['texto' => " \n "]), 'InvalidArgumentException', 'anotação vazia');
$ce = aaCentral(); ok(count($ce['ferias']) === 3 && count($ce['anotacoes']) === 1 && $ce['conversas'][0]['dia'] === '2027-01-14' && count($ce['prazos']) === 1, 'central junta tudo');
aaFeriasExcluir($fe['id']); aaAnotacaoExcluir($an['id']); $ce = aaCentral(); ok(count($ce['ferias']) === 2 && !$ce['anotacoes'], 'excluir');
$j = json_encode(aaAbrir($r2['envios'][0]['token'])); ok(strpos($j, 'ferias') === false && strpos($j, 'aniversario') === false, 'nada da central no link do colaborador');

// ---------- equipe do cadastro ----------
file_put_contents(getenv('AUTOAVALIACAO_TESTE') . '/colaboradores.json', json_encode([['nome' => 'Zé Foto', 'setor' => 'Fiscal', 'cargo' => 'X', 'foto' => 'ze-foto.webp']]));
$nq = count(aaPessoas()); aaSemear(); ok(count(aaPessoas()) === $nq, 'quem já tem equipe não recebe outra');
$ze = aaPessoaSalvar(['nome' => 'Zé Foto']); ok($ze['foto'] === 'ze-foto.webp', 'incluída à mão ganha a foto do cadastro'); aaPessoaSalvar(['id' => $ze['id'], 'ativo' => false]);
unlink(getenv('AUTOAVALIACAO_TESTE') . '/colaboradores.json');

// ---------- marcações e avisos ----------
$do = aaEventoSalvar(['tipo' => 'dayoff', 'pessoa_id' => $beto['id'], 'dia' => '2027-05-10', 'titulo' => 'ignorado', 'aviso_dias' => 3, 'aviso_hora' => '14:30']);
ok($do['titulo'] === '' && $do['aviso_dias'] === 3, 'day off');
erro(fn() => aaEventoSalvar(['tipo' => 'dayoff', 'dia' => '2027-05-11']), 'InvalidArgumentException', 'day off sem pessoa');
erro(fn() => aaEventoSalvar(['tipo' => 'dayoff', 'pessoa_id' => $beto['id'], 'dia' => '2027-05-10']), 'InvalidArgumentException', 'day off repetido');
erro(fn() => aaEventoSalvar(['tipo' => 'dayoff', 'pessoa_id' => $beto['id'], 'dia' => '2027-02-26']), 'InvalidArgumentException', 'day off nas férias');
erro(fn() => aaEventoSalvar(['tipo' => 'reuniao', 'dia' => '2027-05-11']), 'InvalidArgumentException', 'reunião sem nome');
erro(fn() => aaEventoSalvar(['tipo' => 'xx', 'titulo' => 'a', 'dia' => '2027-05-11']), 'InvalidArgumentException', 'tipo desconhecido');
$reu = aaEventoSalvar(['tipo' => 'reuniao', 'titulo' => 'Reunião geral', 'dia' => '2027-05-12', 'hora' => '09:00', 'aviso_dias' => -1]);
$av = fn(string $q) => array_values(array_filter(aaAvisos($q), fn($a) => in_array($a['tipo'], ['dayoff', 'evento'], true)));
ok(!$av('2027-05-07 14:29') && count($av('2027-05-07 14:30')) === 1, 'avisa na hora programada');
ok(count($av('2027-05-12 10:00')) === 1, 'sem aviso não avisa');
aaEventoSalvar(['id' => $reu['id'], 'aviso_dias' => null]); ok(count($av('2027-05-11 08:00')) === 2, 'volta ao padrão: 1 dia antes às 8h');
aaAvisoVisto([$av('2027-05-11 08:00')[0]['chave'], 'lixo']); ok(count($av('2027-05-11 08:00')) === 1, 'dispensado some');
aaEventoSalvar(['id' => $do['id'], 'dia' => '2027-05-13']); ok(count($av('2027-05-11 08:00')) === 2, 'mudou a data, avisa de novo');
ok(!$av('2027-05-25 08:00'), 'aviso velho some');
$ani = fn(string $q) => array_values(array_filter(aaAvisos($q), fn($a) => $a['tipo'] === 'aniversario'));
ok(($ani('2027-02-27 08:00')[0]['dia'] ?? '') === '2027-02-28' && ($ani('2028-02-28 08:00')[0]['dia'] ?? '') === '2028-02-29', 'aniversário 29/02');
aaAvisosPadraoSalvar(['aniversario' => ['dias' => 10, 'hora' => '09:00']]); ok(($ani('2027-12-26 09:00')[0]['dia'] ?? '') === '2028-01-05', 'aviso atravessa o ano');
erro(fn() => aaAvisosPadraoSalvar(['aniversario' => ['dias' => 91, 'hora' => '09:00']]), 'InvalidArgumentException', 'antecedência demais');
erro(fn() => aaAvisosPadraoSalvar(['ferias' => ['dias' => 1, 'hora' => '25:00']]), 'InvalidArgumentException', 'hora inválida');

// ---------- O.S. e aviso no aparelho ----------
erro(fn() => aaOsSalvar(['titulo' => ' ']), 'InvalidArgumentException', 'O.S. sem título');
$o1 = aaOsSalvar(['titulo' => 'Trocar lâmpada', 'pessoa_id' => $beto['id'], 'prazo' => '2027-08-20', 'urgente' => true]);
ok($o1['estado'] === 'aberta' && $o1['urgente'] && $o1['concluida_em'] === null, 'O.S. nova');
erro(fn() => aaOsSalvar(['id' => $o1['id'], 'estado' => 'xx']), 'InvalidArgumentException', 'situação inválida');
$so = fn(string $q) => array_values(array_filter(aaAvisos($q), fn($a) => $a['tipo'] === 'os'));
ok(!$so('2027-08-18 07:59') && count($so('2027-08-18 08:00')) === 1, 'avisa 2 dias antes');
ok(aaOsSalvar(['id' => $o1['id'], 'estado' => 'concluida'])['concluida_em'] !== null && !$so('2027-08-18 08:00'), 'concluída não avisa');
ok(aaOsSalvar(['id' => $o1['id'], 'estado' => 'andamento'])['concluida_em'] === null && count(aaCentral()['os']) === 1, 'reabrir');
$bom = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc', 'keys' => ['p256dh' => rtrim(strtr(base64_encode(str_repeat('a', 65)), '+/', '-_'), '='), 'auth' => rtrim(strtr(base64_encode(str_repeat('b', 16)), '+/', '-_'), '=')]];
erro(fn() => aaPushInscrever(['endpoint' => 'https://malvado.com/x'] + $bom), 'InvalidArgumentException', 'endereço de push desconhecido');
$foi = []; $manda = function (array $i, string $t) use (&$foi): int { $foi[] = json_decode($t, true); return 201; };
ok(aaPushEnviar($manda, '2027-08-18 08:00') === 0, 'sem aparelho não manda nem gasta o aviso');
aaPushInscrever($bom); aaPushInscrever($bom); ok((int) aaSql('SELECT COUNT(*) FROM push')->fetchColumn() === 1, 'mesmo aparelho uma vez');
putenv('AUTOAVALIACAO_HOJE=2027-08-18'); aaPushEnviar($manda, '2027-08-18 08:00');
ok(count($foi) >= 1 && strpos(json_encode($foi), 'O.S. ') !== false && strpos(json_encode($foi, JSON_UNESCAPED_UNICODE), 'Trocar lâmpada') !== false, 'manda na hora'); $n0 = count($foi);
aaPushEnviar($manda, '2027-08-18 09:00'); ok(count($foi) === $n0, 'não repete');
aaOsSalvar(['id' => $o1['id'], 'prazo' => '2027-08-19']); aaPushEnviar(fn($i, $t) => 410, '2027-08-18 09:00'); ok(!aaSql('SELECT 1 FROM push')->fetchColumn(), 'aparelho que saiu é apagado');
aaOsExcluir($o1['id']); ok(!aaCentral()['os'], 'excluir O.S.');

$_SERVER = ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => 'localhost:8795']; ok(aaLiberado(), 'local liberado');
$_SERVER['REMOTE_ADDR'] = '10.0.0.5'; ok(!aaLiberado(), 'outro aparelho bloqueado');
$_SERVER = ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => 'autoavaliacao.contabilempresarial.com.br']; ok(!aaLiberado(), 'endereço público bloqueado');
putenv('AUTOAVALIACAO_TESTE'); $_SERVER['HTTP_HOST'] = 'localhost'; ok(!aaLiberado(), 'sem a variável bloqueado');
echo ($n - $f) . "/$n\n"; exit($f ? 1 : 0);

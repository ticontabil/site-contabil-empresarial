<?php
// Testes das notas do calendário (cada pessoa vê só as suas; texto limpo no servidor): php tests/calendario/notas.php
declare(strict_types=1);
require __DIR__ . '/../../public/api/_calendario.php';
require __DIR__ . '/../../public/api/_calendario_notas.php';

$falhas = 0; $total = 0;
function ok(bool $c, string $msg): void { global $falhas, $total; $total++; if (!$c) { $falhas++; echo "FALHOU: $msg\n"; } }
function erro(callable $f, int $http, string $msg): void {
  try { $f(); ok(false, "$msg (nao deu erro)"); }
  catch (CalErro $e) { ok($e->http === $http, "$msg (esperava $http, veio {$e->http}: {$e->getMessage()})"); }
}

$db = calBanco(':memory:');

// ---- criar e listar
$n = notaCriar($db, 'equipe', ['titulo' => '  Ideias de Natal  ', 'corpo' => '<p>Oi <b>tudo</b></p>']);
ok($n['titulo'] === 'Ideias de Natal' && $n['cor'] === 'padrao' && $n['fixada'] === 0 && $n['versao'] === 1, 'criar: título sem espaços, cor padrão, não fixada');
ok($n['corpo'] === '<p>Oi <b>tudo</b></p>', 'criar: texto formatado simples fica como está');
$vazia = notaCriar($db, 'master', []);
ok($vazia['titulo'] === '' && $vazia['corpo'] === '', 'nota nova pode nascer vazia (a pessoa preenche depois)');

// ---- só as minhas
$da_y = notaListar($db, 'equipe'); $do_h = notaListar($db, 'master');
ok(count($da_y) === 1 && $da_y[0]['id'] === $n['id'], 'a Yasmin lista só a dela');
ok(count($do_h) === 1 && $do_h[0]['id'] === $vazia['id'], 'o Hiago lista só a dele');
erro(fn() => notaSalvar($db, 'master', $n['id'], ['titulo' => 'x']), 404, 'o Hiago não salva a nota da Yasmin');
erro(fn() => notaApagar($db, 'master', $n['id']), 404, 'o Hiago não apaga a nota da Yasmin');
erro(fn() => notaSalvar($db, 'equipe', $vazia['id'], ['titulo' => 'x']), 404, 'a Yasmin não salva a nota do Hiago');
erro(fn() => notaSalvar($db, 'equipe', 99999, ['titulo' => 'x']), 404, 'nota que não existe');
erro(fn() => notaCriar($db, 'estranho', ['titulo' => 'x']), 403, 'papel desconhecido');

// ---- salvar
$s = notaSalvar($db, 'equipe', $n['id'], ['titulo' => 'Natal', 'corpo' => '<h2>Lista</h2><ul><li>A</li></ul>', 'cor' => 'amarelo', 'fixada' => true]);
ok($s['titulo'] === 'Natal' && $s['cor'] === 'amarelo' && $s['fixada'] === 1 && $s['versao'] === 2, 'salvar: título, cor, fixada e versão sobe');
$s2 = notaSalvar($db, 'equipe', $n['id'], ['corpo' => '<p>só o texto mudou</p>']);
ok($s2['titulo'] === 'Natal' && $s2['cor'] === 'amarelo' && $s2['fixada'] === 1, 'salvar só o corpo não mexe no resto');
erro(fn() => notaSalvar($db, 'equipe', $n['id'], ['cor' => 'neon']), 422, 'cor fora da paleta');
erro(fn() => notaSalvar($db, 'equipe', $n['id'], ['titulo' => str_repeat('a', 121)]), 422, 'título longo demais');
erro(fn() => notaSalvar($db, 'equipe', $n['id'], ['corpo' => str_repeat('a', 100001)]), 422, 'texto grande demais');

// ---- ordem: fixadas primeiro, depois as mais recentes
$b = notaCriar($db, 'equipe', ['titulo' => 'B']);
$c = notaCriar($db, 'equipe', ['titulo' => 'C']);
$db->prepare('UPDATE notas SET atualizado_em = ? WHERE id = ?')->execute([1000, $b['id']]);
$db->prepare('UPDATE notas SET atualizado_em = ? WHERE id = ?')->execute([2000, $c['id']]);
ok(array_column(notaListar($db, 'equipe'), 'titulo') === ['Natal', 'C', 'B'], 'ordem: fixada primeiro, depois a mais recente: ' . json_encode(array_column(notaListar($db, 'equipe'), 'titulo'), JSON_UNESCAPED_UNICODE));

// ---- prévia em texto puro
$p = notaSalvar($db, 'equipe', $b['id'], ['corpo' => '<h2>Título</h2><p>Primeira <b>linha</b></p><ul><li>item um</li><li>item dois</li></ul>']);
$lista = array_column(notaListar($db, 'equipe'), null, 'id');
ok($lista[$b['id']]['previa'] === 'Título Primeira linha item um item dois', 'prévia em texto puro: ' . $lista[$b['id']]['previa']);
notaSalvar($db, 'equipe', $b['id'], ['corpo' => '<p>' . str_repeat('palavra ', 80) . '</p>']);
$lista = array_column(notaListar($db, 'equipe'), null, 'id');
ok(mb_strlen($lista[$b['id']]['previa'], 'UTF-8') <= 160, 'prévia limitada a 160 caracteres');

$q = notaSalvar($db, 'equipe', $b['id'], ['corpo' => '<span>Primeira</span><div><ul class="tarefas"><li data-ok="1"><span>Comprar</span></li><li>Montar</li></ul></div>']);
ok($q['previa'] === 'Primeira Comprar Montar', 'prévia separa blocos que abrem sem fechar o anterior: ' . $q['previa']);

// ---- apagar some da lista, mas fica no banco
notaApagar($db, 'equipe', $c['id']);
ok(!in_array($c['id'], array_column(notaListar($db, 'equipe'), 'id'), true), 'apagada some da lista');
ok((int) $db->query('SELECT COUNT(*) FROM notas WHERE id = ' . (int) $c['id'])->fetchColumn() === 1, 'apagar não destrói a linha');
erro(fn() => notaSalvar($db, 'equipe', $c['id'], ['titulo' => 'x']), 404, 'não salva nota apagada');

// ---- a mesma nota aberta em dois aparelhos: quem está com a versão velha não apaga o texto do outro
$z = notaCriar($db, 'equipe', ['titulo' => 'Dois', 'corpo' => '<p>base</p>']);
$pc = notaSalvar($db, 'equipe', $z['id'], ['corpo' => '<p>escrito no computador</p>', 'versao' => 1]);
ok($pc['versao'] === 2, 'versão certa: salva e a versão sobe');
erro(fn() => notaSalvar($db, 'equipe', $z['id'], ['titulo' => 'Celular', 'corpo' => '<p>base</p>', 'versao' => 1]), 409, 'versão velha');
$fica = array_column(notaListar($db, 'equipe'), null, 'id')[$z['id']];
ok($fica['corpo'] === '<p>escrito no computador</p>' && $fica['titulo'] === 'Dois' && $fica['versao'] === 2, 'depois do 409 nada mudou na nota');
erro(fn() => notaSalvar($db, 'equipe', $z['id'], ['corpo' => 'x', 'versao' => 3]), 409, 'versão que ainda não existe');
erro(fn() => notaSalvar($db, 'equipe', $z['id'], ['corpo' => 'x', 'versao' => 'abc']), 422, 'versão que não é número');
erro(fn() => notaSalvar($db, 'master', $z['id'], ['corpo' => 'x', 'versao' => 2]), 404, 'a versão certa não abre a nota da outra pessoa');
ok(notaSalvar($db, 'equipe', $z['id'], ['titulo' => 'Celular', 'versao' => 2])['versao'] === 3, 'com a versão nova, salva');
ok(notaSalvar($db, 'equipe', $z['id'], ['titulo' => 'Página antiga'])['versao'] === 4, 'sem versão (página aberta antes da publicação) aceita como antes');
ok(notaSalvar($db, 'equipe', $z['id'], ['titulo' => 'Nula', 'versao' => null])['versao'] === 5, 'versão nula conta como sem versão');
notaApagar($db, 'equipe', $z['id']); erro(fn() => notaSalvar($db, 'equipe', $z['id'], ['corpo' => 'x', 'versao' => 5]), 404, 'nota apagada no outro aparelho');
erro(fn() => notaCriar($db, 'equipe', ['titulo' => ['x']]), 422, 'lista no lugar do título');
erro(fn() => notaCriar($db, 'equipe', ['corpo' => ['x']]), 422, 'lista no lugar do texto');

// ---- limpeza do texto
$l = fn(string $h) => notaLimpar($h);
ok($l('<p>ok</p><script>alert(1)</script>') === '<p>ok</p>', 'script some com o conteúdo');
ok(strpos($l('<p onclick="x()">a</p>'), 'onclick') === false, 'atributo de evento some');
ok($l('<a href="javascript:alert(1)">clique</a>') === 'clique', 'link some, fica o texto');
ok($l('<img src=x onerror=alert(1)>') === '', 'imagem some');
ok($l('<iframe src="x"></iframe><style>*{display:none}</style>texto') === 'texto', 'iframe e estilo somem');
ok($l('<span style="color:#f00;position:fixed">a</span>') === '<span style="color:#f00">a</span>', 'span fica só com a cor');
ok($l('<span style="background-color:rgb(255, 200, 0)">a</span>') === '<span style="background-color:rgb(255, 200, 0)">a</span>', 'destaque em rgb passa');
ok($l('<span style="color:url(javascript:x)">a</span>') === '<span>a</span>', 'cor com função estranha cai');
ok($l('<ul class="tarefas other"><li data-ok="1" onclick="x">A</li><li data-ok="9">B</li></ul>') === '<ul class="tarefas"><li data-ok="1">A</li><li>B</li></ul>', 'lista de tarefas: só classe e data-ok válidos: ' . $l('<ul class="tarefas other"><li data-ok="1" onclick="x">A</li><li data-ok="9">B</li></ul>'));
ok($l('<font color="red">a</font><center>b</center>') === 'ab', 'tags fora da lista viram texto simples');
ok($l('<p>1 &lt; 2 &amp; 3 &gt; 2</p>') === '<p>1 &lt; 2 &amp; 3 &gt; 2</p>', 'sinais de menor e maior continuam como texto');
ok($l('<p>Acentuação: ção, é, ü 😀</p>') === '<p>Acentuação: ção, é, ü 😀</p>', 'acentos e emoji passam');
ok($l('') === '' && $l('texto solto') === 'texto solto', 'vazio e texto sem tag');
ok($l('<b><i>mal fechado') === '<b><i>mal fechado</i></b>', 'tag mal fechada é arrumada');
ok(strpos(notaSalvar($db, 'equipe', $b['id'], ['corpo' => '<p>x</p><script>1</script>'])['corpo'], 'script') === false, 'salvar limpa o texto');

echo $falhas === 0 ? "OK ($total verificacoes)\n" : "$falhas FALHA(S) de $total\n";
exit($falhas === 0 ? 0 : 1);

<?php
// Testes do banco do calendário: marcador "já existe", cópia diária e banco sumido: php tests/calendario/banco.php
// Tudo em pastas temporárias; a pasta de dados de verdade não é usada.
declare(strict_types=1);
require __DIR__ . '/../../public/api/_pedidos.php';
require __DIR__ . '/../../public/api/_calendario_notas.php';

$falhas = 0; $total = 0;
function ok(bool $c, string $msg): void { global $falhas, $total; $total++; if (!$c) { $falhas++; echo "FALHOU: $msg\n"; } }
function erro(callable $f, int $http, string $msg): void {
  try { $f(); ok(false, "$msg (nao deu erro)"); }
  catch (CalErro $e) { ok($e->http === $http, "$msg (esperava $http, veio {$e->http}: {$e->getMessage()})"); }
}
$base = sys_get_temp_dir() . '/cal-banco-' . bin2hex(random_bytes(4));
$pasta = function (string $n) use ($base): string { mkdir("$base/$n", 0777, true); return "$base/$n"; };
$post = ['titulo' => 'Post real', 'rede' => 'instagram', 'formato' => 'Feed', 'data' => '2026-12-20', 'legenda' => 'ação'];
/** banco como a versão anterior deixava: com dados e sem marcador nem cópia */
$antigo = function (string $p) use ($post): void {
  $db = calBanco("$p/calendario.sqlite");
  $id = calCriar($db, 'equipe', $post)['id']; calComentar($db, 'master', $id, 'gostei'); calApagar($db, 'equipe', calCriar($db, 'equipe', $post)['id'], 1);
  notaCriar($db, 'master', ['titulo' => 'Nota']); osCriar($db, 'master', ['servico' => 'design', 'descricao' => 'Arte', 'responsavel' => 'equipe']);
};
/** quantas linhas há em cada tabela */
$conta = function (PDO $db): array { $r = []; foreach (['posts', 'eventos', 'comentarios', 'notas', 'pedidos', 'pedidos_eventos'] as $t) $r[$t] = (int) $db->query("SELECT COUNT(*) FROM $t")->fetchColumn(); return $r; };
$copias = fn(string $p): array => array_map('basename', glob("$p/calendario-copias/*") ?: []);
$hoje = 'calendario-' . agoraBrasilia()->format('Y-m-d') . '.sqlite';
$esperado = ['posts' => 2, 'eventos' => 4, 'comentarios' => 1, 'notas' => 1, 'pedidos' => 1, 'pedidos_eventos' => 1];

// ---- banco novo e vazio: abre, sem marcador e sem cópia
$p = $pasta('novo'); $db = calBancoEm($p);
ok($conta($db)['posts'] === 0 && !is_file("$p/calendario-existe.txt") && $copias($p) === [], 'banco novo abre vazio, sem marcador nem cópia');
$db = calBancoEm($p); ok($conta($db)['posts'] === 0, 'vazio e sem marcador: abre de novo normalmente');
calCriar($db, 'equipe', $post); $db = calBancoEm($p);
ok(is_file("$p/calendario-existe.txt") && $copias($p) === [$hoje], 'depois do primeiro dado, a próxima abertura marca e copia');

// ---- banco que já existia, com dados e sem marcador (o caso do servidor na primeira abertura depois da publicação)
$p = $pasta('antigo'); $antigo($p); $db = calBancoEm($p);
ok($conta($db) === $esperado, 'banco que já existia abre com tudo: ' . json_encode($conta($db)));
ok(is_file("$p/calendario-existe.txt"), 'e ganha o marcador');
ok($conta(calBancoEm($p)) === $esperado, 'com o marcador continua abrindo');

// ---- a cópia do dia tem tudo (posts, notas e pedidos no mesmo arquivo) e abre sozinha
ok($copias($p) === [$hoje], 'uma cópia do dia, sem restos: ' . json_encode($copias($p)));
ok($conta(new PDO("sqlite:$p/calendario-copias/$hoje")) === $esperado, 'a cópia tem posts, comentários, histórico, notas e pedidos');
calCriar($db, 'equipe', $post); calBancoEm($p);
ok($conta(new PDO("sqlite:$p/calendario-copias/$hoje"))['posts'] === 2 && count($copias($p)) === 1, 'no mesmo dia não copia de novo');

// ---- guarda 14, apaga as mais velhas e não mexe em outros arquivos da pasta
for ($i = 1; $i <= 20; $i++) touch("$p/calendario-copias/calendario-2026-01-" . str_pad((string) $i, 2, '0', STR_PAD_LEFT) . '.sqlite');
file_put_contents("$p/calendario-copias/guardar-esta.sqlite", 'x'); unlink("$p/calendario-copias/$hoje");
$db->exec("UPDATE migracoes SET em = 0 WHERE nome = 'copia-tentada'"); calBancoEm($p);
$l = $copias($p); $datas = array_values(preg_grep('/^calendario-/', $l));
ok(count($datas) === 14 && in_array($hoje, $l, true) && in_array('calendario-2026-01-20.sqlite', $l, true) && !in_array('calendario-2026-01-07.sqlite', $l, true), 'ficam as 14 mais novas: ' . count($datas));
ok(in_array('guardar-esta.sqlite', $l, true), 'arquivo guardado à mão na pasta não é apagado');

// ---- cópia que não dá certo nunca atrapalha, e só tenta de novo depois de uma hora
$p = $pasta('semcopia'); $antigo($p); file_put_contents("$p/calendario-copias", 'no lugar da pasta'); ini_set('error_log', "$base/erros.log");
ok($conta(calBancoEm($p)) === $esperado, 'cópia impossível: o calendário abre igual');
$antes = (int) @filesize("$base/erros.log"); clearstatcache(); calBancoEm($p); clearstatcache();
ok($antes > 0 && (int) filesize("$base/erros.log") === $antes, 'a falha fica no registro de erros e não repete a cada acesso');
unlink("$p/calendario-copias"); calBancoEm($p); ok(!is_dir("$p/calendario-copias"), 'antes de uma hora não tenta de novo');
$db = calBanco("$p/calendario.sqlite"); $db->exec("UPDATE migracoes SET em = em - 3601 WHERE nome = 'copia-tentada'"); calBancoEm($p); ok($copias($p) === [$hoje], 'depois de uma hora tenta e copia');

// ---- SQLite antigo no servidor (sem VACUUM INTO): copia os arquivos, inclusive o que ainda está no -wal
$p = $pasta('sqliteantigo'); $antigo($p); $db = calBanco("$p/calendario.sqlite"); $db->exec('PRAGMA wal_autocheckpoint=0');
$db->query('PRAGMA wal_checkpoint(TRUNCATE)')->fetchAll(); calCriar($db, 'equipe', ['titulo' => 'Só no wal'] + $post);
ok(filesize("$p/calendario.sqlite-wal") > 0, 'preparo: há gravação só no -wal');
calCopiarArquivos($db, "$p/calendario.sqlite", "$p/copia.sqlite");
ok($conta(new PDO("sqlite:$p/copia.sqlite"))['posts'] === 3, 'cópia por arquivo leva o que estava no -wal');
ok(!is_file("$p/copia.sqlite-wal") && !is_file("$p/copia.sqlite-shm"), 'e vira um arquivo só');
ok(calCriar($db, 'equipe', $post)['id'] > 0, 'o banco original continua gravando');

// ---- banco sumiu ou voltou zerado: erro claro, sem criar um vazio por cima
$p = $pasta('sumiu'); $antigo($p); $db = calBancoEm($p); $db = null;
foreach (['', '-wal', '-shm'] as $s) @unlink("$p/calendario.sqlite$s");
erro(fn() => calBancoEm($p), 503, 'com marcador e sem o arquivo do banco');
ok(!is_file("$p/calendario.sqlite"), 'e não cria um banco vazio');
file_put_contents("$p/calendario.sqlite", ''); erro(fn() => calBancoEm($p), 503, 'arquivo do banco zerado'); unlink("$p/calendario.sqlite");
$v = calBanco("$p/calendario.sqlite"); $v = null; erro(fn() => calBancoEm($p), 503, 'banco recriado vazio');
foreach (['', '-wal', '-shm'] as $s) @unlink("$p/calendario.sqlite$s");
copy("$p/calendario-copias/$hoje", "$p/calendario.sqlite"); ok($conta(calBancoEm($p)) === $esperado, 'pôr a cópia do dia no lugar traz tudo de volta');

// ---- pasta principal (dados-site) e alternativa (api/_dados)
$pr = $pasta('f1/dados-site'); $al = $pasta('f1/_dados'); $antigo($al);
ok($conta(calBancoEm($al, $pr)) === $esperado && is_file("$al/calendario-existe.txt"), 'alternativa desde sempre, com dados: abre e marca');
erro(fn() => calBancoEm($pr, $al), 503, 'a principal voltou a funcionar vazia, mas os dados estão na alternativa');
ok(!is_file("$pr/calendario.sqlite"), 'e não cria outro banco na principal');
$pr = $pasta('f2/dados-site'); $al = $pasta('f2/_dados'); $antigo($pr);
erro(fn() => calBancoEm($al, $pr), 503, 'principal inacessível: não abre vazio na alternativa');
ok(!is_file("$al/calendario.sqlite"), 'e não cria outro banco na alternativa');
$v = calBanco("$al/calendario.sqlite"); $v = null; erro(fn() => calBancoEm($al, $pr), 503, 'nem se um banco vazio já tiver sido criado lá');
$al = $pasta('f3/_dados'); ok($conta(calBancoEm($al, "$base/f3/dados-site"))['posts'] === 0, 'alternativa sem principal, instalação nova: abre');
$al = $pasta('f4/_dados'); $v = calBanco("$al/calendario.sqlite"); $v = null; $pr = $pasta('f4/dados-site');
ok($conta(calBancoEm($al, $pr))['posts'] === 0, 'na dúvida (nenhum sinal de dados na outra pasta), abre');

// ---- pelo caminho de verdade (pastaDados), num site de mentira, sem CALENDARIO_TESTE
$casa = $pasta('casa'); mkdir("$casa/public_html/api", 0777, true); mkdir("$casa/dados-site");
foreach (['_comum.php', '_calendario.php'] as $a) copy(__DIR__ . "/../../public/api/$a", "$casa/public_html/api/$a");
$antigo("$casa/dados-site");
file_put_contents("$casa/ver.php", '<?php $_SERVER["DOCUMENT_ROOT"] = $argv[1]; require $argv[2] . "/api/_calendario.php"; try { $db = calBancoPadrao(); echo pastaDados(), "|", $db->query("SELECT COUNT(*) FROM posts")->fetchColumn(); } catch (CalErro $e) { echo "erro ", $e->http; }');
$ver = function (string $raiz) use ($casa): string {
  $amb = getenv(); unset($amb['CALENDARIO_TESTE']);
  $pr = proc_open([PHP_BINARY, "$casa/ver.php", $raiz, "$casa/public_html"], [1 => ['pipe', 'w'], 2 => ['file', "$casa/ver.log", 'a']], $c, $casa, $amb); $t = stream_get_contents($c[1]); proc_close($pr); return str_replace('\\', '/', $t);
};
$d = str_replace('\\', '/', "$casa/dados-site");
ok($ver("$casa/public_html") === "$d|2" && is_file("$casa/dados-site/calendario-existe.txt") && is_file("$casa/dados-site/calendario-copias/$hoje"), 'no site: abre em dados-site, marca e copia');
ok($ver('') === "$d|2", 'pela linha de comando (cron): a mesma pasta');
rename("$casa/dados-site", "$casa/guardado"); file_put_contents("$casa/dados-site", 'inacessível');
$antigo((function () use ($casa) { mkdir("$casa/public_html/api/_dados"); return "$casa/public_html/api/_dados"; })());
ok(substr($ver("$casa/public_html"), -12) === 'api/_dados|2' && is_file("$casa/public_html/api/_dados/calendario-existe.txt"), 'site que sempre usou api/_dados: abre e marca');

echo $falhas === 0 ? "OK ($total verificacoes)\n" : "$falhas FALHA(S) de $total\n";
exit($falhas === 0 ? 0 : 1);

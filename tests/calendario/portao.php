<?php
// Testa a tela de acesso do calendário (página inteira, última pessoa, link do aviso): php tests/calendario/portao.php
// Usa uma cópia do portão numa pasta temporária: o app.html do projeto não é tocado.
declare(strict_types=1);

$falhas = 0; $total = 0;
function ok(bool $c, string $msg): void { global $falhas, $total; $total++; if (!$c) { $falhas++; echo "FALHOU: $msg\n"; } }

$raiz = dirname(__DIR__, 2);
$tmp = sys_get_temp_dir() . '/cal-portao-' . bin2hex(random_bytes(4));
mkdir($tmp . '/public/api/_calendario', 0777, true); mkdir($tmp . '/dados');
copy($raiz . '/public/calendario-portao.php', $tmp . '/public/calendario-portao.php');
foreach (['_comum.php', '_calendario.php'] as $a) copy("$raiz/public/api/$a", "$tmp/public/api/$a");
$app = $tmp . '/public/api/_calendario/app.html';
$inteiro = "<!doctype html>\n<html><body>APP DO CALENDARIO" . str_repeat(' texto', 200) . "</body>\n</html>";
file_put_contents($app, $inteiro);
function cfg(string $pin): array { $sal = bin2hex(random_bytes(16)); return ['sal' => $sal, 'hash' => hash_hmac('sha256', $pin, $sal)]; }
file_put_contents($tmp . '/dados/calendario-config.php', '<?php return ' . var_export(['master' => cfg('111111'), 'equipe' => cfg('222222')], true) . ';');

$porta = 8900 + random_int(0, 90);
$proc = proc_open([PHP_BINARY, '-S', "127.0.0.1:$porta", '-t', $tmp . '/public', __DIR__ . '/roteador.php'],
  [0 => ['pipe', 'r'], 1 => ['file', $tmp . '/servidor.log', 'a'], 2 => ['file', $tmp . '/servidor.log', 'a']], $pipes, $tmp,
  array_merge(getenv(), ['CALENDARIO_TESTE' => $tmp . '/dados']));
register_shutdown_function(function () use ($proc) { proc_terminate($proc); });
for ($i = 0; $i < 50; $i++) { $s = @fsockopen('127.0.0.1', $porta); if ($s) { fclose($s); break; } usleep(100000); }

/** Devolve [codigo, corpo, cabecalhos (texto), cookies novos (nome => valor)]. */
function pedir(string $metodo, string $caminho, string $cookie = '', ?string $form = null): array {
  global $porta;
  $h = $cookie !== '' ? ["Cookie: $cookie"] : [];
  if ($form !== null) $h[] = 'Content-Type: application/x-www-form-urlencoded';
  $ctx = stream_context_create(['http' => ['method' => $metodo, 'header' => implode("\r\n", $h), 'content' => $form ?? '', 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 15]]);
  $r = @file_get_contents("http://127.0.0.1:$porta$caminho", false, $ctx);
  $cabs = $http_response_header ?? []; $ck = [];
  preg_match('#HTTP/\S+ (\d+)#', $cabs[0] ?? '', $m);
  foreach ($cabs as $l) if (preg_match('/^Set-Cookie: ([^=]+)=([^;]*)/i', $l, $x)) $ck[$x[1]] = urldecode($x[2]);
  return [(int) ($m[1] ?? 0), (string) $r, implode("\n", $cabs), $ck];
}
function destino(string $cabs): string { return preg_match('/^Location: (.*)$/mi', $cabs, $m) ? trim($m[1]) : ''; }
function marcado(string $html): string { return preg_match('/value="(master|equipe)" checked/', $html, $m) ? $m[1] : ''; }

// ---- entrar e receber a página
[$c, , $cabs, $ck] = pedir('POST', '/calendario', '', 'pin=111111&papel=master');
ok($c === 303 && destino($cabs) === '/calendario', 'entrar volta para o mesmo endereço');
$sessao = 'ce_calendario=' . $ck['ce_calendario'];
[$c, $b] = pedir('GET', '/calendario', $sessao);
ok($c === 200 && $b === $inteiro, 'página inteira é entregue como está');

// ---- arquivo chegando pela metade (envio em andamento): nunca entrega pedaço
foreach (['cortado no meio' => substr($inteiro, 0, 400), 'cortado no fim' => substr($inteiro, 0, -3), 'vazio' => ''] as $nome => $texto) {
  file_put_contents($app, $texto);
  [$c, $b, $cabs] = pedir('GET', '/calendario', $sessao);
  ok($c === 503, "app $nome: 503 (veio $c)");
  ok(preg_match('/^Retry-After: \d+/mi', $cabs) === 1 && stripos($cabs, 'no-store') !== false, "app $nome: Retry-After e sem cache");
  ok(strpos($b, 'Atualizando') !== false && strpos($b, 'http-equiv="refresh"') !== false && strpos($b, 'APP DO CALENDARIO') === false, "app $nome: página de espera que recarrega sozinha");
}
unlink($app);
[$c] = pedir('GET', '/calendario', $sessao); ok($c === 503, 'app fora do lugar no meio do envio: também espera');
[$c, $b] = pedir('GET', '/calendario'); ok($c === 401 && strpos($b, 'name="pin"') !== false, 'sem senha continua mostrando a tela de acesso');
file_put_contents($app, $inteiro . "\r\n \n");
[$c, $b] = pedir('GET', '/calendario', $sessao); ok($c === 200 && strpos($b, 'APP DO CALENDARIO') !== false, 'espaços e linhas depois do </html> não atrapalham');
file_put_contents($app, $inteiro);

// ---- a tela de acesso lembra a última pessoa
[, $b] = pedir('GET', '/calendario'); ok(marcado($b) === 'equipe', 'primeira vez: vem a Yasmin marcada, como antes');
[, , , $ck] = pedir('POST', '/calendario', '', 'pin=111111&papel=master');
ok(($ck['ce_calendario_quem'] ?? '') === 'master', 'entrar guarda só quem é (master ou equipe)');
[, $b] = pedir('GET', '/calendario', 'ce_calendario_quem=master'); ok(marcado($b) === 'master', 'da próxima vez vem o Hiago marcado');
[$c, $b] = pedir('GET', '/calendario', 'ce_calendario_quem=' . rawurlencode('"><script>x')); ok($c === 401 && marcado($b) === 'equipe' && strpos($b, '<script>x') === false, 'valor estranho no cookie é ignorado');
[, $b] = pedir('POST', '/calendario', 'ce_calendario_quem=master', 'pin=999999&papel=equipe'); ok(marcado($b) === 'equipe', 'depois de errar a senha vale a escolha da hora');
[, , , $ck] = pedir('GET', '/calendario', $sessao); ok(($ck['ce_calendario_quem'] ?? '') === 'master', 'quem já estava dentro também fica lembrado');
[, , , $ck] = pedir('GET', '/calendario', $sessao . '; ce_calendario_quem=master'); ok(!isset($ck['ce_calendario_quem']), 'já lembrado: não grava de novo');
[$c] = pedir('GET', '/calendario', 'ce_calendario_quem=master'); ok($c === 401, 'o cookie de lembrança não dá acesso a nada');

// ---- o link do aviso continua depois da senha
$ir = function (string $q) { [, , $cabs] = pedir('POST', '/calendario' . $q, '', 'pin=222222&papel=equipe'); return destino($cabs); };
ok($ir('?post=12') === '/calendario?post=12', 'post do aviso continua depois de entrar: ' . $ir('?post=12'));
ok($ir('?os=7') === '/calendario?os=7' && $ir('?avisos=1') === '/calendario?avisos=1', 'pedido (os) e lista de avisos também');
foreach (['?post=abc', '?post=0', '?post=-1', '?post=1.5', '?post[]=1', '?post=12%0d%0aX-Mau:1', '?post=12%0a', '?post=https://mau.com', '?post=99999999999', '?url=https://mau.com', '?avisos=2', ''] as $q) ok($ir($q) === '/calendario', "endereço estranho é descartado: $q -> " . $ir($q));
ok($ir('?x=1&post=5&y=//mau.com') === '/calendario?post=5', 'só o número do post passa');

proc_terminate($proc);
echo $falhas === 0 ? "OK ($total verificacoes)\n" : "$falhas FALHA(S) de $total\n";
exit($falhas === 0 ? 0 : 1);

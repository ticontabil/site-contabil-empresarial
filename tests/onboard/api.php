<?php
// Testa o acesso e a API das fichas do /onboard num servidor PHP local: php tests/onboard/api.php
declare(strict_types=1);

$falhas = 0; $total = 0;
function ok(bool $c, string $msg): void { global $falhas, $total; $total++; if (!$c) { $falhas++; echo "FALHOU: $msg\n"; } }

$raiz = dirname(__DIR__, 2);
$tmp = sys_get_temp_dir() . '/onb-teste-' . bin2hex(random_bytes(4));
mkdir($tmp);
$sal = bin2hex(random_bytes(16));
file_put_contents($tmp . '/onboard-config.php', '<?php return ' . var_export(['sal' => $sal, 'hash' => hash_hmac('sha256', '4444', $sal)], true) . ';');

$porta = 8800 + random_int(0, 90);
$proc = proc_open([PHP_BINARY, '-S', "127.0.0.1:$porta", '-t', $raiz . '/public', __DIR__ . '/roteador.php'],
  [0 => ['pipe', 'r'], 1 => ['file', $tmp . '/servidor.log', 'a'], 2 => ['file', $tmp . '/servidor.log', 'a']], $pipes, $raiz,
  array_merge(getenv(), ['ONBOARD_TESTE' => $tmp]));
register_shutdown_function(function () use ($proc) { proc_terminate($proc); });
for ($i = 0; $i < 50; $i++) { $s = @fsockopen('127.0.0.1', $porta); if ($s) { fclose($s); break; } usleep(100000); }

/** Pedido simples (não segue redirecionamento). $cookie = valor do cookie ce_onboard. Devolve [codigo, corpo, cabecalhos]. */
function pedir(string $metodo, string $caminho, ?array $json = null, ?string $cookie = null, array $cab = [], ?string $form = null): array {
  global $porta;
  $h = $cab;
  if ($cookie !== null) $h[] = 'Cookie: ce_onboard=' . $cookie;
  $corpo = null;
  if ($json !== null) { $corpo = json_encode($json); $h[] = 'Content-Type: application/json'; }
  if ($form !== null) { $corpo = $form; $h[] = 'Content-Type: application/x-www-form-urlencoded'; }
  $ctx = stream_context_create(['http' => ['method' => $metodo, 'header' => implode("\r\n", $h), 'content' => $corpo ?? '', 'ignore_errors' => true, 'follow_location' => 0]]);
  $r = @file_get_contents("http://127.0.0.1:$porta$caminho", false, $ctx);
  $cabs = $http_response_header ?? [];
  preg_match('#HTTP/\S+ (\d+)#', $cabs[0] ?? '', $m);
  return [(int) ($m[1] ?? 0), (string) $r, $cabs];
}
function entrar(string $pin): ?string {
  [, , $cabs] = pedir('POST', '/onboard', null, null, [], 'pin=' . $pin);
  foreach ($cabs as $l) if (preg_match('/^Set-Cookie: ce_onboard=([^;]+)/i', $l, $m)) return urldecode($m[1]);
  return null;
}
function api(string $metodo, string $acao, ?array $json, ?string $cookie, bool $xhr = true): array {
  [$c, $b] = pedir($metodo, '/api/onboard-clientes.php?' . $acao, $json, $cookie, $xhr ? ['X-Requested-With: fetch'] : []);
  return [$c, json_decode($b, true) ?? []];
}

// ---- sem senha nada sai
[$c] = pedir('GET', '/api/_onboard_clientes.php');
ok($c === 403, 'camada de dados não abre por endereço direto');
[$c] = pedir('GET', '/onboard-config.php');
ok($c === 403, 'config não abre');
[$c, $b] = pedir('GET', '/onboard');
ok($c === 401, 'portão sem senha: 401');

// ---- entrar
ok(entrar('9999') === null, 'senha errada não entra');
$ck = entrar('4444');
ok($ck !== null, 'a senha certa entra e recebe o cookie ce_onboard');

// ---- API (só existe a partir da Task 3 do plano)
if (is_file($raiz . '/public/api/onboard-clientes.php')) {
  [$c] = api('GET', 'acao=listar', null, null);
  ok($c === 401, 'API sem cookie: 401 (veio ' . $c . ')');
}

proc_terminate($proc);
echo $falhas === 0 ? "OK ($total verificacoes)\n" : "$falhas FALHA(S) de $total\n";
exit($falhas === 0 ? 0 : 1);

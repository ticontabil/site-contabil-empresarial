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

// ---- API
/** multipart/form-data para o envio da logo */
function enviarLogo(string $query, array $campos, ?string $nomeArq, ?string $bytes, ?string $cookie): array {
  global $porta;
  $b = 'XB' . bin2hex(random_bytes(6)); $corpo = '';
  foreach ($campos as $k => $v) $corpo .= "--$b\r\nContent-Disposition: form-data; name=\"$k\"\r\n\r\n$v\r\n";
  if ($nomeArq !== null) $corpo .= "--$b\r\nContent-Disposition: form-data; name=\"arquivo\"; filename=\"$nomeArq\"\r\nContent-Type: application/octet-stream\r\n\r\n$bytes\r\n";
  $corpo .= "--$b--\r\n";
  $h = ["Content-Type: multipart/form-data; boundary=$b", 'X-Requested-With: fetch'];
  if ($cookie !== null) $h[] = 'Cookie: ce_onboard=' . $cookie;
  $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => implode("\r\n", $h), 'content' => $corpo, 'ignore_errors' => true, 'follow_location' => 0]]);
  $r = @file_get_contents("http://127.0.0.1:$porta/api/onboard-clientes.php?$query", false, $ctx);
  preg_match('#HTTP/\S+ (\d+)#', ($http_response_header ?? [])[0] ?? '', $m);
  return [(int) ($m[1] ?? 0), json_decode((string) $r, true) ?? []];
}
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');

[$c] = api('GET', 'acao=listar', null, null);
ok($c === 401, 'API sem cookie: 401 (veio ' . $c . ')');
[$c] = api('POST', 'acao=salvar', ['quem' => 'Marina', 'ficha' => []], null);
ok($c === 401, 'gravar sem cookie: 401');
[$c] = api('POST', 'acao=salvar', ['quem' => 'Marina', 'ficha' => ['nome' => 'X', 'regime' => 'mei', 'funcionarios' => false]], $ck, false);
ok($c === 403, 'gravar sem X-Requested-With: 403');
[$c] = api('GET', 'acao=salvar', null, $ck);
ok($c === 405, 'gravação por GET: 405');
[$c] = api('GET', 'acao=apagar-tudo', null, $ck);
ok($c === 404, 'ação desconhecida: 404');

[$c, $j] = api('GET', 'acao=listar', null, $ck);
ok($c === 200 && $j['ok'] === true && $j['clientes'] === [] && in_array('Marina', $j['usuarios'], true), 'lista vazia e a lista de "quem é você"');

[$c, $j] = api('POST', 'acao=salvar', ['quem' => 'Marina', 'ficha' => ['nome' => 'Padaria Teste', 'regime' => 'mei', 'funcionarios' => false]], $ck);
$id = $j['ficha']['id'] ?? 0; $versao = $j['ficha']['versao'] ?? 0;
ok($c === 200 && $id >= 1 && $versao === 1, 'criar ficha');
[$c, $j] = api('POST', 'acao=salvar', ['quem' => 'Fulano', 'ficha' => ['nome' => 'X', 'regime' => 'mei', 'funcionarios' => false]], $ck);
ok($c === 400 && $j['ok'] === false, 'quem inválido: 400');
[$c, $j] = api('POST', 'acao=salvar', ['quem' => 'Marina', 'ficha' => ['nome' => 'X', 'regime' => 'xx', 'funcionarios' => false]], $ck);
ok($c === 400, 'ficha inválida: 400');

[$c, $j] = api('GET', "acao=ver&id=$id", null, $ck);
ok($c === 200 && $j['ficha']['nome'] === 'Padaria Teste' && $j['historico'][0]['acao'] === 'criada', 'ver traz ficha e histórico');
[$c] = api('GET', 'acao=ver&id=99999', null, $ck);
ok($c === 404, 'ver id que não existe: 404');

[$c, $j] = api('POST', 'acao=salvar', ['quem' => 'Hiago', 'ficha' => ['id' => $id, 'versao' => 1, 'nome' => 'Padaria Teste', 'regime' => 'simples', 'funcionarios' => true]], $ck);
ok($c === 200 && $j['ficha']['versao'] === 2, 'editar com a versão certa');
[$c, $j] = api('POST', 'acao=salvar', ['quem' => 'Marina', 'ficha' => ['id' => $id, 'versao' => 1, 'nome' => 'Outro', 'regime' => 'real', 'funcionarios' => true]], $ck);
ok($c === 409 && $j['atual']['versao'] === 2 && $j['atual']['regime'] === 'simples', 'versão velha: 409 com a ficha atual');

// logo
[$c, $j] = enviarLogo('acao=logo', ['id' => $id, 'versao' => 2, 'quem' => 'Marina', 'fundo' => 'escuro'], 'logo.png', $png, $ck);
$arq = $j['ficha']['logo']['arquivo'] ?? '';
ok($c === 200 && preg_match('/^c' . $id . '-\d+\.png$/', $arq) === 1 && $j['ficha']['logo']['fundo'] === 'escuro' && $j['ficha']['versao'] === 3, 'logo PNG aceita e guardada na ficha');
ok(is_file($tmp . '/onboard-logo/' . $arq), 'arquivo da logo foi gravado');
[$c, $j] = enviarLogo('acao=logo', ['id' => $id, 'versao' => 3, 'quem' => 'Marina', 'fundo' => 'claro'], 'logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>', $ck);
ok($c === 415, 'SVG recusado (415)');
[$c] = enviarLogo('acao=logo', ['id' => $id, 'versao' => 3, 'quem' => 'Marina', 'fundo' => 'claro'], 'logo.png', 'isto nao e imagem', $ck);
ok($c === 415, 'texto com nome .png recusado');
[$c] = enviarLogo('acao=logo', ['id' => $id, 'versao' => 3, 'quem' => 'Marina', 'fundo' => 'claro'], 'grande.png', $png . str_repeat('0', 2700000), $ck);
ok($c === 413, 'arquivo de mais de 2,5 MB recusado (413)');
[$c] = enviarLogo('acao=logo', ['id' => $id, 'versao' => 3, 'quem' => 'Marina', 'fundo' => 'claro'], 'falsa.png', "\x89PNG\r\n\x1a\n" . str_repeat('x', 200), $ck);
ok($c === 415, 'cabeçalho de PNG com lixo por dentro recusado (getimagesize)');
[$c] = enviarLogo('acao=logo', ['id' => $id, 'versao' => 3, 'quem' => 'Marina', 'fundo' => 'claro'], 'enorme.png', $png . str_repeat('0', 9 * 1048576), $ck);
ok($c === 413, 'arquivo acima do limite do PHP (post_max_size): 413 "grande demais", não 400 "escolha quem você é"');
[$c] = enviarLogo('acao=logo', ['id' => $id, 'versao' => 1, 'quem' => 'Marina', 'fundo' => 'claro'], 'logo.png', $png, $ck);
ok($c === 409, 'logo com versão velha: 409');
ok(count(glob($tmp . '/onboard-logo/c*')) === 1, 'envios recusados não deixam arquivo na pasta');
[$c] = enviarLogo('acao=logo', ['id' => $id, 'versao' => 3, 'quem' => 'Marina', 'fundo' => 'claro'], 'logo.png', $png, null);
ok($c === 401, 'logo sem cookie: 401');
[$c, $j] = enviarLogo('acao=logo', ['id' => $id, 'versao' => 3, 'quem' => 'Marina', 'fundo' => 'claro'], 'logo2.png', $png, $ck);
clearstatcache(); // o arquivo foi apagado pelo outro processo (servidor)
ok($c === 200 && $j['ficha']['logo']['arquivo'] !== $arq && count(glob($tmp . '/onboard-logo/c*')) === 1 && !is_file($tmp . '/onboard-logo/' . $arq), 'trocar a logo apaga a anterior');

// data da reunião + logo = pronta
$f = api('GET', "acao=ver&id=$id", null, $ck)[1]['ficha'];
$f['dataReuniao'] = '2026-12-30';
[$c, $j] = api('POST', 'acao=salvar', ['quem' => 'Marina', 'ficha' => $f], $ck);
[, $lista] = api('GET', 'acao=listar', null, $ck);
ok($c === 200 && $lista['clientes'][0]['pronta'] === true, 'com logo e data da reunião a ficha fica pronta');

// registros
[$c] = api('POST', 'acao=apresentada', ['id' => $id, 'quem' => 'Marina', 'telas' => 14], $ck);
[$c2] = api('POST', 'acao=resumo', ['id' => $id, 'quem' => 'Marina', 'formato' => 'jpg'], $ck);
[$c3] = api('POST', 'acao=resumo', ['id' => $id, 'quem' => 'Marina', 'formato' => 'exe'], $ck);
$h = api('GET', "acao=ver&id=$id", null, $ck)[1]['historico'];
$acoes = array_column($h, 'acao');
ok($c === 200 && $c2 === 200 && $c3 === 400 && in_array('apresentada', $acoes, true) && in_array('resumo-jpg', $acoes, true), 'apresentada e resumo entram no histórico; formato ruim: 400');

// estados
[$c] = api('POST', 'acao=estado', ['id' => $id, 'estado' => 'inativo', 'quem' => 'Marina'], $ck);
[, $lista] = api('GET', 'acao=listar', null, $ck);
[, $listaTodos] = api('GET', 'acao=listar&inativos=1', null, $ck);
ok($c === 200 && $lista['clientes'] === [] && count($listaTodos['clientes']) === 1, 'inativar tira da lista; com inativos volta');
[$c] = api('POST', 'acao=estado', ['id' => $id, 'estado' => 'anonimizado', 'quem' => 'Hiago'], $ck);
ok($c === 200 && glob($tmp . '/onboard-logo/c*') === [], 'anonimizar apaga o arquivo da logo');
[$c] = api('POST', 'acao=estado', ['id' => $id, 'estado' => 'ativo', 'quem' => 'Hiago'], $ck);
ok($c === 409, 'anonimizado não volta a ativo: 409');

proc_terminate($proc);
echo $falhas === 0 ? "OK ($total verificacoes)\n" : "$falhas FALHA(S) de $total\n";
exit($falhas === 0 ? 0 : 1);

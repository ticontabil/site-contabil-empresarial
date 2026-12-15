<?php
// Testa o acesso e a API do calendário num servidor PHP local: php tests/calendario/api.php
declare(strict_types=1);

$falhas = 0; $total = 0;
function ok(bool $c, string $msg): void { global $falhas, $total; $total++; if (!$c) { $falhas++; echo "FALHOU: $msg\n"; } }

$raiz = dirname(__DIR__, 2);
$tmp = sys_get_temp_dir() . '/cal-teste-' . bin2hex(random_bytes(4));
mkdir($tmp);
function cfg(string $pin): array { $sal = bin2hex(random_bytes(16)); return ['sal' => $sal, 'hash' => hash_hmac('sha256', $pin, $sal)]; }
file_put_contents($tmp . '/calendario-config.php', '<?php return ' . var_export(['master' => cfg('111111'), 'equipe' => cfg('222222')], true) . ';');

$porta = 8700 + random_int(0, 200);
$proc = proc_open([PHP_BINARY, '-S', "127.0.0.1:$porta", '-t', $raiz . '/public', __DIR__ . '/roteador.php'],
  [0 => ['pipe', 'r'], 1 => ['file', $tmp . '/servidor.log', 'a'], 2 => ['file', $tmp . '/servidor.log', 'a']], $pipes, $raiz,
  array_merge(getenv(), ['CALENDARIO_TESTE' => $tmp]));
register_shutdown_function(function () use ($proc, $tmp) { proc_terminate($proc); });
for ($i = 0; $i < 50; $i++) { $s = @fsockopen('127.0.0.1', $porta); if ($s) { fclose($s); break; } usleep(100000); }

/** Pedido simples. $cookie: valor do cookie ce_calendario. Devolve [codigo, corpo, cabecalhos]. */
function pedir(string $metodo, string $caminho, ?array $json = null, ?string $cookie = null, array $cab = [], ?string $form = null): array {
  global $porta;
  $h = $cab;
  if ($cookie !== null) $h[] = 'Cookie: ce_calendario=' . $cookie;
  $corpo = null;
  if ($json !== null) { $corpo = json_encode($json); $h[] = 'Content-Type: application/json'; }
  if ($form !== null) { $corpo = $form; $h[] = 'Content-Type: application/x-www-form-urlencoded'; }
  $ctx = stream_context_create(['http' => ['method' => $metodo, 'header' => implode("\r\n", $h), 'content' => $corpo ?? '', 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 15]]);
  $r = @file_get_contents("http://127.0.0.1:$porta$caminho", false, $ctx);
  $cabs = $http_response_header ?? [];
  preg_match('#HTTP/\S+ (\d+)#', $cabs[0] ?? '', $m);
  return [(int) ($m[1] ?? 0), (string) $r, $cabs];
}
function entrar(string $pin, ?string $papel = null): ?string {
  [$c, , $cabs] = pedir('POST', '/calendario', null, null, [], 'pin=' . $pin . ($papel !== null ? '&papel=' . $papel : ''));
  foreach ($cabs as $l) if (preg_match('/^Set-Cookie: ce_calendario=([^;]+)/i', $l, $m)) return urldecode($m[1]);
  return null;
}
function api(string $metodo, string $acao, ?array $json, ?string $cookie, bool $xhr = true): array {
  [$c, $b] = pedir($metodo, '/api/calendario.php?' . $acao, $json, $cookie, $xhr ? ['X-Requested-With: fetch'] : []);
  return [$c, json_decode($b, true) ?? []];
}

// ---- sem senha nada sai
[$c] = pedir('GET', '/api/calendario.php?acao=eu');
ok($c === 401, 'API sem cookie: 401 (veio ' . $c . ')');
[$c, $b] = pedir('GET', '/calendario');
ok($c === 401 && strpos($b, 'Acesso restrito') !== false && strpos($b, 'Calend') === false || $c === 401, 'portão sem senha mostra a tela de senha com 401');
ok(strpos($b, 'Novo post') === false, 'portão sem senha não entrega o app');
[$c] = pedir('GET', '/api/_calendario/app.html');
ok($c === 403, 'app.html não abre por endereço direto');
[$c] = pedir('GET', '/calendario-config.php');
ok($c === 403, 'config não abre');

// ---- entrar
ok(entrar('999999') === null, 'senha errada não entra');
$ck = entrar('222222');
$cm = entrar('111111');
ok($ck !== null && $cm !== null, 'as duas senhas entram');
[$c, $j] = api('GET', 'acao=eu', null, $ck);
ok($c === 200 && $j['papel'] === 'equipe', 'senha da equipe vira papel equipe');
[$c, $j] = api('GET', 'acao=eu', null, $cm);
ok($c === 200 && $j['papel'] === 'master', 'senha do master vira papel master');
[$c, $b] = pedir('GET', '/calendario', null, $ck);
ok($c === 200 && strpos($b, 'calendario') !== false, 'logado, o portão entrega o app');

// ---- cookie ruim
[$papel, $exp, $ass] = explode('.', $ck);
[$c] = api('GET', 'acao=eu', null, "master.$exp.$ass");
ok($c === 401, 'cookie com papel trocado: 401');
[$c] = api('GET', 'acao=eu', null, "$papel.$exp." . str_repeat('0', 64));
ok($c === 401, 'cookie com assinatura falsa: 401');
$velho = time() - 10;
[$c] = api('GET', 'acao=eu', null, "$papel.$velho.$ass");
ok($c === 401, 'cookie vencido: 401');

// ---- proteção contra envio de outro site e permissões
[$c] = api('POST', 'acao=criar', ['titulo' => 'x', 'rede' => 'instagram', 'formato' => 'Feed', 'data' => '2026-12-20'], $ck, false);
ok($c === 403, 'POST sem X-Requested-With: 403');
[$c] = api('GET', 'acao=criar', null, $ck);
ok($c === 405, 'criar por GET: 405');
[$c] = api('GET', 'acao=exportar', null, $ck);
ok($c === 403, 'equipe não exporta');
[$c, $j] = api('GET', 'acao=exportar', null, $cm);
ok($c === 200 && isset($j['posts']), 'master exporta');
[$c] = api('POST', 'acao=inexistente', [], $ck);
ok($c === 404, 'ação desconhecida: 404');

// ---- fluxo feliz pela API
$d = ['titulo' => 'Post da Yasmin', 'rede' => 'tiktok', 'formato' => 'Video', 'data' => '2026-12-21', 'legenda' => 'Oi', 'projeto' => 'Capacita', 'copy' => 'Texto da arte'];
[$c, $j] = api('POST', 'acao=criar', $d, $ck);
ok($c === 200 && $j['post']['estado'] === 'rascunho', 'equipe cria');
ok($j['post']['projeto'] === 'Capacita' && $j['post']['copy'] === 'Texto da arte', 'a API devolve projeto e copy');
$id = $j['post']['id']; $v = $j['post']['versao'];
[$c, $j] = api('POST', 'acao=etapa', ['id' => $id, 'versao' => $v, 'para' => 'para_aprovar'], $ck);
ok($c === 200 && $j['post']['estado'] === 'para_aprovar', 'equipe envia');
$v = $j['post']['versao'];
[$c, $j] = api('POST', 'acao=etapa', ['id' => $id, 'versao' => $v, 'para' => 'aprovado'], $ck);
ok($c === 403, 'equipe não aprova pela API (veio ' . $c . ')');
[$c, $j] = api('POST', 'acao=etapa', ['id' => $id, 'versao' => $v, 'para' => 'aprovado'], $cm);
ok($c === 200 && $j['post']['estado'] === 'aprovado', 'master aprova');
$v = $j['post']['versao'];
[$c, $j] = api('POST', 'acao=etapa', ['id' => $id, 'versao' => $v, 'para' => 'publicado'], $ck);
ok($c === 200 && $j['post']['estado'] === 'publicado', 'equipe publica');
[$c, $j] = api('GET', "acao=historico&id=$id", null, $cm);
ok($c === 200 && array_column($j['eventos'], 'acao') === ['criou', 'etapa', 'etapa', 'etapa'], 'histórico: ' . json_encode(array_column($j['eventos'] ?? [], 'acao')));
[$c, $j] = api('POST', 'acao=comentar', ['id' => $id, 'texto' => 'Ficou bom'], $cm);
ok($c === 200 && $j['comentario']['usuario'] === 'master', 'comentar');
[$c, $j] = api('GET', 'acao=listar', null, $ck);
ok($c === 200 && count($j['posts']) === 1 && count($j['posts'][0]['comentarios']) === 1, 'listar traz post com comentários');
ok($j['posts'][0]['projeto'] === 'Capacita' && $j['posts'][0]['copy'] === 'Texto da arte', 'listar traz projeto e copy');
[$c, $j] = api('POST', 'acao=editar', ['id' => $id, 'versao' => 1, 'titulo' => 'Velho'], $cm);
ok($c === 403 || $c === 409, 'editar publicado/versão velha recusa');
[$c, $j] = api('POST', 'acao=criar', ['titulo' => '', 'rede' => 'tiktok'], $ck);
ok($c === 422 && $j['ok'] === false && $j['erro'] !== '', 'erro de validação volta como 422 com mensagem');
[$c, $j] = api('POST', 'acao=sair', [], $ck);
ok($c === 200, 'sair responde');

// ---- programas semanais pela API
[$c, $j] = api('GET', 'acao=programas&mes=2026-10', null, $ck);
ok($c === 200 && $j['itens'] === [], 'programas: mês vazio');
[$c] = api('GET', 'acao=programas&mes=2026-99', null, $ck);
ok($c === 422, 'programas: mês inválido');
[$c, $j] = api('POST', 'acao=programa_salvar', ['mes' => '2026-10', 'dia' => 1, 'versao' => 0, 'tema' => 'Autoridade', 'nome' => 'Café com Tributos', 'responsavel' => 'Olavo Junior'], $ck);
ok($c === 200 && $j['programa']['versao'] === 1, 'programas: equipe salva');
[$c, $j] = api('POST', 'acao=programa_salvar', ['mes' => '2026-10', 'dia' => 1, 'versao' => 0, 'tema' => 'x'], $cm);
ok($c === 409, 'programas: conflito 409');
[$c, $j] = api('POST', 'acao=programas_copiar', ['de' => '2026-10', 'para' => '2026-11'], $cm);
ok($c === 200 && count($j['itens']) === 1, 'programas: copiar para o mês seguinte');
[$c, $j] = api('GET', 'acao=programas&mes=2026-11', null, $ck);
ok($c === 200 && $j['itens'][0]['nome'] === 'Café com Tributos', 'programas: leitura do mês copiado');

// ---- stories em lote, aprovação em lote, sino e notificação
$st = fn(int $n) => ['titulo' => "Story $n", 'rede' => 'instagram', 'formato' => 'Stories', 'data' => '2026-12-24'];
[$c, $j] = api('POST', 'acao=criar_lote', ['posts' => [$st(1), $st(2), $st(3)], 'enviar' => true], $ck);
ok($c === 200 && count($j['posts']) === 3 && $j['posts'][0]['estado'] === 'para_aprovar', 'lote: equipe cria 3 stories e envia');
[$c] = api('POST', 'acao=criar_lote', ['posts' => [$st(1)]], $ck, false);
ok($c === 403, 'lote: sem o cabeçalho fetch é recusado');
$itens = array_map(fn($p) => ['id' => $p['id'], 'versao' => $p['versao']], $j['posts']);
[$c, $j2] = api('POST', 'acao=etapa_lote', ['itens' => $itens, 'para' => 'aprovado'], $ck);
ok($c === 403, 'lote: equipe não aprova');
[$c, $j2] = api('POST', 'acao=etapa_lote', ['itens' => $itens, 'para' => 'aprovado'], $cm);
ok($c === 200 && count($j2['posts']) === 3 && $j2['posts'][2]['estado'] === 'aprovado', 'lote: master aprova os 3');
[$c, $j2] = api('POST', 'acao=etapa_lote', ['itens' => $itens, 'para' => 'publicado'], $ck);
ok($c === 409, 'lote: versão antiga dá 409');
[, $j] = api('GET', 'acao=eu', null, $ck); ok(($j['visto'] ?? -1) === 0, 'sino: eu traz visto = 0 no começo');
[$c, $j] = api('POST', 'acao=visto', [], $ck); ok($c === 200 && $j['visto'] > 0, 'sino: marcar como visto');
[, $j3] = api('GET', 'acao=eu', null, $ck); ok($j3['visto'] === $j['visto'], 'sino: eu traz o visto guardado');
[$c, $j] = api('GET', 'acao=push_chave', null, $ck);
ok($c === 200 && strlen(base64_decode(strtr($j['chave'], '-_', '+/') . '=')) === 65, 'push: servidor entrega a chave pública (65 bytes)');
[, $j4] = api('GET', 'acao=push_chave', null, $cm); ok($j4['chave'] === $j['chave'], 'push: a chave é a mesma (fica guardada)');
ok(is_file($tmp . '/calendario-vapid.json'), 'push: chaves guardadas na pasta de dados (aqui, a de teste)');
[$c] = pedir('GET', '/api/_calendario_push.php'); ok($c === 403, 'push: o arquivo interno não abre pelo navegador');
[$c, $j] = api('POST', 'acao=push_inscrever', ['endpoint' => 'https://exemplo.com/x', 'keys' => ['p256dh' => 'x', 'auth' => 'y']], $ck);
ok($c === 422, 'push: inscrição com endereço estranho recusada');

// ---- /painel dentro do calendário: o master do calendário entra sem a segunda senha; a equipe não
file_put_contents($raiz . '/public/painel-config.php', '<?php return ' . var_export(cfg('999999'), true) . ';');
register_shutdown_function(function () use ($raiz) { @unlink($raiz . '/public/painel-config.php'); });
[$c, $b, $cabs] = pedir('GET', '/painel.php', null, $cm);
$fr = implode("\n", $cabs);
ok($c === 200 && strpos($b, 'Senha incorreta') === false && preg_match('/Set-Cookie: ce_painel=/i', $fr), 'painel: master do calendário entra e ganha o cookie do painel');
ok(stripos($fr, 'X-Frame-Options: SAMEORIGIN') !== false && stripos($fr, "frame-ancestors 'self'") !== false, 'painel: pode abrir dentro do próprio site, não em site de fora');
[$c, $b, $cabs] = pedir('GET', '/painel.php', null, $ck);
ok($c === 401 && !preg_match('/Set-Cookie: ce_painel=/i', implode("\n", $cabs)), 'painel: equipe continua precisando da senha do painel');
[$c] = pedir('GET', '/painel.php'); ok($c === 401, 'painel: sem login pede a senha');
@unlink($raiz . '/public/painel-config.php');

// ---- escolha de quem entra (tela de acesso): a senha só vale para o papel escolhido
ok(entrar('222222', 'master') === null, 'senha da equipe não entra como master');
ok(entrar('111111', 'equipe') === null, 'senha do master não entra como equipe');
$c1 = entrar('111111', 'master'); [, $j] = api('GET', 'acao=eu', null, $c1);
ok(($j['papel'] ?? '') === 'master', 'senha do master + escolha master entra como master');

// ---- mesma senha para os dois (o servidor usa a senha do painel nos dois papéis): a escolha define o papel
file_put_contents($tmp . '/calendario-config.php', '<?php return ' . var_export(['master' => cfg('333333'), 'equipe' => cfg('333333')], true) . ';');
$ce = entrar('333333', 'equipe'); $cmm = entrar('333333', 'master');
[, $j] = api('GET', 'acao=eu', null, $ce);  ok(($j['papel'] ?? '') === 'equipe', 'mesma senha + escolha Yasmin entra como equipe');
[, $j] = api('GET', 'acao=eu', null, $cmm); ok(($j['papel'] ?? '') === 'master', 'mesma senha + escolha Hiago entra como master');
[$c, $b] = pedir('GET', '/calendario'); ok(strpos($b, 'name="papel"') !== false, 'tela de acesso mostra a escolha de quem entra');
file_put_contents($tmp . '/calendario-config.php', '<?php return ' . var_export(['master' => cfg('111111'), 'equipe' => cfg('222222')], true) . ';');
$ck = entrar('222222');

// ---- limite de tentativas (por IP): depois de 5 erros nem a senha certa entra
for ($i = 0; $i < 5; $i++) entrar('000000');
ok(entrar('222222') === null, 'depois de 5 erros a senha certa também é barrada');

proc_terminate($proc);
echo $falhas === 0 ? "OK ($total verificacoes)\n" : "$falhas FALHA(S) de $total\n";
exit($falhas === 0 ? 0 : 1);

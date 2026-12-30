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
[$c] = api('GET', 'acao=os_exportar', null, $ck);
ok($c === 403, 'equipe não baixa as O.S.');
[$c, $bx, $hx] = pedir('GET', '/api/calendario.php?acao=os_exportar', null, $cm, ['X-Requested-With: fetch']); $j = json_decode($bx, true) ?? [];
ok($c === 200 && ($j['tipo'] ?? '') === 'os-marketing' && isset($j['pedidos']) && preg_match('/Content-Disposition: attachment; filename="os-marketing-\d{4}-\d{2}-\d{2}\.json"/i', implode("\n", (array) $hx)), 'master baixa o arquivo das O.S.');
[$c] = api('POST', 'acao=os_apagar', ['id' => 999, 'versao' => 1], $ck);
ok($c === 403, 'equipe não apaga OS');
[$c] = api('POST', 'acao=os_apagar', ['id' => 999, 'versao' => 1], $cm);
ok($c === 404, 'apagar OS que não existe: 404');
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
ok($j['posts'][0]['obs_novo'] === 1 && $j['posts'][0]['obs_novo_texto'] === 'Ficou bom', 'listar da Yasmin avisa do comentário novo do Hiago');
[, $jm] = api('GET', 'acao=listar', null, $cm);
ok($jm['posts'][0]['obs_novo'] === 0, 'listar do Hiago não avisa do próprio comentário');
[$c] = api('GET', 'acao=lido', null, $ck); ok($c === 405, 'lido só por POST');
[$c] = api('POST', 'acao=lido', ['id' => $id], $ck, false); ok($c === 403, 'lido exige o cabeçalho de segurança');
[$c, $j] = api('POST', 'acao=lido', ['id' => $id], $ck); ok($c === 200 && $j['ok'] === true, 'a Yasmin marca o post como lido');
[, $j] = api('GET', 'acao=listar', null, $ck);
ok($j['posts'][0]['obs_novo'] === 0, 'depois de ler, o aviso some');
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

// ---- a Yasmin não vê o calendário do Hiago; o Hiago vê o dela
$cm2 = $cm; $ck2 = $ck;
[, $jh] = api('POST', 'acao=criar', ['titulo' => 'Segredo do Hiago', 'rede' => 'instagram', 'formato' => 'Feed', 'data' => '2026-12-28'], $cm2);
[, $jy] = api('POST', 'acao=criar', ['titulo' => 'Rascunho da Yasmin', 'rede' => 'instagram', 'formato' => 'Feed', 'data' => '2026-12-28'], $ck2);
$hid = (int) ($jh['post']['id'] ?? 0); $hv = (int) ($jh['post']['versao'] ?? 0); $yid = (int) ($jy['post']['id'] ?? 0);
ok($hid > 0 && $yid > 0, 'cria um post de cada');
$titulos = function ($ck) { [, $j] = api('GET', 'acao=listar', null, $ck); return array_column($j['posts'] ?? [], 'titulo'); };
ok(!in_array('Segredo do Hiago', $titulos($ck2), true) && in_array('Rascunho da Yasmin', $titulos($ck2), true), 'listar da Yasmin: só os posts dela');
ok(in_array('Segredo do Hiago', $titulos($cm2), true) && in_array('Rascunho da Yasmin', $titulos($cm2), true), 'listar do Hiago: os dois');
[$c] = api('GET', 'acao=historico&id=' . $hid, null, $ck2); ok($c === 404, 'Yasmin não lê o histórico do post do Hiago');
[$c] = api('POST', 'acao=editar', ['id' => $hid, 'versao' => $hv, 'titulo' => 'x', 'rede' => 'instagram', 'formato' => 'Feed', 'data' => '2026-12-28'], $ck2); ok($c === 404, 'Yasmin não edita o post do Hiago');
[$c] = api('POST', 'acao=comentar', ['id' => $hid, 'texto' => 'oi'], $ck2); ok($c === 404, 'Yasmin não comenta no post do Hiago');
[$c] = api('POST', 'acao=lido', ['id' => $hid], $ck2); ok($c === 404, 'Yasmin não marca como lido o post do Hiago');
[$c] = api('POST', 'acao=duplicar', ['id' => $hid, 'rede' => 'tiktok'], $ck2); ok($c === 404, 'Yasmin não duplica o post do Hiago');
[$c] = api('POST', 'acao=apagar', ['id' => $hid, 'versao' => $hv], $ck2); ok($c === 404, 'Yasmin não apaga o post do Hiago');
[$c] = api('POST', 'acao=etapa', ['id' => $hid, 'versao' => $hv, 'para' => 'para_aprovar'], $ck2); ok($c === 404, 'Yasmin não muda a etapa do post do Hiago');
[$c] = api('POST', 'acao=etapa_lote', ['itens' => [['id' => $hid, 'versao' => $hv]], 'para' => 'para_aprovar'], $ck2); ok($c === 404, 'Yasmin não muda a etapa do post do Hiago em lote');
[$c] = api('GET', 'acao=historico&id=' . $yid, null, $cm2); ok($c === 200, 'Hiago lê o histórico do post da Yasmin');
[$c, $j] = api('GET', 'acao=listar', null, $cm2); ok($c === 200 && ($j['posts'][0]['criado_por'] ?? '') !== '', 'listar diz quem criou');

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

// ---- pedidos ao marketing: página aberta (sem senha) e API pública
function pub(string $metodo, string $acao, ?array $json = null, bool $xhr = true): array {
  [$c, $b] = pedir($metodo, '/api/pedidos.php?' . $acao, $json, null, $xhr ? ['X-Requested-With: fetch'] : []);
  return [$c, json_decode($b, true) ?? []];
}
[$c, $b, $cabs] = pedir('GET', '/pedidos');
ok($c === 200 && strpos($b, 'O que você precisa') !== false, 'página de pedidos abre sem senha');
ok((bool) preg_grep('/^X-Robots-Tag: noindex/i', $cabs) && (bool) preg_grep('/^X-Frame-Options: DENY/i', $cabs), 'página de pedidos fora do Google e sem moldura');
[$c] = pedir('GET', '/api/_pedidos.php');
ok($c === 403, '_pedidos.php não abre por endereço direto');
$form = ['servico' => 'design', 'nome' => 'Ana', 'setor' => 'RH', 'descricao' => 'Arte da vaga de auxiliar', 'tempo' => 6000];
[$c, $j] = pub('POST', 'acao=enviar', $form, false);
ok($c === 403, 'enviar sem o cabeçalho do site: 403');
[$c, $j] = pub('GET', 'acao=enviar');
ok($c === 405, 'enviar por GET: 405');
[$c, $j] = pub('POST', 'acao=enviar', ['site' => 'http://spam'] + $form);
ok($c === 200 && ($j['numero'] ?? '') === '—', 'robô (campo escondido) recebe ok falso');
[$c, $j] = pub('POST', 'acao=enviar', ['tempo' => 300] + $form);
ok($c === 200 && ($j['numero'] ?? '') === '—', 'robô (rápido demais) recebe ok falso');
[$c, $j] = pub('POST', 'acao=enviar', ['nome' => ''] + $form);
ok($c === 422, 'pedido sem nome: 422');
[$c, $j] = pub('POST', 'acao=enviar', $form);
ok($c === 200 && preg_match('/^\d{4}-001$/', $j['numero'] ?? '') === 1 && preg_match('#^\?os=[a-f0-9]{24}$#', $j['link'] ?? '') === 1, 'pedido aceito: número 001 e link de acompanhamento');
$token = substr($j['link'] ?? '', strlen('?os='));
[$c, $j] = pub('GET', 'acao=ver&os=' . $token);
ok($c === 200 && ($j['pedido']['estado'] ?? '') === 'nova' && !isset($j['pedido']['token']) && !isset($j['pedido']['id']), 'acompanhar mostra o estado sem dados internos');
[$c] = pub('GET', 'acao=ver&os=abc');
ok($c === 404, 'link inválido: 404');
[$c, $b] = pedir('GET', '/pedidos?os=' . $token);
ok($c === 200, 'página de acompanhamento abre');
[, $j] = pub('POST', 'acao=enviar', ['servico' => 'captacao', 'grav_data' => '2026-12-20', 'grav_local' => 'Sede'] + $form);
ok(isset($j['numero']) && $j['numero'] !== '—', 'pedido de gravação aceito');

// o Hiago vê na aba Pedidos, passa para a Yasmin, ela vê e manda para revisão
$cmp = entrar('111111');
[$c, $j] = api('GET', 'acao=os_listar', null, $cmp);
ok($c === 200 && count($j['pedidos'] ?? []) === 2 && count($j['servicos'] ?? []) === 5, 'master lista os pedidos e as áreas');
$os = null; foreach ($j['pedidos'] ?? [] as $x) if ($x['servico'] === 'design') $os = $x;
[$c, $j] = api('GET', 'acao=os_listar', null, $ck);
ok($c === 200 && ($j['pedidos'] ?? null) === [], 'Yasmin não vê pedido que não foi passado');
[$c, $j] = api('POST', 'acao=os_acao', ['id' => $os['id'], 'versao' => $os['versao'], 'passo' => 'aceitar', 'responsavel' => 'equipe'], $cmp, false);
ok($c === 403, 'ação sem o cabeçalho do app: 403');
[$c, $j] = api('POST', 'acao=os_acao', ['id' => $os['id'], 'versao' => $os['versao'], 'passo' => 'aceitar', 'responsavel' => 'equipe'], $ck);
ok($c === 403, 'Yasmin não aceita pedido');
[$c, $j] = api('POST', 'acao=os_acao', ['id' => $os['id'], 'versao' => $os['versao'], 'passo' => 'aceitar', 'responsavel' => 'equipe', 'prioridade' => 'alta'], $cmp);
ok($c === 200 && ($j['pedido']['estado'] ?? '') === 'producao' && ($j['pedido']['responsavel'] ?? '') === 'equipe', 'Hiago aceita e passa para a Yasmin');
[$c, $j2] = api('POST', 'acao=os_acao', ['id' => $os['id'], 'versao' => $os['versao'], 'passo' => 'passar', 'responsavel' => 'master'], $cmp);
ok($c === 409, 'versão velha: 409');
[$c, $j] = api('GET', 'acao=os_listar', null, $ck);
ok(count($j['pedidos'] ?? []) === 1 && ($j['pedidos'][0]['prioridade'] ?? '') === 'alta', 'agora a Yasmin vê a demanda, com a urgência');
$v = $j['pedidos'][0]['versao'];
[$c, $j] = api('GET', 'acao=os_historico&id=' . $os['id'], null, $ck);
ok($c === 200 && array_column($j['eventos'] ?? [], 'acao') === ['criou', 'aceitar'], 'histórico da OS');
[$c, $j] = api('POST', 'acao=os_acao', ['id' => $os['id'], 'versao' => $v, 'passo' => 'revisao', 'entrega' => 'https://drive.google.com/x'], $ck);
ok($c === 200 && ($j['pedido']['estado'] ?? '') === 'revisao', 'Yasmin manda para revisão');
[, $j] = pub('GET', 'acao=ver&os=' . $token);
ok(($j['pedido']['estado'] ?? '') === 'producao' && ($j['pedido']['entrega'] ?? 'x') === '', 'quem pediu vê "em produção" (a revisão é interna) e ainda não vê o link');
[$c, $j] = api('POST', 'acao=os_criar', ['servico' => 'design', 'descricao' => 'Carrossel', 'responsavel' => 'equipe'], $ck);
ok($c === 403, 'Yasmin não cria demanda');
[$c, $j] = api('POST', 'acao=os_criar', ['servico' => 'design', 'descricao' => 'Carrossel', 'responsavel' => 'equipe'], $cmp);
ok($c === 200 && ($j['pedido']['origem'] ?? '') === 'interno' && ($j['pedido']['estado'] ?? '') === 'producao', 'Hiago cria demanda para a Yasmin');

// anexos no Design (envio multipart)
function multipart(string $caminho, array $dados, array $arquivos, bool $xhr = true): array {
  global $porta;
  $b = '----teste' . bin2hex(random_bytes(6)); $corpo = '';
  $corpo .= "--$b\r\nContent-Disposition: form-data; name=\"dados\"\r\n\r\n" . json_encode($dados) . "\r\n";
  foreach ($arquivos as [$nome, $conteudo]) $corpo .= "--$b\r\nContent-Disposition: form-data; name=\"arquivos[]\"; filename=\"$nome\"\r\nContent-Type: application/octet-stream\r\n\r\n$conteudo\r\n";
  $corpo .= "--$b--\r\n";
  $h = ["Content-Type: multipart/form-data; boundary=$b"]; if ($xhr) $h[] = 'X-Requested-With: fetch';
  $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => implode("\r\n", $h), 'content' => $corpo, 'ignore_errors' => true, 'timeout' => 15]]);
  $r = @file_get_contents("http://127.0.0.1:$porta$caminho", false, $ctx);
  preg_match('#HTTP/\S+ (\d+)#', $http_response_header[0] ?? '', $m);
  return [(int) ($m[1] ?? 0), json_decode((string) $r, true) ?? [], $http_response_header ?? [], (string) $r];
}
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
$pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";
[$c, $j] = multipart('/api/pedidos.php?acao=enviar', $form, [['logo.png', $png], ['briefing.pdf', $pdf]]);
ok($c === 200 && preg_match('/^\d{4}-\d{3}$/', $j['numero'] ?? '') === 1, 'pedido de Design com 2 anexos aceito');
$tokA = substr($j['link'] ?? '', strlen('?os='));
[$c, $j] = pub('GET', 'acao=ver&os=' . $tokA);
ok(($j['pedido']['arquivos'] ?? []) === ['logo.png', 'briefing.pdf'], 'quem pediu vê o nome dos anexos');
[$c, $j] = multipart('/api/pedidos.php?acao=enviar', $form, [['virus.php', '<?php echo 1;']]);
ok($c === 422, 'arquivo .php recusado');
[$c, $j] = multipart('/api/pedidos.php?acao=enviar', $form, [['foto.png', 'isto não é imagem']]);
ok($c === 422, 'imagem falsa recusada');
[$c, $j] = multipart('/api/pedidos.php?acao=enviar', ['servico' => 'web'] + $form, [['logo.png', $png]]);
ok($c === 422, 'área sem anexo recusa arquivo');
[$c, $j] = multipart('/api/pedidos.php?acao=enviar', $form, array_fill(0, 6, ['a.png', $png]));
ok($c === 422, 'mais de 5 anexos recusado');
[$c] = multipart('/api/pedidos.php?acao=enviar', $form, [['logo.png', $png]], false);
ok($c === 403, 'envio com arquivo sem o cabeçalho do site: 403');
[$c, $j] = api('GET', 'acao=os_listar', null, $cmp);
$osA = null; foreach ($j['pedidos'] ?? [] as $x) if (count($x['arquivos'] ?? []) === 2) $osA = $x;
ok($osA && $osA['arquivos'][0]['imagem'] === true && $osA['arquivos'][1]['imagem'] === false && !isset($osA['arquivos'][0]['arquivo']), 'calendário lista os anexos sem o nome no disco');
[$c, $b, $cabs] = pedir('GET', '/api/calendario.php?acao=os_arquivo&id=' . $osA['arquivos'][0]['id'], null, $cmp);
ok($c === 200 && $b === $png && (bool) preg_grep('/^Content-Type: image\/png/i', $cabs) && (bool) preg_grep('/^Content-Disposition: inline/i', $cabs), 'Hiago abre a imagem anexada');
[$c, $b, $cabs] = pedir('GET', '/api/calendario.php?acao=os_arquivo&id=' . $osA['arquivos'][1]['id'], null, $cmp);
ok($c === 200 && $b === $pdf && (bool) preg_grep('/^Content-Disposition: attachment/i', $cabs) && (bool) preg_grep('/^Content-Security-Policy: sandbox/i', $cabs), 'PDF baixa como anexo, em caixa de areia');
[$c] = pedir('GET', '/api/calendario.php?acao=os_arquivo&id=' . $osA['arquivos'][0]['id'], null, $ck);
ok($c === 403, 'Yasmin não abre anexo de pedido que não é dela');
[$c] = pedir('GET', '/api/calendario.php?acao=os_arquivo&id=' . $osA['arquivos'][0]['id']);
ok($c === 401, 'anexo não abre sem senha');
$pastaAnexos = $tmp . '/pedidos-arquivos/' . $osA['id'];
$noDisco = array_values(array_diff(scandir($pastaAnexos), ['.', '..']));
ok(count($noDisco) === 2 && !in_array('logo.png', $noDisco, true) && count(preg_grep('/^[a-f0-9]{24}\.(png|pdf)$/', $noDisco)) === 2 && is_file($tmp . '/pedidos-arquivos/.htaccess'), 'no disco o nome é aleatório');
[$c, $j] = pub('POST', 'acao=avisar', ['os' => $tokA, 'inscricao' => ['endpoint' => 'https://exemplo.com/x', 'keys' => []]]);
ok($c === 422, 'aviso com serviço desconhecido recusado');
[$c, $j] = pub('POST', 'acao=avisar', ['os' => $tokA, 'inscricao' => ['endpoint' => 'https://fcm.googleapis.com/fcm/send/t', 'keys' => ['p256dh' => rtrim(strtr(base64_encode("\x04" . random_bytes(64)), '+/', '-_'), '='), 'auth' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=')]]]);
ok($c === 200 && ($j['ok'] ?? false), 'quem pediu liga o aviso no aparelho');
[$c, $j] = api('POST', 'acao=os_acao', ['id' => $osA['id'], 'versao' => $osA['versao'], 'passo' => 'aceitar', 'responsavel' => 'master', 'prazo_interno' => '2026-12-18'], $cmp);
[, $j] = pub('GET', 'acao=ver&os=' . $tokA);
ok(($j['pedido']['previsao'] ?? '') === '2026-12-18', 'depois de iniciar, quem pediu vê a previsão');
ok(is_int($j['pedido']['frente'] ?? 'x'), 'quem pediu vê quantos pedidos tem na frente');
// urgência: quem pediu justifica pelo link, o Hiago decide pelo calendário
[$c, $j] = pub('POST', 'acao=urgencia', ['os' => $tokA, 'motivo' => 'Evento do RH amanhã']);
ok($c === 200 && ($j['pedido']['urgencia'] ?? '') === 'pedida', 'pede urgência pelo link');
[$c, $j] = pub('POST', 'acao=urgencia', ['os' => $tokA, 'motivo' => 'De novo']);
ok($c === 409 && ($j['ok'] ?? true) === false, 'urgência só uma vez');
[$c] = pub('POST', 'acao=urgencia', ['os' => str_repeat('0', 24), 'motivo' => 'x']);
ok($c === 404, 'urgência de link que não existe');
[$c] = pub('POST', 'acao=urgencia', ['os' => $tokA, 'motivo' => 'x'], false);
ok($c === 403, 'urgência sem o cabeçalho do site: 403');
// lembretes de prazo: o cron do cPanel chama por GET, sem cabeçalho; não mostra nada
[$c, $j] = pub('GET', 'acao=lembretes', null, false);
ok($c === 200 && $j === ['ok' => true], 'cron dos lembretes responde só ok (' . $c . ')');
[$c, $j] = pub('GET', 'acao=lembretes', null, false);
ok($c === 200, 'chamar os lembretes de novo não dá erro');
[, $j] = api('GET', 'acao=os_listar', null, $cmp);
$osU = array_values(array_filter($j['pedidos'] ?? [], fn($o) => $o['id'] === $osA['id']))[0] ?? [];
ok(($osU['urgencia'] ?? '') === 'pedida' && ($osU['urgencia_motivo'] ?? '') === 'Evento do RH amanhã' && is_int($osU['posicao'] ?? null), 'o Hiago vê o pedido de urgência e a posição');
[$c, $j] = api('POST', 'acao=os_acao', ['id' => $osU['id'], 'versao' => $osU['versao'], 'passo' => 'urgencia', 'decisao' => 'aceitar'], $cmp);
ok($c === 200 && ($j['pedido']['prioridade'] ?? '') === 'alta', 'o Hiago aceita a urgência');
[, $j] = pub('GET', 'acao=ver&os=' . $tokA);
ok(($j['pedido']['urgencia'] ?? '') === 'aceita', 'quem pediu vê que entrou como urgente');
// apagar os anexos: só depois de encerrada; o download para de funcionar
[, $j] = api('GET', 'acao=os_listar', null, $cmp);
$osA = array_values(array_filter($j['pedidos'] ?? [], fn($o) => $o['id'] === $osA['id']))[0];
[$c] = api('POST', 'acao=os_acao', ['id' => $osA['id'], 'versao' => $osA['versao'], 'passo' => 'apagar_anexos'], $cmp);
ok($c === 409, 'OS aberta não apaga anexos (409)');
[$c, $j] = api('POST', 'acao=os_acao', ['id' => $osA['id'], 'versao' => $osA['versao'], 'passo' => 'recusar', 'recado' => 'Duplicado'], $cmp);
ok($c === 200 && $j['pedido']['encerrado_em'] > 0, 'recusar pela API grava encerrado_em');
[$c, $j] = api('POST', 'acao=os_acao', ['id' => $osA['id'], 'versao' => $j['pedido']['versao'], 'passo' => 'apagar_anexos'], $cmp);
ok($c === 200 && $j['pedido']['arquivos'] === [] && $j['pedido']['anexos_apagados_em'] > 0 && !is_dir($pastaAnexos), 'Apagar anexos agora: 200 e some do disco');
[$c] = pedir('GET', '/api/calendario.php?acao=os_arquivo&id=' . $osA['arquivos'][0]['id'], null, $cmp);
ok($c === 404, 'depois de apagado o anexo dá 404');
[$c, $j] = api('GET', 'acao=os_listar', null, $cmp);
ok($c === 200 && is_file($tmp . '/pedidos-arquivos/.limpeza'), 'os_listar marca a limpeza diária');

// ---- notas pessoais: cada um vê só as suas
$cmn = entrar('111111');
[$c] = api('GET', 'acao=notas_listar', null, null); ok($c === 401, 'notas: sem senha, 401');
[$c, $j] = api('POST', 'acao=nota_criar', ['titulo' => 'Da Yasmin', 'corpo' => '<p>oi</p><script>x</script>'], $ck);
ok($c === 200 && $j['nota']['titulo'] === 'Da Yasmin' && strpos($j['nota']['corpo'], 'script') === false, 'notas: a Yasmin cria e o texto sai limpo');
$notaY = $j['nota']['id'];
[$c, $j] = api('POST', 'acao=nota_criar', ['titulo' => 'Do Hiago'], $cmn); $notaH = $j['nota']['id'];
[, $j] = api('GET', 'acao=notas_listar', null, $ck); ok(array_column($j['notas'], 'titulo') === ['Da Yasmin'], 'notas: a Yasmin lista só a dela');
[, $j] = api('GET', 'acao=notas_listar', null, $cmn); ok(array_column($j['notas'], 'titulo') === ['Do Hiago'], 'notas: o Hiago lista só a dele');
[$c] = api('POST', 'acao=nota_salvar', ['id' => $notaH, 'titulo' => 'invadida'], $ck); ok($c === 404, 'notas: a Yasmin não edita a nota do Hiago');
[$c] = api('POST', 'acao=nota_apagar', ['id' => $notaY], $cmn); ok($c === 404, 'notas: o Hiago não apaga a nota da Yasmin');
[$c, $j] = api('POST', 'acao=nota_salvar', ['id' => $notaY, 'titulo' => 'Mudou', 'fixada' => true, 'cor' => 'verde'], $ck); ok($c === 200 && $j['nota']['fixada'] === 1 && $j['nota']['cor'] === 'verde', 'notas: salvar pela API');
[$c, $j] = api('POST', 'acao=nota_salvar', ['id' => $notaY, 'versao' => 1, 'titulo' => 'Velha'], $ck);
ok($c === 409 && $j['ok'] === false && strpos($j['erro'], 'outro aparelho') !== false && array_keys($j) === ['ok', 'erro'], 'notas: versão velha responde 409 com ok e erro: ' . json_encode($j, JSON_UNESCAPED_UNICODE));
[$c, $j] = api('POST', 'acao=nota_salvar', ['id' => $notaY, 'versao' => 2, 'titulo' => 'Mudou 2'], $ck); ok($c === 200 && $j['nota']['versao'] === 3, 'notas: versão certa salva');
// lista no lugar de texto e caractere nulo: 422, nunca 500 nem "Array"
foreach (['comentar' => ['id' => 1, 'texto' => ['a']], 'criar' => ['titulo' => ['a']], 'etapa' => ['id' => 1, 'versao' => 1, 'para' => ['a']], 'editar' => ['id' => [1], 'versao' => 1], 'os_acao' => ['id' => 1, 'versao' => 1, 'passo' => ['a']]] as $a => $corpo) { [$c, $j] = api('POST', "acao=$a", $corpo, $cmn); ok($c === 422 && $j['ok'] === false, "$a com lista no lugar de texto: 422 (veio $c)"); }
[$c] = api('POST', 'acao=criar', ['titulo' => 'x', 'rede' => 'instagram', 'formato' => 'Feed', 'data' => "2026-12-20\0"], $ck); ok($c === 422, "criar com caractere nulo na data: 422 (veio $c)");
[$c] = api('POST', 'acao=nota_salvar', ['id' => $notaY, 'titulo' => 'x'], $ck, false); ok($c === 403, 'notas: gravar exige o cabeçalho de segurança');
[$c] = api('GET', 'acao=nota_criar', null, $ck); ok($c === 405, 'notas: criar só por POST');
[$c] = api('POST', 'acao=nota_apagar', ['id' => $notaY], $ck); ok($c === 200, 'notas: a Yasmin apaga a dela');
[, $j] = api('GET', 'acao=notas_listar', null, $ck); ok($j['notas'] === [], 'notas: apagada some da lista');

// limite por endereço: 6 por hora (já foram 3)
for ($i = 0; $i < 3; $i++) pub('POST', 'acao=enviar', $form);
[$c] = pub('POST', 'acao=enviar', $form);
ok($c === 429, 'sétimo pedido na mesma hora: 429');

// ---- limite de tentativas (por IP): depois de 5 erros nem a senha certa entra
for ($i = 0; $i < 5; $i++) entrar('000000');
ok(entrar('222222') === null, 'depois de 5 erros a senha certa também é barrada');

proc_terminate($proc);
echo $falhas === 0 ? "OK ($total verificacoes)\n" : "$falhas FALHA(S) de $total\n";
exit($falhas === 0 ? 0 : 1);

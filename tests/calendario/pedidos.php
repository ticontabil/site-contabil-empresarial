<?php
// Testes das regras dos pedidos ao marketing (OS): php tests/calendario/pedidos.php
declare(strict_types=1);
require __DIR__ . '/../../public/api/_pedidos.php';
require __DIR__ . '/../../public/api/_calendario_push.php';

$falhas = 0; $total = 0;
function ok(bool $c, string $msg): void { global $falhas, $total; $total++; if (!$c) { $falhas++; echo "FALHOU: $msg\n"; } }
function erro(callable $f, int $http, string $msg): void {
  try { $f(); ok(false, "$msg (nao deu erro)"); }
  catch (CalErro $e) { ok($e->http === $http, "$msg (esperava $http, veio {$e->http}: {$e->getMessage()})"); }
}
function pedido(array $extra = []): array {
  return $extra + ['servico' => 'design', 'nome' => 'Ana', 'setor' => 'RH', 'descricao' => 'Arte para vaga de auxiliar fiscal', 'prazo' => '2026-12-22'];
}
function acoes(PDO $db, string $papel, int $id): array { return array_column(osHistorico($db, $papel, $id), 'acao'); }

$db = calBanco(':memory:');
$ano = agoraBrasilia()->format('Y');

// ---- pedido pela página
$p = osCriar($db, null, pedido(), 'ip-a');
ok($p['estado'] === 'nova' && $p['origem'] === 'site' && $p['versao'] === 1, 'pedido da página nasce como novo');
ok($p['numero'] === "$ano-001" && preg_match('/^[a-f0-9]{24}$/', $p['token']) === 1, 'número do ano e link secreto');
ok($p['servico_nome'] === 'Design', 'nome da área');
ok(!isset($p['ip']), 'o endereço não sai na lista');
ok(osCriar($db, null, pedido(), 'ip-b')['numero'] === "$ano-002", 'números seguem em ordem');
erro(fn() => osCriar($db, null, pedido(['servico' => 'xyz']), 'ip-a'), 422, 'serviço que não existe');
erro(fn() => osCriar($db, null, pedido(['nome' => '']), 'ip-a'), 422, 'sem nome');
foreach (['prazo', 'grav_data'] as $k) foreach (["\0", "2026-12-22\0"] as $v) erro(fn() => osCriar($db, null, pedido([$k => $v]), 'ip-a'), 422, "$k com caractere nulo");
foreach (['servico', 'nome', 'setor', 'descricao', 'prazo', 'links', 'grav_hora'] as $k) erro(fn() => osCriar($db, null, pedido([$k => ['a']]), 'ip-a'), 422, "lista no campo $k");
erro(fn() => osCriar($db, null, pedido(['setor' => ' ']), 'ip-a'), 422, 'sem setor');
erro(fn() => osCriar($db, null, pedido(['descricao' => '']), 'ip-a'), 422, 'sem descrição');
erro(fn() => osCriar($db, null, pedido(['prazo' => '2026-02-31']), 'ip-a'), 422, 'data inválida');
erro(fn() => osCriar($db, null, pedido(['links' => 'javascript:alert(1)']), 'ip-a'), 422, 'link só http(s)');
ok(osCriar($db, null, pedido(['servico' => 'captacao', 'descricao' => 'Editar a palestra de ontem']), 'ip-e')['grav_data'] === '', 'captação só de edição vai sem dia nem local');
ok(osCriar($db, null, pedido(['servico' => 'endomarketing']), 'ip-e')['servico_nome'] === 'Endomarketing', 'área Endomarketing');
erro(fn() => osCriar($db, null, pedido(['servico' => 'edicao']), 'ip-e'), 422, 'Edição de vídeo não é mais área');
$g = osCriar($db, null, pedido(['servico' => 'captacao', 'grav_data' => '2026-12-20', 'grav_hora' => '14:30', 'grav_local' => 'Escritório do cliente']), 'ip-a');
ok($g['grav_data'] === '2026-12-20' && $g['grav_local'] === 'Escritório do cliente', 'gravação guarda dia e local');
ok(osCriar($db, null, pedido(['projeto' => 'Inventada']), 'ip-c')['projeto'] === 'Contábil Empresarial', 'empresa desconhecida vira a principal');

// ---- limite por endereço
for ($i = 0; $i < 4; $i++) osCriar($db, null, pedido(), 'ip-a');
erro(fn() => osCriar($db, null, pedido(), 'ip-a'), 429, 'mais de 6 pedidos por hora do mesmo endereço');
ok(osCriar($db, null, pedido(), 'ip-z')['estado'] === 'nova', 'outro endereço continua pedindo');

// ---- o master aceita e passa para a Yasmin
erro(fn() => osAcao($db, 'master', $p['id'], 1, 'aceitar', []), 422, 'aceitar sem dizer quem faz');
erro(fn() => osAcao($db, 'master', $p['id'], 9, 'aceitar', ['responsavel' => 'equipe']), 409, 'versão velha');
erro(fn() => osAcao($db, 'equipe', $p['id'], 1, 'aceitar', ['responsavel' => 'equipe']), 403, 'a Yasmin não aceita pedido que não é dela');
$p = osAcao($db, 'master', $p['id'], 1, 'aceitar', ['responsavel' => 'equipe', 'prazo_interno' => '2026-12-21', 'prioridade' => 'alta']);
ok($p['estado'] === 'producao' && $p['responsavel'] === 'equipe' && $p['prioridade'] === 'alta' && $p['prazo_interno'] === '2026-12-21', 'aceitar passa para a Yasmin com prazo e urgência');
$m = osMensagem('master', 'aceitar', $p);
ok($m['destino'] === 'equipe' && strpos($m['msg']['titulo'], 'Hiago passou uma demanda') === 0 && $m['msg']['url'] === 'https://calendario.contabilempresarial.com.br/?os=' . $p['id'], 'aviso no celular da Yasmin');

// ---- a Yasmin vê só o que é dela
$ids = array_column(osListar($db, 'equipe'), 'id');
ok($ids === [$p['id']], 'a Yasmin só vê o que foi passado para ela');
ok(count(osListar($db, 'master')) >= 8, 'o master vê todos');
erro(fn() => osHistorico($db, 'equipe', $g['id']), 403, 'a Yasmin não abre pedido de outro');
erro(fn() => osAcao($db, 'equipe', $p['id'], $p['versao'], 'entregar', []), 403, 'a Yasmin não entrega direto');
$p = osAcao($db, 'equipe', $p['id'], $p['versao'], 'revisao', ['entrega' => 'https://drive.google.com/x', 'obs' => 'Duas opções']);
ok($p['estado'] === 'revisao' && $p['entrega'] === 'https://drive.google.com/x', 'a Yasmin envia para revisão com o link');
ok(osMensagem('equipe', 'revisao', $p)['destino'] === 'master', 'aviso de revisão vai para o Hiago');
erro(fn() => osAcao($db, 'equipe', $p['id'], $p['versao'], 'revisao', []), 409, 'não envia duas vezes');

// ---- ajustes e entrega
erro(fn() => osAcao($db, 'master', $p['id'], $p['versao'], 'ajustes', ['motivo' => '']), 422, 'ajustes sem motivo');
$p = osAcao($db, 'master', $p['id'], $p['versao'], 'ajustes', ['motivo' => 'Trocar a cor']);
ok($p['estado'] === 'producao', 'ajustes volta para produção');
ok(osMensagem('master', 'ajustes', $p, ['motivo' => 'Trocar a cor'])['msg']['corpo'] === 'Trocar a cor', 'aviso de ajustes leva o motivo');
$p = osAcao($db, 'equipe', $p['id'], $p['versao'], 'revisao', []);
ok($p['entrega'] === 'https://drive.google.com/x', 'sem link novo, mantém o anterior');
$p = osAcao($db, 'master', $p['id'], $p['versao'], 'entregar', ['recado' => 'Arte na pasta do RH']);
ok($p['estado'] === 'entregue' && $p['recado'] === 'Arte na pasta do RH', 'entregar guarda o recado');
ok(acoes($db, 'master', $p['id']) === ['criou', 'aceitar', 'revisao', 'ajustes', 'revisao', 'entregar'], 'histórico completo');
$pub = osPublico($db, osPorToken($db, $p['token']));
ok($pub['estado'] === 'entregue' && $pub['entrega'] === 'https://drive.google.com/x' && $pub['recado'] === 'Arte na pasta do RH', 'quem pediu vê a entrega e o recado');
ok(!isset($pub['responsavel']) && !isset($pub['token']) && !isset($pub['id']), 'quem pediu não vê dados internos');
ok(array_column($pub['linha'], 'texto') === ['Pedido recebido', 'Em produção', 'Entregue'], 'linha do tempo simples (sem a revisão interna)');
$p = osAcao($db, 'master', $p['id'], $p['versao'], 'reabrir', []);
ok($p['estado'] === 'producao' && $p['recado'] === '', 'reabrir volta para produção');

// ---- pedir informação e resposta pelo link
$q = osPorToken($db, $g['token']);
erro(fn() => osComplementar($db, $q['token'], 'oi'), 409, 'responder sem pergunta');
erro(fn() => osAcao($db, 'master', $q['id'], $q['versao'], 'pedir_info', ['recado' => '']), 422, 'pergunta vazia');
$q = osAcao($db, 'master', $q['id'], $q['versao'], 'pedir_info', ['recado' => 'Quem vai aparecer no vídeo?']);
$pub = osPublico($db, osPorToken($db, $q['token']));
ok($pub['estado'] === 'aguardando' && $pub['recado'] === 'Quem vai aparecer no vídeo?', 'quem pediu vê a pergunta');
$q = osComplementar($db, $q['token'], 'O sócio, Dr. Paulo');
ok($q['estado'] === 'nova' && strpos($q['descricao'], 'O sócio, Dr. Paulo') !== false, 'a resposta entra no pedido e volta para novo');
ok(osMensagem(null, 'complemento', $q, ['texto' => 'O sócio'])['destino'] === 'master', 'aviso da resposta vai para o Hiago');
erro(fn() => osPorToken($db, 'abc'), 404, 'link inválido');
erro(fn() => osPorToken($db, str_repeat('0', 24)), 404, 'link que não existe');

// ---- recusar
$q = osAcao($db, 'master', $q['id'], $q['versao'], 'recusar', ['recado' => 'Sem agenda nesta data']);
ok($q['estado'] === 'recusada' && osPublico($db, $q)['rotulo'] === 'Não vai ser feito', 'recusar mostra o motivo para quem pediu');
erro(fn() => osAcao($db, 'master', $q['id'], $q['versao'], 'entregar', []), 409, 'não entrega recusado');

// ---- demanda criada pelo Hiago
erro(fn() => osCriar($db, 'equipe', pedido()), 403, 'a Yasmin não cria demanda');
erro(fn() => osCriar($db, 'master', ['servico' => 'design', 'descricao' => 'Carrossel do IR']), 422, 'demanda sem quem faz');
$d = osCriar($db, 'master', ['servico' => 'design', 'descricao' => 'Carrossel do IR', 'responsavel' => 'equipe', 'prazo_interno' => '2026-12-28']);
ok($d['estado'] === 'producao' && $d['origem'] === 'interno' && $d['nome'] === 'Hiago' && $d['setor'] === 'Marketing', 'demanda interna já entra em produção');
ok(osMensagem('master', 'criou', $d)['destino'] === 'equipe', 'demanda para a Yasmin avisa no celular dela');
ok(osMensagem('master', 'criou', osCriar($db, 'master', ['servico' => 'design', 'descricao' => 'x', 'responsavel' => 'master'])) === null, 'demanda para ele mesmo não avisa ninguém');
ok(osMensagem(null, 'criou', $g)['destino'] === 'master', 'pedido novo avisa o Hiago');

// ---- quem pediu: aviso no aparelho e prazo
$a = osCriar($db, null, pedido(['descricao' => "Arte da vaga de auxiliar fiscal\nSegunda linha"]), 'ip-w');
ok(osTitulo($a) === 'Design: Arte da vaga de auxiliar fiscal', 'título curto: área e começo da descrição');
ok(osMensagemQuemPediu('criou', $a) === null, 'pedido novo não avisa quem pediu');
$a = osAcao($db, 'master', $a['id'], $a['versao'], 'aceitar', ['responsavel' => 'equipe', 'prazo_interno' => '2026-12-18']);
$m = osMensagemQuemPediu('aceitar', $a);
ok($m['pedido_id'] === $a['id'] && strpos($m['msg']['titulo'], 'Seu pedido começou') === 0 && strpos($m['msg']['corpo'], 'Previsão de entrega: 18/12') === 0, 'iniciar avisa quem pediu com o prazo');
ok($m['msg']['url'] === 'https://pedidos.contabilempresarial.com.br/?os=' . $a['token'], 'o aviso abre o link do pedido');
ok(osPublico($db, osPorToken($db, $a['token']))['previsao'] === '2026-12-18', 'quem pediu vê a previsão de entrega');
$antes = $a;
$a = osAcao($db, 'master', $a['id'], $a['versao'], 'passar', ['responsavel' => 'equipe', 'prazo_interno' => '2026-12-21']);
ok(strpos(osMensagemQuemPediu('passar', $a, $antes)['msg']['titulo'], 'Prazo atualizado') === 0, 'mudar o prazo avisa quem pediu');
ok(osMensagemQuemPediu('passar', $a, $a) === null, 'salvar sem mudar o prazo não avisa');
$a = osAcao($db, 'master', $a['id'], $a['versao'], 'entregar', ['recado' => 'Pronto no Drive']);
ok(osMensagemQuemPediu('entregar', $a)['msg']['corpo'] === 'Pronto no Drive', 'entregar avisa com o recado');
ok(osPublico($db, $a)['previsao'] === '', 'entregue não mostra mais previsão');
ok(osMensagemQuemPediu('aceitar', $d) === null, 'demanda interna não avisa ninguém de fora');
ok(osPublico($db, $a)['arquivos'] === [] && osPedido($db, $a['id'])['arquivos'] === [], 'sem anexos, lista vazia');
ok(osArqNome('../../etc/<x>"a.php') === 'xa.php' && osArqNome('') === 'arquivo', 'nome do anexo sem caminho nem caracteres perigosos');
erro(fn() => osInscreverAviso($db, $a['token'], ['endpoint' => 'https://exemplo.com/x', 'keys' => ['p256dh' => 'a', 'auth' => 'b']]), 422, 'aviso com serviço desconhecido');
erro(fn() => osInscreverAviso($db, str_repeat('0', 24), []), 404, 'aviso de pedido que não existe');
$chave = pushB64("\x04" . random_bytes(64)); $seg = pushB64(random_bytes(16));
for ($i = 0; $i < 7; $i++) osInscreverAviso($db, $a['token'], ['endpoint' => 'https://fcm.googleapis.com/fcm/send/a' . $i, 'keys' => ['p256dh' => $chave, 'auth' => $seg]]);
osInscreverAviso($db, $a['token'], ['endpoint' => 'https://fcm.googleapis.com/fcm/send/a6', 'keys' => ['p256dh' => $chave, 'auth' => $seg]]);
ok((int) $db->query('SELECT COUNT(*) FROM pedidos_avisos WHERE pedido_id = ' . $a['id'])->fetchColumn() === 5, 'no máximo 5 aparelhos por pedido, sem repetir');

// ---- fila: quantos pedidos tem na frente (mesma ordem que o Hiago vê)
$f = calBanco(':memory:');
$a = osCriar($f, null, pedido(['prazo' => '']), 'f1');               // nova, sem prazo
$b = osCriar($f, null, pedido(['prazo' => '2026-12-20']), 'f2');     // nova, com prazo
$c = osCriar($f, 'master', pedido(['responsavel' => 'equipe', 'prazo_interno' => '2026-12-30']), ''); // interna, já começou
$d = osCriar($f, null, pedido(['prazo' => '']), 'f3');               // nova, sem prazo, chegou depois de $a
$fila = osFila($f);
ok(array_keys($fila) === [$c['id'], $b['id'], $a['id'], $d['id']], 'fila: começou > prazo > chegada');
ok($fila[$a['id']] === 2 && $fila[$c['id']] === 0, 'frente conta quem vem antes');
osAcao($f, 'master', $d['id'], 1, 'aceitar', ['responsavel' => 'equipe', 'prioridade' => 'alta']);
ok(array_key_first(osFila($f)) === $d['id'], 'urgente vai para o começo');
osAcao($f, 'master', $b['id'], 1, 'pedir_info', ['recado' => 'Qual tamanho?']);
ok(!isset(osFila($f)[$b['id']]) && osPublico($f, osPorToken($f, $b['token']))['frente'] === null, 'aguardando fica fora da fila');
ok(osPublico($f, osPorToken($f, $a['token']))['frente'] === 2, 'página recebe só o número');
ok(!preg_match('/"posicao"|"fila"/', json_encode(osPublico($f, osPorToken($f, $a['token'])))), 'página não recebe a fila, só o número');
ok(array_column(osListar($f, 'master'), 'posicao', 'id')[$a['id']] === 3, 'calendário recebe a posição 1-based');
ok(array_column(osListar($f, 'master'), 'posicao', 'id')[$b['id']] === null, 'fora da fila não tem posição');
ok(in_array('urgencia', array_column($f->query('PRAGMA table_info(pedidos)')->fetchAll(), 'name'), true), 'coluna urgencia existe');

// ---- urgência: quem pediu justifica, o Hiago decide
$u = osCriar($f, null, pedido(['urgente' => true, 'urgencia_motivo' => 'Evento amanhã']), 'u1');
ok($u['urgencia'] === 'pedida' && $u['urgencia_motivo'] === 'Evento amanhã' && $u['prioridade'] === 'normal', 'urgência no formulário não sobe sozinha');
erro(fn() => osCriar($f, null, pedido(['urgente' => true, 'urgencia_motivo' => ' ']), 'u1'), 422, 'urgência sem justificativa');
ok(osCriar($f, null, pedido(['urgencia_motivo' => 'sem marcar']), 'u4')['urgencia'] === '', 'sem marcar urgente não pede urgência');
$v = osCriar($f, null, pedido(), 'u2');
ok(osPedirUrgencia($f, $v['token'], 'Cliente pediu para hoje')['urgencia'] === 'pedida', 'pede urgência pelo link');
erro(fn() => osPedirUrgencia($f, $v['token'], 'De novo'), 409, 'só uma vez');
$v2 = osCriar($f, null, pedido(), 'u5');
erro(fn() => osPedirUrgencia($f, $v2['token'], str_repeat('a', 501)), 422, 'justificativa longa');
erro(fn() => osPedirUrgencia($f, $v2['token'], ''), 422, 'justificativa vazia');
erro(fn() => osPedirUrgencia($f, str_repeat('0', 24), 'x'), 404, 'link que não existe');
erro(fn() => osAcao($f, 'equipe', $v['id'], 2, 'urgencia', ['decisao' => 'aceitar']), 403, 'Yasmin não decide');
erro(fn() => osAcao($f, 'master', $v2['id'], 1, 'urgencia', ['decisao' => 'aceitar']), 409, 'não decide urgência que não foi pedida');
erro(fn() => osAcao($f, 'master', $v['id'], 2, 'urgencia', ['decisao' => 'talvez']), 422, 'decisão inválida');
$va = osAcao($f, 'master', $v['id'], 2, 'urgencia', ['decisao' => 'aceitar']);
ok($va['urgencia'] === 'aceita' && $va['prioridade'] === 'alta' && osFila($f)[$v['id']] === 1, 'aceita sobe na fila (só fica atrás da urgente que já começou)');
erro(fn() => osAcao($f, 'master', $v['id'], 3, 'urgencia', ['decisao' => 'negar']), 409, 'não decide duas vezes');
$un = osAcao($f, 'master', $u['id'], 1, 'urgencia', ['decisao' => 'negar']);
ok($un['urgencia'] === 'negada' && $un['prioridade'] === 'normal', 'negada segue normal');
ok(osMensagem(null, 'urgencia', $v)['destino'] === 'master' && str_starts_with(osMensagem(null, 'urgencia', $v)['msg']['titulo'], 'Pediu urgência · OS'), 'Hiago é avisado do pedido de urgência');
ok(str_starts_with(osMensagem(null, 'criou', $u)['msg']['titulo'], 'Pediu urgência') && str_contains(osMensagem(null, 'criou', $u)['msg']['corpo'], 'Evento amanhã'), 'pedido novo urgente avisa com a justificativa');
ok(str_starts_with(osMensagemQuemPediu('urgencia', $va)['msg']['titulo'], 'Seu pedido entrou como urgente') && str_starts_with(osMensagemQuemPediu('urgencia', $un)['msg']['titulo'], 'Seu pedido segue na fila normal'), 'quem pediu é avisado da decisão');
$pu = osPublico($f, osPorToken($f, $u['token']));
ok($pu['urgencia'] === 'negada' && in_array('Você pediu urgência', array_column($pu['linha'], 'texto'), true) && in_array('Segue na fila normal', array_column($pu['linha'], 'texto'), true), 'linha do tempo mostra pedido e decisão');
ok(!array_key_exists('urgencia_motivo', $pu) || $pu['urgencia_motivo'] === 'Evento amanhã', 'justificativa só a própria');
$e = osCriar($f, null, pedido(), 'u3'); osAcao($f, 'master', $e['id'], 1, 'recusar', ['recado' => 'Fora do escopo']);
erro(fn() => osPedirUrgencia($f, $e['token'], 'Por favor'), 409, 'recusada não pede urgência');
// urgência pedida e a OS entregue antes da decisão: não dá mais para decidir
$w = osCriar($f, null, pedido(['urgente' => '1', 'urgencia_motivo' => 'Evento amanhã']), 'u4');
osAcao($f, 'master', $w['id'], 1, 'aceitar', ['responsavel' => 'master']);
osAcao($f, 'master', $w['id'], 2, 'entregar', []);
erro(fn() => osAcao($f, 'master', $w['id'], 3, 'urgencia', ['decisao' => 'aceitar']), 409, 'OS entregue não decide urgência');

// ---------- limpeza dos anexos: 30 dias depois de encerrada ----------
$tmpArq = sys_get_temp_dir() . '/os-anexos-' . bin2hex(random_bytes(4));
mkdir($tmpArq); putenv('CALENDARIO_TESTE=' . $tmpArq);
$g = calBanco(':memory:');
function anexoFalso(PDO $db, int $id, string $nome, bool $noDisco = true): string {
  $pasta = osArqPasta() . '/' . $id; if (!is_dir($pasta)) mkdir($pasta, 0777, true);
  $arq = bin2hex(random_bytes(6)) . '.png';
  if ($noDisco) file_put_contents("$pasta/$arq", 'png');
  $db->prepare('INSERT INTO pedidos_arquivos (pedido_id, nome, arquivo, ext, tamanho, criado_em) VALUES (?, ?, ?, ?, ?, ?)')->execute([$id, $nome, $arq, 'png', 3, time()]);
  return "$pasta/$arq";
}
$x = osCriar($g, null, pedido(), 'l1'); $arqX = anexoFalso($g, $x['id'], 'ref.png');
osAcao($g, 'master', $x['id'], 1, 'aceitar', ['responsavel' => 'master']);
$xe = osAcao($g, 'master', $x['id'], 2, 'entregar', ['entrega' => 'https://drive.google.com/x']);
ok($xe['encerrado_em'] > 0, 'entregar grava encerrado_em');
$aberta = osCriar($g, null, pedido(), 'l2'); $arqAb = anexoFalso($g, $aberta['id'], 'aberta.png');
ok(osLimparAnexos($g, time()) === 0 && is_file($arqX), 'antes de 30 dias não apaga');
ok(osLimparAnexos($g, time() + 29 * 86400) === 0, 'com 29 dias ainda não apaga');
ok(osLimparAnexos($g, time() + 30 * 86400 + 5) === 1 && !is_file($arqX), 'depois de 30 dias apaga o arquivo');
$xv = osPedido($g, $x['id']);
ok($xv['arquivos'] === [] && $xv['anexos_apagados_em'] > 0, 'OS mostra que os anexos foram apagados');
ok(in_array('anexos_apagados', acoes($g, 'master', $x['id']), true), 'histórico registra a limpeza');
ok(is_file($arqAb) && count(osPedido($g, $aberta['id'])['arquivos']) === 1, 'OS aberta fica com os anexos');
ok(osLimparAnexos($g, time() + 90 * 86400) === 0, 'limpeza não repete na mesma OS');
erro(fn() => osAcao($g, 'master', $aberta['id'], 1, 'apagar_anexos', []), 409, 'OS aberta não apaga anexos');
// recusada + reabrir zera encerrado_em
$r = osCriar($g, null, pedido(), 'l3'); $arqR = anexoFalso($g, $r['id'], 'r.png');
$r = osAcao($g, 'master', $r['id'], 1, 'recusar', ['recado' => 'Fora do escopo']);
ok($r['encerrado_em'] > 0, 'recusar grava encerrado_em');
$r = osAcao($g, 'master', $r['id'], 2, 'reabrir', []);
ok($r['encerrado_em'] === 0, 'reabrir zera encerrado_em');
ok(osLimparAnexos($g, time() + 40 * 86400) === 0 && is_file($arqR), 'OS reaberta não é limpa');
// botão "Apagar anexos agora" e arquivo que sumiu do disco
$y = osCriar($g, null, pedido(), 'l4'); anexoFalso($g, $y['id'], 'sumiu.png', false); $arqY = anexoFalso($g, $y['id'], 'fica.png');
osAcao($g, 'master', $y['id'], 1, 'recusar', ['recado' => 'Duplicado']);
$g->exec("UPDATE pedidos SET responsavel = 'equipe' WHERE id = " . $y['id']);
erro(fn() => osAcao($g, 'equipe', $y['id'], 2, 'apagar_anexos', []), 403, 'só o Hiago apaga');
$y = osAcao($g, 'master', $y['id'], 2, 'apagar_anexos', []);
ok($y['arquivos'] === [] && $y['anexos_apagados_em'] > 0 && !is_file($arqY), 'Apagar anexos agora apaga, mesmo com um arquivo já sumido');
erro(fn() => osAcao($g, 'master', $y['id'], 3, 'apagar_anexos', []), 409, 'sem anexos não apaga de novo');
ok(osApagarAnexos($g, $x['id']) === 0, 'osApagarAnexos sem anexos devolve 0');
putenv('CALENDARIO_TESTE');
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmpArq, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
foreach ($it as $i) $i->isDir() ? rmdir($i->getPathname()) : unlink($i->getPathname());
rmdir($tmpArq);

// ---------- lembretes de prazo para o Hiago: vence amanhã e vence hoje, uma vez cada, só OS não entregues ----------
$L = calBanco(':memory:');
$hora = fn(string $q) => (new DateTime($q, new DateTimeZone('America/Sao_Paulo')))->getTimestamp();
$titulos = fn(array $l) => array_column($l, 'titulo');
$la = osCriar($L, null, pedido(['prazo' => '2026-12-22', 'descricao' => 'Arte do Natal']), 'r1');                       // nova, vence dia 22
$lb = osCriar($L, null, pedido(['prazo' => '2026-12-28', 'descricao' => 'Vídeo da equipe']), 'r2');                     // prazo interno dia 21, com o Hiago
$L->exec("UPDATE pedidos SET estado = 'producao', responsavel = 'master', prazo_interno = '2026-12-21' WHERE id = " . $lb['id']);
$lc = osCriar($L, null, pedido(['prazo' => '2026-12-22']), 'r3'); $L->exec("UPDATE pedidos SET estado = 'producao', responsavel = 'equipe' WHERE id = " . $lc['id']);
$ld = osCriar($L, null, pedido(['prazo' => '2026-12-22']), 'r4'); $L->exec("UPDATE pedidos SET estado = 'entregue' WHERE id = " . $ld['id']);
$le = osCriar($L, null, pedido(['prazo' => '2026-12-25']), 'r5');
$lf = osCriar($L, null, pedido(['prazo' => '2026-12-18']), 'r6');
$lg = osCriar($L, null, pedido(['prazo' => '2026-12-22']), 'r7'); $L->exec("UPDATE pedidos SET apagado = 1 WHERE id = " . $lg['id']);
ok(osLembretesPendentes($L, $hora('2026-12-21 07:30')) === [], 'antes das 8h não avisa');
$l1 = osLembretesPendentes($L, $hora('2026-12-21 08:05'));
ok(count($l1) === 2, 'às 8h avisa só as duas OS certas (' . count($l1) . ')');
ok(in_array('Vence amanhã · OS ' . $la['numero'], $titulos($l1), true), 'vence amanhã (prazo de quem pediu)');
ok(in_array('Vence hoje · OS ' . $lb['numero'], $titulos($l1), true), 'vence hoje (prazo interno vale mais que o pedido)');
$m = array_values(array_filter($l1, fn($x) => str_contains($x['titulo'], $la['numero'])))[0];
ok($m['url'] === 'https://calendario.contabilempresarial.com.br/?os=' . $la['id'] && str_contains($m['corpo'], 'Ana') && str_contains($m['corpo'], 'Arte do Natal'), 'aviso abre a OS e diz quem pediu e o quê');
ok(osLembretesPendentes($L, $hora('2026-12-21 15:00')) === [], 'o mesmo aviso não repete');
$L->exec("UPDATE pedidos SET prazo_interno = '2026-12-23' WHERE id = " . $lb['id']);
$l2 = osLembretesPendentes($L, $hora('2026-12-22 08:10'));
ok($titulos($l2) === ['Vence hoje · OS ' . $la['numero'], 'Vence amanhã · OS ' . $lb['numero']] || $titulos($l2) === ['Vence amanhã · OS ' . $lb['numero'], 'Vence hoje · OS ' . $la['numero']], 'no dia seguinte: vence hoje, e o prazo novo avisa de novo (' . implode(' | ', $titulos($l2)) . ')');
$lh = osCriar($L, null, pedido(['prazo' => '2026-12-22']), 'r8');
ok($titulos(osLembretesPendentes($L, $hora('2026-12-22 09:00'))) === ['Vence hoje · OS ' . $lh['numero']], 'OS que já chega vencendo hoje só recebe o aviso de hoje');
osAcao($L, 'master', $la['id'], 1, 'recusar', ['recado' => 'Fora do escopo']);
$L->exec("UPDATE pedidos SET lembrete_hoje = '' WHERE id = " . $la['id']);
ok(osLembretesPendentes($L, $hora('2026-12-22 10:00')) === [], 'OS recusada não avisa');

// ---- arquivo das O.S. para o Painel de Marketing (botão Baixar O.S.)
$X = calBanco(':memory:');
$xa = osCriar($X, null, pedido(['descricao' => "Arte do Natal\ncom a equipe", 'contato' => '64 99999-0000', 'prazo' => '2026-12-20']), 'x1');
$xb = osCriar($X, null, pedido(['servico' => 'web', 'setor' => 'Fiscal', 'nome' => 'Bia']), 'x2');
$xc = osCriar($X, null, pedido(['servico' => 'endomarketing']), 'x3');
$xa = osAcao($X, 'master', $xa['id'], 1, 'aceitar', ['responsavel' => 'equipe', 'prazo_interno' => '2026-12-19']);
$xa = osAcao($X, 'master', $xa['id'], $xa['versao'], 'entregar', ['entrega' => 'https://drive.google.com/x']);
osAcao($X, 'master', $xc['id'], 1, 'recusar', ['recado' => 'Fora do escopo']);
$X->exec("UPDATE pedidos SET apagado = 1 WHERE id = " . osCriar($X, null, pedido(), 'x4')['id']);
$ex = osExportar($X);
ok($ex['tipo'] === 'os-marketing' && $ex['versao'] === 1 && preg_match('/^\d{4}-\d{2}-\d{2}T/', $ex['gerado_em']) === 1, 'arquivo diz o que é, a versão e quando foi gerado');
ok(count($ex['pedidos']) === 3, 'leva todas as OS, menos as apagadas');
$ea = array_values(array_filter($ex['pedidos'], fn($x) => $x['numero'] === $xa['numero']))[0];
$hojeBr = agoraBrasilia()->format('Y-m-d');
ok($ea['area'] === 'Design' && $ea['setor'] === 'RH' && $ea['nome'] === 'Ana' && $ea['titulo'] === 'Design: Arte do Natal', 'área, setor, quem pediu e o título');
ok($ea['estado'] === 'entregue' && $ea['estado_nome'] === 'Entregue' && $ea['entregue'] === $hojeBr && $ea['criado'] === $hojeBr, 'situação e datas (entregue hoje)');
ok($ea['prazo'] === '2026-12-19' && $ea['prazo_pedido'] === '2026-12-20' && $ea['responsavel'] === 'Yasmin', 'prazo combinado vale mais que o pedido; quem fez');
ok(!isset($ea['contato']) && !isset($ea['token']) && !isset($ea['ip']) && !isset($ea['descricao']) && !isset($ea['entrega']), 'não leva contato, link secreto, endereço, descrição nem link da entrega');
$ec = array_values(array_filter($ex['pedidos'], fn($x) => $x['numero'] === $xc['numero']))[0];
ok($ec['estado'] === 'recusada' && $ec['entregue'] === '' && $ec['encerrado'] === $hojeBr, 'recusada não conta como entregue');
$eb = array_values(array_filter($ex['pedidos'], fn($x) => $x['numero'] === $xb['numero']))[0];
ok($eb['estado_nome'] === 'Novo' && $eb['area'] === 'Web design' && $eb['responsavel'] === 'Hiago' && $eb['encerrado'] === '', 'OS nova ainda sem responsável fica com o Hiago');

// ---- apagar OS (as de teste): só o master; some de tudo e os anexos saem do disco
$A = calBanco(':memory:');
$aa = osCriar($A, null, pedido(), 'a1');
$ab = osCriar($A, null, pedido(['servico' => 'web']), 'a2');
erro(fn() => osApagar($A, 'equipe', $aa['id'], 1), 403, 'a Yasmin não apaga OS');
erro(fn() => osApagar($A, 'master', $aa['id'], 9), 409, 'apagar com versão velha');
$pastaA = osArqPasta() . '/' . $aa['id']; @mkdir($pastaA, 0777, true); file_put_contents($pastaA . '/x.png', 'x');
$A->prepare('INSERT INTO pedidos_arquivos (pedido_id, nome, arquivo, ext, tamanho, criado_em) VALUES (?, ?, ?, ?, ?, ?)')->execute([$aa['id'], 'x.png', 'x.png', 'png', 1, time()]);
osApagar($A, 'master', $aa['id'], 1);
ok(!in_array($aa['id'], array_column(osListar($A, 'master'), 'id'), true), 'OS apagada some da lista');
ok(count(osExportar($A)['pedidos']) === 1, 'OS apagada não vai no arquivo das O.S.');
erro(fn() => osPorToken($A, $aa['token']), 404, 'o link de quem pediu deixa de abrir');
ok(!is_file($pastaA . '/x.png') && (int) $A->query('SELECT COUNT(*) FROM pedidos_arquivos WHERE pedido_id = ' . $aa['id'])->fetchColumn() === 0, 'anexos apagados do disco e do banco');
erro(fn() => osApagar($A, 'master', $aa['id'], 2), 404, 'apagar de novo: não encontrada');
ok(array_column(osListar($A, 'master'), 'id') === [$ab['id']], 'a outra OS continua');
ok(osCriar($A, null, pedido(), 'a3')['numero'] !== $aa['numero'], 'número da apagada não é reaproveitado');

echo $falhas === 0 ? "OK ($total verificacoes)\n" : "$falhas FALHA(S) de $total\n";
exit($falhas === 0 ? 0 : 1);

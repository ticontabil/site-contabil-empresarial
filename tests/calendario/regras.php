<?php
// Testes das regras do calendário (linha de comando): php tests/calendario/regras.php
declare(strict_types=1);
require __DIR__ . '/../../public/api/_calendario.php';

$falhas = 0; $total = 0;
function ok(bool $c, string $msg): void { global $falhas, $total; $total++; if (!$c) { $falhas++; echo "FALHOU: $msg\n"; } }
function erro(callable $f, int $http, string $msg): void {
  try { $f(); ok(false, "$msg (nao deu erro)"); }
  catch (CalErro $e) { ok($e->http === $http, "$msg (esperava $http, veio {$e->http}: {$e->getMessage()})"); }
}
function novoPost(PDO $db, string $papel = 'equipe', array $extra = []): array {
  return calCriar($db, $papel, $extra + ['titulo' => 'Post teste', 'rede' => 'instagram', 'formato' => 'Reels', 'data' => '2026-12-20', 'legenda' => 'Legenda']);
}
function eventos(PDO $db, int $id): array { return array_column(calHistorico($db, $id), 'acao'); }

// ---- criar e validar
$db = calBanco(':memory:');
$p = novoPost($db);
ok($p['estado'] === 'rascunho' && $p['versao'] === 1 && $p['criado_por'] === 'equipe', 'criar nasce em rascunho, versao 1');
ok(eventos($db, $p['id']) === ['criou'], 'criar gera evento criou');
erro(fn() => calCriar($db, 'equipe', ['titulo' => '', 'rede' => 'instagram', 'formato' => 'Feed', 'data' => '2026-12-20']), 422, 'titulo vazio');
erro(fn() => calCriar($db, 'equipe', ['titulo' => 'x', 'rede' => 'facebook', 'formato' => 'Feed', 'data' => '2026-12-20']), 422, 'rede invalida');
erro(fn() => calCriar($db, 'equipe', ['titulo' => 'x', 'rede' => 'tiktok', 'formato' => 'Reels', 'data' => '2026-12-20']), 422, 'formato que nao existe na rede');
erro(fn() => calCriar($db, 'equipe', ['titulo' => 'x', 'rede' => 'instagram', 'formato' => 'Feed', 'data' => '2026-13-45']), 422, 'data invalida');
erro(fn() => calCriar($db, 'equipe', ['titulo' => 'x', 'rede' => 'instagram', 'formato' => 'Feed', 'data' => '2026-12-20', 'hora' => '25:99']), 422, 'hora invalida');
erro(fn() => calCriar($db, 'equipe', ['titulo' => 'x', 'rede' => 'instagram', 'formato' => 'Feed', 'data' => '2026-12-20', 'arte' => 'javascript:alert(1)']), 422, 'link da arte so http(s)');
// lista no lugar de texto e caractere nulo na data: recusados, em vez de virar "Array" ou erro 500
$bom = ['titulo' => 'x', 'rede' => 'instagram', 'formato' => 'Feed', 'data' => '2026-12-20'];
foreach (['titulo', 'projeto', 'rede', 'formato', 'tipo', 'data', 'hora', 'copy', 'legenda', 'arte', 'obs'] as $k) erro(fn() => calCriar($db, 'equipe', [$k => ['a']] + $bom), 422, "lista no campo $k");
foreach (["\0", "\x002026-12-20", "2026-12-20\0", "2026-12-20\n"] as $v) erro(fn() => calCriar($db, 'equipe', ['data' => $v] + $bom), 422, 'data com caractere estranho: ' . json_encode($v));
erro(fn() => calCriarLote($db, 'equipe', [['titulo' => ['a']] + $bom], false), 422, 'lista no título de um item do lote');
erro(fn() => calCriar($db, 'estranho', ['titulo' => 'x', 'rede' => 'instagram', 'formato' => 'Feed', 'data' => '2026-12-20']), 403, 'papel desconhecido');

$tk = calCriar($db, 'equipe', ['titulo' => 'Story TikTok', 'rede' => 'tiktok', 'formato' => 'Stories', 'data' => '2026-12-20']);
ok($tk['formato'] === 'Stories', 'TikTok aceita Stories');

$tp = calCriar($db, 'equipe', ['titulo' => 'Com tipo', 'rede' => 'instagram', 'formato' => 'Reels', 'tipo' => 'Campanha', 'data' => '2026-12-20']);
ok($tp['tipo'] === 'Campanha', 'criar guarda o tipo');
erro(fn() => calCriar($db, 'equipe', ['titulo' => 'x', 'rede' => 'instagram', 'formato' => 'Feed', 'tipo' => str_repeat('a', 31), 'data' => '2026-12-20']), 422, 'tipo longo demais');
ok(calCriar($db, 'equipe', ['titulo' => 'x', 'rede' => 'instagram', 'formato' => 'Feed', 'tipo' => ' Datas especiais ', 'data' => '2026-12-20'])['tipo'] === 'Datas especiais', 'tipo livre, sem espacos nas pontas');
$tp2 = calMudarEtapa($db, 'master', $tp['id'], 1, 'aprovado');
$tp2 = calEditar($db, 'master', $tp['id'], $tp2['versao'], ['tipo' => 'Trend']);
ok($tp2['tipo'] === 'Trend' && $tp2['estado'] === 'rascunho', 'mudar o tipo de aprovado derruba a aprovacao');
ok(calDuplicar($db, 'equipe', $tp['id'], 'linkedin')['tipo'] === 'Trend', 'duplicar leva o tipo');
// ---- projeto e copy
ok($tp['projeto'] === 'Contábil Empresarial', 'sem projeto informado, vai para o Contábil Empresarial');
$pc = calCriar($db, 'equipe', ['titulo' => 'Do Capacita', 'projeto' => ' Capacita ', 'copy' => "Slide 1: título\nSlide 2: texto", 'rede' => 'instagram', 'formato' => 'Carrossel', 'data' => '2026-12-21']);
ok($pc['projeto'] === 'Capacita' && $pc['copy'] === "Slide 1: título\nSlide 2: texto", 'criar guarda projeto (sem espaços nas pontas) e copy');
erro(fn() => calCriar($db, 'equipe', ['titulo' => 'x', 'projeto' => str_repeat('a', 31), 'rede' => 'instagram', 'formato' => 'Feed', 'data' => '2026-12-21']), 422, 'projeto longo demais');
erro(fn() => calCriar($db, 'equipe', ['titulo' => 'x', 'copy' => str_repeat('a', 5001), 'rede' => 'instagram', 'formato' => 'Feed', 'data' => '2026-12-21']), 422, 'copy longa demais');
$pc2 = calEditar($db, 'equipe', $pc['id'], $pc['versao'], ['copy' => 'Texto novo na arte']);
ok($pc2['copy'] === 'Texto novo na arte' && $pc2['projeto'] === 'Capacita' && $pc2['versao'] === $pc['versao'] + 1, 'editar a copy mantém o projeto e sobe a versão');
$pc3 = calEditar($db, 'equipe', $pc2['id'], $pc2['versao'], ['projeto' => 'Nexxos']);
ok($pc3['projeto'] === 'Nexxos', 'dá para trocar o post de projeto');
ok(calDuplicar($db, 'equipe', $pc3['id'], 'tiktok')['projeto'] === 'Nexxos', 'duplicar leva o projeto');
ok(calDuplicar($db, 'equipe', $pc3['id'], 'linkedin')['copy'] === 'Texto novo na arte', 'duplicar leva a copy');
$evP = array_values(array_filter(calHistorico($db, $pc3['id']), fn($e) => $e['acao'] === 'editou'));
ok(isset(end($evP)['detalhe']['campos']['projeto']), 'o histórico registra a troca de projeto');
// banco criado antes do campo tipo ganha a coluna sem perder dados
$ant = sys_get_temp_dir() . '/cal-antigo-' . bin2hex(random_bytes(3)) . '.sqlite';
$pdoAnt = new PDO('sqlite:' . $ant);
$pdoAnt->exec("CREATE TABLE posts (id INTEGER PRIMARY KEY AUTOINCREMENT, titulo TEXT NOT NULL, rede TEXT NOT NULL, formato TEXT NOT NULL, data TEXT NOT NULL, hora TEXT NOT NULL DEFAULT '', legenda TEXT NOT NULL DEFAULT '', arte TEXT NOT NULL DEFAULT '', obs TEXT NOT NULL DEFAULT '', estado TEXT NOT NULL DEFAULT 'rascunho', versao INTEGER NOT NULL DEFAULT 1, apagado INTEGER NOT NULL DEFAULT 0, criado_por TEXT NOT NULL, criado_em INTEGER NOT NULL, atualizado_em INTEGER NOT NULL)");
$pdoAnt->exec("INSERT INTO posts (titulo, rede, formato, data, criado_por, criado_em, atualizado_em) VALUES ('Antigo', 'instagram', 'Feed', '2026-12-01', 'equipe', 1, 1)");
unset($pdoAnt);
$dbAnt = calBanco($ant);
// avisos ligados no endereço antigo do calendário saem uma vez só (dez/2026: calendario.contabilempresarial.com.br)
$arqPush = sys_get_temp_dir() . '/cal-push-' . bin2hex(random_bytes(4)) . '.sqlite';
$dbP = new PDO('sqlite:' . $arqPush); $dbP->exec("CREATE TABLE push_inscricoes (id INTEGER PRIMARY KEY AUTOINCREMENT, papel TEXT NOT NULL, endpoint TEXT NOT NULL UNIQUE, p256dh TEXT NOT NULL, auth TEXT NOT NULL, criado_em INTEGER NOT NULL)");
$dbP->exec("INSERT INTO push_inscricoes (papel, endpoint, p256dh, auth, criado_em) VALUES ('master', 'https://fcm.googleapis.com/antigo', 'x', 'y', 1)"); $dbP = null;
$dbP = calBanco($arqPush);
ok((int) $dbP->query('SELECT COUNT(*) FROM push_inscricoes')->fetchColumn() === 0, 'migração: os avisos do endereço antigo saem');
$dbP->exec("INSERT INTO push_inscricoes (papel, endpoint, p256dh, auth, criado_em) VALUES ('master', 'https://fcm.googleapis.com/novo', 'x', 'y', 2)"); $dbP = null;
$dbP = calBanco($arqPush);
ok((int) $dbP->query('SELECT COUNT(*) FROM push_inscricoes')->fetchColumn() === 1, 'migração: roda uma vez só (o aviso ligado depois fica)'); $dbP = null;
ok(calListar($dbAnt)[0]['titulo'] === 'Antigo' && calListar($dbAnt)[0]['tipo'] === '', 'migracao: post antigo ganha tipo vazio');
ok(calListar($dbAnt)[0]['projeto'] === 'Contábil Empresarial' && calListar($dbAnt)[0]['copy'] === '', 'migracao: post antigo vai para o projeto principal e ganha copy vazia');
unset($dbAnt); @unlink($ant); @unlink($ant . '-wal'); @unlink($ant . '-shm');

// ---- edicao pela equipe
$e = calEditar($db, 'equipe', $p['id'], 1, ['titulo' => 'Novo titulo']);
ok($e['titulo'] === 'Novo titulo' && $e['versao'] === 2 && $e['legenda'] === 'Legenda', 'edicao parcial mantem os outros campos e sobe a versao');
erro(fn() => calEditar($db, 'equipe', $p['id'], 1, ['titulo' => 'Velho']), 409, 'versao velha');
ok(calListar($db)[0]['titulo'] === 'Novo titulo', 'conflito nao sobrescreve');

// ---- fluxo de aprovacao
$e = calMudarEtapa($db, 'equipe', $p['id'], 2, 'para_aprovar');
ok($e['estado'] === 'para_aprovar' && $e['versao'] === 3, 'equipe envia para aprovar');
erro(fn() => calEditar($db, 'equipe', $p['id'], 3, ['titulo' => 'x']), 403, 'equipe nao edita para_aprovar');
erro(fn() => calMudarEtapa($db, 'equipe', $p['id'], 3, 'aprovado'), 403, 'equipe nao aprova');
erro(fn() => calMudarEtapa($db, 'equipe', $p['id'], 3, 'ajustes', 'quero'), 403, 'equipe nao pede ajustes');
erro(fn() => calApagar($db, 'equipe', $p['id'], 3), 403, 'equipe nao apaga fora de rascunho');
erro(fn() => calMudarEtapa($db, 'master', $p['id'], 3, 'ajustes'), 422, 'ajustes sem motivo');
$e = calMudarEtapa($db, 'master', $p['id'], 3, 'ajustes', 'Trocar a primeira frase');
ok($e['estado'] === 'ajustes', 'master pede ajustes');
$com = calListar($db)[0]['comentarios'];
ok(count($com) === 1 && $com[0]['texto'] === 'Trocar a primeira frase' && $com[0]['usuario'] === 'master', 'motivo vira comentario');
$e = calEditar($db, 'equipe', $p['id'], 4, ['legenda' => 'Legenda ajustada']);
ok($e['estado'] === 'ajustes', 'equipe edita em ajustes e continua em ajustes');
$e = calMudarEtapa($db, 'equipe', $p['id'], 5, 'para_aprovar');
$e = calMudarEtapa($db, 'master', $p['id'], $e['versao'], 'aprovado');
ok($e['estado'] === 'aprovado', 'master aprova');
erro(fn() => calMudarEtapa($db, 'equipe', $p['id'], $e['versao'], 'para_aprovar'), 403, 'equipe nao devolve o aprovado para a fila: ou publica, ou Corrige (volta a rascunho)');
erro(fn() => calMudarEtapa($db, 'equipe', $p['id'], $e['versao'], 'ajustes', 'x'), 422, 'aprovado nao vai para ajustes');
$e = calMudarEtapa($db, 'equipe', $p['id'], $e['versao'], 'publicado');
ok($e['estado'] === 'publicado', 'equipe publica o aprovado');
erro(fn() => calEditar($db, 'equipe', $p['id'], $e['versao'], ['titulo' => 'x']), 403, 'equipe nao edita publicado');
erro(fn() => calEditar($db, 'master', $p['id'], $e['versao'], ['titulo' => 'x']), 403, 'publicado travado ate reabrir, ate para o master');
erro(fn() => calMudarEtapa($db, 'equipe', $p['id'], $e['versao'], 'rascunho'), 403, 'equipe nao reabre publicado');
$e = calMudarEtapa($db, 'master', $p['id'], $e['versao'], 'rascunho');
ok($e['estado'] === 'rascunho', 'master reabre publicado');
ok(eventos($db, $p['id']) === ['criou', 'editou', 'etapa', 'etapa', 'editou', 'etapa', 'etapa', 'etapa', 'etapa'], 'historico em ordem: ' . implode(',', eventos($db, $p['id'])));

// ---- transicoes invalidas e master
$q = novoPost($db, 'equipe', ['titulo' => 'Q', 'rede' => 'linkedin', 'formato' => 'Texto']);
erro(fn() => calMudarEtapa($db, 'equipe', $q['id'], 1, 'publicado'), 422, 'rascunho -> publicado invalido');
erro(fn() => calMudarEtapa($db, 'equipe', $q['id'], 1, 'banana'), 422, 'etapa inexistente');
$q = calMudarEtapa($db, 'master', $q['id'], 1, 'aprovado');
ok($q['estado'] === 'aprovado', 'master aprova direto do rascunho');

// ---- master volta uma etapa (o quadro permite arrastar para tras)
$q = calMudarEtapa($db, 'master', $q['id'], $q['versao'], 'para_aprovar');
ok($q['estado'] === 'para_aprovar', 'master volta aprovado para para_aprovar');
$q = calMudarEtapa($db, 'master', $q['id'], $q['versao'], 'ajustes', 'Ajustar o titulo');
$q = calMudarEtapa($db, 'master', $q['id'], $q['versao'], 'rascunho');
ok($q['estado'] === 'rascunho', 'master volta ajustes para rascunho');
$q = calMudarEtapa($db, 'master', $q['id'], $q['versao'], 'aprovado');
$q = calMudarEtapa($db, 'equipe', $q['id'], $q['versao'], 'publicado');
$q = calMudarEtapa($db, 'master', $q['id'], $q['versao'], 'aprovado');
ok($q['estado'] === 'aprovado', 'master volta publicado para aprovado');
erro(fn() => calMudarEtapa($db, 'equipe', $q['id'], $q['versao'], 'para_aprovar'), 403, 'equipe nao volta aprovado para para_aprovar');

// ---- editar aprovado derruba a aprovacao
$q = calEditar($db, 'master', $q['id'], $q['versao'], ['legenda' => 'Mudou']);
ok($q['estado'] === 'rascunho', 'editar aprovado volta a rascunho');
ok(in_array('aprovacao_caiu', eventos($db, $q['id']), true), 'evento aprovacao_caiu');
$q = calMudarEtapa($db, 'master', $q['id'], $q['versao'], 'aprovado');
$q = calEditar($db, 'master', $q['id'], $q['versao'], ['data' => '2026-12-22']);
ok($q['estado'] === 'aprovado' && $q['data'] === '2026-12-22', 'remarcar so a data de aprovado mantem a aprovacao');
$q = calEditar($db, 'master', $q['id'], $q['versao'], ['data' => '2026-12-23', 'hora' => '09:30']);
ok($q['estado'] === 'aprovado' && $q['hora'] === '09:30', 'remarcar data e hora mantem a aprovacao');
ok(!in_array('aprovacao_caiu', array_slice(eventos($db, $q['id']), -2), true), 'remarcar nao registra aprovacao_caiu');
$q = calEditar($db, 'master', $q['id'], $q['versao'], ['data' => '2026-12-24', 'titulo' => 'Outro titulo']);
ok($q['estado'] === 'rascunho', 'data junto com conteudo derruba a aprovacao');
$q = calMudarEtapa($db, 'master', $q['id'], $q['versao'], 'aprovado');
$q2 = calEditar($db, 'master', $q['id'], $q['versao'], ['titulo' => $q['titulo']]);
ok($q2['estado'] === 'aprovado', 'salvar sem mudar nada nao derruba');

// ---- apagar
$r = novoPost($db, 'equipe', ['titulo' => 'R']);
calApagar($db, 'equipe', $r['id'], 1);
ok(!in_array($r['id'], array_column(calListar($db), 'id'), true), 'apagado some da lista');
$exp = calExportar($db);
ok(in_array($r['id'], array_column($exp['posts'], 'id'), true) && count($exp['eventos']) > 5, 'exportar traz apagados e historico');
ok(in_array('apagou', eventos($db, $r['id']), true), 'evento apagou fica');
erro(fn() => calEditar($db, 'master', $r['id'], 2, ['titulo' => 'x']), 404, 'post apagado nao existe mais para edicao');
erro(fn() => calMudarEtapa($db, 'master', 99999, 1, 'aprovado'), 404, 'post inexistente');
// master apaga qualquer coisa
calApagar($db, 'master', $q2['id'], $q2['versao']);
ok(!in_array($q2['id'], array_column(calListar($db), 'id'), true), 'master apaga aprovado');

// ---- duplicar
$s = novoPost($db);
$d = calDuplicar($db, 'equipe', $s['id'], 'tiktok');
ok($d['rede'] === 'tiktok' && $d['estado'] === 'rascunho' && $d['titulo'] === $s['titulo'] && $d['id'] !== $s['id'], 'duplicar cria rascunho na outra rede');
ok($d['formato'] === 'Video', 'formato do original que nao existe na rede nova cai no primeiro da nova rede');
erro(fn() => calDuplicar($db, 'equipe', $s['id'], 'instagram'), 422, 'duplicar na mesma rede');

// ---- comentarios
$c = calComentar($db, 'equipe', $s['id'], '  Oi  ');
ok($c['texto'] === 'Oi', 'comentario sem espacos nas pontas');
erro(fn() => calComentar($db, 'equipe', $s['id'], '   '), 422, 'comentario vazio');
erro(fn() => calComentar($db, 'equipe', 99999, 'x'), 404, 'comentar em post inexistente');

// ---- texto perigoso fica como texto
$h = novoPost($db, 'equipe', ['titulo' => '<script>alert(1)</script> "aspas" \'simples\'']);
ok($h['titulo'] === '<script>alert(1)</script> "aspas" \'simples\'', 'texto guardado como veio (a tela escapa)');

// ---- eventos acompanham toda gravacao (versao == numero de gravacoes)
$n = (int) $db->query("SELECT COUNT(*) FROM eventos WHERE post_id = {$p['id']}")->fetchColumn();
ok($n >= 9, 'eventos do primeiro post');

// ---- programas semanais
$pg = calSalvarPrograma($db, 'master', '2026-10', 1, 0, ['tema' => 'Autoridade', 'nome' => 'Café com Tributos', 'responsavel' => 'Olavo Junior']);
ok($pg['versao'] === 1 && $pg['nome'] === 'Café com Tributos' && $pg['dia'] === 1, 'salvar programa novo');
erro(fn() => calSalvarPrograma($db, 'equipe', '2026-10', 1, 0, ['tema' => 'x']), 409, 'programa existente com versao 0 = conflito');
$pg2 = calSalvarPrograma($db, 'equipe', '2026-10', 1, 1, ['tema' => 'Autoridade', 'nome' => 'Café com Tributos', 'responsavel' => 'Marcio']);
ok($pg2['versao'] === 2 && $pg2['responsavel'] === 'Marcio', 'equipe tambem edita programa');
ok(calSalvarPrograma($db, 'equipe', '2026-10', 1, 2, ['tema' => 'Autoridade', 'nome' => 'Café com Tributos', 'responsavel' => 'Marcio'])['versao'] === 2, 'salvar sem mudar nao sobe versao');
erro(fn() => calSalvarPrograma($db, 'master', '2026-10', 1, 1, ['tema' => 'x']), 409, 'programa com versao velha');
erro(fn() => calSalvarPrograma($db, 'master', '2026-13', 1, 0, []), 422, 'mes invalido');
erro(fn() => calSalvarPrograma($db, 'master', '2026-10', 9, 0, []), 422, 'dia invalido');
erro(fn() => calSalvarPrograma($db, 'master', '2026-10', 2, 0, ['nome' => str_repeat('a', 81)]), 422, 'nome longo demais');
calSalvarPrograma($db, 'master', '2026-10', 3, 0, ['tema' => 'Curiosidades', 'nome' => 'Carrossel ou vídeo', 'responsavel' => 'Márcio']);
ok(count(calListarProgramas($db, '2026-10')) === 2 && count(calListarProgramas($db, '2026-11')) === 0, 'listar programas por mes');
$cp = calCopiarProgramas($db, 'equipe', '2026-10', '2026-11');
ok(count($cp) === 2 && $cp[0]['nome'] === 'Café com Tributos' && $cp[0]['versao'] === 1, 'copiar para o mes seguinte');
erro(fn() => calCopiarProgramas($db, 'equipe', '2026-10', '2026-11'), 409, 'copiar para mes que ja tem programas');
erro(fn() => calCopiarProgramas($db, 'equipe', '2026-09', '2026-12'), 422, 'copiar de mes vazio');
$ev0 = $db->query("SELECT acao FROM eventos WHERE post_id = 0 ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
ok($ev0 === ['programa', 'programa', 'programa', 'programas_copiados'], 'historico dos programas: ' . implode(',', $ev0));
ok(count(calExportar($db)['programas']) === 4, 'exportar traz os programas');

// ---- stories em lote (vários no mesmo dia)
$db = calBanco(':memory:');
$st = fn(int $n, array $x = []) => $x + ['titulo' => "Story $n", 'rede' => 'instagram', 'formato' => 'Stories', 'data' => '2026-12-24'];
$lote = calCriarLote($db, 'equipe', [$st(1), $st(2, ['hora' => '09:00']), $st(3)], false);
ok(count($lote) === 3 && $lote[1]['hora'] === '09:00' && $lote[2]['estado'] === 'rascunho', 'criar_lote cria os 3 stories em rascunho');
$lote2 = calCriarLote($db, 'equipe', [$st(4), $st(5)], true);
ok($lote2[0]['estado'] === 'para_aprovar' && $lote2[1]['estado'] === 'para_aprovar', 'criar_lote com enviar já manda para aprovação');
ok(eventos($db, $lote2[0]['id']) === ['criou', 'etapa'], 'criar e enviar gera criou + etapa');
$antes = (int) $db->query('SELECT COUNT(*) FROM posts')->fetchColumn();
erro(fn() => calCriarLote($db, 'equipe', [$st(6), $st(7, ['hora' => '99:99'])], false), 422, 'um story com hora inválida barra o lote');
ok((int) $db->query('SELECT COUNT(*) FROM posts')->fetchColumn() === $antes, 'lote com erro não grava nada (tudo ou nada)');
try { calCriarLote($db, 'equipe', [$st(6), $st(7, ['hora' => '99:99'])], false); } catch (CalErro $e) { ok(strpos($e->getMessage(), 'Story 7:') === 0, 'erro diz qual story: ' . $e->getMessage()); }
erro(fn() => calCriarLote($db, 'equipe', [], false), 422, 'lote vazio');
erro(fn() => calCriarLote($db, 'equipe', array_fill(0, 31, $st(1)), false), 422, 'mais de 30 de uma vez');
erro(fn() => calCriarLote($db, 'estranho', [$st(1)], false), 403, 'lote com papel desconhecido');

// ---- etapa em lote (aprovar todos, enviar todos, publicar todos)
$it = fn(array $ps) => array_map(fn($p) => ['id' => $p['id'], 'versao' => $p['versao']], $ps);
erro(fn() => calMudarEtapaLote($db, 'equipe', $it($lote2), 'aprovado'), 403, 'equipe não aprova em lote');
$env = calMudarEtapaLote($db, 'equipe', $it($lote), 'para_aprovar');
ok(count($env) === 3 && $env[2]['estado'] === 'para_aprovar', 'equipe envia os 3 para aprovação de uma vez');
$aprov = calMudarEtapaLote($db, 'master', $it($env), 'aprovado');
ok(count(array_filter($aprov, fn($p) => $p['estado'] === 'aprovado')) === 3, 'master aprova os 3 de uma vez');
$velho = $it($lote2); $velho[1]['versao'] = 1; // versão antiga: alguém mudou
erro(fn() => calMudarEtapaLote($db, 'master', $velho, 'aprovado'), 409, 'um post com versão antiga barra o lote');
ok(calPost($db, $lote2[0]['id'])['estado'] === 'para_aprovar', 'lote com conflito não aprova nenhum');
erro(fn() => calMudarEtapaLote($db, 'master', $it($lote2), 'ajustes', ''), 422, 'ajustes em lote exige motivo');
$aj = calMudarEtapaLote($db, 'master', $it(array_map(fn($p) => calPost($db, $p['id']), $lote2)), 'ajustes', 'Trocar a música');
ok($aj[0]['estado'] === 'ajustes' && $aj[1]['estado'] === 'ajustes', 'master pede ajustes nos 2 de uma vez');
$com = calListar($db); $com = array_values(array_filter($com, fn($p) => $p['id'] === $lote2[1]['id']))[0];
ok(end($com['comentarios'])['texto'] === 'Trocar a música', 'motivo do ajuste em lote vira comentário em cada um');
ok($com['etapa_em'] >= $com['criado_em'], 'listar traz quando o post entrou na etapa (etapa_em)');
$pub = calMudarEtapaLote($db, 'equipe', $it($aprov), 'publicado');
ok($pub[0]['estado'] === 'publicado', 'equipe marca os aprovados como publicados de uma vez');
erro(fn() => calMudarEtapaLote($db, 'master', [], 'aprovado'), 422, 'etapa em lote vazia');
erro(fn() => calMudarEtapaLote($db, 'master', [['id' => 99999, 'versao' => 1]], 'aprovado'), 404, 'post inexistente no lote');

// ---- visto (sino)
ok(calVisto($db, 'equipe') === 0, 'sino: nunca aberto = 0');
$t = calMarcarVisto($db, 'equipe'); ok(calVisto($db, 'equipe') === $t && calVisto($db, 'master') === 0, 'sino: visto guardado por papel');
calMarcarVisto($db, 'equipe'); ok((int) $db->query('SELECT COUNT(*) FROM vistos')->fetchColumn() === 1, 'sino: marcar de novo atualiza, não duplica');

// ---- notificação: quem recebe e o texto
require_once __DIR__ . '/../../public/api/_calendario_push.php';
$p1 = ['id' => 7, 'titulo' => 'Dica de MEI', 'formato' => 'Reels', 'data' => '2026-12-24', 'hora' => '10:00'];
$s1 = ['id' => 8, 'titulo' => 'Story 1', 'formato' => 'Stories', 'data' => '2026-12-24', 'hora' => ''];
$s2 = ['id' => 9, 'titulo' => 'Story 2', 'formato' => 'Stories', 'data' => '2026-12-24', 'hora' => ''];
$m = pushMensagemEtapa('equipe', 'para_aprovar', [$s1, $s2]);
ok($m['destino'] === 'master' && $m['msg']['titulo'] === 'Yasmin enviou 2 stories para aprovar (24/12)' && $m['msg']['url'] === 'https://calendario.contabilempresarial.com.br/?avisos=1', 'push: Yasmin envia stories → Hiago');
$m = pushMensagemEtapa('master', 'aprovado', [$p1]);
ok($m['destino'] === 'equipe' && $m['msg']['titulo'] === 'Hiago aprovou: Dica de MEI' && $m['msg']['url'] === 'https://calendario.contabilempresarial.com.br/?post=7', 'push: Hiago aprova → Yasmin, abre o post');
$m = pushMensagemEtapa('master', 'ajustes', [$p1], 'Trocar a capa');
ok($m['msg']['titulo'] === 'Hiago pediu ajustes: Dica de MEI' && $m['msg']['corpo'] === 'Trocar a capa', 'push: ajustes leva o motivo');
ok(pushMensagemEtapa('equipe', 'publicado', [$p1]) === null && pushMensagemEtapa('master', 'para_aprovar', [$p1]) === null && pushMensagemEtapa('master', 'rascunho', [$p1]) === null, 'push: outras mudanças não avisam ninguém');
$doHiago = ['id' => 99, 'titulo' => 'Post do Hiago', 'formato' => 'Feed', 'data' => '2026-12-22', 'hora' => '', 'criado_por' => 'master'];
ok(pushMensagemEtapa('master', 'aprovado', [$doHiago]) === null && pushMensagemEtapa('master', 'ajustes', [$doHiago], 'x') === null, 'push: a Yasmin não é avisada dos posts do Hiago');
$mm = pushMensagemEtapa('master', 'aprovado', [$doHiago, ['criado_por' => 'equipe'] + $doHiago]); ok($mm !== null && strpos($mm['msg']['titulo'], 'Post do Hiago') !== false && strpos($mm['msg']['titulo'], ' 2 ') === false, 'push: em lote, só conta os posts dela');
ok(pushEnderecoValido('https://fcm.googleapis.com/fcm/send/x') && pushEnderecoValido('https://web.push.apple.com/abc') && !pushEnderecoValido('https://exemplo.com/x') && !pushEnderecoValido('http://fcm.googleapis.com/x') && !pushEnderecoValido('https://fcm.googleapis.com.exemplo.com/x'), 'push: só serviços de push conhecidos, com https');
erro(fn() => pushInscrever($db, 'equipe', ['endpoint' => 'https://exemplo.com/x', 'keys' => ['p256dh' => 'a', 'auth' => 'b']]), 422, 'push: inscrição com endereço estranho');
$chave = pushB64("\x04" . random_bytes(64)); $seg = pushB64(random_bytes(16));
pushInscrever($db, 'equipe', ['endpoint' => 'https://fcm.googleapis.com/fcm/send/aaa', 'keys' => ['p256dh' => $chave, 'auth' => $seg]]);
pushInscrever($db, 'equipe', ['endpoint' => 'https://fcm.googleapis.com/fcm/send/aaa', 'keys' => ['p256dh' => $chave, 'auth' => $seg]]);
ok((int) $db->query('SELECT COUNT(*) FROM push_inscricoes')->fetchColumn() === 1, 'push: o mesmo aparelho não duplica');
pushCancelar($db, 'master', 'https://fcm.googleapis.com/fcm/send/aaa');
ok((int) $db->query('SELECT COUNT(*) FROM push_inscricoes')->fetchColumn() === 1, 'push: um papel não cancela o aparelho do outro');
pushCancelar($db, 'equipe', 'https://fcm.googleapis.com/fcm/send/aaa');
ok((int) $db->query('SELECT COUNT(*) FROM push_inscricoes')->fetchColumn() === 0, 'push: cancelar apaga a inscrição');

echo $falhas === 0 ? "OK ($total verificacoes)\n" : "$falhas FALHA(S) de $total\n";
exit($falhas === 0 ? 0 : 1);

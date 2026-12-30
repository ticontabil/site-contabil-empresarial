<?php
/**
 * Calendário de posts (/calendario): regras do fluxo de aprovação e banco (SQLite, fora da pasta pública).
 * Duas pessoas usam: "master" (Hiago, aprova) e "equipe" (Yasmin, cria). O SERVIDOR decide o que cada um pode fazer;
 * a tela só reflete. Todo post tem um número de versão (evita sobrescrever alteração de outra pessoa) e toda gravação
 * gera um evento no histórico, na mesma transação. O histórico só acrescenta; apagar é lógico.
 */
declare(strict_types=1);

require_once __DIR__ . '/_comum.php';

class CalErro extends RuntimeException {
  public int $http;
  public function __construct(string $msg, int $http = 422) { parent::__construct($msg); $this->http = $http; }
}

/** endereços (subdomínios) que vão nos avisos do celular: o toque no aviso abre aqui */
const CAL_ENDERECO = 'https://calendario.contabilempresarial.com.br/';
const PEDIDOS_ENDERECO = 'https://pedidos.contabilempresarial.com.br/';
const CAL_REDES = ['instagram', 'tiktok', 'linkedin'];
const CAL_FORMATOS = [
  'instagram' => ['Feed', 'Reels', 'Stories', 'Carrossel'],
  'tiktok' => ['Video', 'Foto', 'Stories'],
  'linkedin' => ['Texto', 'Imagem', 'Video', 'Documento'],
];
const CAL_ETAPAS = ['rascunho', 'para_aprovar', 'ajustes', 'aprovado', 'publicado'];
const CAL_CAMPOS = ['titulo', 'projeto', 'rede', 'formato', 'tipo', 'data', 'hora', 'copy', 'legenda', 'arte', 'obs'];
const CAL_PROJETO_PADRAO = 'Contábil Empresarial';
const CAL_PAPEIS = ['master', 'equipe'];
// papel => etapa de origem => etapas de destino
const CAL_TRANSICOES = [
  // aprovado → rascunho é o "Corrigir" da Yasmin (pedido de 30/12/2026): a aprovação cai e o Hiago é avisado
  'equipe' => ['rascunho' => ['para_aprovar'], 'ajustes' => ['para_aprovar'], 'para_aprovar' => ['rascunho'], 'aprovado' => ['publicado', 'rascunho']],
  'master' => [
    'rascunho' => ['para_aprovar', 'aprovado'], 'ajustes' => ['para_aprovar', 'aprovado', 'rascunho'],
    'para_aprovar' => ['aprovado', 'ajustes', 'rascunho'], 'aprovado' => ['publicado', 'para_aprovar', 'rascunho'], 'publicado' => ['aprovado', 'rascunho'],
  ],
];

function calBanco(?string $arquivo = null): PDO {
  $db = new PDO('sqlite:' . ($arquivo ?? (pastaDados() . '/calendario.sqlite')), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
  $db->exec('PRAGMA journal_mode=WAL; PRAGMA busy_timeout=5000;');
  $db->exec("CREATE TABLE IF NOT EXISTS posts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    titulo TEXT NOT NULL, projeto TEXT NOT NULL DEFAULT 'Contábil Empresarial', rede TEXT NOT NULL, formato TEXT NOT NULL, tipo TEXT NOT NULL DEFAULT '',
    data TEXT NOT NULL, hora TEXT NOT NULL DEFAULT '',
    copy TEXT NOT NULL DEFAULT '', legenda TEXT NOT NULL DEFAULT '', arte TEXT NOT NULL DEFAULT '', obs TEXT NOT NULL DEFAULT '',
    estado TEXT NOT NULL DEFAULT 'rascunho', versao INTEGER NOT NULL DEFAULT 1, apagado INTEGER NOT NULL DEFAULT 0,
    criado_por TEXT NOT NULL, criado_em INTEGER NOT NULL, atualizado_em INTEGER NOT NULL
  )");
  // bancos criados antes do campo "tipo"
  $cols = array_column($db->query('PRAGMA table_info(posts)')->fetchAll(), 'name');
  if (!in_array('tipo', $cols, true)) $db->exec("ALTER TABLE posts ADD COLUMN tipo TEXT NOT NULL DEFAULT ''");
  // bancos criados antes dos campos "projeto" e "copy" (posts antigos ficam no projeto principal)
  if (!in_array('projeto', $cols, true)) $db->exec("ALTER TABLE posts ADD COLUMN projeto TEXT NOT NULL DEFAULT 'Contábil Empresarial'");
  if (!in_array('copy', $cols, true)) $db->exec("ALTER TABLE posts ADD COLUMN copy TEXT NOT NULL DEFAULT ''");
  $db->exec('CREATE TABLE IF NOT EXISTS eventos (
    id INTEGER PRIMARY KEY AUTOINCREMENT, post_id INTEGER NOT NULL, ts INTEGER NOT NULL,
    usuario TEXT NOT NULL, acao TEXT NOT NULL, detalhe TEXT NOT NULL DEFAULT \'{}\'
  )');
  $db->exec('CREATE INDEX IF NOT EXISTS idx_cal_eventos_post ON eventos(post_id)');
  $db->exec('CREATE TABLE IF NOT EXISTS comentarios (
    id INTEGER PRIMARY KEY AUTOINCREMENT, post_id INTEGER NOT NULL, ts INTEGER NOT NULL, usuario TEXT NOT NULL, texto TEXT NOT NULL
  )');
  $db->exec('CREATE INDEX IF NOT EXISTS idx_cal_com_post ON comentarios(post_id)');
  // programas semanais: um por dia da semana em cada mês (tema, nome do programa e responsável)
  $db->exec("CREATE TABLE IF NOT EXISTS programas (
    id INTEGER PRIMARY KEY AUTOINCREMENT, mes TEXT NOT NULL, dia INTEGER NOT NULL,
    tema TEXT NOT NULL DEFAULT '', nome TEXT NOT NULL DEFAULT '', responsavel TEXT NOT NULL DEFAULT '',
    versao INTEGER NOT NULL DEFAULT 1, atualizado_em INTEGER NOT NULL, UNIQUE (mes, dia)
  )");
  // quando cada um abriu os avisos pela última vez (o sino conta o que chegou depois)
  $db->exec('CREATE TABLE IF NOT EXISTS vistos (papel TEXT PRIMARY KEY, ts INTEGER NOT NULL)');
  // lembrete de publicar: no máximo um por dia para cada um (a linha é a marca de que o de hoje já saiu)
  $db->exec('CREATE TABLE IF NOT EXISTS lembretes (papel TEXT NOT NULL, dia TEXT NOT NULL, em INTEGER NOT NULL, PRIMARY KEY (papel, dia))');
  // aparelhos que pediram notificação no celular (Web Push). Só o endereço do serviço de push e as chaves do aparelho.
  $db->exec("CREATE TABLE IF NOT EXISTS push_inscricoes (
    id INTEGER PRIMARY KEY AUTOINCREMENT, papel TEXT NOT NULL, endpoint TEXT NOT NULL UNIQUE,
    p256dh TEXT NOT NULL, auth TEXT NOT NULL, criado_em INTEGER NOT NULL
  )");
  // mudanças que rodam uma vez só
  $db->exec('CREATE TABLE IF NOT EXISTS migracoes (nome TEXT PRIMARY KEY, em INTEGER NOT NULL)');
  // dez/2026: o calendário mudou para calendario.contabilempresarial.com.br. Os avisos ligados no endereço antigo
  // param de valer (o Hiago e a Yasmin ligam de novo no novo), senão cada aviso chegaria duas vezes.
  if (!$db->query("SELECT 1 FROM migracoes WHERE nome = 'push-subdominio'")->fetchColumn()) {
    $db->exec('DELETE FROM push_inscricoes');
    $db->prepare("INSERT INTO migracoes (nome, em) VALUES ('push-subdominio', ?)")->execute([time()]);
  }
  // alertas de observação: quando cada um abriu cada post pela última vez; só conta o que o outro escreveu depois (e depois de o recurso entrar)
  $db->exec('CREATE TABLE IF NOT EXISTS leituras (papel TEXT NOT NULL, post_id INTEGER NOT NULL, ts INTEGER NOT NULL, PRIMARY KEY (papel, post_id))');
  if (!$db->query("SELECT 1 FROM migracoes WHERE nome = 'obs-avisos'")->fetchColumn()) {
    $db->prepare("INSERT INTO migracoes (nome, em) VALUES ('obs-avisos', ?)")->execute([time()]);
  }
  // notas pessoais (aba Notas): cada pessoa só enxerga as suas. Regras em _calendario_notas.php.
  $db->exec("CREATE TABLE IF NOT EXISTS notas (
    id INTEGER PRIMARY KEY AUTOINCREMENT, papel TEXT NOT NULL, titulo TEXT NOT NULL DEFAULT '', corpo TEXT NOT NULL DEFAULT '',
    cor TEXT NOT NULL DEFAULT 'padrao', fixada INTEGER NOT NULL DEFAULT 0, versao INTEGER NOT NULL DEFAULT 1, apagado INTEGER NOT NULL DEFAULT 0,
    criado_em INTEGER NOT NULL, atualizado_em INTEGER NOT NULL
  )");
  $db->exec('CREATE INDEX IF NOT EXISTS idx_notas_papel ON notas(papel, apagado)');
  // pedidos de serviço ao marketing (OS), feitos pela página /pedidos ou criados pelo Hiago. Regras em _pedidos.php.
  $db->exec("CREATE TABLE IF NOT EXISTS pedidos (
    id INTEGER PRIMARY KEY AUTOINCREMENT, numero TEXT NOT NULL UNIQUE, token TEXT NOT NULL UNIQUE,
    servico TEXT NOT NULL, projeto TEXT NOT NULL DEFAULT '', nome TEXT NOT NULL, setor TEXT NOT NULL DEFAULT '', contato TEXT NOT NULL DEFAULT '',
    descricao TEXT NOT NULL, uso TEXT NOT NULL DEFAULT '', prazo TEXT NOT NULL DEFAULT '', links TEXT NOT NULL DEFAULT '',
    grav_data TEXT NOT NULL DEFAULT '', grav_hora TEXT NOT NULL DEFAULT '', grav_local TEXT NOT NULL DEFAULT '',
    estado TEXT NOT NULL DEFAULT 'nova', responsavel TEXT NOT NULL DEFAULT '', prioridade TEXT NOT NULL DEFAULT 'normal', prazo_interno TEXT NOT NULL DEFAULT '',
    recado TEXT NOT NULL DEFAULT '', entrega TEXT NOT NULL DEFAULT '', origem TEXT NOT NULL DEFAULT 'site', ip TEXT NOT NULL DEFAULT '',
    versao INTEGER NOT NULL DEFAULT 1, apagado INTEGER NOT NULL DEFAULT 0, criado_em INTEGER NOT NULL, atualizado_em INTEGER NOT NULL
  )");
  $colsPed = array_column($db->query('PRAGMA table_info(pedidos)')->fetchAll(), 'name');
  // urgência pedida por quem pediu ('' | pedida | aceita | negada) e a justificativa; quem decide é o Hiago
  if (!in_array('urgencia', $colsPed, true)) $db->exec("ALTER TABLE pedidos ADD COLUMN urgencia TEXT NOT NULL DEFAULT ''");
  if (!in_array('urgencia_motivo', $colsPed, true)) $db->exec("ALTER TABLE pedidos ADD COLUMN urgencia_motivo TEXT NOT NULL DEFAULT ''");
  // quando a OS foi entregue/recusada (os anexos de quem pediu são apagados 30 dias depois) e quando os anexos foram apagados
  if (!in_array('encerrado_em', $colsPed, true)) {
    $db->exec('ALTER TABLE pedidos ADD COLUMN encerrado_em INTEGER NOT NULL DEFAULT 0');
    $db->exec("UPDATE pedidos SET encerrado_em = atualizado_em WHERE estado IN ('entregue', 'recusada')");
  }
  if (!in_array('anexos_apagados_em', $colsPed, true)) $db->exec('ALTER TABLE pedidos ADD COLUMN anexos_apagados_em INTEGER NOT NULL DEFAULT 0');
  // lembretes de prazo para o Hiago: a data do prazo que já foi avisada (se o prazo muda, avisa de novo)
  if (!in_array('lembrete_amanha', $colsPed, true)) $db->exec("ALTER TABLE pedidos ADD COLUMN lembrete_amanha TEXT NOT NULL DEFAULT ''");
  if (!in_array('lembrete_hoje', $colsPed, true)) $db->exec("ALTER TABLE pedidos ADD COLUMN lembrete_hoje TEXT NOT NULL DEFAULT ''");
  // aparelhos de quem pediu (sem login): recebem aviso quando a OS começa, quando o marketing pergunta, entrega ou recusa
  $db->exec('CREATE TABLE IF NOT EXISTS pedidos_avisos (
    id INTEGER PRIMARY KEY AUTOINCREMENT, pedido_id INTEGER NOT NULL, endpoint TEXT NOT NULL,
    p256dh TEXT NOT NULL, auth TEXT NOT NULL, criado_em INTEGER NOT NULL
  )');
  // anexos que quem pediu mandou (Design). O arquivo fica na pasta de dados, fora do site, com nome aleatório
  $db->exec('CREATE TABLE IF NOT EXISTS pedidos_arquivos (
    id INTEGER PRIMARY KEY AUTOINCREMENT, pedido_id INTEGER NOT NULL, nome TEXT NOT NULL, arquivo TEXT NOT NULL,
    ext TEXT NOT NULL, tamanho INTEGER NOT NULL, criado_em INTEGER NOT NULL
  )');
  $db->exec('CREATE TABLE IF NOT EXISTS pedidos_eventos (
    id INTEGER PRIMARY KEY AUTOINCREMENT, pedido_id INTEGER NOT NULL, ts INTEGER NOT NULL,
    usuario TEXT NOT NULL, acao TEXT NOT NULL, detalhe TEXT NOT NULL DEFAULT \'{}\'
  )');
  $db->exec('CREATE INDEX IF NOT EXISTS idx_pedidos_ev ON pedidos_eventos(pedido_id)');
  return $db;
}

function calPapelValido(string $papel): void {
  if (!in_array($papel, CAL_PAPEIS, true)) throw new CalErro('Sem permissão.', 403);
}

function calTexto($v, int $max, string $nome): string {
  if (is_array($v)) throw new CalErro("$nome não veio como texto.", 422);
  $v = trim((string) $v);
  if (function_exists('mb_strlen') ? mb_strlen($v, 'UTF-8') > $max : strlen($v) > $max) throw new CalErro("$nome passou de $max caracteres.", 422);
  return $v;
}

/** Lista ou objeto onde a API espera texto ou número: recusa. $listas = campos que são lista de verdade. */
function calSemListas(array $in, array $listas = []): void {
  foreach ($in as $k => $v) if (is_array($v) && !in_array($k, $listas, true)) throw new CalErro('Um dos campos não veio como texto. Recarregue a página e tente de novo.', 422);
}

/** Data AAAA-MM-DD que existe no calendário? */
function calDataValida(string $v): bool {
  if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $v)) return false;
  $dt = DateTime::createFromFormat('!Y-m-d', $v);
  return $dt && $dt->format('Y-m-d') === $v;
}

/** Confere e normaliza os campos de um post (já completos). */
function calValidar(array $d): array {
  calSemListas(array_intersect_key($d, array_flip(CAL_CAMPOS)));
  $o = [];
  $o['titulo'] = calTexto($d['titulo'] ?? '', 160, 'O título');
  if ($o['titulo'] === '') throw new CalErro('Dê um título ao post.', 422);
  $o['projeto'] = calTexto($d['projeto'] ?? '', 30, 'O projeto'); // Contábil Empresarial, Capacita, Nexxos…
  if ($o['projeto'] === '') $o['projeto'] = CAL_PROJETO_PADRAO;
  $o['rede'] = (string) ($d['rede'] ?? '');
  if (!in_array($o['rede'], CAL_REDES, true)) throw new CalErro('Escolha a rede: Instagram, TikTok ou LinkedIn.', 422);
  $o['formato'] = (string) ($d['formato'] ?? '');
  if (!in_array($o['formato'], CAL_FORMATOS[$o['rede']], true)) throw new CalErro('Formato inválido para ' . $o['rede'] . '.', 422);
  $o['tipo'] = calTexto($d['tipo'] ?? '', 30, 'O tipo'); // livre e opcional: Campanha, Trend, Curiosidades…
  $o['data'] = (string) ($d['data'] ?? '');
  if (!calDataValida($o['data'])) throw new CalErro('Data inválida.', 422);
  $o['hora'] = trim((string) ($d['hora'] ?? ''));
  if ($o['hora'] !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $o['hora'])) throw new CalErro('Hora inválida (use HH:MM).', 422);
  $o['copy'] = calTexto($d['copy'] ?? '', 5000, 'A copy'); // texto que vai na arte ou no vídeo
  $o['legenda'] = calTexto($d['legenda'] ?? '', 5000, 'A legenda');
  $o['arte'] = calTexto($d['arte'] ?? '', 500, 'O link da arte');
  if ($o['arte'] !== '' && !preg_match('#^https?://[^\s<>"\']+$#i', $o['arte'])) throw new CalErro('O link da arte precisa começar com http:// ou https://.', 422);
  $o['obs'] = calTexto($d['obs'] ?? '', 2000, 'As observações');
  return $o;
}

function calEvento(PDO $db, int $postId, string $papel, string $acao, array $detalhe = []): void {
  $db->prepare('INSERT INTO eventos (post_id, ts, usuario, acao, detalhe) VALUES (?, ?, ?, ?, ?)')
     ->execute([$postId, time(), $papel, $acao, json_encode($detalhe, JSON_UNESCAPED_UNICODE)]);
}

function calPost(PDO $db, int $id): array {
  $st = $db->prepare('SELECT * FROM posts WHERE id = ? AND apagado = 0');
  $st->execute([$id]);
  $p = $st->fetch();
  if (!$p) throw new CalErro('Post não encontrado.', 404);
  return calPostTipos($p);
}

/** A Yasmin (equipe) não vê os posts que o Hiago (master) criou; o Hiago vê todos. */
function calVisivelPara(string $papel, array $p): bool { return $papel === 'master' || ($p['criado_por'] ?? '') !== 'master'; }

/** O post, se quem pede pode vê-lo; senão 404, como se não existisse. */
function calPostDe(PDO $db, string $papel, int $id): array {
  $p = calPost($db, $id);
  if (!calVisivelPara($papel, $p)) throw new CalErro('Post não encontrado.', 404);
  return $p;
}

function calPostTipos(array $p): array {
  foreach (['id', 'versao', 'apagado', 'criado_em', 'atualizado_em'] as $k) $p[$k] = (int) $p[$k];
  return $p;
}

function calTransacao(PDO $db, callable $f) {
  $db->exec('BEGIN IMMEDIATE');
  try { $r = $f(); $db->exec('COMMIT'); return $r; }
  catch (Throwable $e) { try { $db->exec('ROLLBACK'); } catch (Throwable $ignorar) {} throw $e; }
}

function calConferirVersao(array $p, int $versao): void {
  if ($p['versao'] !== $versao) throw new CalErro('Este post foi alterado por outra pessoa. Recarregue para ver a versão nova.', 409);
}

/** Grava um post já validado (dentro de uma transação aberta). Devolve o id. */
function calInserir(PDO $db, string $papel, array $c): int {
  $agora = time();
  $db->prepare('INSERT INTO posts (titulo, projeto, rede, formato, tipo, data, hora, copy, legenda, arte, obs, estado, versao, apagado, criado_por, criado_em, atualizado_em)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'rascunho\', 1, 0, ?, ?, ?)')
     ->execute([$c['titulo'], $c['projeto'], $c['rede'], $c['formato'], $c['tipo'], $c['data'], $c['hora'], $c['copy'], $c['legenda'], $c['arte'], $c['obs'], $papel, $agora, $agora]);
  $id = (int) $db->lastInsertId();
  calEvento($db, $id, $papel, 'criou', ['titulo' => $c['titulo'], 'rede' => $c['rede']]);
  return $id;
}

function calCriar(PDO $db, string $papel, array $d): array {
  calPapelValido($papel);
  $c = calValidar($d);
  return calTransacao($db, function () use ($db, $papel, $c) { return calPost($db, calInserir($db, $papel, $c)); });
}

const CAL_LOTE_MAX = 30;

/**
 * Cria vários posts de uma vez (ex.: a sequência de stories de um dia). Tudo ou nada.
 * Com $enviar, já manda todos para aprovação. Erro num item diz qual é ("Story 2: …").
 */
function calCriarLote(PDO $db, string $papel, $lista, bool $enviar): array {
  calPapelValido($papel);
  if (!is_array($lista) || !$lista) throw new CalErro('Nada para criar.', 422);
  if (count($lista) > CAL_LOTE_MAX) throw new CalErro('No máximo ' . CAL_LOTE_MAX . ' de uma vez.', 422);
  $validos = [];
  foreach (array_values($lista) as $i => $d) {
    try { $validos[] = calValidar(is_array($d) ? $d : []); }
    catch (CalErro $e) { $nome = is_array($d) && is_string($d['titulo'] ?? null) && trim($d['titulo']) !== '' ? trim((string) $d['titulo']) : 'Item ' . ($i + 1); throw new CalErro($nome . ': ' . $e->getMessage(), $e->http); }
  }
  return calTransacao($db, function () use ($db, $papel, $validos, $enviar) {
    $posts = [];
    foreach ($validos as $c) {
      $id = calInserir($db, $papel, $c);
      if ($enviar) { $p = calPost($db, $id); calEtapaInterna($db, $papel, $p, $p['versao'], 'para_aprovar', ''); }
      $posts[] = calPost($db, $id);
    }
    return $posts;
  });
}

function calEditar(PDO $db, string $papel, int $id, int $versao, array $d): array {
  calPapelValido($papel);
  return calTransacao($db, function () use ($db, $papel, $id, $versao, $d) {
    $p = calPostDe($db, $papel, $id);
    if ($p['estado'] === 'publicado') throw new CalErro('Post publicado está travado. Só o master reabre.', 403);
    if ($papel === 'equipe' && !in_array($p['estado'], ['rascunho', 'ajustes'], true)) throw new CalErro('Este post está em aprovação. Retire-o da aprovação para editar.', 403);
    calConferirVersao($p, $versao);
    $novo = [];
    foreach (CAL_CAMPOS as $k) $novo[$k] = array_key_exists($k, $d) ? $d[$k] : $p[$k];
    $novo = calValidar($novo);
    $mudou = [];
    foreach (CAL_CAMPOS as $k) if ($novo[$k] !== $p[$k]) $mudou[$k] = ['de' => $p[$k], 'para' => $novo[$k]];
    if (!$mudou) return $p;
    $estado = $p['estado'];
    // Remarcar (só data e/ou hora) não muda o conteúdo aprovado: a aprovação fica.
    $soAgenda = !array_diff(array_keys($mudou), ['data', 'hora']);
    $caiu = !$soAgenda && in_array($estado, ['para_aprovar', 'aprovado'], true);
    if ($caiu) $estado = 'rascunho';
    $db->prepare('UPDATE posts SET titulo=?, projeto=?, rede=?, formato=?, tipo=?, data=?, hora=?, copy=?, legenda=?, arte=?, obs=?, estado=?, versao=versao+1, atualizado_em=? WHERE id=?')
       ->execute([$novo['titulo'], $novo['projeto'], $novo['rede'], $novo['formato'], $novo['tipo'], $novo['data'], $novo['hora'], $novo['copy'], $novo['legenda'], $novo['arte'], $novo['obs'], $estado, time(), $id]);
    calEvento($db, $id, $papel, 'editou', ['campos' => $mudou]);
    if ($caiu) calEvento($db, $id, $papel, 'aprovacao_caiu', ['de' => $p['estado']]);
    return calPost($db, $id);
  });
}

/** Muda a etapa de um post já lido (dentro de uma transação aberta). Confere permissão, versão e motivo. */
function calEtapaInterna(PDO $db, string $papel, array $p, int $versao, string $para, string $motivo): void {
  $id = $p['id'];
  $de = $p['estado'];
  if (!in_array($para, CAL_ETAPAS, true)) throw new CalErro('Etapa inexistente.', 422);
  $alguem = array_unique(array_merge(CAL_TRANSICOES['master'][$de] ?? [], CAL_TRANSICOES['equipe'][$de] ?? []));
  if (!in_array($para, $alguem, true)) throw new CalErro("Não dá para ir de \"$de\" para \"$para\".", 422);
  if (!in_array($para, CAL_TRANSICOES[$papel][$de] ?? [], true)) throw new CalErro('Só o master pode fazer essa mudança.', 403);
  calConferirVersao($p, $versao);
  $motivo = trim($motivo);
  if ($para === 'ajustes') {
    if ($motivo === '') throw new CalErro('Explique o que precisa ajustar.', 422);
    $motivo = calTexto($motivo, 2000, 'O motivo');
  }
  $db->prepare('UPDATE posts SET estado=?, versao=versao+1, atualizado_em=? WHERE id=?')->execute([$para, time(), $id]);
  calEvento($db, $id, $papel, 'etapa', ['de' => $de, 'para' => $para] + ($para === 'ajustes' ? ['motivo' => $motivo] : []));
  if ($para === 'ajustes') $db->prepare('INSERT INTO comentarios (post_id, ts, usuario, texto) VALUES (?, ?, ?, ?)')->execute([$id, time(), $papel, $motivo]);
}

function calMudarEtapa(PDO $db, string $papel, int $id, int $versao, string $para, string $motivo = ''): array {
  calPapelValido($papel);
  return calTransacao($db, function () use ($db, $papel, $id, $versao, $para, $motivo) {
    calEtapaInterna($db, $papel, calPostDe($db, $papel, $id), $versao, $para, $motivo);
    return calPost($db, $id);
  });
}

/** Muda a etapa de vários posts de uma vez ("Aprovar todos", "Enviar os 5 para aprovação"). Tudo ou nada. */
function calMudarEtapaLote(PDO $db, string $papel, $itens, string $para, string $motivo = ''): array {
  calPapelValido($papel);
  if (!is_array($itens) || !$itens) throw new CalErro('Nenhum post escolhido.', 422);
  if (count($itens) > CAL_LOTE_MAX * 2) throw new CalErro('Posts demais de uma vez.', 422);
  return calTransacao($db, function () use ($db, $papel, $itens, $para, $motivo) {
    $vistos = []; $posts = [];
    foreach ($itens as $it) {
      $id = (int) (is_array($it) ? ($it['id'] ?? 0) : 0);
      if ($id <= 0 || isset($vistos[$id])) continue;
      $vistos[$id] = 1;
      $p = calPostDe($db, $papel, $id);
      try { calEtapaInterna($db, $papel, $p, (int) ($it['versao'] ?? 0), $para, $motivo); }
      catch (CalErro $e) { throw new CalErro($e->http === 409 ? '“' . $p['titulo'] . '” foi alterado por outra pessoa. Recarregue e tente de novo.' : '“' . $p['titulo'] . '”: ' . $e->getMessage(), $e->http); }
      $posts[] = calPost($db, $id);
    }
    if (!$posts) throw new CalErro('Nenhum post escolhido.', 422);
    return $posts;
  });
}

/** Quando o papel abriu os avisos pela última vez (0 = nunca). */
function calVisto(PDO $db, string $papel): int {
  $st = $db->prepare('SELECT ts FROM vistos WHERE papel = ?'); $st->execute([$papel]);
  return (int) ($st->fetchColumn() ?: 0);
}
function calMarcarVisto(PDO $db, string $papel): int {
  calPapelValido($papel);
  $t = time();
  $db->prepare('INSERT OR REPLACE INTO vistos (papel, ts) VALUES (?, ?)')->execute([$papel, $t]);
  return $t;
}

function calApagar(PDO $db, string $papel, int $id, int $versao): void {
  calPapelValido($papel);
  calTransacao($db, function () use ($db, $papel, $id, $versao) {
    $p = calPostDe($db, $papel, $id);
    if ($papel === 'equipe' && $p['estado'] !== 'rascunho') throw new CalErro('Só dá para apagar post em rascunho. Peça ao master.', 403);
    calConferirVersao($p, $versao);
    $db->prepare('UPDATE posts SET apagado=1, versao=versao+1, atualizado_em=? WHERE id=?')->execute([time(), $id]);
    calEvento($db, $id, $papel, 'apagou', ['titulo' => $p['titulo'], 'estado' => $p['estado']]);
  });
}

function calDuplicar(PDO $db, string $papel, int $id, string $redeNova): array {
  calPapelValido($papel);
  if (!in_array($redeNova, CAL_REDES, true)) throw new CalErro('Rede inválida.', 422);
  $o = calPostDe($db, $papel, $id);
  if ($o['rede'] === $redeNova) throw new CalErro('Escolha outra rede para duplicar.', 422);
  $formato = in_array($o['formato'], CAL_FORMATOS[$redeNova], true) ? $o['formato'] : CAL_FORMATOS[$redeNova][0];
  $n = calCriar($db, $papel, ['titulo' => $o['titulo'], 'projeto' => $o['projeto'], 'rede' => $redeNova, 'formato' => $formato, 'tipo' => $o['tipo'], 'data' => $o['data'], 'hora' => $o['hora'], 'copy' => $o['copy'], 'legenda' => $o['legenda'], 'arte' => $o['arte'], 'obs' => $o['obs']]);
  calEvento($db, $n['id'], $papel, 'duplicou', ['de_post' => $id]);
  return $n;
}

function calComentar(PDO $db, string $papel, int $id, string $texto): array {
  calPapelValido($papel);
  calPostDe($db, $papel, $id);
  $texto = calTexto($texto, 2000, 'O comentário');
  if ($texto === '') throw new CalErro('Escreva o comentário.', 422);
  return calTransacao($db, function () use ($db, $papel, $id, $texto) {
    $ts = time();
    $db->prepare('INSERT INTO comentarios (post_id, ts, usuario, texto) VALUES (?, ?, ?, ?)')->execute([$id, $ts, $papel, $texto]);
    $cid = (int) $db->lastInsertId();
    calEvento($db, $id, $papel, 'comentou', ['comentario' => $cid]);
    return ['id' => $cid, 'post_id' => $id, 'ts' => $ts, 'usuario' => $papel, 'texto' => $texto];
  });
}

/**
 * Quantas novidades de observação cada post tem para quem pede: comentários do outro e observações que o outro
 * escreveu no campo "Observações", depois da última vez que quem pede abriu o post. Devolve id do post => ['n' => quantas, 'texto' => o que o outro escreveu por último].
 */
function calObsNovas(PDO $db, string $papel): array {
  $outro = $papel === 'master' ? 'equipe' : 'master';
  $piso = (int) $db->query("SELECT em FROM migracoes WHERE nome = 'obs-avisos'")->fetchColumn();
  $lido = [];
  $st = $db->prepare('SELECT post_id, ts FROM leituras WHERE papel = ?'); $st->execute([$papel]);
  foreach ($st->fetchAll() as $l) $lido[(int) $l['post_id']] = (int) $l['ts'];
  $n = [];
  $ult = [];
  $conta = function (int $postId, int $ts, string $texto) use (&$n, &$ult, $lido) {
    if ($ts <= ($lido[$postId] ?? 0)) return;
    $n[$postId] = ($n[$postId] ?? 0) + 1;
    if ($ts >= ($ult[$postId] ?? 0)) { $ult[$postId] = $ts; $n['t' . $postId] = $texto; }
  };
  $st = $db->prepare('SELECT post_id, ts, texto FROM comentarios WHERE usuario = ? AND ts >= ? ORDER BY id'); $st->execute([$outro, $piso]);
  foreach ($st->fetchAll() as $c) $conta((int) $c['post_id'], (int) $c['ts'], (string) $c['texto']);
  $st = $db->prepare("SELECT post_id, ts, detalhe FROM eventos WHERE usuario = ? AND acao = 'editou' AND ts >= ? ORDER BY id"); $st->execute([$outro, $piso]);
  foreach ($st->fetchAll() as $e) {
    $d = json_decode((string) $e['detalhe'], true);
    $obs = $d['campos']['obs']['para'] ?? null;
    if (is_string($obs) && trim($obs) !== '') $conta((int) $e['post_id'], (int) $e['ts'], trim($obs));
  }
  $r = [];
  foreach ($n as $k => $v) if (is_int($k)) $r[$k] = ['n' => $v, 'texto' => (string) ($n['t' . $k] ?? '')];
  return $r;
}

/** Marca o post como lido por quem pede (abrir o post na tela). Devolve o momento da leitura. */
function calMarcarLido(PDO $db, string $papel, int $id): int {
  calPapelValido($papel);
  calPostDe($db, $papel, $id);
  $t = time();
  $db->prepare('INSERT OR REPLACE INTO leituras (papel, post_id, ts) VALUES (?, ?, ?)')->execute([$papel, $id, $t]);
  return $t;
}

function calListar(PDO $db, string $papel = 'master'): array {
  $posts = array_values(array_filter(array_map('calPostTipos', $db->query('SELECT * FROM posts WHERE apagado = 0 ORDER BY data, hora, id')->fetchAll()), function ($p) use ($papel) { return calVisivelPara($papel, $p); }));
  $por = [];
  foreach ($db->query('SELECT c.* FROM comentarios c JOIN posts p ON p.id = c.post_id WHERE p.apagado = 0 ORDER BY c.id')->fetchAll() as $c) {
    $c['id'] = (int) $c['id']; $c['post_id'] = (int) $c['post_id']; $c['ts'] = (int) $c['ts'];
    $por[$c['post_id']][] = $c;
  }
  // quando o post entrou na etapa em que está (o sino da Yasmin conta aprovados e ajustes que chegaram depois da última olhada)
  $etapaEm = []; $corrigindo = []; // corrigindo: a Yasmin tirou da aprovação para corrigir e ainda não mandou de novo
  foreach ($db->query("SELECT post_id, ts, usuario, detalhe FROM eventos WHERE id IN (SELECT MAX(id) FROM eventos WHERE acao = 'etapa' GROUP BY post_id)")->fetchAll() as $e) {
    $etapaEm[(int) $e['post_id']] = (int) $e['ts'];
    $d = json_decode((string) $e['detalhe'], true);
    if ($e['usuario'] === 'equipe' && ($d['de'] ?? '') === 'aprovado' && ($d['para'] ?? '') === 'rascunho') $corrigindo[(int) $e['post_id']] = true;
  }
  $obsNovas = calObsNovas($db, $papel);
  foreach ($posts as &$p) { $p['comentarios'] = $por[$p['id']] ?? []; $p['etapa_em'] = $etapaEm[$p['id']] ?? $p['criado_em']; $p['corrigindo'] = $p['estado'] === 'rascunho' && isset($corrigindo[$p['id']]); $p['obs_novo'] = $obsNovas[$p['id']]['n'] ?? 0; $p['obs_novo_texto'] = $obsNovas[$p['id']]['texto'] ?? ''; }
  return $posts;
}

function calHistorico(PDO $db, int $id): array {
  $st = $db->prepare('SELECT * FROM eventos WHERE post_id = ? ORDER BY id');
  $st->execute([$id]);
  return array_map(function ($e) { $e['id'] = (int) $e['id']; $e['post_id'] = (int) $e['post_id']; $e['ts'] = (int) $e['ts']; $e['detalhe'] = json_decode((string) $e['detalhe'], true) ?: []; return $e; }, $st->fetchAll());
}

// ====================== programas semanais ======================
// dia: 1 = segunda ... 7 = domingo. O histórico vai em "eventos" com post_id 0.

function calMes(string $mes): string {
  if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes)) throw new CalErro('Mês inválido.', 422);
  return $mes;
}

function calProgramaTipos(array $r): array {
  foreach (['id', 'dia', 'versao', 'atualizado_em'] as $k) $r[$k] = (int) $r[$k];
  return $r;
}

function calListarProgramas(PDO $db, string $mes): array {
  $st = $db->prepare('SELECT * FROM programas WHERE mes = ? ORDER BY dia');
  $st->execute([calMes($mes)]);
  return array_map('calProgramaTipos', $st->fetchAll());
}

/** Grava o programa de um dia. $versao = 0 para um dia ainda sem programa; senão a versão que a tela viu (conflito → 409). */
function calSalvarPrograma(PDO $db, string $papel, string $mes, int $dia, int $versao, array $d): array {
  calPapelValido($papel);
  calMes($mes);
  if ($dia < 1 || $dia > 7) throw new CalErro('Dia da semana inválido.', 422);
  $novo = ['tema' => calTexto($d['tema'] ?? '', 80, 'O tema'), 'nome' => calTexto($d['nome'] ?? '', 80, 'O nome do programa'), 'responsavel' => calTexto($d['responsavel'] ?? '', 60, 'O responsável')];
  return calTransacao($db, function () use ($db, $papel, $mes, $dia, $versao, $novo) {
    $st = $db->prepare('SELECT * FROM programas WHERE mes = ? AND dia = ?');
    $st->execute([$mes, $dia]);
    $atual = $st->fetch();
    if (!$atual) {
      if ($versao !== 0) throw new CalErro('Este programa foi alterado por outra pessoa. Recarregue.', 409);
      $db->prepare('INSERT INTO programas (mes, dia, tema, nome, responsavel, versao, atualizado_em) VALUES (?, ?, ?, ?, ?, 1, ?)')
         ->execute([$mes, $dia, $novo['tema'], $novo['nome'], $novo['responsavel'], time()]);
      $campos = [];
      foreach ($novo as $k => $v) if ($v !== '') $campos[$k] = ['de' => '', 'para' => $v];
      if ($campos) calEvento($db, 0, $papel, 'programa', ['mes' => $mes, 'dia' => $dia, 'campos' => $campos]);
    } else {
      if ((int) $atual['versao'] !== $versao) throw new CalErro('Este programa foi alterado por outra pessoa. Recarregue.', 409);
      $campos = [];
      foreach ($novo as $k => $v) if ($v !== $atual[$k]) $campos[$k] = ['de' => $atual[$k], 'para' => $v];
      if ($campos) {
        $db->prepare('UPDATE programas SET tema=?, nome=?, responsavel=?, versao=versao+1, atualizado_em=? WHERE id=?')
           ->execute([$novo['tema'], $novo['nome'], $novo['responsavel'], time(), $atual['id']]);
        calEvento($db, 0, $papel, 'programa', ['mes' => $mes, 'dia' => $dia, 'campos' => $campos]);
      }
    }
    $st->execute([$mes, $dia]);
    return calProgramaTipos($st->fetch());
  });
}

/** Copia os programas de um mês para outro que ainda está vazio. Devolve os programas do mês de destino. */
function calCopiarProgramas(PDO $db, string $papel, string $de, string $para): array {
  calPapelValido($papel);
  calMes($de); calMes($para);
  if ($de === $para) throw new CalErro('Escolha outro mês.', 422);
  return calTransacao($db, function () use ($db, $papel, $de, $para) {
    $cheio = function (array $r) { return $r['tema'] !== '' || $r['nome'] !== '' || $r['responsavel'] !== ''; };
    if (array_filter(calListarProgramas($db, $para), $cheio)) throw new CalErro('Esse mês já tem programas.', 409);
    $origem = array_values(array_filter(calListarProgramas($db, $de), $cheio));
    if (!$origem) throw new CalErro('O mês de origem não tem programas.', 422);
    $db->prepare('DELETE FROM programas WHERE mes = ?')->execute([$para]); // só havia dias vazios
    $ins = $db->prepare('INSERT INTO programas (mes, dia, tema, nome, responsavel, versao, atualizado_em) VALUES (?, ?, ?, ?, ?, 1, ?)');
    foreach ($origem as $r) $ins->execute([$para, $r['dia'], $r['tema'], $r['nome'], $r['responsavel'], time()]);
    calEvento($db, 0, $papel, 'programas_copiados', ['de' => $de, 'para' => $para, 'quantidade' => count($origem)]);
    return calListarProgramas($db, $para);
  });
}

function calExportar(PDO $db): array {
  return [
    'gerado_em' => date('c'),
    'posts' => array_map('calPostTipos', $db->query('SELECT * FROM posts ORDER BY id')->fetchAll()),
    'eventos' => $db->query('SELECT * FROM eventos ORDER BY id')->fetchAll(),
    'comentarios' => $db->query('SELECT * FROM comentarios ORDER BY id')->fetchAll(),
    'programas' => $db->query('SELECT * FROM programas ORDER BY mes, dia')->fetchAll(),
  ];
}

// ====================== acesso (duas senhas: master e equipe) ======================
// As senhas NÃO ficam no código: o envio pelo GitHub lê os secrets CALENDARIO_PIN_MASTER e CALENDARIO_PIN_EQUIPE e grava
// calendario-config.php no servidor só com o sal e o HMAC-SHA256 de cada senha. Quem entra recebe um cookie assinado de 30 dias.

const CAL_COOKIE = 'ce_calendario';
const CAL_VALIDADE = 2592000; // 30 dias
const CAL_NOMES = ['master' => 'Hiago', 'equipe' => 'Yasmin'];

/** Pasta só dos testes (variável de ambiente que só o teste local define): config e banco ficam lá. */
function calPastaTeste(): ?string {
  $t = getenv('CALENDARIO_TESTE');
  return is_string($t) && $t !== '' && is_dir($t) ? $t : null;
}

function calConfig(): array {
  static $c = null;
  if ($c !== null) return $c;
  $arq = (calPastaTeste() ?? dirname(__DIR__)) . '/calendario-config.php';
  $a = is_file($arq) ? include $arq : null;
  $c = ['ok' => false, 'master' => null, 'equipe' => null];
  foreach (CAL_PAPEIS as $papel) {
    $e = is_array($a) && is_array($a[$papel] ?? null) ? $a[$papel] : null;
    if ($e && strlen((string) ($e['sal'] ?? '')) >= 16 && preg_match('/^[a-f0-9]{64}$/', (string) ($e['hash'] ?? ''))) {
      $c[$papel] = ['sal' => (string) $e['sal'], 'hash' => (string) $e['hash']];
      $c['ok'] = true;
    }
  }
  return $c;
}

function calBancoPadrao(): PDO {
  $t = calPastaTeste();
  if ($t !== null) return calBancoEm($t);
  // as mesmas duas pastas de pastaDados() (_comum.php): a principal, fora do site, e a alternativa, dentro dele
  $raiz = rtrim((string) (($_SERVER['DOCUMENT_ROOT'] ?? '') ?: dirname(__DIR__)), '/\\');
  $principal = dirname($raiz) . '/dados-site'; $pasta = pastaDados();
  return calBancoEm($pasta, $pasta === $principal ? $raiz . '/api/_dados' : $principal);
}

const CAL_COPIAS = 14; // cópias diárias guardadas

/**
 * Abre o banco de uma pasta de dados. "calendario-existe.txt" marca que o calendário já teve dados ali: se o marcador existe e o
 * banco sumiu ou está vazio, para com erro em vez de abrir um calendário vazio (parece que tudo foi perdido, e o que for lançado
 * fica no lugar errado). Banco com dados e sem marcador (o que já existia antes desta regra) abre normalmente e ganha o marcador.
 * $outra = a outra pasta de dados possível: se esta não tem banco e há sinal de que os dados ficaram lá, também para.
 * Para voltar uma cópia: apagar calendario.sqlite, -wal e -shm e pôr no lugar um arquivo de calendario-copias/ com o nome calendario.sqlite.
 * Para começar do zero de propósito: apagar também o marcador.
 */
function calBancoEm(string $pasta, ?string $outra = null): PDO {
  $arq = $pasta . '/calendario.sqlite'; $marcador = $pasta . '/calendario-existe.txt';
  $tem = fn(string $a): bool => is_file($a) && filesize($a) > 0;
  clearstatcache();
  $marcado = is_file($marcador);
  if (!$tem($arq)) {
    // a principal existe, mas não dá para usar (permissão): os dados estão lá, mesmo que não dê para ver
    $presa = $outra !== null && basename($outra) === 'dados-site' && is_dir($outra);
    if ($marcado || $presa || ($outra !== null && $tem($outra . '/calendario.sqlite'))) throw calBancoPerdido($pasta);
  }
  $db = calBanco($arq);
  if (calBancoVazio($db)) {
    if ($marcado || ($outra !== null && $tem($outra . '/calendario.sqlite'))) throw calBancoPerdido($pasta);
    return $db;
  }
  if (!$marcado) @file_put_contents($marcador, "O calendário já tem dados. Este arquivo impede que o banco seja recriado vazio.\n");
  calCopiaDiaria($db, $pasta);
  return $db;
}

function calBancoPerdido(string $pasta): CalErro {
  error_log('calendario: banco não encontrado (ou vazio) em ' . $pasta);
  return new CalErro('Os dados do calendário não foram encontrados no servidor. Não foi você: avise o Hiago para conferir a pasta de dados ou voltar a última cópia.', 503);
}

/** Nenhum dado lançado (nada aqui é apagado de verdade, então um banco usado nunca volta a ficar assim). */
function calBancoVazio(PDO $db): bool {
  return !$db->query('SELECT EXISTS (SELECT 1 FROM posts) OR EXISTS (SELECT 1 FROM eventos) OR EXISTS (SELECT 1 FROM notas) OR EXISTS (SELECT 1 FROM pedidos)')->fetchColumn();
}

/**
 * Uma cópia por dia do banco inteiro (posts, histórico, comentários, programas, notas e pedidos), na mesma pasta de dados.
 * A primeira visita do dia faz. Falhar aqui nunca atrapalha quem está usando. Os anexos dos pedidos (pedidos-arquivos/) NÃO entram.
 */
function calCopiaDiaria(PDO $db, string $pasta): void {
  $copias = $pasta . '/calendario-copias'; $tmp = '';
  try {
    $dia = $copias . '/calendario-' . agoraBrasilia()->format('Y-m-d') . '.sqlite';
    if (is_file($dia)) return;
    // só um pedido faz a cópia; se falhar, tenta de novo depois de uma hora
    $ult = $db->query("SELECT em FROM migracoes WHERE nome = 'copia-tentada'")->fetchColumn();
    if ($ult !== false && (int) $ult > time() - 3600) return;
    if ($ult === false) $db->exec("INSERT OR IGNORE INTO migracoes (nome, em) VALUES ('copia-tentada', 0)");
    $st = $db->prepare("UPDATE migracoes SET em = ? WHERE nome = 'copia-tentada' AND em <= ?");
    $st->execute([time(), time() - 3600]);
    if ($st->rowCount() !== 1) return;
    if (!is_dir($copias) && !@mkdir($copias, 0750, true)) throw new RuntimeException('não consegui criar a pasta das cópias');
    foreach (glob($copias . '/tmp-*') ?: [] as $resto) if (filemtime($resto) < time() - 86400) @unlink($resto); // cópia interrompida
    $tmp = $copias . '/tmp-' . bin2hex(random_bytes(6));
    try { $db->exec('VACUUM INTO ' . $db->quote($tmp)); }
    catch (Throwable $e) { @unlink($tmp); calCopiarArquivos($db, $pasta . '/calendario.sqlite', $tmp); }
    @chmod($tmp, 0600);
    if (!@rename($tmp, $dia)) throw new RuntimeException('cópia não renomeada');
    $todas = glob($copias . '/calendario-????-??-??.sqlite') ?: [];
    rsort($todas, SORT_STRING);
    foreach (array_slice($todas, CAL_COPIAS) as $velha) @unlink($velha);
  } catch (Throwable $e) {
    if ($tmp !== '') foreach (['', '-wal', '-shm'] as $s) @unlink($tmp . $s);
    error_log('calendario, cópia diária: ' . $e->getMessage());
  }
}

/** Cópia para servidor com SQLite antigo (sem VACUUM INTO, antes do 3.27): trava as gravações, copia o banco e o -wal e junta os dois. */
function calCopiarArquivos(PDO $db, string $de, string $para): void {
  calTransacao($db, function () use ($de, $para) {
    if (!@copy($de, $para)) throw new RuntimeException('cópia não gravada');
    if (is_file($de . '-wal') && !@copy($de . '-wal', $para . '-wal')) throw new RuntimeException('cópia do -wal não gravada');
  });
  $c = new PDO('sqlite:' . $para, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
  $c->query('PRAGMA journal_mode=DELETE')->fetchAll();
  if ($c->query('PRAGMA quick_check')->fetchColumn() !== 'ok') throw new RuntimeException('cópia com defeito');
}

/** Papel dono da senha. Com $escolhido (quem a pessoa disse ser na tela de acesso), só confere nesse papel: assim a mesma senha pode servir aos dois. */
function calPapelPorSenha(string $pin, ?string $escolhido = null): ?string {
  $pin = preg_replace('/\D/', '', $pin);
  $c = calConfig();
  foreach (CAL_PAPEIS as $papel) {
    if ($escolhido !== null && $papel !== $escolhido) continue;
    if ($c[$papel] && hash_equals($c[$papel]['hash'], hash_hmac('sha256', $pin, $c[$papel]['sal']))) return $papel;
  }
  return null;
}

function calAssinatura(string $papel, int $expira): string {
  $c = calConfig()[$papel];
  return hash_hmac('sha256', $papel . '|' . $expira, $c ? $c['hash'] . '|' . $c['sal'] : 'sem-config');
}

function calEntrar(string $papel): void {
  $expira = time() + CAL_VALIDADE;
  $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
  setcookie(CAL_COOKIE, $papel . '.' . $expira . '.' . calAssinatura($papel, $expira), ['expires' => $expira, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
}

function calSair(): void {
  setcookie(CAL_COOKIE, '', ['expires' => 1, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
}

/** Papel de quem está logado (cookie válido), ou null. */
function calPapelAtual(): ?string {
  if (!preg_match('/^(master|equipe)\.(\d{10})\.([a-f0-9]{64})$/', (string) ($_COOKIE[CAL_COOKIE] ?? ''), $m)) return null;
  if (!calConfig()[$m[1]] || (int) $m[2] <= time()) return null;
  return hash_equals(calAssinatura($m[1], (int) $m[2]), $m[3]) ? $m[1] : null;
}

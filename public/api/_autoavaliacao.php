<?php
/**
 * Autoavaliação da equipe (gestora do Geral): banco SQLite e regras.
 * Os dados ficam FORA da pasta pública (pastaDados(), autoavaliacao.sqlite) e nunca no repositório, que é público.
 * FASE DE DESENVOLVIMENTO: ainda não há senha. Por isso aaLiberado() só abre no servidor local
 * (variável AUTOAVALIACAO_TESTE + 127.0.0.1). Antes de publicar, trocar por um portão com senha. Compatível com PHP 7.4.
 */
declare(strict_types=1);

require_once __DIR__ . '/_comum.php';

const AA_GESTORA = 'Vanessa'; // quem aplica e lê (aparece no questionário)

class AaNaoAchei extends RuntimeException {}
class AaFechado extends RuntimeException {}

function aaLiberado(): bool {
  $t = getenv('AUTOAVALIACAO_TESTE');
  if ($t === false || $t === '') return false;
  return in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
    && preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/', (string) ($_SERVER['HTTP_HOST'] ?? '')) === 1;
}

function aaHoje(): string {
  $h = getenv('AUTOAVALIACAO_HOJE'); // só nos testes
  return ($h !== false && $h !== '') ? $h : agoraBrasilia()->format('Y-m-d');
}
function aaAgora(): string { return agoraBrasilia()->format('Y-m-d H:i:s'); }

function aaBanco(): PDO {
  static $db = null;
  if ($db) return $db;
  $t = getenv('AUTOAVALIACAO_TESTE');
  $db = new PDO('sqlite:' . (($t !== false && $t !== '') ? $t : pastaDados()) . '/autoavaliacao.sqlite', null, null,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
  $db->exec('PRAGMA busy_timeout=5000; PRAGMA journal_mode=WAL; PRAGMA foreign_keys=ON;');
  $db->exec("CREATE TABLE IF NOT EXISTS pessoas (id INTEGER PRIMARY KEY AUTOINCREMENT, nome TEXT NOT NULL, cargo TEXT NOT NULL DEFAULT '',
    setor TEXT NOT NULL DEFAULT '', whatsapp TEXT NOT NULL DEFAULT '', foto TEXT NOT NULL DEFAULT '', ativo INTEGER NOT NULL DEFAULT 1)");
  $db->exec('CREATE TABLE IF NOT EXISTS rodadas (id INTEGER PRIMARY KEY AUTOINCREMENT, titulo TEXT NOT NULL, prazo TEXT NOT NULL,
    perguntas TEXT NOT NULL, encerrada INTEGER NOT NULL DEFAULT 0, criada_em TEXT NOT NULL)');
  $db->exec("CREATE TABLE IF NOT EXISTS envios (id INTEGER PRIMARY KEY AUTOINCREMENT, rodada_id INTEGER NOT NULL REFERENCES rodadas(id),
    pessoa_id INTEGER NOT NULL REFERENCES pessoas(id), token TEXT NOT NULL UNIQUE, estado TEXT NOT NULL DEFAULT 'novo',
    respostas TEXT NOT NULL DEFAULT '{}', enviado_em TEXT, notas TEXT NOT NULL DEFAULT '{}', anotacoes TEXT NOT NULL DEFAULT '',
    fortes TEXT NOT NULL DEFAULT '', desenvolver TEXT NOT NULL DEFAULT '', conversa_em TEXT, conversado INTEGER NOT NULL DEFAULT 0,
    UNIQUE(rodada_id, pessoa_id))");
  $db->exec('CREATE TABLE IF NOT EXISTS combinados (id INTEGER PRIMARY KEY AUTOINCREMENT, envio_id INTEGER NOT NULL REFERENCES envios(id),
    texto TEXT NOT NULL, prazo TEXT, feito INTEGER NOT NULL DEFAULT 0)');
  return $db;
}

/** roda tudo ou nada; IMMEDIATE evita que dois pedidos leiam o mesmo estado antes de gravar */
function aaJunto(callable $f) {
  $db = aaBanco(); $db->exec('BEGIN IMMEDIATE');
  try { $r = $f($db); $db->exec('COMMIT'); return $r; } catch (Throwable $e) { $db->exec('ROLLBACK'); throw $e; }
}
function aaSql(string $sql, array $v = []): PDOStatement { $s = aaBanco()->prepare($sql); $s->execute($v); return $s; }
function aaUm(string $sql, array $v = []): array {
  $l = aaSql($sql, $v)->fetch();
  if (!$l) throw new AaNaoAchei('Não encontrado.');
  return $l;
}

function aaCortar(string $s, int $max): string { return preg_match('/^.{0,' . $max . '}/us', $s, $m) ? $m[0] : ''; }
/** uma linha só */
function aaLinha($s, int $max): string {
  $s = is_string($s) ? (preg_replace('/[\p{Cc}\s]+/u', ' ', $s) ?? '') : '';
  return trim(aaCortar(trim($s), $max));
}
/** várias linhas: mantém quebras, tira os outros caracteres de controle */
function aaTexto($s, int $max = 4000): string {
  $s = is_string($s) ? str_replace(["\r\n", "\r"], "\n", $s) : '';
  return aaCortar(preg_replace('/[^\P{Cc}\n\t]/u', '', $s) ?? '', $max);
}
function aaData($v, bool $vazia = true): ?string {
  if ($vazia && ($v === null || $v === '')) return null;
  if (!is_string($v) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) throw new InvalidArgumentException('Escolha uma data válida.');
  return $v;
}
function aaJson($v): string { return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR); }

// ---------- perguntas ----------
function aaModelo(): array {
  $nota = function (string $id, string $t, string $a): array { return ['id' => $id, 'tipo' => 'nota', 'texto' => $t, 'ajuda' => $a, 'opcoes' => [], 'obrigatoria' => true]; };
  $abre = function (string $id, string $t, string $a, array $o, bool $ob = true): array { return ['id' => $id, 'tipo' => 'texto', 'texto' => $t, 'ajuda' => $a, 'opcoes' => $o, 'obrigatoria' => $ob]; };
  return [
    $nota('prazos', 'Prazos', 'Entrego o que combinei na data certa.'),
    $nota('qualidade', 'Qualidade', 'Meu trabalho sai bem feito, sem precisar refazer.'),
    $nota('comunicacao', 'Comunicação', 'Explico, escuto e aviso quando algo muda.'),
    $nota('organizacao', 'Organização', 'Sei o que tenho para fazer e por onde começar.'),
    $nota('equipe', 'Trabalho em equipe', 'Ajudo os colegas e peço ajuda quando preciso.'),
    $nota('proatividade', 'Proatividade', 'Resolvo ou aviso antes de alguém precisar pedir.'),
    $abre('positivos', 'O que eu faço bem?', 'Toque no que combina com você e, se quiser, conte um exemplo.', ['Cumprimento dos prazos', 'Pontualidade', 'Qualidade no trabalho', 'Boa comunicação', 'Trabalho em equipe', 'Proatividade', 'Comprometimento']),
    $abre('melhorar', 'O que preciso melhorar?', 'Ninguém é bom em tudo. Escolha o que mais atrapalha o seu dia.', ['Atrasos', 'Pendências', 'Organização', 'Comunicação', 'Produtividade', 'Cumprimento de processos', 'Postura e atitude']),
    $abre('evoluir', 'O que vou fazer para evoluir?', 'Uma ou duas atitudes que você consegue começar já.', []),
    $abre('apoio', 'De que apoio eu preciso?', 'Treinamento, equipamento, tempo, orientação. Pode deixar em branco.', [], false),
  ];
}

function aaPerguntas($lista): array {
  $o = []; $ids = [];
  foreach (is_array($lista) ? $lista : [] as $p) {
    if (!is_array($p)) continue;
    $t = aaLinha($p['texto'] ?? '', 160);
    if ($t === '') throw new InvalidArgumentException('Há uma pergunta sem texto.');
    if (!in_array($p['tipo'] ?? '', ['nota', 'texto'], true)) throw new InvalidArgumentException('Tipo de pergunta inválido.');
    $id = is_string($p['id'] ?? null) && preg_match('/^[a-z][a-z0-9]{1,30}$/', $p['id']) ? $p['id'] : 'q' . bin2hex(random_bytes(5));
    if (isset($ids[$id])) throw new InvalidArgumentException('Pergunta repetida.');
    $ids[$id] = 1; $op = [];
    if ($p['tipo'] === 'texto') foreach (is_array($p['opcoes'] ?? null) ? $p['opcoes'] : [] as $x) { $x = aaLinha($x, 60); if ($x !== '' && !in_array($x, $op, true)) $op[] = $x; }
    $o[] = ['id' => $id, 'tipo' => $p['tipo'], 'texto' => $t, 'ajuda' => aaLinha($p['ajuda'] ?? '', 240), 'opcoes' => array_slice($op, 0, 12), 'obrigatoria' => (bool) ($p['obrigatoria'] ?? true)];
  }
  if (!$o) throw new InvalidArgumentException('Inclua pelo menos uma pergunta.');
  if (count($o) > 30) throw new InvalidArgumentException('São no máximo 30 perguntas.');
  return $o;
}

// ---------- pessoas ----------
function aaPessoaSaida(array $p): array { $p['id'] = (int) $p['id']; $p['ativo'] = (bool) $p['ativo']; return $p; }
function aaPessoas(): array { return array_map('aaPessoaSaida', aaSql('SELECT * FROM pessoas ORDER BY ativo DESC, nome COLLATE NOCASE')->fetchAll()); }
function aaPessoaSalvar(array $d): array {
  $id = (int) ($d['id'] ?? 0);
  $p = $id ? aaUm('SELECT * FROM pessoas WHERE id=?', [$id]) : ['nome' => '', 'cargo' => '', 'setor' => '', 'whatsapp' => '', 'foto' => '', 'ativo' => 1];
  foreach (['nome' => 80, 'cargo' => 80, 'setor' => 60] as $k => $m) if (array_key_exists($k, $d)) $p[$k] = aaLinha($d[$k], $m);
  if ($p['nome'] === '') throw new InvalidArgumentException('Escreva o nome.');
  if (array_key_exists('whatsapp', $d)) {
    $w = preg_replace('/\D/', '', is_scalar($d['whatsapp']) ? (string) $d['whatsapp'] : '');
    if (strlen($w) > 11 && strpos($w, '55') === 0) $w = substr($w, 2);
    if ($w !== '' && !in_array(strlen($w), [10, 11], true)) throw new InvalidArgumentException('Confira o WhatsApp: DDD e número.');
    $p['whatsapp'] = $w;
  }
  if (array_key_exists('foto', $d)) $p['foto'] = is_string($d['foto']) && preg_match('/^[a-z0-9-]+\.webp$/', $d['foto']) ? $d['foto'] : '';
  if (array_key_exists('ativo', $d)) $p['ativo'] = $d['ativo'] ? 1 : 0;
  $v = [$p['nome'], $p['cargo'], $p['setor'], $p['whatsapp'], $p['foto'], $p['ativo']];
  if ($id) aaSql('UPDATE pessoas SET nome=?, cargo=?, setor=?, whatsapp=?, foto=?, ativo=? WHERE id=?', array_merge($v, [$id]));
  else { aaSql('INSERT INTO pessoas (nome, cargo, setor, whatsapp, foto, ativo) VALUES (?,?,?,?,?,?)', $v); $id = (int) aaBanco()->lastInsertId(); }
  return aaPessoaSaida(aaUm('SELECT * FROM pessoas WHERE id=?', [$id]));
}

// ---------- rodadas ----------
function aaFechada(array $r): bool { return (bool) $r['encerrada'] || aaHoje() > $r['prazo']; }
function aaRodadas(): array {
  return array_map(function ($r) {
    return ['id' => (int) $r['id'], 'titulo' => $r['titulo'], 'prazo' => $r['prazo'], 'fechada' => aaFechada($r), 'total' => (int) $r['total'], 'responderam' => (int) $r['responderam']];
  }, aaSql("SELECT r.*, (SELECT COUNT(*) FROM envios e WHERE e.rodada_id=r.id) total, (SELECT COUNT(*) FROM envios e WHERE e.rodada_id=r.id AND e.estado='respondido') responderam FROM rodadas r ORDER BY r.id DESC")->fetchAll());
}
function aaTravada(int $id): bool { return (int) aaSql("SELECT COUNT(*) FROM envios WHERE rodada_id=? AND (estado IN ('respondendo','respondido') OR notas<>'{}')", [$id])->fetchColumn() > 0; }
function aaRodada(int $id): array {
  $r = aaUm('SELECT * FROM rodadas WHERE id=?', [$id]);
  $l = aaSql('SELECT e.id, e.pessoa_id, e.token, e.estado, e.enviado_em, e.conversa_em, e.conversado, p.nome, p.cargo, p.setor, p.whatsapp, p.foto
    FROM envios e JOIN pessoas p ON p.id=e.pessoa_id WHERE e.rodada_id=? ORDER BY p.nome COLLATE NOCASE', [$id])->fetchAll();
  foreach ($l as &$e) { $e['id'] = (int) $e['id']; $e['pessoa_id'] = (int) $e['pessoa_id']; $e['conversado'] = (bool) $e['conversado']; } unset($e);
  return ['id' => (int) $r['id'], 'titulo' => $r['titulo'], 'prazo' => $r['prazo'], 'encerrada' => (bool) $r['encerrada'], 'fechada' => aaFechada($r),
    'perguntas' => json_decode($r['perguntas'], true), 'travada' => aaTravada($id), 'envios' => $l];
}
function aaPrazo($v): string {
  $d = (string) aaData($v, false);
  if ($d < aaHoje()) throw new InvalidArgumentException('O prazo precisa ser hoje ou depois.');
  return $d;
}
function aaIncluirSql(int $rodada, int $pessoa): void {
  aaUm('SELECT id FROM pessoas WHERE id=? AND ativo=1', [$pessoa]);
  aaSql('INSERT INTO envios (rodada_id, pessoa_id, token) VALUES (?,?,?)', [$rodada, $pessoa, bin2hex(random_bytes(16))]);
}
function aaRodadaCriar(array $d): array {
  $t = aaLinha($d['titulo'] ?? '', 80);
  if ($t === '') throw new InvalidArgumentException('Dê um nome para a rodada.');
  $prazo = aaPrazo($d['prazo'] ?? null); $per = aaPerguntas($d['perguntas'] ?? null);
  $pes = array_values(array_unique(array_map('intval', is_array($d['pessoas'] ?? null) ? $d['pessoas'] : [])));
  if (!$pes) throw new InvalidArgumentException('Escolha quem vai responder.');
  $id = aaJunto(function (PDO $db) use ($t, $prazo, $per, $pes): int {
    aaSql('INSERT INTO rodadas (titulo, prazo, perguntas, criada_em) VALUES (?,?,?,?)', [$t, $prazo, aaJson($per), aaAgora()]);
    $id = (int) $db->lastInsertId();
    foreach ($pes as $p) aaIncluirSql($id, $p);
    return $id;
  });
  return aaRodada($id);
}
function aaRodadaSalvar(int $id, array $d): array {
  aaJunto(function () use ($id, $d): void {
    $r = aaUm('SELECT * FROM rodadas WHERE id=?', [$id]);
    if (array_key_exists('titulo', $d) && ($r['titulo'] = aaLinha($d['titulo'], 80)) === '') throw new InvalidArgumentException('Dê um nome para a rodada.');
    if (array_key_exists('prazo', $d) && $d['prazo'] !== $r['prazo']) $r['prazo'] = aaPrazo($d['prazo']);
    if (array_key_exists('encerrada', $d)) $r['encerrada'] = $d['encerrada'] ? 1 : 0;
    if (array_key_exists('perguntas', $d)) {
      $n = aaJson(aaPerguntas($d['perguntas']));
      if ($n !== $r['perguntas'] && aaTravada($id)) throw new AaFechado('Alguém já começou a responder. As perguntas desta rodada não mudam mais.');
      $r['perguntas'] = $n;
    }
    aaSql('UPDATE rodadas SET titulo=?, prazo=?, encerrada=?, perguntas=? WHERE id=?', [$r['titulo'], $r['prazo'], $r['encerrada'], $r['perguntas'], $id]);
  });
  return aaRodada($id);
}
function aaIncluir(int $rodada, int $pessoa): void {
  aaJunto(function () use ($rodada, $pessoa): void {
    aaUm('SELECT id FROM rodadas WHERE id=?', [$rodada]);
    if (aaSql('SELECT 1 FROM envios WHERE rodada_id=? AND pessoa_id=?', [$rodada, $pessoa])->fetchColumn()) throw new InvalidArgumentException('Essa pessoa já está na rodada.');
    aaIncluirSql($rodada, $pessoa);
  });
}
function aaTirar(int $envio): void {
  aaJunto(function () use ($envio): void {
    $e = aaUm('SELECT * FROM envios WHERE id=?', [$envio]);
    $usado = !in_array($e['estado'], ['novo', 'aberto'], true) || $e['notas'] !== '{}' || $e['anotacoes'] . $e['fortes'] . $e['desenvolver'] !== ''
      || aaSql('SELECT 1 FROM combinados WHERE envio_id=?', [$envio])->fetchColumn();
    if ($usado) throw new AaFechado('Essa pessoa já tem respostas ou anotações nesta rodada.');
    aaSql('DELETE FROM envios WHERE id=?', [$envio]);
  });
}

// ---------- ficha (só a gestora) ----------
function aaCombinadoSaida(array $c): array { return ['id' => (int) $c['id'], 'envio_id' => (int) $c['envio_id'], 'texto' => $c['texto'], 'prazo' => $c['prazo'], 'feito' => (bool) $c['feito']]; }
function aaFicha(int $id): array {
  $e = aaUm('SELECT e.*, p.nome, p.cargo, p.setor, p.whatsapp, p.foto FROM envios e JOIN pessoas p ON p.id=e.pessoa_id WHERE e.id=?', [$id]);
  $r = aaRodada((int) $e['rodada_id']);
  $a = aaSql("SELECT e.respostas, e.notas, r.titulo FROM envios e JOIN rodadas r ON r.id=e.rodada_id WHERE e.pessoa_id=? AND e.rodada_id<? AND e.estado='respondido' ORDER BY e.rodada_id DESC LIMIT 1", [$e['pessoa_id'], $e['rodada_id']])->fetch();
  unset($r['envios']);
  return ['id' => (int) $e['id'], 'nome' => $e['nome'], 'cargo' => $e['cargo'], 'setor' => $e['setor'], 'whatsapp' => $e['whatsapp'], 'foto' => $e['foto'],
    'token' => $e['token'], 'estado' => $e['estado'], 'enviado_em' => $e['enviado_em'], 'rodada' => $r,
    'respostas' => $e['estado'] === 'respondido' ? json_decode($e['respostas'], true) : null, // rascunho não é mostrado
    'notas' => json_decode($e['notas'], true), 'anotacoes' => $e['anotacoes'], 'fortes' => $e['fortes'], 'desenvolver' => $e['desenvolver'],
    'conversa_em' => $e['conversa_em'], 'conversado' => (bool) $e['conversado'],
    'combinados' => array_map('aaCombinadoSaida', aaSql('SELECT * FROM combinados WHERE envio_id=? ORDER BY id', [$id])->fetchAll()),
    'pendentes' => array_map('aaCombinadoSaida', aaSql('SELECT c.* FROM combinados c JOIN envios e ON e.id=c.envio_id WHERE e.pessoa_id=? AND e.rodada_id<? AND c.feito=0 ORDER BY c.id', [$e['pessoa_id'], $e['rodada_id']])->fetchAll()),
    'anterior' => $a ? ['titulo' => $a['titulo'], 'respostas' => json_decode($a['respostas'], true), 'notas' => json_decode($a['notas'], true)] : null];
}
function aaFichaSalvar(int $id, array $d): void {
  aaJunto(function () use ($id, $d): void {
    $e = aaUm('SELECT e.*, r.perguntas FROM envios e JOIN rodadas r ON r.id=e.rodada_id WHERE e.id=?', [$id]);
    foreach (['anotacoes', 'fortes', 'desenvolver'] as $k) if (array_key_exists($k, $d)) $e[$k] = aaTexto($d[$k], 10000);
    if (array_key_exists('conversa_em', $d)) $e['conversa_em'] = aaData($d['conversa_em']);
    if (array_key_exists('conversado', $d)) $e['conversado'] = $d['conversado'] ? 1 : 0;
    if (is_array($d['notas'] ?? null)) {
      $n = json_decode($e['notas'], true); $tipos = array_column(json_decode($e['perguntas'], true), 'tipo', 'id');
      foreach ($d['notas'] as $q => $v) {
        if (($tipos[$q] ?? '') !== 'nota' || ($v !== null && (!is_int($v) || $v < 1 || $v > 5))) throw new InvalidArgumentException('Nota inválida.');
        if ($v === null) unset($n[$q]); else $n[$q] = $v;
      }
      $e['notas'] = $n ? aaJson($n) : '{}';
    }
    aaSql('UPDATE envios SET anotacoes=?, fortes=?, desenvolver=?, conversa_em=?, conversado=?, notas=? WHERE id=?', [$e['anotacoes'], $e['fortes'], $e['desenvolver'], $e['conversa_em'], $e['conversado'], $e['notas'], $id]);
  });
}
function aaReabrir(int $id): void {
  if (aaSql("UPDATE envios SET estado='respondendo', enviado_em=NULL WHERE id=? AND estado='respondido'", [$id])->rowCount() === 0) throw new AaFechado('Só dá para reabrir quem já respondeu.');
}
function aaCombinadoSalvar(array $d): array {
  $id = (int) ($d['id'] ?? 0);
  $c = $id ? aaUm('SELECT * FROM combinados WHERE id=?', [$id]) : ['envio_id' => (int) aaUm('SELECT id FROM envios WHERE id=?', [(int) ($d['envio_id'] ?? 0)])['id'], 'texto' => '', 'prazo' => null, 'feito' => 0];
  if (array_key_exists('texto', $d)) $c['texto'] = aaLinha($d['texto'], 300);
  if ($c['texto'] === '') throw new InvalidArgumentException('Escreva o combinado.');
  if (array_key_exists('prazo', $d)) $c['prazo'] = aaData($d['prazo']);
  if (array_key_exists('feito', $d)) $c['feito'] = $d['feito'] ? 1 : 0;
  if ($id) aaSql('UPDATE combinados SET texto=?, prazo=?, feito=? WHERE id=?', [$c['texto'], $c['prazo'], $c['feito'], $id]);
  else { aaSql('INSERT INTO combinados (envio_id, texto, prazo, feito) VALUES (?,?,?,?)', [$c['envio_id'], $c['texto'], $c['prazo'], $c['feito']]); $id = (int) aaBanco()->lastInsertId(); }
  return aaCombinadoSaida(aaUm('SELECT * FROM combinados WHERE id=?', [$id]));
}
function aaCombinadoExcluir(int $id): void { aaSql('DELETE FROM combinados WHERE id=?', [$id]); }

// ---------- colaborador (só o que é dele) ----------
function aaPorToken(string $t): array {
  if (!preg_match('/^[a-f0-9]{32}$/', $t)) throw new AaNaoAchei('Este link não existe. Peça o link certo para a sua gestora.');
  try { return aaUm('SELECT e.*, p.nome, r.titulo, r.prazo, r.encerrada, r.perguntas FROM envios e JOIN pessoas p ON p.id=e.pessoa_id JOIN rodadas r ON r.id=e.rodada_id WHERE e.token=?', [$t]); }
  catch (AaNaoAchei $x) { throw new AaNaoAchei('Este link não existe mais. Peça o link certo para a sua gestora.'); }
}
function aaAbrir(string $t): array {
  $e = aaPorToken($t);
  if ($e['estado'] === 'novo' && !aaFechada($e)) { aaSql("UPDATE envios SET estado='aberto' WHERE id=? AND estado='novo'", [$e['id']]); $e['estado'] = 'aberto'; }
  return ['nome' => explode(' ', $e['nome'])[0], 'gestora' => AA_GESTORA, 'titulo' => $e['titulo'], 'prazo' => $e['prazo'], 'fechada' => aaFechada($e),
    'enviado' => $e['estado'] === 'respondido', 'perguntas' => json_decode($e['perguntas'], true), 'respostas' => json_decode($e['respostas'], true)];
}
function aaResponder(string $t, array $respostas, bool $enviar): array {
  aaJunto(function () use ($t, $respostas, $enviar): void {
    $e = aaPorToken($t);
    if ($e['estado'] === 'respondido') throw new AaFechado('Você já enviou esta autoavaliação.');
    if (aaFechada($e)) throw new AaFechado('O prazo desta autoavaliação terminou. Fale com a sua gestora.');
    $o = [];
    foreach (json_decode($e['perguntas'], true) as $p) {
      $v = $respostas[$p['id']] ?? null;
      if ($p['tipo'] === 'nota') {
        if ($v !== null && (!is_int($v) || $v < 1 || $v > 5)) throw new InvalidArgumentException('A nota vai de 1 a 5.');
        if ($v !== null) $o[$p['id']] = $v;
      } elseif (is_array($v)) {
        $m = array_values(array_intersect($p['opcoes'], array_filter(is_array($v['m'] ?? null) ? $v['m'] : [], 'is_string')));
        $x = aaTexto($v['t'] ?? '');
        if ($m || trim($x) !== '') $o[$p['id']] = ['m' => $m, 't' => $x];
      }
      if ($enviar && $p['obrigatoria'] && !isset($o[$p['id']])) throw new InvalidArgumentException('Falta responder: ' . $p['texto']);
    }
    aaSql('UPDATE envios SET respostas=?, estado=?, enviado_em=? WHERE id=?', [$o ? aaJson($o) : '{}', $enviar ? 'respondido' : 'respondendo', $enviar ? aaAgora() : null, $e['id']]);
  });
  return ['ok' => true];
}

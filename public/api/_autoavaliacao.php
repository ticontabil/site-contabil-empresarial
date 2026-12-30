<?php
/**
 * Autoavaliação da equipe (gestora do Geral): banco SQLite e regras.
 * Os dados ficam FORA da pasta pública (pastaDados(), autoavaliacao.sqlite) e nunca no repositório, que é público.
 * Acesso: a gestora cria a própria senha com um código de uso único (secret PAINEL_GERAL_CODIGO → painelgeral-config.php, sal + HMAC).
 * Trocar o código no secret e publicar permite criar outra senha. O colaborador entra só pelo link dele, sem senha.
 * No servidor local (AUTOAVALIACAO_TESTE + 127.0.0.1) abre sem senha; com AUTOAVALIACAO_SENHA=1 pede senha também. Compatível com PHP 7.4.
 */
declare(strict_types=1);

require_once __DIR__ . '/_comum.php';

const AA_GESTORA = 'Vanessa'; // quem aplica e lê (aparece no questionário)

class AaNaoAchei extends RuntimeException {}
class AaFechado extends RuntimeException {}

class AaAcesso extends RuntimeException {} // o código da exceção é o HTTP

/** Painel aberto? Servidor local de desenvolvimento ou sessão válida. */
function aaLiberado(): bool { return aaLocal() || aaLogado(); }
function aaLocal(): bool {
  $t = getenv('AUTOAVALIACAO_TESTE');
  if ($t === false || $t === '' || getenv('AUTOAVALIACAO_SENHA') === '1') return false;
  return in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
    && preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/', (string) ($_SERVER['HTTP_HOST'] ?? '')) === 1;
}

function aaHoje(): string {
  $h = getenv('AUTOAVALIACAO_HOJE'); // só nos testes
  return ($h !== false && $h !== '') ? $h : agoraBrasilia()->format('Y-m-d');
}
function aaAgora(): string { return agoraBrasilia()->format('Y-m-d H:i:s'); }

// ---------- entrada ----------
const AA_COOKIE = 'ce_painelgeral';
const AA_VALIDADE = 604800; // 7 dias
const AA_JANELA = 900; const AA_TENT_IP = 8; const AA_TENT_TOTAL = 200;

/** Código de primeiro acesso (sal + HMAC) gravado na publicação; null = não configurado. */
function aaCodigoConf(): ?array {
  $t = getenv('AUTOAVALIACAO_TESTE');
  $a = (($t !== false && $t !== '') ? $t : dirname(__DIR__)) . '/painelgeral-config.php';
  $c = is_file($a) ? include $a : null;
  return is_array($c) && is_string($c['sal'] ?? null) && is_string($c['hash'] ?? null) && strlen($c['hash']) === 64 ? $c : null;
}
function aaConfig(string $k): string { return (string) aaSql('SELECT valor FROM config WHERE chave=?', [$k])->fetchColumn(); }
function aaConfigGravar(string $k, string $v): void { aaSql('INSERT OR REPLACE INTO config (chave, valor) VALUES (?,?)', [$k, $v]); }
function aaTemSenha(): bool { return aaConfig('senha') !== ''; }
/** Há um código publicado que ainda não foi usado? */
function aaCodigoAberto(): bool { $c = aaCodigoConf(); return $c !== null && !hash_equals($c['hash'], aaConfig('codigo_usado')); }

/** Conta a tentativa antes de conferir. No IPv6 vale a rede (/64). Devolve o id da linha. */
function aaTentativa(string $ip): int {
  $b = @inet_pton($ip); if ($b !== false && strlen($b) === 16 && substr($b, 0, 12) !== str_repeat("\0", 10) . "\xff\xff") $ip = bin2hex(substr($b, 0, 8));
  $k = hash('sha256', 'painelgeral|' . $ip);
  return aaJunto(function (PDO $db) use ($k): int {
    aaSql('DELETE FROM tentativas WHERE ts<=?', [time() - AA_JANELA]);
    if ((int) aaSql('SELECT COUNT(*) FROM tentativas WHERE chave=?', [$k])->fetchColumn() >= AA_TENT_IP || (int) aaSql('SELECT COUNT(*) FROM tentativas')->fetchColumn() >= AA_TENT_TOTAL)
      throw new AaAcesso('Muitas tentativas. Espere 15 minutos e tente de novo.', 429);
    aaSql('INSERT INTO tentativas (chave, ts) VALUES (?,?)', [$k, time()]);
    return (int) $db->lastInsertId();
  });
}
function aaEntrar(string $senha, string $ip): void {
  if ($senha === '') throw new AaAcesso('Digite a sua senha.', 422);
  $t = aaTentativa($ip); $h = aaConfig('senha');
  if ($h === '' || strlen($senha) > 72 || !password_verify($senha, $h)) { usleep(300000); throw new AaAcesso('Senha incorreta. Confira e tente de novo.', 401); }
  aaSql('DELETE FROM tentativas WHERE id=?', [$t]);
  aaSessaoNova();
}
/** Primeiro acesso ou senha esquecida: confere o código, grava a senha, gasta o código e derruba as sessões antigas. */
function aaCriarSenha(string $codigo, string $senha, string $repete, string $ip): void {
  $t = aaTentativa($ip); $c = aaCodigoConf();
  if ($c === null || !aaCodigoAberto() || !hash_equals($c['hash'], hash_hmac('sha256', trim($codigo), $c['sal']))) { usleep(300000); throw new AaAcesso('Este código não vale ou já foi usado. Confira ou peça um novo.', 401); }
  aaSql('DELETE FROM tentativas WHERE id=?', [$t]);
  $n = preg_match_all('/./us', $senha);
  if (!$n || $n < 10) throw new AaAcesso('A senha precisa ter pelo menos 10 caracteres.', 422);
  if (strlen($senha) > 72 || preg_match('/[\x00-\x1F\x7F]/', $senha)) throw new AaAcesso('Essa senha não pode ser usada. Escolha outra, com até 72 caracteres.', 422);
  if (preg_match('/^(.)\1+$/us', $senha) || preg_match('/^(0?123456789|vanessa|painel ?geral|senha|contabil)[\d!@#. ]*$/i', $senha) || $senha === trim($codigo)) throw new AaAcesso('Essa senha é fácil de adivinhar. Escolha outra.', 422);
  if ($senha !== $repete) throw new AaAcesso('As duas senhas não são iguais.', 422);
  $h = (string) password_hash($senha, PASSWORD_DEFAULT);
  aaJunto(function () use ($c, $h): void {
    if (!aaCodigoAberto()) throw new AaAcesso('Este código já foi usado.', 401);
    aaConfigGravar('senha', $h); aaConfigGravar('codigo_usado', $c['hash']); aaSql('DELETE FROM sessoes');
  });
  aaSessaoNova();
}
function aaCookie(string $v, int $expira): void {
  if (PHP_SAPI === 'cli') return;
  $s = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
  setcookie(AA_COOKIE, $v, ['expires' => $expira, 'path' => '/', 'secure' => $s, 'httponly' => true, 'samesite' => 'Lax']);
}
function aaSessaoNova(): void {
  $t = bin2hex(random_bytes(32)); $ate = time() + AA_VALIDADE;
  aaSql('DELETE FROM sessoes WHERE expira<=?', [time()]);
  aaSql('INSERT INTO sessoes (token, expira) VALUES (?,?)', [hash('sha256', $t), $ate]);
  $_COOKIE[AA_COOKIE] = $t; aaCookie($t, $ate);
}
function aaLogado(): bool {
  $t = $_COOKIE[AA_COOKIE] ?? '';
  if (!is_string($t) || !preg_match('/^[a-f0-9]{64}$/D', $t)) return false;
  return (bool) aaSql('SELECT 1 FROM sessoes WHERE token=? AND expira>?', [hash('sha256', $t), time()])->fetchColumn();
}
function aaSair(): void {
  $t = $_COOKIE[AA_COOKIE] ?? '';
  if (is_string($t) && $t !== '') aaSql('DELETE FROM sessoes WHERE token=?', [hash('sha256', $t)]);
  unset($_COOKIE[AA_COOKIE]); aaCookie('', 1);
}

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
  $db->exec("CREATE TABLE IF NOT EXISTS ferias (id INTEGER PRIMARY KEY AUTOINCREMENT, pessoa_id INTEGER NOT NULL REFERENCES pessoas(id),
    inicio TEXT NOT NULL, fim TEXT NOT NULL, confirmada INTEGER NOT NULL DEFAULT 0, obs TEXT NOT NULL DEFAULT '')");
  $db->exec('CREATE TABLE IF NOT EXISTS anotacoes (id INTEGER PRIMARY KEY AUTOINCREMENT, texto TEXT NOT NULL, pessoa_id INTEGER REFERENCES pessoas(id),
    dia TEXT, fixa INTEGER NOT NULL DEFAULT 0, feita INTEGER NOT NULL DEFAULT 0, criada_em TEXT NOT NULL)');
  $db->exec("CREATE TABLE IF NOT EXISTS eventos (id INTEGER PRIMARY KEY AUTOINCREMENT, tipo TEXT NOT NULL, titulo TEXT NOT NULL DEFAULT '',
    pessoa_id INTEGER REFERENCES pessoas(id), dia TEXT NOT NULL, hora TEXT, obs TEXT NOT NULL DEFAULT '', aviso_dias INTEGER, aviso_hora TEXT)");
  $db->exec("CREATE TABLE IF NOT EXISTS os (id INTEGER PRIMARY KEY AUTOINCREMENT, titulo TEXT NOT NULL, detalhe TEXT NOT NULL DEFAULT '', pessoa_id INTEGER REFERENCES pessoas(id),
    prazo TEXT, urgente INTEGER NOT NULL DEFAULT 0, estado TEXT NOT NULL DEFAULT 'aberta', criada_em TEXT NOT NULL, concluida_em TEXT, aviso_dias INTEGER, aviso_hora TEXT)");
  $db->exec('CREATE TABLE IF NOT EXISTS push (id INTEGER PRIMARY KEY AUTOINCREMENT, endpoint TEXT NOT NULL UNIQUE, p256dh TEXT NOT NULL, auth TEXT NOT NULL)');
  $db->exec('CREATE TABLE IF NOT EXISTS avisos_enviados (chave TEXT PRIMARY KEY, em TEXT NOT NULL)');
  $db->exec('CREATE TABLE IF NOT EXISTS avisos_vistos (chave TEXT PRIMARY KEY, visto_em TEXT NOT NULL)');
  $db->exec('CREATE TABLE IF NOT EXISTS sessoes (token TEXT PRIMARY KEY, expira INTEGER NOT NULL)');
  $db->exec('CREATE TABLE IF NOT EXISTS tentativas (id INTEGER PRIMARY KEY AUTOINCREMENT, chave TEXT NOT NULL, ts INTEGER NOT NULL)');
  $db->exec('CREATE TABLE IF NOT EXISTS config (chave TEXT PRIMARY KEY, valor TEXT NOT NULL)');
  foreach (['ferias', 'anotacoes'] as $t) if (!in_array('aviso_dias', array_column($db->query("PRAGMA table_info($t)")->fetchAll(), 'name'), true)) $db->exec("ALTER TABLE $t ADD COLUMN aviso_dias INTEGER; ALTER TABLE $t ADD COLUMN aviso_hora TEXT");
  // aniversário: só dia e mês (MM-DD); o ano não é necessário e não é guardado
  if (!in_array('aniversario', array_column($db->query('PRAGMA table_info(pessoas)')->fetchAll(), 'name'), true)) $db->exec("ALTER TABLE pessoas ADD COLUMN aniversario TEXT NOT NULL DEFAULT ''");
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

/** Cadastro da equipe que já está no servidor (enviado à mão, fora do git): nome => [nome, cargo, setor, foto]. */
function aaCadastro(): array {
  $t = getenv('AUTOAVALIACAO_TESTE');
  $a = ($t !== false && $t !== '') ? $t . '/colaboradores.json' : dirname(__DIR__) . '/equipe/colaboradores.json';
  $o = [];
  foreach ((is_file($a) ? json_decode((string) file_get_contents($a), true) : null) ?: [] as $c) if (is_array($c) && is_string($c['nome'] ?? null)) $o[$c['nome']] = ['nome' => $c['nome'], 'cargo' => (string) ($c['cargo'] ?? ''), 'setor' => (string) ($c['setor'] ?? ''), 'foto' => basename((string) ($c['foto'] ?? ''))];
  return $o;
}
/** Primeiro acesso: traz os setores da gestora, com foto. Só uma vez: quem ela tirar ou mudar depois não volta. */
const AA_SETORES = ['Geral', 'TI', 'Marketing'];
function aaSemear(): void {
  if (aaConfig('equipe_trazida') !== '' || !($c = aaCadastro())) return;
  aaJunto(function () use ($c): void {
    if (aaConfig('equipe_trazida') !== '') return;
    if (!aaSql('SELECT 1 FROM pessoas LIMIT 1')->fetchColumn()) foreach ($c as $p) if (in_array($p['setor'], AA_SETORES, true) && $p['nome'] !== AA_GESTORA && !preg_match('/^gestora?\b/iu', $p['cargo'])) aaPessoaSalvar($p); // outros gestores não são da equipe dela
    aaConfigGravar('equipe_trazida', aaAgora());
  });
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
  $p = $id ? aaUm('SELECT * FROM pessoas WHERE id=?', [$id]) : ['nome' => '', 'cargo' => '', 'setor' => '', 'whatsapp' => '', 'foto' => '', 'ativo' => 1, 'aniversario' => ''];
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
  if (!$id && $p['foto'] === '') $p['foto'] = aaCadastro()[$p['nome']]['foto'] ?? ''; // pessoa incluída à mão: usa a foto do cadastro, se houver
  if (array_key_exists('aniversario', $d)) {
    $a = aaLinha($d['aniversario'], 10);
    if ($a !== '' && (!preg_match('#^(\d{1,2})/(\d{1,2})$#', $a, $m) || !checkdate((int) $m[2], (int) $m[1], 2028))) throw new InvalidArgumentException('Escreva o aniversário com dia e mês, como 05/09.');
    $p['aniversario'] = $a === '' ? '' : sprintf('%02d-%02d', $m[2], $m[1]);
  }
  $v = [$p['nome'], $p['cargo'], $p['setor'], $p['whatsapp'], $p['foto'], $p['ativo'], $p['aniversario']];
  if ($id) aaSql('UPDATE pessoas SET nome=?, cargo=?, setor=?, whatsapp=?, foto=?, ativo=?, aniversario=? WHERE id=?', array_merge($v, [$id]));
  else { aaSql('INSERT INTO pessoas (nome, cargo, setor, whatsapp, foto, ativo, aniversario) VALUES (?,?,?,?,?,?,?)', $v); $id = (int) aaBanco()->lastInsertId(); }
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

// ---------- central: avisos ----------
// aviso_dias: nulo = o padrão do tipo; -1 = sem aviso; 0 = no dia; n = n dias antes
const AA_AVISOS = ['os' => [2, '08:00'], 'aniversario' => [1, '08:00'], 'ferias' => [7, '08:00'], 'dayoff' => [1, '08:00'], 'evento' => [1, '08:00'], 'conversa' => [1, '08:00'], 'combinado' => [0, '08:00'], 'anotacao' => [0, '08:00']];
function aaHora($v): ?string {
  if ($v === null || $v === '') return null;
  if (!is_string($v) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v)) throw new InvalidArgumentException('Escolha um horário válido.');
  return $v;
}
function aaAvisoDias($v): ?int {
  if ($v === null || $v === '') return null;
  if (!is_int($v) || $v < -1 || $v > 90) throw new InvalidArgumentException('O aviso vai do próprio dia até 90 dias antes.');
  return $v;
}
/** põe em $x os campos de aviso que vierem em $d */
function aaAvisoDe(array &$x, array $d): void {
  if (array_key_exists('aviso_dias', $d)) $x['aviso_dias'] = aaAvisoDias($d['aviso_dias']);
  if (array_key_exists('aviso_hora', $d)) $x['aviso_hora'] = aaHora($d['aviso_hora']);
}
function aaAvisoSaida(array $x): array { return ['aviso_dias' => $x['aviso_dias'] === null ? null : (int) $x['aviso_dias'], 'aviso_hora' => $x['aviso_hora']]; }
function aaAvisosPadrao(): array {
  $g = json_decode((string) aaSql("SELECT valor FROM config WHERE chave='avisos'")->fetchColumn(), true) ?: []; $o = [];
  foreach (AA_AVISOS as $t => $p) $o[$t] = ['dias' => $g[$t]['dias'] ?? $p[0], 'hora' => $g[$t]['hora'] ?? $p[1]];
  return $o;
}
function aaAvisosPadraoSalvar(array $d): array {
  $o = aaAvisosPadrao();
  foreach (array_intersect_key($d, AA_AVISOS) as $t => $v) {
    $dias = aaAvisoDias($v['dias'] ?? null); $hora = aaHora($v['hora'] ?? null);
    if ($dias === null || $hora === null) throw new InvalidArgumentException('Escolha quando avisar.');
    $o[$t] = ['dias' => $dias, 'hora' => $hora];
  }
  aaSql("INSERT OR REPLACE INTO config (chave, valor) VALUES ('avisos', ?)", [aaJson($o)]);
  return $o;
}
/** avisos que já chegaram e ainda não foram dispensados; o que passou há mais de 7 dias não aparece. $agora: AAAA-MM-DD HH:MM */
function aaAvisos(string $agora): array {
  $pad = aaAvisosPadrao(); $hoje = substr($agora, 0, 10); $c = [];
  foreach (aaSql("SELECT id, nome, aniversario FROM pessoas WHERE ativo=1 AND aniversario<>''")->fetchAll() as $p) foreach ([-1, 0, 1] as $n) {
    $ano = (int) substr($hoje, 0, 4) + $n; $md = $p['aniversario'] === '02-29' && !checkdate(2, 29, $ano) ? '02-28' : $p['aniversario'];
    $c[] = ['aniversario', $p['id'], "$ano-$md", 'Aniversário de ' . $p['nome'], null, null, null];
  }
  foreach (aaSql('SELECT f.*, p.nome FROM ferias f JOIN pessoas p ON p.id=f.pessoa_id WHERE p.ativo=1')->fetchAll() as $f) $c[] = ['ferias', $f['id'], $f['inicio'], $f['nome'] . ' sai de férias', null, $f['aviso_dias'], $f['aviso_hora']];
  foreach (aaSql('SELECT e.*, p.nome FROM eventos e LEFT JOIN pessoas p ON p.id=e.pessoa_id WHERE p.id IS NULL OR p.ativo=1')->fetchAll() as $e) $c[] = [$e['tipo'] === 'dayoff' ? 'dayoff' : 'evento', $e['id'], $e['dia'], $e['tipo'] === 'dayoff' ? 'Day off de ' . $e['nome'] : $e['titulo'], $e['hora'], $e['aviso_dias'], $e['aviso_hora']];
  foreach (aaSql('SELECT e.id, e.conversa_em, p.nome FROM envios e JOIN pessoas p ON p.id=e.pessoa_id WHERE e.conversa_em IS NOT NULL AND e.conversado=0')->fetchAll() as $e) $c[] = ['conversa', $e['id'], $e['conversa_em'], 'Conversa de feedback com ' . $e['nome'], null, null, null];
  foreach (aaSql('SELECT c.*, p.nome FROM combinados c JOIN envios e ON e.id=c.envio_id JOIN pessoas p ON p.id=e.pessoa_id WHERE c.prazo IS NOT NULL AND c.feito=0')->fetchAll() as $x) $c[] = ['combinado', $x['id'], $x['prazo'], $x['nome'] . ': ' . $x['texto'], null, null, null];
  foreach (aaSql('SELECT * FROM anotacoes WHERE dia IS NOT NULL AND feita=0')->fetchAll() as $a) $c[] = ['anotacao', $a['id'], $a['dia'], aaLinha(explode("\n", $a['texto'])[0], 160), null, $a['aviso_dias'], $a['aviso_hora']];
  foreach (aaSql("SELECT * FROM os WHERE prazo IS NOT NULL AND estado<>'concluida'")->fetchAll() as $x) $c[] = ['os', $x['id'], $x['prazo'], 'O.S. ' . $x['id'] . ': ' . $x['titulo'], null, $x['aviso_dias'], $x['aviso_hora']];
  $vistos = array_flip(aaSql('SELECT chave FROM avisos_vistos')->fetchAll(PDO::FETCH_COLUMN)); $limite = (new DateTime($hoje))->modify('-7 days')->format('Y-m-d'); $o = [];
  foreach ($c as [$tipo, $id, $dia, $texto, $hora, $ad, $ah]) {
    $dias = $ad === null ? $pad[$tipo]['dias'] : (int) $ad; if ($dias < 0 || $dia < $limite) continue;
    $quando = (new DateTime($dia))->modify("-$dias days")->format('Y-m-d') . ' ' . ($ah ?? $pad[$tipo]['hora']);
    $chave = "$tipo:$id:$dia:$quando"; // mudou a data ou o horário do aviso: avisa de novo
    if ($quando <= $agora && !isset($vistos[$chave])) $o[] = ['chave' => $chave, 'tipo' => $tipo, 'id' => (int) $id, 'dia' => $dia, 'hora' => $hora, 'texto' => $texto];
  }
  usort($o, function ($a, $b) { return strcmp($a['dia'] . $a['hora'], $b['dia'] . $b['hora']); });
  return $o;
}
function aaAvisoVisto(array $chaves): void {
  foreach (array_slice($chaves, 0, 500) as $k) if (is_string($k) && preg_match('/^[a-z]+:\d+:[\d-]{10}:[\d: -]{16}$/', $k)) aaSql('INSERT OR IGNORE INTO avisos_vistos (chave, visto_em) VALUES (?,?)', [$k, aaAgora()]);
}

// ---------- central: O.S. (ordens de serviço da gestora) ----------
const AA_ESTADOS = ['aberta', 'andamento', 'concluida'];
function aaOsSaida(array $o): array { return ['id' => (int) $o['id'], 'titulo' => $o['titulo'], 'detalhe' => $o['detalhe'], 'pessoa_id' => $o['pessoa_id'] === null ? null : (int) $o['pessoa_id'], 'prazo' => $o['prazo'], 'urgente' => (bool) $o['urgente'], 'estado' => $o['estado'], 'criada_em' => $o['criada_em'], 'concluida_em' => $o['concluida_em']] + aaAvisoSaida($o); }
function aaOsSalvar(array $d): array {
  $id = (int) ($d['id'] ?? 0);
  $o = $id ? aaUm('SELECT * FROM os WHERE id=?', [$id]) : ['titulo' => '', 'detalhe' => '', 'pessoa_id' => null, 'prazo' => null, 'urgente' => 0, 'estado' => 'aberta', 'concluida_em' => null, 'aviso_dias' => null, 'aviso_hora' => null];
  if (array_key_exists('titulo', $d)) $o['titulo'] = aaLinha($d['titulo'], 140);
  if ($o['titulo'] === '') throw new InvalidArgumentException('Escreva o que precisa ser feito.');
  if (array_key_exists('detalhe', $d)) $o['detalhe'] = trim(aaTexto($d['detalhe'], 5000));
  if (array_key_exists('pessoa_id', $d)) $o['pessoa_id'] = $d['pessoa_id'] ? (int) aaUm('SELECT id FROM pessoas WHERE id=?', [(int) $d['pessoa_id']])['id'] : null;
  if (array_key_exists('prazo', $d)) $o['prazo'] = aaData($d['prazo']);
  if (array_key_exists('urgente', $d)) $o['urgente'] = $d['urgente'] ? 1 : 0;
  if (array_key_exists('estado', $d)) {
    if (!in_array($d['estado'], AA_ESTADOS, true)) throw new InvalidArgumentException('Situação inválida.');
    if ($d['estado'] !== $o['estado']) $o['concluida_em'] = $d['estado'] === 'concluida' ? aaAgora() : null;
    $o['estado'] = $d['estado'];
  }
  aaAvisoDe($o, $d);
  $v = [$o['titulo'], $o['detalhe'], $o['pessoa_id'], $o['prazo'], $o['urgente'], $o['estado'], $o['concluida_em'], $o['aviso_dias'], $o['aviso_hora']];
  if ($id) aaSql('UPDATE os SET titulo=?, detalhe=?, pessoa_id=?, prazo=?, urgente=?, estado=?, concluida_em=?, aviso_dias=?, aviso_hora=? WHERE id=?', array_merge($v, [$id]));
  else { aaSql('INSERT INTO os (titulo, detalhe, pessoa_id, prazo, urgente, estado, concluida_em, aviso_dias, aviso_hora, criada_em) VALUES (?,?,?,?,?,?,?,?,?,?)', array_merge($v, [aaAgora()])); $id = (int) aaBanco()->lastInsertId(); }
  return aaOsSaida(aaUm('SELECT * FROM os WHERE id=?', [$id]));
}
function aaOsExcluir(int $id): void { aaSql('DELETE FROM os WHERE id=?', [$id]); }

// ---------- central: aviso no aparelho com a página fechada (Web Push, o mesmo do /calendario) ----------
function aaPushInscrever(array $d): void {
  require_once __DIR__ . '/_calendario_push.php';
  $e = is_string($d['endpoint'] ?? null) ? $d['endpoint'] : ''; $k = is_array($d['keys'] ?? null) ? $d['keys'] : [];
  $p = is_string($k['p256dh'] ?? null) ? $k['p256dh'] : ''; $a = is_string($k['auth'] ?? null) ? $k['auth'] : '';
  if (!pushEnderecoValido($e) || strlen(pushDeB64($p)) !== 65 || strlen(pushDeB64($a)) < 16) throw new InvalidArgumentException('Este navegador não aceita as notificações do painel.');
  $novo = !aaSql('SELECT 1 FROM push LIMIT 1')->fetchColumn();
  aaSql('DELETE FROM push WHERE endpoint=?', [$e]); aaSql('INSERT INTO push (endpoint, p256dh, auth) VALUES (?,?,?)', [$e, $p, $a]);
  aaSql('DELETE FROM push WHERE id NOT IN (SELECT id FROM push ORDER BY id DESC LIMIT 10)');
  // primeiro aparelho: o que já está no sino não vira uma rajada de notificações
  if ($novo) foreach (aaAvisos(substr(aaAgora(), 0, 16)) as $x) aaSql('INSERT OR IGNORE INTO avisos_enviados (chave, em) VALUES (?,?)', [$x['chave'], aaAgora()]);
}
/** Manda o que chegou a hora e ainda não foi mandado. Chamado de hora em hora (pedidos.php?acao=lembretes). $entregar: só nos testes. */
function aaPushEnviar(?callable $entregar = null, ?string $agora = null): int {
  if (!aaSql('SELECT 1 FROM push LIMIT 1')->fetchColumn()) return 0;
  $l = [];
  foreach (aaAvisos($agora ?? substr(aaAgora(), 0, 16)) as $x) if (aaSql('INSERT OR IGNORE INTO avisos_enviados (chave, em) VALUES (?,?)', [$x['chave'], aaAgora()])->rowCount()) $l[] = $x;
  if (!$l) return 0;
  $quando = function (array $x): string { $n = (int) (new DateTime(aaHoje()))->diff(new DateTime($x['dia']))->format('%r%a'); return ($n === 0 ? 'É hoje' : ($n === 1 ? 'É amanhã' : ($n < 0 ? 'Venceu em ' : 'Faltam ' . $n . ' dias, ') . substr($x['dia'], 8, 2) . '/' . substr($x['dia'], 5, 2))) . ($x['hora'] ? ', às ' . $x['hora'] : ''); };
  $m = [];
  if (count($l) > 3) $m[] = ['titulo' => count($l) . ' avisos no Painel Geral', 'corpo' => implode("\n", array_map(function ($x) { return $x['texto']; }, array_slice($l, 0, 4))), 'tag' => 'resumo', 'url' => '/#/avisos'];
  else foreach ($l as $x) $m[] = ['titulo' => $x['texto'], 'corpo' => $quando($x), 'tag' => $x['chave'], 'url' => '/#/avisos'];
  if ($entregar === null) {
    require_once __DIR__ . '/_calendario_push.php';
    $entregar = function (array $i, string $t): int { return pushEntregar($i['endpoint'], pushCifrar($t, $i['p256dh'], $i['auth'])); };
  }
  $n = 0;
  foreach (aaSql('SELECT * FROM push')->fetchAll() as $i) foreach ($m as $x) {
    try { $c = $entregar($i, aaJson($x)); } catch (Throwable $e) { error_log('painelgeral push: ' . $e->getMessage()); break; }
    if ($c === 404 || $c === 410) { aaSql('DELETE FROM push WHERE id=?', [$i['id']]); break; }
    if ($c >= 200 && $c < 300) $n++;
  }
  return $n;
}

// ---------- central: marcações do calendário ----------
const AA_TIPOS = ['dayoff', 'reuniao', 'treinamento', 'compromisso'];
function aaEventoSaida(array $e): array { return ['id' => (int) $e['id'], 'tipo' => $e['tipo'], 'titulo' => $e['titulo'], 'pessoa_id' => $e['pessoa_id'] === null ? null : (int) $e['pessoa_id'], 'dia' => $e['dia'], 'hora' => $e['hora'], 'obs' => $e['obs']] + aaAvisoSaida($e); }
function aaEventoSalvar(array $d): array {
  return aaJunto(function (PDO $db) use ($d): array {
    $id = (int) ($d['id'] ?? 0);
    $e = $id ? aaUm('SELECT * FROM eventos WHERE id=?', [$id]) : ['tipo' => '', 'titulo' => '', 'pessoa_id' => null, 'dia' => null, 'hora' => null, 'obs' => '', 'aviso_dias' => null, 'aviso_hora' => null];
    if (array_key_exists('tipo', $d)) $e['tipo'] = $d['tipo'];
    if (!in_array($e['tipo'], AA_TIPOS, true)) throw new InvalidArgumentException('Escolha o tipo de marcação.');
    if (array_key_exists('titulo', $d)) $e['titulo'] = aaLinha($d['titulo'], 120);
    if (array_key_exists('pessoa_id', $d)) $e['pessoa_id'] = $d['pessoa_id'] ? (int) aaUm('SELECT id FROM pessoas WHERE id=?', [(int) $d['pessoa_id']])['id'] : null;
    if (!$id || array_key_exists('dia', $d)) $e['dia'] = aaData($d['dia'] ?? null, false);
    if (array_key_exists('hora', $d)) $e['hora'] = aaHora($d['hora']);
    if (array_key_exists('obs', $d)) $e['obs'] = aaLinha($d['obs'], 200);
    aaAvisoDe($e, $d);
    if ($e['tipo'] === 'dayoff') {
      if ($e['pessoa_id'] === null) throw new InvalidArgumentException('Escolha de quem é o day off.');
      $e['titulo'] = ''; $e['hora'] = null;
      if (aaSql("SELECT 1 FROM eventos WHERE tipo='dayoff' AND pessoa_id=? AND dia=? AND id<>?", [$e['pessoa_id'], $e['dia'], $id])->fetchColumn()) throw new InvalidArgumentException('Essa pessoa já tem day off nesse dia.');
      if (aaSql('SELECT 1 FROM ferias WHERE pessoa_id=? AND inicio<=? AND fim>=?', [$e['pessoa_id'], $e['dia'], $e['dia']])->fetchColumn()) throw new InvalidArgumentException('Essa pessoa já está de férias nesse dia.');
    } elseif ($e['titulo'] === '') throw new InvalidArgumentException('Escreva o que é.');
    $v = [$e['tipo'], $e['titulo'], $e['pessoa_id'], $e['dia'], $e['hora'], $e['obs'], $e['aviso_dias'], $e['aviso_hora']];
    if ($id) aaSql('UPDATE eventos SET tipo=?, titulo=?, pessoa_id=?, dia=?, hora=?, obs=?, aviso_dias=?, aviso_hora=? WHERE id=?', array_merge($v, [$id]));
    else { aaSql('INSERT INTO eventos (tipo, titulo, pessoa_id, dia, hora, obs, aviso_dias, aviso_hora) VALUES (?,?,?,?,?,?,?,?)', $v); $id = (int) $db->lastInsertId(); }
    return aaEventoSaida(aaUm('SELECT * FROM eventos WHERE id=?', [$id]));
  });
}
function aaEventoExcluir(int $id): void { aaSql('DELETE FROM eventos WHERE id=?', [$id]); }

// ---------- central: férias, anotações e datas ----------
function aaFeriasSaida(array $f): array { return ['id' => (int) $f['id'], 'pessoa_id' => (int) $f['pessoa_id'], 'inicio' => $f['inicio'], 'fim' => $f['fim'], 'confirmada' => (bool) $f['confirmada'], 'obs' => $f['obs']] + aaAvisoSaida($f); }
/** dias = corridos, contando o primeiro; só muda o que vier em $d */
function aaFeriasSalvar(array $d): array {
  return aaJunto(function (PDO $db) use ($d): array {
    $id = (int) ($d['id'] ?? 0);
    $f = $id ? aaUm('SELECT * FROM ferias WHERE id=?', [$id]) : ['pessoa_id' => 0, 'inicio' => '', 'fim' => '', 'confirmada' => 0, 'obs' => '', 'aviso_dias' => null, 'aviso_hora' => null];
    $dias = $id ? (new DateTime($f['inicio']))->diff(new DateTime($f['fim']))->days + 1 : 0;
    if (array_key_exists('pessoa_id', $d)) $f['pessoa_id'] = (int) $d['pessoa_id'];
    aaUm('SELECT id FROM pessoas WHERE id=?', [$f['pessoa_id']]);
    if (!$id || array_key_exists('inicio', $d)) $f['inicio'] = (string) aaData($d['inicio'] ?? null, false);
    if (!$id || array_key_exists('dias', $d)) $dias = $d['dias'] ?? 0;
    if (!is_int($dias) || $dias < 1 || $dias > 60) throw new InvalidArgumentException('Informe de 1 a 60 dias.');
    $f['fim'] = (new DateTime($f['inicio']))->modify('+' . ($dias - 1) . ' days')->format('Y-m-d');
    if (array_key_exists('confirmada', $d)) $f['confirmada'] = $d['confirmada'] ? 1 : 0;
    if (array_key_exists('obs', $d)) $f['obs'] = aaLinha($d['obs'], 200);
    aaAvisoDe($f, $d);
    if (aaSql('SELECT 1 FROM ferias WHERE pessoa_id=? AND id<>? AND inicio<=? AND fim>=?', [$f['pessoa_id'], $id, $f['fim'], $f['inicio']])->fetchColumn()) throw new InvalidArgumentException('Essa pessoa já tem férias nessas datas.');
    $v = [$f['pessoa_id'], $f['inicio'], $f['fim'], $f['confirmada'], $f['obs'], $f['aviso_dias'], $f['aviso_hora']];
    if ($id) aaSql('UPDATE ferias SET pessoa_id=?, inicio=?, fim=?, confirmada=?, obs=?, aviso_dias=?, aviso_hora=? WHERE id=?', array_merge($v, [$id]));
    else { aaSql('INSERT INTO ferias (pessoa_id, inicio, fim, confirmada, obs, aviso_dias, aviso_hora) VALUES (?,?,?,?,?,?,?)', $v); $id = (int) $db->lastInsertId(); }
    return aaFeriasSaida(aaUm('SELECT * FROM ferias WHERE id=?', [$id]));
  });
}
function aaFeriasExcluir(int $id): void { aaSql('DELETE FROM ferias WHERE id=?', [$id]); }

function aaAnotacaoSaida(array $a): array { return ['id' => (int) $a['id'], 'texto' => $a['texto'], 'pessoa_id' => $a['pessoa_id'] === null ? null : (int) $a['pessoa_id'], 'dia' => $a['dia'], 'fixa' => (bool) $a['fixa'], 'feita' => (bool) $a['feita'], 'criada_em' => $a['criada_em']] + aaAvisoSaida($a); }
function aaAnotacaoSalvar(array $d): array {
  $id = (int) ($d['id'] ?? 0);
  $a = $id ? aaUm('SELECT * FROM anotacoes WHERE id=?', [$id]) : ['texto' => '', 'pessoa_id' => null, 'dia' => null, 'fixa' => 0, 'feita' => 0, 'aviso_dias' => null, 'aviso_hora' => null];
  if (array_key_exists('texto', $d)) $a['texto'] = trim(aaTexto($d['texto'], 10000));
  if ($a['texto'] === '') throw new InvalidArgumentException('Escreva a anotação.');
  if (array_key_exists('pessoa_id', $d)) $a['pessoa_id'] = $d['pessoa_id'] ? (int) aaUm('SELECT id FROM pessoas WHERE id=?', [(int) $d['pessoa_id']])['id'] : null;
  if (array_key_exists('dia', $d)) $a['dia'] = aaData($d['dia']);
  aaAvisoDe($a, $d);
  foreach (['fixa', 'feita'] as $k) if (array_key_exists($k, $d)) $a[$k] = $d[$k] ? 1 : 0;
  $v = [$a['texto'], $a['pessoa_id'], $a['dia'], $a['fixa'], $a['feita'], $a['aviso_dias'], $a['aviso_hora']];
  if ($id) aaSql('UPDATE anotacoes SET texto=?, pessoa_id=?, dia=?, fixa=?, feita=?, aviso_dias=?, aviso_hora=? WHERE id=?', array_merge($v, [$id]));
  else { aaSql('INSERT INTO anotacoes (texto, pessoa_id, dia, fixa, feita, aviso_dias, aviso_hora, criada_em) VALUES (?,?,?,?,?,?,?,?)', array_merge($v, [aaAgora()])); $id = (int) aaBanco()->lastInsertId(); }
  return aaAnotacaoSaida(aaUm('SELECT * FROM anotacoes WHERE id=?', [$id]));
}
function aaAnotacaoExcluir(int $id): void { aaSql('DELETE FROM anotacoes WHERE id=?', [$id]); }

function aaCentral(): array {
  $num = function (array $l): array { foreach (['envio_id', 'pessoa_id'] as $k) $l[$k] = (int) $l[$k]; return $l; };
  return ['os' => array_map('aaOsSaida', aaSql("SELECT * FROM (SELECT * FROM os WHERE estado<>'concluida' UNION ALL SELECT * FROM (SELECT * FROM os WHERE estado='concluida' ORDER BY concluida_em DESC LIMIT 100)) ORDER BY id DESC")->fetchAll()),
    'eventos' => array_map('aaEventoSaida', aaSql('SELECT * FROM eventos ORDER BY dia, hora')->fetchAll()), 'avisos' => aaAvisos(substr(aaAgora(), 0, 16)), 'avisosPadrao' => aaAvisosPadrao(),
    'ferias' => array_map('aaFeriasSaida', aaSql('SELECT * FROM ferias ORDER BY inicio')->fetchAll()),
    'anotacoes' => array_map('aaAnotacaoSaida', aaSql('SELECT * FROM anotacoes ORDER BY fixa DESC, id DESC')->fetchAll()),
    'conversas' => array_map($num, aaSql('SELECT id envio_id, pessoa_id, conversa_em dia FROM envios WHERE conversa_em IS NOT NULL AND conversado=0 ORDER BY conversa_em')->fetchAll()),
    'prazos' => array_map($num, aaSql('SELECT c.envio_id, e.pessoa_id, c.prazo dia, c.texto FROM combinados c JOIN envios e ON e.id=c.envio_id WHERE c.prazo IS NOT NULL AND c.feito=0 ORDER BY c.prazo')->fetchAll())];
}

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

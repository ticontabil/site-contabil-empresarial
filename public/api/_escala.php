<?php
/**
 * Escala de trabalho (escala.contabilempresarial.com.br): banco, contas, permissões, validação e histórico.
 * SQLite em pastaDados(), fora da pasta pública, como o calendário.
 * Papéis: "master" (Hiago: tudo, mais os acessos), "rh" (vê e muda toda a escala) e "gestor" (só os setores dele, sem salário).
 * O SERVIDOR decide o que cada um vê e pode mudar; a tela só reflete. Toda gravação é tudo ou nada e gera um registro
 * no histórico na mesma transação. O histórico só acrescenta (o próprio banco recusa mudar ou apagar).
 * Nenhuma senha fica aqui: a do master é a mesma do calendário (calendario-config.php); as outras só como hash no banco.
 */
declare(strict_types=1);

require_once __DIR__ . '/_calendario.php'; // calConfig, calPapelPorSenha, calPastaTeste, calTransacao e _comum.php

class EscErro extends RuntimeException {
  public int $http;
  public array $extra;
  public function __construct(string $msg, int $http = 422, array $extra = []) { parent::__construct($msg); $this->http = $http; $this->extra = $extra; }
}

/**
 * Fase de teste (pedido do Hiago, 30/12/2026: ainda sem salários de verdade): o dono também entra com a senha do onboard.
 * ANTES de cadastrar salários, trocar para false: volta a valer só a senha dele e caem as sessões do dono abertas até ali.
 */
const ESC_FASE_TESTE = true;
const ESC_COOKIE = 'ce_escala';
const ESC_VALIDADE = 2592000;          // sessão: 30 dias
const ESC_CODIGO_VALIDADE = 604800;    // código do primeiro acesso: 7 dias
const ESC_SENHA_MIN = 8;
const ESC_JANELA = 900;                // tentativas contadas nos últimos 15 minutos
const ESC_TENT_PESSOA_IP = 5;          // mesma pessoa, mesmo endereço
const ESC_TENT_PESSOA = 20;            // mesma pessoa, de qualquer endereço
const ESC_TENT_IP = 30;                // mesmo endereço (o escritório inteiro sai por um só)
const ESC_TENT_CODIGO = 10;            // código do primeiro acesso, mesmo endereço
const ESC_TENT_APARELHO = 10;          // aparelho em que a pessoa já entrou: limite só dele
const ESC_COOKIE_APARELHO = 'ce_escala_ap';
const ESC_COPIAS = 14;                 // cópias diárias guardadas
const ESC_OPS_MAX = 3000;
const ESC_OPS_SEMEAR = 6000;
const ESC_CORPO_MAX = 4194304;         // 4 MB por gravação
const ESC_CORPO_SEMEAR = 12582912;     // 12 MB na carga inicial (tem as fotos)
const ESC_FOTO_MAX = 204800;           // 200 KB, já em data URL
const ESC_EFEITOS_MAX = 200;
const ESC_AUSENCIAS = ['Férias', 'Atestado', 'Falta', 'Outro', 'entrou', 'saiu']; // as da tela; entrou e saiu marcam os dias fora da empresa
const ESC_JSON = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION;
const ESC_REGRAS = ['folgas' => [1, 3], 'maxSeguidos' => [1, 6], 'domingoCada' => [1, 3], 'domingoCadaArt386' => [1, 2]];
const ESC_EMPRESA_NUM = ['rat' => [1, 3], 'fap' => [0.5, 2], 'terceiros' => [0, 6]];

// ====================== banco ======================

/** Pasta dos dados da escala (nos testes, a pasta de teste). */
function escPasta(): string { return calPastaTeste() ?? pastaDados(); }

/**
 * Abre o banco. "escala-existe.txt" marca que a escala já foi carregada um dia: se o marcador existe e o banco sumiu ou
 * está zerado, para com erro em vez de recriar vazio (alguém carregaria o exemplo por cima sem perceber a perda).
 * Para voltar uma cópia: apagar escala.sqlite, -wal e -shm e pôr no lugar um arquivo de escala-copias/ com o nome escala.sqlite.
 * Para começar do zero de propósito: apagar também o marcador.
 */
function escBanco(): PDO {
  $arquivo = escPasta() . '/escala.sqlite'; $marcador = escPasta() . '/escala-existe.txt';
  $perdeu = fn() => new EscErro('Os dados da escala não foram encontrados no servidor. Nada foi apagado por você: avise o Hiago para voltar a última cópia.', 503);
  clearstatcache();
  if (is_file($marcador) && (!is_file($arquivo) || filesize($arquivo) === 0)) throw $perdeu();
  $db = escAbrir($arquivo, is_file($marcador));
  if (!$db) throw $perdeu();
  if (!escVazio($db)) { escMarcarExiste(); escCopiaDiaria($db); }
  elseif (is_file($marcador)) throw $perdeu();
  return $db;
}
function escMarcarExiste(): void {
  $m = escPasta() . '/escala-existe.txt';
  if (!is_file($m)) @file_put_contents($m, "A escala foi carregada. Este arquivo impede que o banco seja recriado vazio.\n");
}

/** Uma cópia por dia (a primeira visita do dia faz), fora da pasta pública. Falhar aqui nunca atrapalha quem está usando. */
function escCopiaDiaria(PDO $db): void {
  $pasta = escPasta() . '/escala-copias';
  $dia = $pasta . '/escala-' . agoraBrasilia()->format('Y-m-d') . '.sqlite';
  if (is_file($dia)) return;
  $tmp = '';
  try {
    // só um pedido faz a cópia; se falhar, tenta de novo depois de uma hora
    $db->exec("INSERT OR IGNORE INTO meta (chave, valor) VALUES ('copia_tentada', '0')");
    $st = $db->prepare("UPDATE meta SET valor = ? WHERE chave = 'copia_tentada' AND CAST(valor AS INTEGER) <= ?");
    $st->execute([(string) time(), time() - 3600]);
    if ($st->rowCount() !== 1) return;
    if (!is_dir($pasta)) mkdir($pasta, 0750, true);
    $tmp = $pasta . '/tmp-' . bin2hex(random_bytes(6));
    try { $db->exec('VACUUM INTO ' . $db->quote($tmp)); }
    catch (Throwable $e) { // SQLite antigo (antes do 3.27): copia o arquivo com o banco travado para gravação
      @unlink($tmp);
      $db->query('PRAGMA wal_checkpoint(TRUNCATE)')->fetchAll();
      calTransacao($db, function () use ($tmp) { if (!copy(escPasta() . '/escala.sqlite', $tmp)) throw new RuntimeException('cópia não gravada'); });
    }
    @chmod($tmp, 0600);
    if (!rename($tmp, $dia)) throw new RuntimeException('cópia não renomeada');
    $todas = glob($pasta . '/escala-????-??-??.sqlite') ?: [];
    rsort($todas, SORT_STRING);
    foreach (array_slice($todas, ESC_COPIAS) as $velha) @unlink($velha);
  } catch (Throwable $e) {
    if ($tmp !== '') @unlink($tmp);
    error_log('escala, cópia diária: ' . $e->getMessage());
  }
}

/** Abre (e cria ou atualiza) o arquivo do banco. Com $jaExistia, um banco sem as tabelas não é criado: devolve null. */
function escAbrir(string $arquivo, bool $jaExistia): ?PDO {
  $db = new PDO('sqlite:' . $arquivo, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
  $db->exec('PRAGMA busy_timeout=5000; PRAGMA journal_mode=WAL;');
  $versao = fn(): int => (int) $db->query('PRAGMA user_version')->fetchColumn();
  if ($versao() >= 2) return $db;
  if ($jaExistia && $versao() === 0) return null;
  calTransacao($db, function () use ($db, $versao) {
    if ($versao() >= 2) return;
    if ($versao() === 1) { // bancos de antes do rev_g
      $db->exec('ALTER TABLE itens ADD COLUMN rev_g INTEGER NOT NULL DEFAULT 0');
      $db->exec('UPDATE itens SET rev_g = rev');
      $db->exec('PRAGMA user_version=2');
      return;
    }
    $db->exec("CREATE TABLE meta (chave TEXT PRIMARY KEY, valor TEXT NOT NULL)");
    // setores: JSON. alcance_rev: quando o alcance mudou (a tela dela recebe tudo de novo)
    // visto: último registro do histórico que a pessoa já viu
    $db->exec("CREATE TABLE usuarios (
      id INTEGER PRIMARY KEY AUTOINCREMENT, nome TEXT NOT NULL, nome_busca TEXT NOT NULL UNIQUE, papel TEXT NOT NULL,
      setores TEXT NOT NULL DEFAULT '[]', senha TEXT NOT NULL DEFAULT '', codigo TEXT NOT NULL DEFAULT '', codigo_ate INTEGER NOT NULL DEFAULT 0,
      ativo INTEGER NOT NULL DEFAULT 1, alcance_rev INTEGER NOT NULL DEFAULT 0,
      visto INTEGER NOT NULL DEFAULT 0, visto_em INTEGER NOT NULL DEFAULT 0, criado_em INTEGER NOT NULL, ultimo_acesso INTEGER NOT NULL DEFAULT 0
    )");
    $db->exec("CREATE TABLE sessoes (token TEXT PRIMARY KEY, usuario_id INTEGER NOT NULL, selo TEXT NOT NULL, criada_em INTEGER NOT NULL, expira INTEGER NOT NULL)");
    $db->exec("CREATE TABLE tentativas (id INTEGER PRIMARY KEY AUTOINCREMENT, chave TEXT NOT NULL, ts INTEGER NOT NULL)");
    $db->exec("CREATE INDEX idx_tentativas ON tentativas(chave, ts)");
    // valor NULL = apagado (lápide). ultimo = o que havia antes de apagar (para desfazer sem perder o salário).
    // pessoa e setor ficam gravados até na lápide: é por eles que se sabe de quem era.
    // rev_g = rev para o gestor: não anda quando só mudou o que ele não vê (salário, piso).
    $db->exec("CREATE TABLE itens (
      chave TEXT PRIMARY KEY, valor TEXT, ultimo TEXT, rev INTEGER NOT NULL, rev_g INTEGER NOT NULL, rev_ini INTEGER NOT NULL, quando INTEGER NOT NULL,
      quem_id INTEGER NOT NULL, tipo TEXT NOT NULL, pessoa TEXT NOT NULL DEFAULT '', setor TEXT NOT NULL DEFAULT ''
    )");
    $db->exec("CREATE INDEX idx_itens_tipo ON itens(tipo)");
    $db->exec("CREATE INDEX idx_itens_pessoa ON itens(pessoa)");
    // tipo: escala | acesso (contas; só o master vê). auto = 1: só dias fixados pelo programa (t/f), fora da lista e das novidades
    $db->exec("CREATE TABLE eventos (id INTEGER PRIMARY KEY AUTOINCREMENT, quando INTEGER NOT NULL, quem_id INTEGER NOT NULL, quem TEXT NOT NULL,
      tipo TEXT NOT NULL DEFAULT 'escala', auto INTEGER NOT NULL DEFAULT 0, msg TEXT NOT NULL, rev INTEGER NOT NULL)");
    $db->exec("CREATE INDEX idx_eventos_rev ON eventos(rev)");
    // auto = 1: dia que não tinha nada e foi fixado pelo programa. Na lista comum aparece só como contagem
    $db->exec("CREATE TABLE mudancas (id INTEGER PRIMARY KEY AUTOINCREMENT, evento_id INTEGER NOT NULL, chave TEXT NOT NULL, de TEXT, para TEXT,
      pessoa TEXT NOT NULL DEFAULT '', nome TEXT NOT NULL DEFAULT '', setor_de TEXT NOT NULL DEFAULT '', setor_para TEXT NOT NULL DEFAULT '', auto INTEGER NOT NULL DEFAULT 0)");
    $db->exec("CREATE INDEX idx_mudancas_evento ON mudancas(evento_id, auto)");
    $db->exec("CREATE INDEX idx_mudancas_chave ON mudancas(chave)");
    // folgas que mudaram por cálculo, INFORMADAS pelo navegador (o servidor não refaz a escala): servem só para explicar
    $db->exec("CREATE TABLE efeitos (id INTEGER PRIMARY KEY AUTOINCREMENT, evento_id INTEGER NOT NULL, pessoa TEXT NOT NULL, nome TEXT NOT NULL, setor TEXT NOT NULL, de TEXT, para TEXT)");
    $db->exec("CREATE INDEX idx_efeitos_evento ON efeitos(evento_id)");
    foreach (['eventos', 'mudancas', 'efeitos'] as $tab) foreach (['UPDATE', 'DELETE'] as $op) {
      $db->exec("CREATE TRIGGER trava_{$tab}_{$op} BEFORE {$op} ON {$tab} BEGIN SELECT RAISE(ABORT, 'o historico so acrescenta'); END");
    }
    $ins = $db->prepare('INSERT INTO meta (chave, valor) VALUES (?, ?)');
    $ins->execute(['rev', '0']);
    $ins->execute(['sal', bin2hex(random_bytes(32))]);
    // hash que não confere com nada: gasta o mesmo tempo quando o nome não existe
    $ins->execute(['hash_falso', (string) password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT)]);
    $db->prepare("INSERT INTO usuarios (nome, nome_busca, papel, criado_em) VALUES (?, ?, 'master', ?)")
       ->execute([CAL_NOMES['master'], escNomeBusca(CAL_NOMES['master']), time()]);
    $db->exec('PRAGMA user_version=2');
  });
  return $db;
}

function escMeta(PDO $db, string $chave): string {
  $st = $db->prepare('SELECT valor FROM meta WHERE chave = ?'); $st->execute([$chave]);
  return (string) $st->fetchColumn();
}
function escRev(PDO $db): int { return (int) escMeta($db, 'rev'); }
function escRevNova(PDO $db): int {
  $r = escRev($db) + 1;
  $db->prepare("UPDATE meta SET valor = ? WHERE chave = 'rev'")->execute([(string) $r]);
  return $r;
}
function escVazio(PDO $db): bool { return !$db->query('SELECT 1 FROM itens LIMIT 1')->fetchColumn(); }

function escLista(string $json): array { $a = json_decode($json, true); return is_array($a) ? array_map('strval', array_values($a)) : []; }

/** Nome sem acento, minúsculo e sem espaço sobrando: "  JOSÉ  da Silva" e "jose da silva" são a mesma pessoa. */
function escNomeBusca(string $nome): string {
  static $troca = null;
  if ($troca === null) {
    $troca = ["\u{A0}" => ' '];
    foreach (['a' => 'áàâãäÁÀÂÃÄ', 'e' => 'éèêëÉÈÊË', 'i' => 'íìîïÍÌÎÏ', 'o' => 'óòôõöÓÒÔÕÖ', 'u' => 'úùûüÚÙÛÜ', 'c' => 'çÇ', 'n' => 'ñÑ'] as $l => $letras) {
      foreach (preg_split('//u', $letras, -1, PREG_SPLIT_NO_EMPTY) as $x) $troca[$x] = $l;
    }
    foreach (["\u{300}", "\u{301}", "\u{302}", "\u{303}", "\u{308}", "\u{327}"] as $x) $troca[$x] = ''; // acento separado da letra (Mac)
  }
  return trim((string) preg_replace('/\s+/', ' ', strtolower(strtr($nome, $troca))));
}

// ====================== contas, senha e sessão ======================

function escUsuarioSaida(array $u): array {
  return ['id' => (int) $u['id'], 'nome' => $u['nome'], 'papel' => $u['papel'], 'setores' => $u['papel'] === 'gestor' ? escLista($u['setores']) : []];
}

/** Muda quando a senha muda: sessões antigas deixam de valer. */
function escSelo(array $u): string {
  if ($u['papel'] === 'master') { $c = calConfig()['master']; return $c ? hash('sha256', 'escala|' . $c['sal'] . '|' . $c['hash'] . (ESC_FASE_TESTE ? '|teste' : '')) : ''; }
  return $u['senha'] === '' ? '' : hash('sha256', 'escala|' . $u['senha']);
}

function escIniciarSessao(PDO $db, array $u): void {
  $token = bin2hex(random_bytes(32));
  $agora = time();
  $db->prepare('DELETE FROM sessoes WHERE expira <= ?')->execute([$agora]);
  $db->prepare('INSERT INTO sessoes (token, usuario_id, selo, criada_em, expira) VALUES (?, ?, ?, ?, ?)')
     ->execute([hash('sha256', $token), $u['id'], escSelo($u), $agora, $agora + ESC_VALIDADE]);
  $db->prepare('UPDATE usuarios SET ultimo_acesso = ? WHERE id = ?')->execute([$agora, $u['id']]);
  escGravarCookie($token, $agora + ESC_VALIDADE);
  escLembrarAparelho($db, $u);
}

/**
 * Aparelho em que a pessoa já entrou (cookie de 1 ano, que não dá acesso a nada): tem limite de tentativas próprio.
 * Assim ninguém de fora tranca uma pessoa errando a senha dela de propósito. Deixa de valer quando a senha muda.
 */
function escLembrarAparelho(PDO $db, array $u): void {
  $a = $u['id'] . '.' . bin2hex(random_bytes(12));
  escGravarCookie($a . '.' . hash_hmac('sha256', "ap|$a|" . escSelo($u), escMeta($db, 'sal')), time() + 31536000, ESC_COOKIE_APARELHO);
}
/** Código do aparelho, se o cookie é mesmo desta pessoa; senão null. */
function escAparelhoDe(PDO $db, ?array $u): ?string {
  $c = $_COOKIE[ESC_COOKIE_APARELHO] ?? '';
  if (!$u || !is_string($c) || !preg_match('/^((\d{1,9})\.([a-f0-9]{24}))\.([a-f0-9]{64})$/D', $c, $m) || (int) $m[2] !== (int) $u['id'] || escSelo($u) === '') return null;
  return hash_equals(hash_hmac('sha256', 'ap|' . $m[1] . '|' . escSelo($u), escMeta($db, 'sal')), $m[4]) ? $m[1] : null;
}

function escGravarCookie(string $valor, int $expira, string $nome = ESC_COOKIE): void {
  $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
  setcookie($nome, $valor, ['expires' => $expira, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
}

/** Quem está logado (sessão válida e conta ativa), ou null. Lido do banco a cada pedido: desativar vale na hora. */
function escUsuarioAtual(PDO $db): ?array {
  $c = $_COOKIE[ESC_COOKIE] ?? '';
  if (!is_string($c) || !preg_match('/^[a-f0-9]{64}$/D', $c)) return null;
  $st = $db->prepare('SELECT u.*, s.selo FROM sessoes s JOIN usuarios u ON u.id = s.usuario_id WHERE s.token = ? AND s.expira > ? AND u.ativo = 1');
  $st->execute([hash('sha256', $c), time()]);
  $u = $st->fetch();
  if (!$u) return null;
  $selo = escSelo($u);
  return $selo !== '' && hash_equals($selo, (string) $u['selo']) ? $u : null;
}

/** Muda quando sobe uma página nova: a tela compara com a primeira que recebeu e avisa para atualizar. Só data e tamanho, embaralhados. */
function escVersao(PDO $db): string {
  $f = dirname(__DIR__) . '/escala.html';
  return substr(hash_hmac('sha256', @filemtime($f) . '|' . @filesize($f), escMeta($db, 'sal')), 0, 12);
}

function escSair(PDO $db): void {
  $c = $_COOKIE[ESC_COOKIE] ?? '';
  if (is_string($c) && $c !== '') $db->prepare('DELETE FROM sessoes WHERE token = ?')->execute([hash('sha256', $c)]);
  escGravarCookie('', 1);
}

function escUsuario(PDO $db, int $id): array {
  $st = $db->prepare('SELECT * FROM usuarios WHERE id = ?'); $st->execute([$id]);
  $u = $st->fetch();
  if (!$u) throw new EscErro('Acesso não encontrado.', 404);
  return $u;
}

/**
 * Conta a tentativa ANTES de conferir (vários pedidos ao mesmo tempo não furam o limite).
 * $limites: texto => máximo. O endereço e o nome não ficam legíveis no banco. Devolve texto => [chave, id da linha].
 */
function escContarTentativa(PDO $db, array $limites): array {
  $sal = escMeta($db, 'sal'); $chaves = [];
  foreach ($limites as $t => $max) $chaves[$t] = hash_hmac('sha256', (string) $t, $sal);
  return calTransacao($db, function () use ($db, $limites, $chaves) {
    $agora = time();
    $db->prepare('DELETE FROM tentativas WHERE ts <= ?')->execute([$agora - ESC_JANELA]);
    $st = $db->prepare('SELECT COUNT(*) AS n, MIN(ts) AS t FROM tentativas WHERE chave = ?');
    foreach ($limites as $t => $max) {
      $st->execute([$chaves[$t]]); $r = $st->fetch();
      if ((int) $r['n'] >= $max) throw new EscErro('Muitas tentativas. Tente de novo em ' . max(1, (int) ceil(((int) $r['t'] + ESC_JANELA - $agora) / 60)) . ' min.', 429);
    }
    $ins = $db->prepare('INSERT INTO tentativas (chave, ts) VALUES (?, ?)');
    $feitas = [];
    foreach ($chaves as $t => $c) { $ins->execute([$c, $agora]); $feitas[$t] = [$c, (int) $db->lastInsertId()]; }
    return $feitas;
  });
}
/** Acertou: os erros da pessoa são esquecidos; do endereço sai só esta tentativa (senão quem tem acesso zeraria a conta de quem adivinha). */
function escAcertou(PDO $db, array $feitas): void {
  foreach ($feitas as $t => [$chave, $id]) {
    if (preg_match('/^[ic]\|/', (string) $t)) $db->prepare('DELETE FROM tentativas WHERE id = ?')->execute([$id]);
    else $db->prepare('DELETE FROM tentativas WHERE chave = ?')->execute([$chave]);
  }
}

/** Endereço para a contagem. No IPv6 vale a rede (/64): cada casa tem bilhões de endereços para trocar. */
function escEndereco(string $ip): string {
  $b = @inet_pton($ip);
  if ($b === false || strlen($b) !== 16) return $ip;
  if (substr($b, 0, 12) === str_repeat("\0", 10) . "\xff\xff") return (string) inet_ntop(substr($b, 12)); // ::ffff:1.2.3.4
  return bin2hex(substr($b, 0, 8)) . '/64';
}

function escSenhaSemControle(string $senha): void {
  if (preg_match('/[\x00-\x1F\x7F]/', $senha)) throw new EscErro('A senha tem um caractere que não pode ser usado. Digite de novo, sem colar.', 422);
}

/** A senha confere com a deste arquivo de senha (só números, sal + HMAC)? */
function escSenhaDoArquivo(string $senha, string $arquivo): bool {
  $f = (calPastaTeste() ?? dirname(__DIR__)) . '/' . $arquivo;
  $c = is_file($f) ? include $f : null;
  return is_array($c) && hash_equals((string) ($c['hash'] ?? ''), hash_hmac('sha256', (string) preg_replace('/\D/', '', $senha), (string) ($c['sal'] ?? '')));
}
/** A senha do dono é igual à das apresentações ou à do onboard? Muita gente conhece essas duas: fora da fase de teste, com ela ninguém entra como dono (veria os salários). */
function escSenhaRepartida(string $senha): bool {
  return escSenhaDoArquivo($senha, 'apresentacao-portao-config.php') || escSenhaDoArquivo($senha, 'onboard-config.php');
}

/** Confere nome e senha. O erro é sempre o mesmo (e leva o mesmo tempo): não conta a ninguém quem tem acesso. */
function escEntrar(PDO $db, string $nome, string $senha, string $ip): array {
  $busca = escNomeBusca(substr($nome, 0, 200));
  if ($busca === '' || $senha === '') throw new EscErro('Escreva o seu nome e a sua senha.', 422);
  escSenhaSemControle($senha);
  $ip = escEndereco($ip);
  $st = $db->prepare('SELECT * FROM usuarios WHERE nome_busca = ? AND ativo = 1'); $st->execute([$busca]);
  $u = $st->fetchAll()[0] ?? null;
  $ap = escAparelhoDe($db, $u);
  $feitas = escContarTentativa($db, ($ap !== null ? ["a|$ap" => ESC_TENT_APARELHO] : ["pi|$busca|$ip" => ESC_TENT_PESSOA_IP, "p|$busca" => ESC_TENT_PESSOA]) + ["i|$ip" => ESC_TENT_IP]);
  $master = $u && $u['papel'] === 'master';
  $confere = password_verify(substr($senha, 0, 200), $u && !$master && $u['senha'] !== '' ? $u['senha'] : escHashFalso($db));
  $numeros = $master && preg_match('/^\s*\d{4,30}\s*$/D', $senha) === 1;
  $doOnboard = ESC_FASE_TESTE && $numeros && escSenhaDoArquivo($senha, 'onboard-config.php');
  $certo = $master ? $doOnboard || ($numeros && calPapelPorSenha($senha, 'master') === 'master') : ($u && $u['senha'] !== '' && $confere);
  if (!$certo) { usleep(300000); throw new EscErro('Nome ou senha incorretos. Confira os dois e tente de novo.', 401); }
  if ($master && !$doOnboard && escSenhaRepartida($senha)) throw new EscErro('Esta entrada está bloqueada por segurança. A senha do dono precisa ser trocada.', 403);
  escAcertou($db, $feitas);
  if (!$master && password_needs_rehash($u['senha'], PASSWORD_DEFAULT)) { // o PHP do servidor passou a usar um hash mais forte
    $u['senha'] = (string) password_hash($senha, PASSWORD_DEFAULT);
    calTransacao($db, function () use ($db, $u) { // a senha é a mesma: as outras sessões continuam
      $db->prepare('UPDATE usuarios SET senha = ? WHERE id = ?')->execute([$u['senha'], $u['id']]);
      $db->prepare('UPDATE sessoes SET selo = ? WHERE usuario_id = ?')->execute([escSelo($u), $u['id']]);
    });
  }
  return $u;
}

/** Hash que não confere com nada. Refeito quando o PHP muda o custo, para o tempo continuar igual ao de uma senha de verdade. */
function escHashFalso(PDO $db): string {
  $h = escMeta($db, 'hash_falso');
  if ($h === '' || password_needs_rehash($h, PASSWORD_DEFAULT)) {
    $h = (string) password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT);
    $db->prepare("INSERT OR REPLACE INTO meta (chave, valor) VALUES ('hash_falso', ?)")->execute([$h]);
  }
  return $h;
}

/** Código como a pessoa digitou (minúsculas, com ou sem hífen) para o formato guardado; '' se não tem cara de código. */
function escCodigoLimpo(string $c): string {
  $c = (string) preg_replace('/[\s\-\x{2010}-\x{2015}]+/u', '', strtoupper(substr($c, 0, 60)));
  return preg_match('/^[A-HJKMNP-Z2-9]{8}$/D', $c) ? $c : '';
}
/** Só o resultado desta conta (lenta de propósito, com o sal do servidor) fica no banco. */
function escCodigoHash(PDO $db, string $codigo): string { return hash_pbkdf2('sha256', $codigo, escMeta($db, 'sal'), 60000); }

function escDonoDoCodigo(PDO $db, string $hash): ?array {
  $st = $db->prepare("SELECT * FROM usuarios WHERE codigo = ? AND codigo <> '' AND codigo_ate > ? AND ativo = 1 AND papel <> 'master'");
  $st->execute([$hash, time()]);
  return $st->fetch() ?: null;
}

/** Passo 1 do primeiro acesso: o código vale? Não gasta o código. Devolve a conta dona dele. */
function escConferirCodigo(PDO $db, string $codigo, string $ip): array {
  $limpo = escCodigoLimpo($codigo);
  if (trim($codigo) === '') throw new EscErro('Digite o código que você recebeu.', 422);
  $feitas = escContarTentativa($db, ['c|' . escEndereco($ip) => ESC_TENT_CODIGO]);
  $u = escDonoDoCodigo($db, escCodigoHash($db, $limpo === '' ? '-' : $limpo));
  if (!$u) { usleep(300000); throw new EscErro('Este código não vale. Confira se digitou certo ou peça um código novo.', 401); }
  escAcertou($db, $feitas);
  return $u;
}

/** Passo 2: cria a senha e só então gasta o código. As sessões antigas da pessoa caem. */
function escCriarSenha(PDO $db, string $codigo, string $senha, string $ip): array {
  $u = escConferirCodigo($db, $codigo, $ip);
  escSenhaSemControle($senha);
  $tam = (int) preg_match_all('/./us', $senha);
  if ($tam < ESC_SENHA_MIN) throw new EscErro('A senha precisa ter pelo menos ' . ESC_SENHA_MIN . ' letras ou números.', 422);
  if (strlen($senha) > 72) throw new EscErro('A senha ficou longa demais. Use até 72 letras.', 422);
  if (preg_match('/^(.)\1+$/us', $senha) || in_array(strtolower($senha), ['12345678', '123456789', '1234567890', '87654321', 'password', 'senha123', 'senha1234'], true) || escNomeBusca($senha) === $u['nome_busca']) {
    throw new EscErro('Essa senha é fácil de adivinhar. Escolha outra.', 422);
  }
  $hash = (string) password_hash($senha, PASSWORD_DEFAULT);
  $marca = escCodigoHash($db, escCodigoLimpo($codigo));
  return calTransacao($db, function () use ($db, $marca, $hash) {
    $u = escDonoDoCodigo($db, $marca); // de novo, agora com o banco travado: dois pedidos juntos não usam o mesmo código
    if (!$u) throw new EscErro('Este código não vale. Confira se digitou certo ou peça um código novo.', 401);
    $db->prepare("UPDATE usuarios SET senha = ?, codigo = '', codigo_ate = 0 WHERE id = ?")->execute([$hash, $u['id']]);
    $db->prepare('DELETE FROM sessoes WHERE usuario_id = ?')->execute([$u['id']]);
    return escUsuario($db, (int) $u['id']);
  });
}

// ====================== acessos (só master) ======================

function escSoMaster(array $u): void { if ($u['papel'] !== 'master') throw new EscErro('Sem permissão.', 403); }

function escAcessoSaida(array $a): array {
  return escUsuarioSaida($a) + [
    'ativo' => (bool) $a['ativo'], 'temSenha' => $a['papel'] === 'master' || $a['senha'] !== '',
    'codigoAte' => $a['codigo'] !== '' && (int) $a['codigo_ate'] > time() ? (int) $a['codigo_ate'] : null,
    'ultimoAcesso' => (int) $a['ultimo_acesso'] ?: null, 'criadoEm' => (int) $a['criado_em'],
  ];
}

function escAcessos(PDO $db, array $u): array {
  escSoMaster($u);
  return array_map('escAcessoSaida', $db->query("SELECT * FROM usuarios ORDER BY papel = 'master' DESC, ativo DESC, nome_busca")->fetchAll());
}

/** Confere papel e setores. Devolve [papel, setores]. */
function escPapelSetores(PDO $db, $papel, $setores): array {
  if (!in_array($papel, ['rh', 'gestor'], true)) throw new EscErro('Escolha o tipo de acesso: RH ou gestor de setor.', 422);
  if ($papel === 'rh') return ['rh', []];
  if (!is_array($setores) || !$setores || count($setores) > 100) throw new EscErro('Escolha pelo menos um setor para o gestor.', 422);
  $vivos = escCargosVivos($db);
  $r = [];
  foreach ($setores as $s) {
    if (!is_string($s) || !isset($vivos[$s])) throw new EscErro('Um dos setores escolhidos não existe mais. Atualize a página.', 422);
    $r[$s] = $s;
  }
  sort($r, SORT_STRING);
  return ['gestor', array_values($r)];
}

function escCodigoNovo(PDO $db, int $id): array {
  $letras = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'; // sem I, L, O, 0 e 1, que se confundem
  $c = '';
  for ($i = 0; $i < 8; $i++) $c .= $letras[random_int(0, strlen($letras) - 1)];
  $ate = time() + ESC_CODIGO_VALIDADE;
  $db->prepare('UPDATE usuarios SET codigo = ?, codigo_ate = ? WHERE id = ?')->execute([escCodigoHash($db, $c), $ate, $id]);
  return ['codigo' => substr($c, 0, 4) . '-' . substr($c, 4), 'codigoAte' => $ate];
}

function escEventoAcesso(PDO $db, array $u, string $msg): void {
  $db->prepare("INSERT INTO eventos (quando, quem_id, quem, tipo, msg, rev) VALUES (?, ?, ?, 'acesso', ?, ?)")->execute([time(), $u['id'], $u['nome'], $msg, escRev($db)]);
}

function escAcessoCriar(PDO $db, array $u, array $in): array {
  escSoMaster($u);
  $nome = (string) preg_replace('/\s+/u', ' ', escTexto($in['nome'] ?? null, 2, 60, 'O nome'));
  return calTransacao($db, function () use ($db, $u, $nome, $in) {
    [$papel, $setores] = escPapelSetores($db, $in['papel'] ?? null, $in['setores'] ?? null);
    $st = $db->prepare('SELECT ativo FROM usuarios WHERE nome_busca = ?'); $st->execute([escNomeBusca($nome)]);
    $ja = $st->fetchColumn();
    if ($ja !== false) throw new EscErro((int) $ja ? 'Já existe um acesso com esse nome.' : 'Já existe um acesso desligado com esse nome. Ligue-o de novo.', 422);
    // quem chega agora não recebe o histórico inteiro como novidade
    $db->prepare('INSERT INTO usuarios (nome, nome_busca, papel, setores, visto, criado_em) VALUES (?, ?, ?, ?, (SELECT COALESCE(MAX(id), 0) FROM eventos), ?)')
       ->execute([$nome, escNomeBusca($nome), $papel, json_encode($setores), time()]);
    $id = (int) $db->lastInsertId();
    $cod = escCodigoNovo($db, $id);
    escEventoAcesso($db, $u, "Criou o acesso de $nome (" . ($papel === 'rh' ? 'RH' : 'gestor de ' . escNomesCargos($db, $setores)) . ')');
    return ['acesso' => escAcessoSaida(escUsuario($db, $id))] + $cod;
  });
}

function escAcessoCodigo(PDO $db, array $u, $id): array {
  escSoMaster($u);
  return calTransacao($db, function () use ($db, $u, $id) {
    $a = escUsuario($db, is_int($id) ? $id : 0);
    if ($a['papel'] === 'master') throw new EscErro('A sua senha é a mesma do calendário e não usa código.', 422);
    if (!$a['ativo']) throw new EscErro('Este acesso está desligado. Ligue-o antes de gerar o código.', 422);
    $cod = escCodigoNovo($db, (int) $a['id']);
    escEventoAcesso($db, $u, 'Gerou um código novo para ' . $a['nome']);
    return ['acesso' => escAcessoSaida(escUsuario($db, (int) $a['id']))] + $cod;
  });
}

function escAcessoMudar(PDO $db, array $u, array $in): array {
  escSoMaster($u);
  return calTransacao($db, function () use ($db, $u, $in) {
    $a = escUsuario($db, is_int($in['id'] ?? null) ? $in['id'] : 0);
    if ($a['papel'] === 'master') throw new EscErro('O seu acesso não pode ser mudado aqui.', 422);
    if (array_key_exists('ativo', $in) && !is_bool($in['ativo'])) throw new EscErro('Dados inválidos.', 422);
    $feito = [];
    if (isset($in['papel']) || isset($in['setores'])) {
      [$papel, $setores] = escPapelSetores($db, $in['papel'] ?? $a['papel'], $in['setores'] ?? escLista($a['setores']));
      if ($papel !== $a['papel'] || $setores !== escLista($a['setores'])) {
        $db->prepare('UPDATE usuarios SET papel = ?, setores = ?, alcance_rev = ? WHERE id = ?')->execute([$papel, json_encode($setores), escRevNova($db), $a['id']]);
        $feito[] = 'Mudou o acesso de ' . $a['nome'] . ' para ' . ($papel === 'rh' ? 'RH' : 'gestor de ' . escNomesCargos($db, $setores));
      }
    }
    if (array_key_exists('ativo', $in) && (int) $in['ativo'] !== (int) $a['ativo']) {
      $db->prepare('UPDATE usuarios SET ativo = ? WHERE id = ?')->execute([(int) $in['ativo'], $a['id']]);
      if (!$in['ativo']) {
        $db->prepare('DELETE FROM sessoes WHERE usuario_id = ?')->execute([$a['id']]);
        $db->prepare("UPDATE usuarios SET codigo = '', codigo_ate = 0 WHERE id = ?")->execute([$a['id']]);
      }
      $feito[] = ($in['ativo'] ? 'Ligou' : 'Desligou') . ' o acesso de ' . $a['nome'];
    }
    foreach ($feito as $msg) escEventoAcesso($db, $u, $msg);
    return escAcessoSaida(escUsuario($db, (int) $a['id']));
  });
}

// ====================== conferência dos dados ======================

function escTexto($v, int $min, int $max, string $nome): string {
  if (!is_string($v) || !preg_match('//u', $v)) throw new EscErro("$nome está inválido.", 422);
  $v = trim($v);
  if (preg_match('/[\x00-\x1F\x7F<>]/', $v)) throw new EscErro("$nome tem um caractere que não pode ser usado (como < ou >).", 422);
  $n = (int) preg_match_all('/./u', $v);
  if ($n < $min) throw new EscErro($min <= 1 ? "$nome não pode ficar vazio." : "$nome precisa ter pelo menos $min letras.", 422);
  if ($n > $max) throw new EscErro("$nome passou de $max caracteres.", 422);
  return $v;
}

function escNumero($v, float $min, float $max, string $nome, bool $inteiro = false) {
  if ((!is_int($v) && !is_float($v)) || !is_finite((float) $v) || $v < $min || $v > $max || ($inteiro && floor((float) $v) !== (float) $v)) {
    throw new EscErro("$nome precisa ser um número" . ($inteiro ? ' inteiro' : '') . " entre $min e $max.", 422);
  }
  return floor((float) $v) === (float) $v ? (int) $v : round((float) $v, 4); // 40.0 e 40 são a mesma coisa
}

function escBool($v, string $nome): bool { if (!is_bool($v)) throw new EscErro("$nome precisa ser sim ou não.", 422); return $v; }

function escData($v): string {
  if (!is_string($v) || !preg_match('/^(20\d\d)-(\d\d)-(\d\d)$/D', $v, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) throw new EscErro('Data inválida.', 422);
  return $v;
}

function escIdValido(string $id): bool {
  return preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,99}$/D', $id) === 1
    // nomes que o JavaScript já usa: na tela, as listas são objetos comuns
    && !in_array(strtolower($id), ['constructor', 'prototype', 'tostring', 'tolocalestring', 'valueof', 'hasownproperty', 'isprototypeof', 'propertyisenumerable'], true);
}

/** Separa a chave em partes, ou recusa: ['tipo', 'id', 'pessoa', 'setor']. */
function escChave($k): array {
  $r = ['tipo' => '', 'id' => '', 'pessoa' => '', 'setor' => ''];
  $p = is_string($k) && strlen($k) <= 220 ? explode('/', $k) : [];
  $r['tipo'] = $p[0] ?? ''; $r['id'] = $id = $p[1] ?? '';
  $ok = false;
  if (count($p) === 1) $ok = $k === 'dpCompensacao';
  elseif (count($p) === 3) {
    $ok = $p[0] === 'minimo' && preg_match('/^[0-6]$/D', $id) && escIdValido($p[2]);
    $r['setor'] = $p[2];
  } elseif (count($p) === 2) switch ($p[0]) {
    case 'equipe': case 'fotos': $ok = escIdValido($id); $r['pessoa'] = $id; break;
    case 'cargos': $ok = escIdValido($id); $r['setor'] = $id; break;
    case 'ausencias': case 'feriadosExtras': $ok = escIdValido($id); break;
    case 'horario': $ok = preg_match('/^[0-6]$/D', $id) === 1; break;
    case 'ajustes': $a = explode('|', $id); $ok = count($a) === 2 && escIdValido($a[0]) && escData($a[1]) !== ''; $r['pessoa'] = $a[0]; break;
    case 'feriadoAbre': $ok = escData($id) !== ''; break;
    case 'regras': $ok = isset(ESC_REGRAS[$id]) || $id === 'compensacao'; break;
    case 'empresa': $ok = in_array($id, ['nome', 'regime', 'rat', 'fap', 'terceiros'], true); break;
  }
  if (!$ok) throw new EscErro('Dado desconhecido enviado pela tela.', 422);
  return $r;
}

/** Só os campos conhecidos; qualquer outro é recusado (melhor avisar do que perder dado em silêncio). */
function escCampos($v, array $campos): array {
  if (!is_array($v)) throw new EscErro('Dados inválidos.', 422);
  foreach (array_keys($v) as $c) if (!in_array((string) $c, $campos, true)) throw new EscErro('Campo desconhecido enviado pela tela.', 422);
  return $v;
}

function escFoto($v): string {
  if (!is_string($v) || !preg_match('#^data:image/(jpeg|png|webp);base64,#', $v, $m)) throw new EscErro('A foto precisa ser JPG, PNG ou WebP.', 422);
  if (strlen($v) > ESC_FOTO_MAX) throw new EscErro('A foto é grande demais (o limite é 200 KB).', 422);
  $b64 = substr($v, strlen($m[0]));
  $bin = strspn($b64, 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/=') === strlen($b64) ? base64_decode($b64, true) : false;
  $i = $bin !== false && $bin !== '' ? @getimagesizefromstring($bin) : false;
  if (!$i || $i['mime'] !== 'image/' . $m[1] || $i[0] < 1 || $i[1] < 1 || $i[0] > 4000 || $i[1] > 4000) throw new EscErro('A foto está com defeito ou não é uma imagem.', 422);
  return $v;
}

/** Confere e normaliza o valor de um item. $atual = o que já existe (completa o que não veio). */
function escValor(array $c, $v, ?array $atual, array $cargosVivos, int $ordemNova) {
  switch ($c['tipo']) {
    case 'equipe':
      $v = escCampos($v, ['nome', 'cargo', 'salario', 'carga', 'art386', 'gestor', 'ordem', 'funcao']);
      $setor = $v['cargo'] ?? null; // "cargo" é o SETOR (nome antigo); o cargo da pessoa, como "Analista Fiscal", é "funcao"
      if (!is_string($setor) || !isset($cargosVivos[$setor])) throw new EscErro('O setor escolhido não existe mais.', 422);
      // sem o campo (página antiga aberta), fica a que já existe; vazio apaga
      $funcao = escTexto($v['funcao'] ?? $atual['funcao'] ?? '', 0, 60, 'O cargo da pessoa');
      return [
        'nome' => escTexto($v['nome'] ?? null, 1, 80, 'O nome da pessoa'), 'cargo' => $setor,
        'salario' => escNumero($v['salario'] ?? $atual['salario'] ?? $cargosVivos[$setor]['piso'] ?? 0, 0, 1000000, 'O salário'),
        'carga' => escNumero($v['carga'] ?? $atual['carga'] ?? 40, 1, 60, 'As horas por semana'),
        'art386' => escBool($v['art386'] ?? $atual['art386'] ?? false, 'A folga de domingo'),
        'gestor' => escBool($v['gestor'] ?? $atual['gestor'] ?? false, 'O campo responsável'),
        // posição fixa da pessoa no cálculo da escala: nunca muda depois de criada, nem ao trocar de setor
        'ordem' => $atual !== null && isset($atual['ordem']) ? $atual['ordem'] : $ordemNova,
      ] + ($funcao === '' ? [] : ['funcao' => $funcao]); // só quando tem: o texto dos itens antigos não muda
    case 'fotos': return escFoto($v);
    case 'cargos':
      $v = escCampos($v, ['nome', 'piso', 'ordem']);
      return ['nome' => escTexto($v['nome'] ?? null, 1, 60, 'O nome do setor'), 'piso' => escNumero($v['piso'] ?? $atual['piso'] ?? 0, 0, 1000000, 'O piso'),
        'ordem' => escNumero($v['ordem'] ?? $atual['ordem'] ?? $ordemNova, 0, 1000000, 'A ordem', true)];
    case 'horario':
      $v = escCampos($v, ['aberto', 'abre', 'fecha', 'intIni', 'intFim']);
      $r = ['aberto' => escBool($v['aberto'] ?? null, 'O dia aberto')];
      foreach (['abre', 'fecha', 'intIni', 'intFim'] as $h) {
        $r[$h] = $v[$h] ?? '';
        if (!is_string($r[$h]) || !preg_match('/^(([01]\d|2[0-3]):[0-5]\d)?$/D', $r[$h])) throw new EscErro('Horário inválido (use HH:MM).', 422);
      }
      return $r;
    case 'minimo':
      if (!isset($cargosVivos[$c['setor']])) throw new EscErro('O setor escolhido não existe mais.', 422);
      return escNumero($v, 0, 500, 'O mínimo de pessoas', true);
    case 'ajustes': if (!in_array($v, ['T', 'F', 't', 'f'], true)) throw new EscErro('O dia precisa ser trabalho ou folga.', 422); return $v;
    case 'ausencias':
      $v = escCampos($v, ['e', 'de', 'ate', 'tipo']);
      $r = ['e' => (string) $v['e'], 'de' => escData($v['de'] ?? null), 'ate' => escData($v['ate'] ?? null), 'tipo' => $v['tipo'] ?? 'Férias'];
      if (!in_array($r['tipo'], ESC_AUSENCIAS, true)) throw new EscErro('O motivo da ausência não existe. Escolha um da lista.', 422);
      if ($r['ate'] < $r['de']) throw new EscErro('O último dia precisa ser depois do primeiro.', 422);
      return $r;
    case 'feriadoAbre': return escBool($v, 'A abertura no feriado');
    case 'feriadosExtras':
      $v = escCampos($v, ['data', 'nome']);
      return ['data' => escData($v['data'] ?? null), 'nome' => escTexto($v['nome'] ?? null, 1, 60, 'O nome do feriado')];
    case 'regras':
      if ($c['id'] === 'compensacao') return escBool($v, 'O acordo de compensação');
      return escNumero($v, ESC_REGRAS[$c['id']][0], ESC_REGRAS[$c['id']][1], 'A regra', true);
    case 'empresa':
      if ($c['id'] === 'nome') return escTexto($v, 0, 60, 'O nome da empresa');
      if ($c['id'] === 'regime') { if (!in_array($v, ['simples', 'simples4', 'presumido'], true)) throw new EscErro('Regime inválido.', 422); return $v; }
      return escNumero($v, ESC_EMPRESA_NUM[$c['id']][0], ESC_EMPRESA_NUM[$c['id']][1], 'O valor');
    case 'dpCompensacao': if (!in_array($v, ['sim', 'nao', 'naosei'], true)) throw new EscErro('Resposta inválida.', 422); return $v;
  }
  throw new EscErro('Dado desconhecido enviado pela tela.', 422);
}

/** Folgas que mudaram por cálculo: [{id, de, para}], datas ou null. */
function escEfeitos($lista): array {
  if ($lista === null) return [];
  if (!is_array($lista) || count($lista) > ESC_EFEITOS_MAX) throw new EscErro('Mudanças demais na explicação da escala.', 422);
  $r = [];
  foreach ($lista as $e) {
    $e = escCampos($e, ['id', 'de', 'para']);
    if (!is_string($e['id'] ?? null) || !escIdValido($e['id'])) throw new EscErro('Dados inválidos.', 422);
    $de = isset($e['de']) ? escData($e['de']) : null; $para = isset($e['para']) ? escData($e['para']) : null;
    if ($de !== $para) $r[] = [$e['id'], $de, $para];
  }
  return $r;
}

// ====================== quem vê o quê ======================

function escCargosVivos(PDO $db): array {
  $r = [];
  foreach ($db->query("SELECT setor, valor FROM itens WHERE tipo = 'cargos' AND valor IS NOT NULL")->fetchAll() as $l) $r[$l['setor']] = json_decode($l['valor'], true);
  return $r;
}
function escNomesCargos(PDO $db, array $ids): string {
  $c = escCargosVivos($db);
  return implode(', ', array_map(fn($s) => (string) ($c[$s]['nome'] ?? $s), $ids));
}

/** id da pessoa => ['vivo', 'setor', 'rev', 'rev_g', 'nome', 'ordem'] (também quem já saiu, com o último setor). */
function escPessoas(PDO $db): array {
  $r = [];
  foreach ($db->query("SELECT pessoa, setor, rev, rev_g, valor, ultimo FROM itens WHERE tipo = 'equipe'")->fetchAll() as $l) {
    $v = json_decode((string) ($l['valor'] ?? $l['ultimo']), true) ?: [];
    $r[$l['pessoa']] = ['vivo' => $l['valor'] !== null, 'setor' => $l['setor'], 'rev' => (int) $l['rev'], 'rev_g' => (int) $l['rev_g'], 'nome' => (string) ($v['nome'] ?? ''), 'ordem' => (int) ($v['ordem'] ?? 0)];
  }
  return $r;
}

/** Tira do valor o que o gestor não pode ver. */
function escSemValores(string $tipo, $v) {
  if (is_array($v)) { if ($tipo === 'equipe') unset($v['salario']); if ($tipo === 'cargos') unset($v['piso']); }
  return $v;
}
/** O valor do jeito que sai para a tela. Motivo antigo fora da lista (já foi texto livre) sai como "Outro". */
function escLimpar(array $u, string $tipo, $v) {
  if ($tipo === 'ausencias' && is_array($v) && !in_array($v['tipo'] ?? null, ESC_AUSENCIAS, true)) $v['tipo'] = 'Outro';
  return $u['papel'] === 'gestor' ? escSemValores($tipo, $v) : $v;
}
/** Os dois valores (JSON) são iguais para o gestor? */
function escIgualGestor(string $tipo, ?string $a, ?string $b): bool {
  return $a === $b || ($a !== null && $b !== null && in_array($tipo, ['equipe', 'cargos'], true) && escSemValores($tipo, json_decode($a, true)) === escSemValores($tipo, json_decode($b, true)));
}
/** rev do item para quem pede. */
function escRevDe(array $u, array $l): int { return (int) ($u['papel'] === 'gestor' ? $l['rev_g'] : $l['rev']); }

/** A pessoa pode ver este item? $setores = conjunto dos setores dela; '*' = tudo. */
function escVe(array $item, array $setores, array $pessoas): bool {
  if (isset($setores['*'])) return true;
  switch ($item['tipo']) {
    case 'equipe': case 'cargos': case 'minimo': return isset($setores[$item['setor']]);
    case 'fotos': case 'ajustes': case 'ausencias': return isset($pessoas[$item['pessoa']]) && isset($setores[$pessoas[$item['pessoa']]['setor']]);
    case 'empresa': return $item['chave'] === 'empresa/nome';
  }
  return true; // horário, feriados e regras valem para a empresa toda
}

function escAlcance(array $u): array { return $u['papel'] === 'gestor' ? array_fill_keys(escLista($u['setores']), true) : ['*' => true]; }

function escMarcas(int $n): string { return implode(',', array_fill(0, max(1, $n), '?')); }
/** Setores do alcance como texto (o PHP transforma chave "123" em número). */
function escSetoresSql(array $alcance): array { return $alcance ? array_map('strval', array_keys($alcance)) : ['']; }

/**
 * O que mudou depois de $desde, do jeito que esta pessoa pode ver. $desde = 0: tudo.
 * "completo" = a resposta traz tudo o que ela pode ver (primeira carga, alcance mudado ou banco recriado): a tela troca tudo o que tinha.
 */
function escItens(PDO $db, array $u, int $desde): array {
  $db->exec('BEGIN'); // rev e itens da mesma foto do banco
  try {
    $u = escUsuario($db, (int) $u['id']); // o acesso pode ter mudado depois da conferência da sessão
    if (!$u['ativo']) throw new EscErro('Entre de novo.', 401);
    $rev = escRev($db);
    if ($desde < 0 || $desde > $rev) $desde = 0;
    if ($desde === $rev && $desde > 0) return ['rev' => $rev, 'completo' => false, 'itens' => (object) []];
    $completo = $desde === 0 || (int) $u['alcance_rev'] > $desde;
    $al = escAlcance($u); $tudo = isset($al['*']);
    $pessoas = escPessoas($db);
    $linhas = $db->query('SELECT chave, tipo, pessoa, setor, rev, rev_g, rev_ini, valor IS NULL AS morto FROM itens')->fetchAll();
    $itens = []; $porPessoa = []; $porChave = [];
    $ler = $db->prepare('SELECT valor FROM itens WHERE chave = ?');
    foreach ($linhas as $l) {
      $porChave[$l['chave']] = $l;
      if ($l['pessoa'] !== '') $porPessoa[$l['pessoa']][] = $l;
      if ($l['morto']) { if (!$completo && $tudo && (int) $l['rev'] > $desde) $itens[$l['chave']] = ['v' => null, 'rev' => (int) $l['rev']]; continue; }
      if (!escVe($l, $al, $pessoas)) continue;
      // quem entrou no setor traz junto a foto, os ajustes e as ausências, mesmo antigos
      $efetiva = max(escRevDe($u, $l), $tudo ? 0 : ($pessoas[$l['pessoa']]['rev_g'] ?? 0));
      if (!$completo && $efetiva <= $desde) continue;
      $ler->execute([$l['chave']]);
      $itens[$l['chave']] = ['v' => escLimpar($u, $l['tipo'], json_decode((string) $ler->fetchColumn(), true)), 'rev' => escRevDe($u, $l)];
    }
    if (!$tudo && !$completo) {
      // o que era dela e deixou de ser (apagado ou mudou de setor), segundo o histórico
      $ids = escSetoresSql($al); $m = escMarcas(count($ids));
      $st = $db->prepare("SELECT m.chave, MAX(e.rev) AS rev FROM eventos e JOIN mudancas m ON m.evento_id = e.id WHERE e.rev > ? AND (m.setor_de IN ($m) OR m.setor_para IN ($m)) GROUP BY m.chave");
      $st->execute(array_merge([$desde], $ids, $ids));
      foreach ($st->fetchAll() as $s) {
        $l = $porChave[$s['chave']] ?? null;
        if (!$l || (!$l['morto'] && escVe($l, $al, $pessoas))) continue;
        $itens[$s['chave']] = ['v' => null, 'rev' => escRevDe($u, $l)];
        if ($l['tipo'] === 'equipe') foreach ($porPessoa[$l['pessoa']] ?? [] as $d) if ((int) $d['rev_ini'] <= (int) $s['rev']) $itens[$d['chave']] = ['v' => null, 'rev' => (int) $d['rev']];
      }
    }
    return ['rev' => $rev, 'completo' => $completo, 'itens' => (object) $itens];
  } finally { $db->exec('COMMIT'); }
}

// ====================== gravar ======================

/**
 * Grava um conjunto de mudanças, tudo ou nada: [{k, v, base}]. Confere permissão, dados e conflito e escreve o histórico.
 * $semear = carga inicial (banco vazio): um registro só no histórico, sem o detalhe de cada item.
 */
function escGravar(PDO $db, array $u, $base, $ops, $msg, $efeitos = null, bool $semear = false): array {
  if (!is_array($ops) || !$ops || array_keys($ops) !== range(0, count($ops) - 1)) throw new EscErro('Nada para gravar.', 422);
  if (count($ops) > ($semear ? ESC_OPS_SEMEAR : ESC_OPS_MAX)) throw new EscErro('Mudanças demais de uma vez.', 413);
  if (!is_int($base) || $base < 0) throw new EscErro('Dados inválidos. Atualize a página.', 422);
  $efeitos = escEfeitos($efeitos);
  $msg = is_string($msg) && preg_match('//u', $msg) ? trim((string) preg_replace('/[\x00-\x1F\x7F<>]+/', ' ', $msg)) : '';
  if (preg_match('/^.{0,200}/us', $msg, $m)) $msg = $m[0];
  if ($msg === '') $msg = 'Mudou a escala';
  return calTransacao($db, function () use ($db, $u, $base, $ops, $msg, $efeitos, $semear) {
    // o acesso pode ter mudado entre a conferência da sessão e aqui
    $u = escUsuario($db, (int) $u['id']);
    if (!$u['ativo']) throw new EscErro('Entre de novo.', 401);
    if ($semear) {
      if ($u['papel'] === 'gestor') throw new EscErro('Sem permissão.', 403);
      if (!escVazio($db)) throw new EscErro('A escala já foi carregada. Atualize a página.', 409, ['vazio' => false]);
    } elseif (escVazio($db)) throw new EscErro('A escala ainda não foi carregada pelo RH.', 422, ['vazio' => true]);
    return escGravarDentro($db, $u, $base, $ops, $msg, $efeitos, $semear);
  });
}

/** Dia fixado pelo programa (minúsculo) ou nenhum. Só para a regra de conflito. */
function escFixado(?string $json): bool { return $json === null || $json === '"t"' || $json === '"f"'; }
/** O programa preencheu um dia que não tinha nada. Trocar t por f, ou tirar, muda a folga de alguém e aparece no histórico. */
function escAutomatico(string $tipo, ?string $de, ?string $para): bool { return $tipo === 'ajustes' && $de === null && ($para === '"t"' || $para === '"f"'); }

function escGravarDentro(PDO $db, array $u, int $base, array $ops, string $msg, array $efeitos, bool $semear): array {
  $gestor = $u['papel'] === 'gestor';
  $al = escAlcance($u);
  $meu = fn($s): bool => isset($al['*']) || isset($al[$s]);
  $antes = escPessoas($db); $depois = $antes;
  $cargos = $cargosAntes = escCargosVivos($db);
  $rev = escRev($db);

  // 1. chaves, e como ficam as pessoas depois da gravação
  $lista = [];
  foreach ($ops as $op) {
    if (!is_array($op) || !array_key_exists('v', $op)) throw new EscErro('Dados inválidos. Atualize a página.', 422);
    $c = escChave($op['k'] ?? null);
    $k = $op['k']; $v = $op['v']; $b = $op['base'] ?? $base;
    if (isset($lista[$k])) throw new EscErro('A mesma informação veio duas vezes.', 422);
    if (!is_int($b) || $b < 0) throw new EscErro('Dados inválidos. Atualize a página.', 422);
    if ($v === null && in_array($c['tipo'], ['horario', 'regras', 'empresa'], true)) throw new EscErro('Esta informação não pode ser apagada.', 422);
    if ($c['tipo'] === 'ausencias' && $v !== null) {
      if (!is_array($v) || !is_string($v['e'] ?? null) || !escIdValido($v['e'])) throw new EscErro('Escolha a pessoa.', 422);
      $c['pessoa'] = $v['e'];
    }
    if ($c['tipo'] === 'equipe') {
      $id = $c['pessoa'];
      if ($v === null) { if (isset($depois[$id])) $depois[$id]['vivo'] = false; }
      else {
        if (!is_array($v) || !is_string($v['cargo'] ?? null)) throw new EscErro('Escolha o setor da pessoa.', 422);
        $c['setor'] = $v['cargo'];
        $depois[$id] = ['vivo' => true, 'setor' => $v['cargo'], 'nome' => is_string($v['nome'] ?? null) ? $v['nome'] : '', 'rev' => $antes[$id]['rev'] ?? 0, 'rev_g' => $antes[$id]['rev_g'] ?? 0, 'ordem' => $antes[$id]['ordem'] ?? -1];
      }
    }
    $lista[$k] = ['c' => $c, 'v' => $v, 'base' => $b];
  }

  $buscar = $db->prepare('SELECT * FROM itens WHERE chave = ?');
  $linha = function ($k) use ($buscar) { $buscar->execute([(string) $k]); $r = $buscar->fetch(); $buscar->closeCursor(); return $r ?: null; };

  // setores primeiro: a pessoa nova pode ser de um setor criado junto (gestor não mexe em setores: recusado no passo 2)
  if (!$gestor) {
    $ordemCargo = 0;
    foreach ($cargos as $cg) $ordemCargo = max($ordemCargo, (int) ($cg['ordem'] ?? 0) + 1);
    foreach ($lista as $o) if ($o['c']['tipo'] === 'cargos') {
      $s = $o['c']['setor'];
      if ($o['v'] === null) { unset($cargos[$s]); continue; }
      $l = $linha('cargos/' . $s);
      $cargos[$s] = escValor($o['c'], $o['v'], $l ? json_decode((string) ($l['valor'] ?? $l['ultimo']), true) : null, [], $ordemCargo);
      $ordemCargo = max($ordemCargo, $cargos[$s]['ordem'] + 1);
    }
  }
  // pessoa nova: maior ordem do setor + 1, a mesma conta da prévia na tela. Na carga inicial vale a posição enviada
  $ordemSetor = []; $posicao = 0;
  foreach ($depois as $p) if ($p['vivo'] && $p['ordem'] >= 0) $ordemSetor[$p['setor']] = max($ordemSetor[$p['setor']] ?? 0, $p['ordem'] + 1);

  // a foto só volta com a pessoa se caiu junto com ela (a que o RH tirou antes continua fora)
  $voltaFoto = fn($id, array $l): bool => isset($antes[$id]) && !$antes[$id]['vivo'] && $depois[$id]['vivo'] && $l['valor'] === null && $l['ultimo'] !== null && (int) $l['rev'] === $antes[$id]['rev'];

  // 2. permissão, dados e conflito de cada item
  $conflitos = []; $final = []; $eu = (int) $u['id'];
  foreach ($lista as $k => $o) {
    $c = $o['c']; $v = $o['v']; $tipo = $c['tipo']; $pessoa = $c['pessoa'];
    $l = $linha($k);
    if (!$l && $v === null) continue; // nunca existiu
    $era = $l && in_array($tipo, ['equipe', 'cargos'], true) ? json_decode((string) ($l['valor'] ?? $l['ultimo']), true) : null;
    if ($gestor) {
      $negado = false; $envolvidos = [];
      switch ($tipo) {
        case 'equipe': $envolvidos = [$antes[$pessoa]['setor'] ?? null, $v !== null ? $c['setor'] : null]; break;
        case 'ajustes': case 'ausencias':
          foreach (array_unique([$pessoa, (string) ($l['pessoa'] ?? '')]) as $p) if ($p !== '') array_push($envolvidos, $antes[$p]['setor'] ?? null, $depois[$p]['setor'] ?? null);
          break;
        case 'minimo': $envolvidos = [$c['setor']]; break;
        case 'fotos':
          // foto é do RH. Só passa a que acompanha tirar a pessoa ou desfazer isso (a mesma foto de antes)
          $envolvidos = [$antes[$pessoa]['setor'] ?? null];
          if ($v === null) $negado = !isset($antes[$pessoa]) || $depois[$pessoa]['vivo'];
          else $negado = !$l || json_encode($v, ESC_JSON) !== ($l['valor'] ?? $l['ultimo']) || ($l['valor'] === null && !$voltaFoto($pessoa, $l));
          break;
        default: $negado = true;
      }
      $envolvidos = array_filter($envolvidos, fn($s) => $s !== null);
      foreach ($envolvidos as $s) if (!$meu($s)) $negado = true;
      if (!$envolvidos && in_array($tipo, ['ajustes', 'ausencias'], true)) throw new EscErro('Esta pessoa não está na equipe.', 422);
      if ($negado || !$envolvidos) {
        // era dele e o RH acabou de levar para outro setor: é conflito, não falta de permissão
        if ($pessoa !== '' && isset($antes[$pessoa]) && !$meu($antes[$pessoa]['setor']) && ($q = escMudouPorOutro($db, 'equipe/' . $pessoa, $o['base'], $u, $al))) {
          $conflitos['equipe/' . $pessoa] = $q; $conflitos[$k] = $q; continue;
        }
        throw new EscErro('Você só pode mudar a escala dos seus setores.', 403);
      }
      if ($tipo === 'equipe' && $v !== null) {
        if (isset($v['salario'])) throw new EscErro('Só o RH pode mudar salários.', 403);
        if (isset($v['gestor']) && $v['gestor'] !== ($era['gestor'] ?? false)) throw new EscErro('Só o RH pode mudar o responsável pelo setor.', 403);
      }
    }
    if ($pessoa !== '' && $tipo !== 'equipe' && $v !== null && empty($depois[$pessoa]['vivo'])) {
      if (isset($antes[$pessoa]) && ($q = escMudouPorOutro($db, 'equipe/' . $pessoa, $o['base'], $u))) { $conflitos['equipe/' . $pessoa] = $q; continue; }
      throw new EscErro('Esta pessoa não está na equipe.', 422);
    }
    if ($v !== null) {
      if ($tipo === 'cargos') $v = $cargos[$c['setor']];
      else {
        $nova = 0;
        if ($tipo === 'equipe') {
          $nova = $semear ? (isset($v['ordem']) ? escNumero($v['ordem'], 0, 1000000, 'A ordem', true) : $posicao) : ($ordemSetor[$c['setor']] ?? 0);
          $posicao = max($posicao, $nova) + 1;
        }
        $v = escValor($c, $v, is_array($era) ? $era : null, $cargos, $nova);
        if ($tipo === 'equipe') $ordemSetor[$c['setor']] = max($ordemSetor[$c['setor']] ?? 0, $v['ordem'] + 1);
      }
    }
    $novo = $v === null ? null : json_encode($v, ESC_JSON);
    if ($l && $l['valor'] === $novo) continue; // já está assim: nem conflito, nem histórico
    if ($o['base'] > $rev) $conflitos[$k] = ['quem' => null, 'quando' => null]; // a tela é de um banco que não existe mais
    elseif ($l && escRevDe($u, $l) > $o['base']) {
      $q = escMudouPorOutro($db, $k, $o['base'], $u);
      // o programa nunca passa por cima do que alguém marcou à mão depois, nem a própria pessoa em outra aba
      if (!$q && $tipo === 'ajustes' && $novo !== null && escFixado($novo) && !escFixado($l['valor'])) $q = ['quem' => $u['nome'], 'quando' => (int) $l['quando']];
      if ($q) $conflitos[$k] = $q;
    }
    $final[$k] = ['c' => $c, 'novo' => $novo, 'l' => $l];
  }
  // 3. o que vai junto: quem sai leva foto, ajustes e ausências; setor apagado leva os mínimos.
  // Se outra pessoa lançou algo disso depois da base, quem está apagando ainda não viu: é conflito
  $dep = $db->prepare("SELECT * FROM itens WHERE pessoa = ? AND tipo <> 'equipe' AND valor IS NOT NULL");
  $junto = function (array $l, ?string $novo, int $b) use (&$final, &$conflitos, $lista, $db, $u): void {
    $k = $l['chave'];
    if (isset($final[$k]) || isset($conflitos[$k])) return;
    if ($novo === null && !isset($lista[$k]) && escRevDe($u, $l) > $b && ($q = escMudouPorOutro($db, $k, $b, $u))) { $conflitos[$k] = $q; return; }
    $final[$k] = ['c' => ['tipo' => $l['tipo'], 'id' => '', 'pessoa' => $l['pessoa'], 'setor' => $l['setor']], 'novo' => $novo, 'l' => $l];
  };
  foreach ($depois as $id => $p) {
    if (!isset($antes[$id])) continue;
    if ($antes[$id]['vivo'] && !$p['vivo']) { $dep->execute([(string) $id]); foreach ($dep->fetchAll() as $l) $junto($l, null, $base); }
    elseif ($gestor && !$antes[$id]['vivo'] && $p['vivo'] && ($l = $linha('fotos/' . $id)) && $voltaFoto($id, $l)) $junto($l, $l['ultimo'], $base); // desfez a retirada
  }
  if (array_diff_key($cargosAntes, $cargos)) {
    foreach ($db->query("SELECT * FROM itens WHERE tipo = 'minimo' AND valor IS NOT NULL")->fetchAll() as $l) if (!isset($cargos[$l['setor']])) $junto($l, null, $base);
  }

  if ($conflitos) {
    $itens = [];
    foreach ($conflitos as $k => $q) {
      $l = $linha($k);
      $itens[$k] = ['v' => $l && $l['valor'] !== null && escVe($l, $al, $antes) ? escLimpar($u, $l['tipo'], json_decode($l['valor'], true)) : null, 'rev' => $l ? escRevDe($u, $l) : 0];
    }
    $q = end($conflitos);
    throw new EscErro(($q['quem'] === null ? 'A escala mudou' : ($q['quem'] === $u['nome'] ? 'Você mudou isto em outra aba' : $q['quem'] . ' mudou isto')) . ' enquanto você editava. Veja como ficou e tente de novo.',
      409, ['conflito' => true, 'itens' => (object) $itens, 'quem' => $q['quem'], 'quando' => $q['quando'], 'rev' => $rev]);
  }
  if (!$gestor) foreach ($depois as $p) if ($p['vivo'] && !isset($cargos[$p['setor']])) throw new EscErro('Ainda há pessoas neste setor. Mude-as de setor antes de apagar.', 422);

  // 4. escreve
  if ($final) {
    $rev = escRevNova($db); $agora = time();
    $auto = !$semear;
    foreach ($final as $f) if (!escAutomatico($f['c']['tipo'], $f['l']['valor'] ?? null, $f['novo'])) { $auto = false; break; }
    $db->prepare("INSERT INTO eventos (quando, quem_id, quem, tipo, auto, msg, rev) VALUES (?, ?, ?, 'escala', ?, ?, ?)")->execute([$agora, $eu, $u['nome'], (int) $auto, $msg, $rev]);
    $ev = (int) $db->lastInsertId();
    $insM = $db->prepare('INSERT INTO mudancas (evento_id, chave, de, para, pessoa, nome, setor_de, setor_para, auto) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $insI = $db->prepare('INSERT INTO itens (chave, valor, ultimo, rev, rev_g, rev_ini, quando, quem_id, tipo, pessoa, setor) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $updI = $db->prepare('UPDATE itens SET valor = ?, ultimo = ?, rev = ?, rev_g = ?, quando = ?, quem_id = ?, pessoa = ?, setor = ? WHERE chave = ?');
    foreach ($final as $k => $f) {
      $k = (string) $k; $c = $f['c']; $l = $f['l']; $novo = $f['novo']; $de = $l['valor'] ?? null;
      $pessoa = $c['pessoa'] !== '' ? (string) $c['pessoa'] : (string) ($l['pessoa'] ?? '');
      $setor = $c['setor'] !== '' ? (string) $c['setor'] : (string) ($l['setor'] ?? '');
      if ($l) $updI->execute([$novo, $novo ?? $de ?? $l['ultimo'], $rev, escIgualGestor($c['tipo'], $de, $novo) ? $l['rev_g'] : $rev, $agora, $eu, $pessoa, $setor, $k]);
      else $insI->execute([$k, $novo, $novo, $rev, $rev, $rev, $agora, $eu, $c['tipo'], $pessoa, $setor]);
      if ($semear) continue;
      $pDe = $l && $l['pessoa'] !== '' ? $l['pessoa'] : $pessoa;
      $sDe = $de === null ? '' : ($pDe !== '' ? (string) ($antes[$pDe]['setor'] ?? '') : $setor);
      $sPara = $novo === null ? '' : ($pessoa !== '' ? (string) ($depois[$pessoa]['setor'] ?? '') : $setor);
      $nome = '';
      if ($pessoa !== '') $nome = ($depois[$pessoa]['nome'] ?? '') ?: ($antes[$pessoa]['nome'] ?? '');
      elseif ($setor !== '') $nome = (string) ($cargos[$setor]['nome'] ?? $cargosAntes[$setor]['nome'] ?? $setor);
      elseif ($c['tipo'] === 'feriadosExtras') $nome = (string) (json_decode((string) ($novo ?? $de), true)['nome'] ?? '');
      if ($c['tipo'] === 'fotos') { $de = $de === null ? null : 'true'; $novo = $novo === null ? null : 'true'; } // a imagem não vai para o histórico
      $insM->execute([$ev, $k, $de, $novo, $pessoa, $nome, $sDe, $sPara, (int) escAutomatico($c['tipo'], $de, $novo)]);
    }
    if ($efeitos && !$semear) {
      $insE = $db->prepare('INSERT INTO efeitos (evento_id, pessoa, nome, setor, de, para) VALUES (?, ?, ?, ?, ?, ?)');
      // só de gente que existe e que quem gravou pode ver; o resto é ignorado
      foreach ($efeitos as [$id, $de, $para]) if (($p = $depois[$id] ?? null) && $meu($p['setor'])) $insE->execute([$ev, $id, $p['nome'], $p['setor'], $de, $para]);
    }
  }
  // devolve o que ficou gravado (com a ordem e o que mais o servidor preencheu, se a pessoa puder ver)
  $pessoas = escPessoas($db); $itens = [];
  foreach (array_keys($lista + $final) as $k) {
    $l = $linha($k);
    $itens[$k] = ['v' => $l && $l['valor'] !== null && escVe($l, $al, $pessoas) ? escLimpar($u, $l['tipo'], json_decode($l['valor'], true)) : null, 'rev' => $l ? escRevDe($u, $l) : $rev];
  }
  return ['rev' => $rev, 'itens' => (object) $itens];
}

/**
 * Última mudança do item feita por OUTRA pessoa depois de $base: ['quem', 'quando'], ou null. Com $alcance, só se era de um setor dele.
 * Para o gestor, mudança só de salário ou piso não conta: ele não vê e ela não se perde.
 */
function escMudouPorOutro(PDO $db, string $chave, int $base, array $u, ?array $alcance = null): ?array {
  static $st = null, $st2 = null, $de = null;
  if ($de !== $db) {
    $de = $db;
    $st = $db->prepare('SELECT e.quem, e.quando, m.setor_de, m.de, m.para FROM mudancas m JOIN eventos e ON e.id = m.evento_id WHERE m.chave = ? AND e.rev > ? AND e.quem_id <> ? ORDER BY e.id DESC');
    // a carga inicial não tem detalhe no histórico: vale quem carregou
    $st2 = $db->prepare("SELECT e.quem, e.quando FROM itens i JOIN eventos e ON e.rev = i.rev_ini AND e.tipo = 'escala' WHERE i.chave = ? AND i.rev_ini > ? AND e.quem_id <> ?");
  }
  $par = [$chave, $base, (int) $u['id']]; $tipo = explode('/', $chave)[0];
  $st->execute($par);
  foreach ($st->fetchAll() as $r) {
    if ($alcance !== null && !isset($alcance['*']) && !isset($alcance[$r['setor_de']])) continue;
    if ($u['papel'] === 'gestor' && escIgualGestor($tipo, $r['de'], $r['para'])) continue;
    return ['quem' => $r['quem'], 'quando' => (int) $r['quando']];
  }
  if ($alcance !== null) return null;
  $st2->execute($par);
  $r = $st2->fetchAll()[0] ?? null;
  return $r ? ['quem' => $r['quem'], 'quando' => (int) $r['quando']] : null;
}

/** Carga inicial: {chave: valor}. Só com o banco vazio. */
function escSemear(PDO $db, array $u, $itens): array {
  if ($u['papel'] === 'gestor') throw new EscErro('Sem permissão.', 403);
  if (!is_array($itens) || !$itens) throw new EscErro('Nada para carregar.', 422);
  $ops = [];
  foreach ($itens as $k => $v) if ($v !== null) $ops[] = ['k' => (string) $k, 'v' => $v, 'base' => 0];
  $r = escGravar($db, $u, 0, $ops, 'Carregou a escala inicial', null, true);
  escMarcarExiste();
  return $r;
}

// ====================== histórico ======================

const ESC_PAGINA = 50;
const ESC_MUDANCAS_MAX = 300; // por registro; "total" diz quantas foram
const ESC_NOVAS_MAX = 500;    // acima disso, o número para de subir

/**
 * Registros do histórico, do mais novo para o mais antigo, já do jeito que esta pessoa pode ver.
 * $f: antes, depois, setor, pessoa, quem, auto (true = também os automáticos), menos (não traz os desta pessoa), limite.
 */
function escEventos(PDO $db, array $u, array $f): array {
  $gestor = $u['papel'] === 'gestor';
  $al = escAlcance($u);
  $setor = $f['setor'] ?? ''; $pessoa = $f['pessoa'] ?? ''; $antes = $f['antes'] ?? 0; $limite = $f['limite'];
  if ($gestor && $setor !== '' && !isset($al[$setor])) return [];
  $cond = []; $par = [];
  foreach ([['quem', 'e.quem_id = ?'], ['menos', 'e.quem_id <> ?'], ['depois', 'e.id > ?']] as [$c, $sql]) if (($f[$c] ?? 0) > 0) { $cond[] = $sql; $par[] = $f[$c]; }
  if (empty($f['auto'])) $cond[] = 'e.auto = 0';
  if ($u['papel'] !== 'master') $cond[] = "e.tipo = 'escala'";
  $cm = []; $pm = [];
  $ids = escSetoresSql($al); $x = escMarcas(count($ids));
  if ($gestor) { $cm[] = "(m.setor_de IN ($x) OR m.setor_para IN ($x))"; $pm = array_merge($pm, $ids, $ids); }
  if ($setor !== '') { $cm[] = '(m.setor_de = ? OR m.setor_para = ?)'; array_push($pm, $setor, $setor); }
  if ($pessoa !== '') { $cm[] = 'm.pessoa = ?'; $pm[] = $pessoa; }
  $filtroM = $cm ? implode(' AND ', $cm) : '1';
  if ($cm) $cond[] = 'EXISTS (SELECT 1 FROM mudancas m WHERE m.evento_id = e.id' . (empty($f['auto']) ? ' AND m.auto = 0' : '') . " AND $filtroM)";
  $comAuto = !empty($f['auto']);
  $stM = $db->prepare('SELECT m.* FROM mudancas m WHERE m.evento_id = ?' . ($comAuto ? '' : ' AND m.auto = 0') . " AND $filtroM ORDER BY m.auto, m.id");
  $stF = $db->prepare("SELECT COUNT(*) FROM mudancas m WHERE m.evento_id = ? AND m.auto = 1 AND $filtroM");
  // a gravação inteira, sem os filtros da busca: tem algo que o gestor não pode ver? (setor de fora, empresa toda ou salário)
  $stFora = $db->prepare("SELECT EXISTS (SELECT 1 FROM mudancas WHERE evento_id = ? AND (setor_de NOT IN ($x, '') OR setor_para NOT IN ($x, '') OR (setor_de = '' AND setor_para = ''))) OR EXISTS (SELECT 1 FROM efeitos WHERE evento_id = ? AND setor NOT IN ($x))");
  $stVal = $db->prepare("SELECT chave, de, para FROM mudancas WHERE evento_id = ? AND (chave LIKE 'equipe/%' OR chave LIKE 'cargos/%')");
  $escondeu = function (int $ev) use ($stFora, $stVal, $ids): bool {
    $stFora->execute(array_merge([$ev], $ids, $ids, [$ev], $ids));
    if ($stFora->fetchColumn()) return true;
    $stVal->execute([$ev]);
    foreach ($stVal->fetchAll() as $m) {
      $campo = strpos($m['chave'], 'equipe/') === 0 ? 'salario' : 'piso';
      if ((json_decode((string) $m['de'], true)[$campo] ?? null) !== (json_decode((string) $m['para'], true)[$campo] ?? null)) return true;
    }
    return false;
  };
  // quem foi para um setor que o gestor não vê: vale o nome que ele conhecia, não o que a pessoa ganhou na mesma gravação
  $stNome = $db->prepare('SELECT de, setor_para FROM mudancas WHERE evento_id = ? AND chave = ?');
  $pessoas = $gestor ? escPessoas($db) : []; $eras = [];
  $nomeConhecido = function (array $m, $de) use ($stNome, $pessoas, $al, &$eras): string {
    $dona = (string) $m['pessoa']; $id = is_array($de) && isset($de['e']) ? (string) $de['e'] : $dona; // ausência passada para outra pessoa: a de antes
    if ($id === '') return $m['nome'];
    $c = $m['evento_id'] . '/' . $id;
    if (!array_key_exists($c, $eras)) {
      $stNome->execute([$m['evento_id'], 'equipe/' . $id]);
      $l = $stNome->fetchAll()[0] ?? null;
      $eras[$c] = $l && $l['setor_para'] !== '' && !isset($al[$l['setor_para']]) ? (json_decode((string) $l['de'], true)['nome'] ?? null) : null;
    }
    if ($eras[$c] !== null) return $eras[$c];
    if ($id === $dona) return $m['nome'];
    return isset($pessoas[$id], $al[$pessoas[$id]['setor']]) ? $pessoas[$id]['nome'] : '';
  };
  $stE = $db->prepare('SELECT pessoa, nome, setor, de, para FROM efeitos WHERE evento_id = ?' . ($gestor ? " AND setor IN ($x)" : '') . ' ORDER BY id');
  $eventos = [];
  do {
    $c = $cond; $p = $par;
    if ($antes > 0) { array_unshift($c, 'e.id < ?'); array_unshift($p, $antes); }
    $st = $db->prepare('SELECT e.* FROM eventos e' . ($c ? ' WHERE ' . implode(' AND ', $c) : '') . ' ORDER BY e.id DESC LIMIT ' . (int) $limite);
    $st->execute(array_merge($p, $cm ? $pm : []));
    $lote = $st->fetchAll();
    foreach ($lote as $e) {
      $antes = (int) $e['id'];
      $stM->execute(array_merge([$e['id']], $pm));
      $mud = []; $total = 0;
      foreach ($stM->fetchAll() as $m) {
        $tipo = explode('/', $m['chave'])[0];
        $de = $m['de'] === null ? null : json_decode($m['de'], true); $para = $m['para'] === null ? null : json_decode($m['para'], true);
        $nome = $gestor && !isset($al[$m['setor_para']]) ? $nomeConhecido($m, $de) : $m['nome'];
        if ($gestor) {
          if ($de !== null && !isset($al[$m['setor_de']])) $de = null;
          if ($para !== null && !isset($al[$m['setor_para']])) $para = null;
        }
        $de = escLimpar($u, $tipo, $de); $para = escLimpar($u, $tipo, $para);
        if ($gestor && $de === $para) continue; // só mudou o que ele não vê
        $total++;
        $s = $m['setor_para'] !== '' && (!$gestor || isset($al[$m['setor_para']])) ? $m['setor_para'] : $m['setor_de'];
        if ($gestor && $s !== '' && !isset($al[$s])) $s = '';
        if (count($mud) < ESC_MUDANCAS_MAX) $mud[] = ['k' => $m['chave'], 'de' => $de, 'para' => $para, 'nome' => $nome, 'setor' => $s] + ($m['auto'] ? ['auto' => true] : []);
      }
      $stF->execute(array_merge([$e['id']], $pm)); $fixados = (int) $stF->fetchColumn();
      if ($gestor && !$mud) continue;
      $msg = $e['msg'];
      // a frase de outra pessoa pode citar salário ou gente de outro setor: se algo foi escondido, a frase também é
      if ($gestor && (int) $e['quem_id'] !== (int) $u['id'] && $escondeu((int) $e['id'])) $msg = 'Mudou dados do seu setor';
      $stE->execute(array_merge([$e['id']], $gestor ? $ids : []));
      $ef = array_map(fn($r) => ['id' => $r['pessoa'], 'nome' => $r['nome'], 'setor' => $r['setor'], 'de' => $r['de'], 'para' => $r['para']], $stE->fetchAll());
      $eventos[] = ['id' => (int) $e['id'], 'quando' => (int) $e['quando'], 'quem' => $e['quem'], 'quemId' => (int) $e['quem_id'], 'tipo' => $e['tipo'], 'auto' => (bool) $e['auto'], 'msg' => $msg,
        'mudancas' => $mud, 'total' => $total, 'fixados' => $fixados, 'efeitos' => $ef, 'efeitosInformados' => (bool) $ef];
      if (count($eventos) >= $limite) return $eventos;
    }
  } while (count($lote) === $limite);
  return $eventos;
}

function escHistorico(PDO $db, array $u, array $g): array {
  $txt = fn(string $c): string => is_string($g[$c] ?? null) ? $g[$c] : '';
  $ev = escEventos($db, $u, ['antes' => max(0, (int) $txt('antes')), 'setor' => $txt('setor'), 'pessoa' => $txt('pessoa'), 'quem' => max(0, (int) $txt('quem')), 'auto' => $txt('auto') === '1', 'limite' => ESC_PAGINA + 1]);
  $r = ['eventos' => array_slice($ev, 0, ESC_PAGINA), 'mais' => count($ev) > ESC_PAGINA];
  // para o filtro "quem mudou" (o gestor não recebe a lista de contas)
  if ($u['papel'] !== 'gestor') $r['autores'] = array_map(fn($a) => ['id' => (int) $a['id'], 'nome' => $a['nome']], $db->query('SELECT id, nome FROM usuarios ORDER BY nome_busca')->fetchAll());
  return $r;
}

/** Quantos registros de OUTRAS pessoas chegaram depois da última visita, dentro do que esta pessoa pode ver. */
function escNovas(PDO $db, array $u): array {
  $por = []; $total = 0;
  foreach (escEventos($db, $u, ['depois' => (int) $u['visto'], 'menos' => (int) $u['id'], 'limite' => ESC_NOVAS_MAX]) as $e) {
    if ($e['tipo'] !== 'escala') continue;
    $total++;
    $por[$e['quemId']] = ['nome' => $e['quem'], 'n' => ($por[$e['quemId']]['n'] ?? 0) + 1];
  }
  $por = array_values($por);
  usort($por, fn($a, $b) => $b['n'] <=> $a['n'] ?: strcmp($a['nome'], $b['nome']));
  return ['total' => $total, 'porPessoa' => $por];
}

/** Marca o histórico como visto até o registro $id (nunca volta para trás). */
function escMarcarVisto(PDO $db, array $u, $id): array {
  if (!is_int($id) || $id < 0) throw new EscErro('Dados inválidos.', 422);
  $db->prepare('UPDATE usuarios SET visto = MAX(visto, MIN(?, (SELECT COALESCE(MAX(id), 0) FROM eventos))), visto_em = ? WHERE id = ?')->execute([$id, time(), $u['id']]);
  $u = escUsuario($db, (int) $u['id']);
  return escVisto($db, $u);
}
function escVisto(PDO $db, array $u): array { return ['visto' => (int) $u['visto'], 'vistoEm' => (int) $u['visto_em'] ?: null, 'novas' => escNovas($db, $u)]; }

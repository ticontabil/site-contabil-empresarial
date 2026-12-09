<?php
/**
 * Acessos do site ao vivo, para a aba "Ao vivo" do Painel de Marketing (programa da equipe).
 * Só leitura. Exige o mesmo login do /painel (cookie ce_painel, válido por 30 dias).
 * GET ?desde=<id> → eventos com id maior que esse (no máximo 200) + resumo do dia.
 * Não devolve o código do visitante nem nada que identifique a pessoa.
 */
declare(strict_types=1);
require __DIR__ . '/_comum.php';

header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
// sem cabeçalhos CORS: outros sites não conseguem ler esta resposta pelo navegador

// ---- mesmo login do /painel (ver painel.php) ----
function aoVivoConfig(): array {
  $raiz = dirname(__DIR__);
  foreach ([$raiz . '/painel-config.php', $raiz . '/apresentacao-portao-config.php'] as $a) {
    if (is_file($a)) { $c = include $a; if (is_array($c) && strlen((string) ($c['sal'] ?? '')) >= 16 && preg_match('/^[a-f0-9]{64}$/', (string) ($c['hash'] ?? ''))) return $c; }
  }
  return [];
}
function aoVivoLogado(array $c): bool {
  if (!$c || !preg_match('/^(\d{10})\.([a-f0-9]{64})$/', (string) ($_COOKIE['ce_painel'] ?? ''), $m)) return false;
  return (int) $m[1] > time() && hash_equals(hash_hmac('sha256', 'painel|' . (int) $m[1], salServidor() . $c['hash']), $m[2]);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') { responderJson(['ok' => false], 405); exit; }
if (!aoVivoLogado(aoVivoConfig())) { responderJson(['ok' => false, 'erro' => 'login'], 401); exit; }

try {
  $db = banco();
  $agora = time();
  $br = agoraBrasilia();
  $hoje = $br->format('Y-m-d');
  $ontem = (clone $br)->modify('-1 day')->format('Y-m-d');
  $um = function (string $sql, array $p = []) use ($db) { $q = $db->prepare($sql); $q->execute($p); return $q->fetchColumn(); };
  $lista = function (string $sql, array $p = []) use ($db) { $q = $db->prepare($sql); $q->execute($p); return $q->fetchAll(PDO::FETCH_ASSOC); };

  // eventos novos (na primeira chamada, os 20 últimos)
  $desde = max(0, (int) ($_GET['desde'] ?? 0));
  $cols = 'id, ts, tipo, pagina, origem, anuncio, aparelho, rotulo, cidade, uf';
  $eventos = $desde > 0
    ? $lista("SELECT $cols FROM eventos WHERE id > ? AND tipo IN ('visita','whatsapp','candidatura') ORDER BY id LIMIT 200", [$desde])
    : array_reverse($lista("SELECT $cols FROM eventos WHERE tipo IN ('visita','whatsapp','candidatura') ORDER BY id DESC LIMIT 20"));
  foreach ($eventos as &$e) { $e['id'] = (int) $e['id']; $e['ts'] = (int) $e['ts']; }
  unset($e);
  $ultimoId = (int) ($um('SELECT MAX(id) FROM eventos') ?: 0);

  // visitas por minuto na última hora (índice 59 = minuto atual)
  $porMinuto = array_fill(0, 60, 0);
  $minAtual = intdiv($agora, 60);
  foreach ($lista("SELECT ts / 60 m, COUNT(*) c FROM eventos WHERE tipo='visita' AND ts > ? GROUP BY m", [($minAtual - 59) * 60 - 1]) as $r) {
    $i = 59 - ($minAtual - (int) $r['m']);
    if ($i >= 0 && $i < 60) $porMinuto[$i] = (int) $r['c'];
  }

  $origemSql = "CASE WHEN anuncio='google' THEN 'Anúncio Google' WHEN anuncio='meta' THEN 'Anúncio Meta' WHEN origem LIKE '%google.%' THEN 'Google' WHEN origem LIKE '%instagram%' THEN 'Instagram' WHEN origem LIKE '%facebook%' THEN 'Facebook' WHEN origem LIKE '%linkedin%' THEN 'LinkedIn' WHEN origem='direto' THEN 'Direto' ELSE origem END";

  responderJson([
    'ok' => true,
    'agora' => $agora,
    'ultimoId' => $ultimoId,
    'eventos' => $eventos,
    'ativos' => (int) $um("SELECT COUNT(DISTINCT visitante) FROM eventos WHERE ts > ?", [$agora - 300]),
    'hoje' => [
      'visitas' => (int) $um("SELECT COUNT(*) FROM eventos WHERE tipo='visita' AND dia = ?", [$hoje]),
      'visitantes' => (int) $um("SELECT COUNT(DISTINCT visitante) FROM eventos WHERE tipo='visita' AND dia = ?", [$hoje]),
      'whatsapp' => (int) $um("SELECT COUNT(*) FROM eventos WHERE tipo='whatsapp' AND dia = ?", [$hoje]),
    ],
    // ontem até o mesmo horário de agora, para comparar de forma justa
    'ontem' => [
      'visitas' => (int) $um("SELECT COUNT(*) FROM eventos WHERE tipo='visita' AND dia = ? AND ts <= ?", [$ontem, $agora - 86400]),
      'whatsapp' => (int) $um("SELECT COUNT(*) FROM eventos WHERE tipo='whatsapp' AND dia = ? AND ts <= ?", [$ontem, $agora - 86400]),
    ],
    'porMinuto' => $porMinuto,
    'paginas' => array_map(fn($r) => ['nome' => $r['n'], 'n' => (int) $r['c']], $lista("SELECT pagina n, COUNT(*) c FROM eventos WHERE tipo='visita' AND dia = ? GROUP BY pagina ORDER BY c DESC LIMIT 6", [$hoje])),
    'origens' => array_map(fn($r) => ['nome' => $r['n'], 'n' => (int) $r['c']], $lista("SELECT $origemSql n, COUNT(*) c FROM eventos WHERE tipo='visita' AND dia = ? GROUP BY n ORDER BY c DESC LIMIT 6", [$hoje])),
    'aparelhos' => array_column(array_map(fn($r) => ['n' => $r['n'], 'c' => (int) $r['c']], $lista("SELECT aparelho n, COUNT(*) c FROM eventos WHERE tipo='visita' AND dia = ? GROUP BY aparelho", [$hoje])), 'c', 'n'),
  ]);
} catch (Throwable $e) {
  responderJson(['ok' => false, 'erro' => 'servidor'], 500);
}

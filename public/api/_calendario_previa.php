<?php
/**
 * Prévia de link do calendário (/calendario): dado um link de referência (YouTube, TikTok, Instagram, Canva, Drive…),
 * devolve título e imagem de capa para mostrar o cartão com degradê. Só funciona para quem entrou com senha.
 *
 * Segurança (o servidor busca a página, então não pode ser usado para espiar a rede interna):
 *  - só http/https, sem usuário e senha, só portas 80 e 443, host com ponto (nada de "localhost");
 *  - o endereço é resolvido aqui e TODOS os IPs precisam ser públicos; a conexão fixa esse IP (sem trocar no meio);
 *  - redirecionamentos são seguidos à mão (até 3) e cada um passa pelas mesmas regras;
 *  - tempo máximo de 6 s e leitura de no máximo 256 KB.
 * Compatível com PHP 7.4.
 */
declare(strict_types=1);

/** IP de internet de verdade? (recusa rede interna, loopback, link-local, reservados) */
function calIpPublico(string $ip): bool {
  return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
}

/** valida o link; devolve as partes ou null */
function calPreviaUrl(string $u): ?array {
  $u = trim($u);
  if ($u === '' || strlen($u) > 500 || preg_match('/[\s<>"\x00-\x1f]/', $u)) return null;
  $p = parse_url($u);
  if (!is_array($p) || !isset($p['scheme'], $p['host'])) return null;
  $esq = strtolower((string) $p['scheme']);
  if ($esq !== 'http' && $esq !== 'https') return null;
  if (isset($p['user']) || isset($p['pass'])) return null;
  if (isset($p['port']) && !in_array((int) $p['port'], [80, 443], true)) return null;
  $host = strtolower(rtrim((string) $p['host'], '.'));
  if (filter_var($host, FILTER_VALIDATE_IP)) {
    if (!calIpPublico($host)) return null;
  } elseif (!preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $host)) {
    return null;
  }
  return ['url' => $u, 'host' => $host, 'esquema' => $esq, 'caminho' => (string) ($p['path'] ?? '/')];
}

/** resolve o host para um IPv4 público (todos os endereços do nome precisam ser públicos) */
function calPreviaResolver(string $host): ?string {
  if (filter_var($host, FILTER_VALIDATE_IP)) return calIpPublico($host) ? $host : null;
  $ips = @gethostbynamel($host);
  if (!$ips) return null;
  foreach ($ips as $ip) if (!calIpPublico($ip)) return null;
  return $ips[0];
}

/** junta um endereço relativo ao endereço da página */
function calPreviaAbsoluto(string $ref, string $base): string {
  $ref = trim($ref);
  if ($ref === '') return '';
  if (preg_match('#^https?://#i', $ref)) return $ref;
  $b = parse_url($base);
  if (!is_array($b) || !isset($b['scheme'], $b['host'])) return '';
  if (strpos($ref, '//') === 0) return $b['scheme'] . ':' . $ref;
  $raiz = $b['scheme'] . '://' . $b['host'];
  if ($ref[0] === '/') return $raiz . $ref;
  $dir = preg_replace('#/[^/]*$#', '/', (string) ($b['path'] ?? '/'));
  return $raiz . $dir . $ref;
}

/** uma busca HTTP segura; devolve ['corpo'=>..., 'url'=>endereço final] ou null */
function calPreviaGet(string $url, int $max = 262144): ?array {
  if (!function_exists('curl_init')) return null;
  for ($salto = 0; $salto < 4; $salto++) {
    $q = calPreviaUrl($url);
    if ($q === null) return null;
    $ip = calPreviaResolver($q['host']);
    if ($ip === null) return null;
    $porta = $q['esquema'] === 'https' ? 443 : 80;
    $corpo = ''; $local = '';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
      CURLOPT_RESOLVE => [$q['host'] . ':' . $porta . ':' . $ip],
      CURLOPT_FOLLOWLOCATION => false,
      CURLOPT_TIMEOUT => 6,
      CURLOPT_CONNECTTIMEOUT => 4,
      CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
      CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; PreviaCalendario/1.0)',
      CURLOPT_ENCODING => '',
      CURLOPT_HTTPHEADER => ['Accept: text/html,application/json;q=0.9,*/*;q=0.5', 'Accept-Language: pt-BR,pt;q=0.9,en;q=0.5'],
      CURLOPT_WRITEFUNCTION => function ($c, $d) use (&$corpo, $max) { $corpo .= $d; return strlen($corpo) > $max ? 0 : strlen($d); },
      CURLOPT_HEADERFUNCTION => function ($c, $linha) use (&$local) {
        if (stripos($linha, 'location:') === 0) $local = trim(substr($linha, 9));
        return strlen($linha);
      },
    ]);
    curl_exec($ch);
    $cod = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if ($cod >= 300 && $cod < 400 && $local !== '') { $url = calPreviaAbsoluto($local, $url); if ($url === '') return null; continue; }
    if ($cod < 200 || $cod >= 300 || $corpo === '') return null;
    return ['corpo' => $corpo, 'url' => $url];
  }
  return null;
}

function calPreviaTexto(string $t, int $max = 160): string {
  if (!mb_check_encoding($t, 'UTF-8')) $t = mb_convert_encoding($t, 'UTF-8', 'ISO-8859-1');
  $t = strip_tags(html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
  $t = trim((string) preg_replace('/[\s\x00-\x1f]+/u', ' ', $t));
  return mb_strlen($t) > $max ? rtrim(mb_substr($t, 0, $max - 1)) . '…' : $t;
}

/** lê título e imagem das etiquetas <meta> (Open Graph e Twitter) de uma página */
function calPreviaMeta(string $html, string $base): array {
  $m = [];
  if (preg_match_all('/<meta\s[^>]*>/i', $html, $tags)) {
    foreach ($tags[0] as $tag) {
      if (!preg_match_all('/([a-zA-Z:_-]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/', $tag, $at, PREG_SET_ORDER)) continue;
      $a = [];
      foreach ($at as $x) $a[strtolower($x[1])] = $x[2] !== '' ? $x[2] : ($x[3] ?? '');
      $chave = strtolower($a['property'] ?? $a['name'] ?? '');
      if ($chave !== '' && isset($a['content']) && !isset($m[$chave])) $m[$chave] = $a['content'];
    }
  }
  $titulo = $m['og:title'] ?? $m['twitter:title'] ?? '';
  if ($titulo === '' && preg_match('#<title[^>]*>(.*?)</title>#is', $html, $t)) $titulo = $t[1];
  $img = $m['og:image'] ?? $m['og:image:url'] ?? $m['twitter:image'] ?? '';
  $img = $img !== '' ? calPreviaAbsoluto(html_entity_decode($img, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $base) : '';
  if (!preg_match('#^https://#i', $img) || strlen($img) > 600 || preg_match('/[\s<>"\x00-\x1f]/', $img)) $img = '';
  return ['titulo' => calPreviaTexto($titulo), 'imagem' => $img];
}

/** código de vídeo do YouTube (watch, youtu.be, shorts, embed, live) ou null */
function calYoutubeId(string $u): ?string {
  $p = parse_url($u);
  if (!is_array($p) || empty($p['host'])) return null;
  $host = strtolower(preg_replace('/^(www|m|music)\./', '', (string) $p['host']));
  $cam = (string) ($p['path'] ?? '');
  if ($host === 'youtu.be' && preg_match('#^/([A-Za-z0-9_-]{11})#', $cam, $x)) return $x[1];
  if ($host === 'youtube.com' || $host === 'youtube-nocookie.com') {
    if (preg_match('#^/(?:shorts|embed|live|v)/([A-Za-z0-9_-]{11})#', $cam, $x)) return $x[1];
    parse_str((string) ($p['query'] ?? ''), $q);
    if (isset($q['v']) && is_string($q['v']) && preg_match('/^[A-Za-z0-9_-]{11}$/', $q['v'])) return $q['v'];
  }
  return null;
}

/** nome amigável do site do link */
function calPreviaSite(string $host): string {
  $h = preg_replace('/^(www|m)\./', '', $host);
  $mapa = ['youtube.com' => 'YouTube', 'youtu.be' => 'YouTube', 'tiktok.com' => 'TikTok', 'instagram.com' => 'Instagram', 'linkedin.com' => 'LinkedIn',
    'canva.com' => 'Canva', 'drive.google.com' => 'Google Drive', 'docs.google.com' => 'Google Docs', 'facebook.com' => 'Facebook', 'x.com' => 'X', 'twitter.com' => 'X',
    'pinterest.com' => 'Pinterest', 'vimeo.com' => 'Vimeo', 'figma.com' => 'Figma'];
  foreach ($mapa as $d => $nome) if ($h === $d || substr($h, -strlen($d) - 1) === '.' . $d) return $nome;
  return $h;
}

/** prévia de um link: ['url','site','titulo','imagem','video'] ou null se o link não for aceito */
function calPreviaBuscar(string $u): ?array {
  $q = calPreviaUrl($u);
  if ($q === null) return null;
  $site = calPreviaSite($q['host']);
  $r = ['url' => $q['url'], 'site' => $site, 'titulo' => '', 'imagem' => '', 'video' => false];
  $yt = calYoutubeId($q['url']);
  if ($yt !== null) {
    $r['video'] = true;
    $r['imagem'] = 'https://i.ytimg.com/vi/' . $yt . '/hqdefault.jpg';
    $j = calPreviaGet('https://www.youtube.com/oembed?format=json&url=' . rawurlencode('https://www.youtube.com/watch?v=' . $yt), 65536);
    $d = $j ? json_decode($j['corpo'], true) : null;
    if (is_array($d) && isset($d['title'])) $r['titulo'] = calPreviaTexto((string) $d['title']);
    return $r;
  }
  if ($site === 'TikTok') {
    $r['video'] = true;
    $j = calPreviaGet('https://www.tiktok.com/oembed?url=' . rawurlencode($q['url']), 65536);
    $d = $j ? json_decode($j['corpo'], true) : null;
    if (is_array($d)) {
      if (isset($d['title'])) $r['titulo'] = calPreviaTexto((string) $d['title']);
      if (isset($d['thumbnail_url']) && preg_match('#^https://[^\s<>"]{1,600}$#', (string) $d['thumbnail_url'])) $r['imagem'] = (string) $d['thumbnail_url'];
      if ($r['titulo'] !== '' || $r['imagem'] !== '') return $r;
    }
  }
  $pg = calPreviaGet($q['url']);
  if ($pg !== null) {
    $meta = calPreviaMeta($pg['corpo'], $pg['url']);
    $r['titulo'] = $meta['titulo'];
    $r['imagem'] = $meta['imagem'];
    if (preg_match('#<meta[^>]+property=["\']og:type["\'][^>]+content=["\']video#i', $pg['corpo'])) $r['video'] = true;
  }
  return $r;
}

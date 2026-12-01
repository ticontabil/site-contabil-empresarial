<?php
/**
 * Texto completo de uma notícia, SÓ das fontes que autorizam reproduzir (decisão de 01/12/2026; licenças conferidas nesse dia):
 *  - Receita Federal e Ministério da Fazenda (gov.br): Creative Commons Atribuição-SemDerivações 3.0 → texto sem alterações, com crédito e licença;
 *  - Agência Brasil (EBC): termos de uso do portal, "Reprodução autorizada mediante indicação da fonte";
 *  - Agência Senado: "Reprodução autorizada mediante citação da Agência Senado";
 *  - Agência Câmara: "A reprodução das notícias é autorizada desde que contenha a assinatura 'Agência Câmara'";
 *  - CFC: "A reprodução deste material é permitida desde que a fonte seja citada" (conferido em cada matéria).
 * Portal Contábeis e Jornal Contábil não autorizam: continuam só com título, resumo e link.
 *
 * GET ?id=<id da notícia em noticias.json> → { ok, html, fonte, licenca, licencaLink }
 * Busca a matéria UMA vez e guarda em <dados>/noticias-texto/<id>.json. O HTML sai limpo: só parágrafos, títulos,
 * listas, destaques, citações, tabelas, links e fotos da própria matéria (sem scripts, estilos ou formulários).
 */
declare(strict_types=1);
require __DIR__ . '/_comum.php';

const COMPLETAS = [
  'receita' => ['host' => 'www.gov.br', 'xpath' => '//*[@id="parent-fieldname-text"]',
    'licenca' => 'Conteúdo da Receita Federal publicado sob a licença Creative Commons Atribuição-SemDerivações 3.0, reproduzido sem alterações.',
    'licencaLink' => 'https://creativecommons.org/licenses/by-nd/3.0/deed.pt_BR'],
  'fazenda' => ['host' => 'www.gov.br', 'xpath' => '//*[@id="parent-fieldname-text"]',
    'licenca' => 'Conteúdo do Ministério da Fazenda publicado sob a licença Creative Commons Atribuição-SemDerivações 3.0, reproduzido sem alterações.',
    'licencaLink' => 'https://creativecommons.org/licenses/by-nd/3.0/deed.pt_BR'],
  'agenciabrasil' => ['host' => 'agenciabrasil.ebc.com.br', 'xpath' => '//*[contains(concat(" ", normalize-space(@class), " "), " conteudo-noticia ")]',
    'licenca' => 'Fonte: Agência Brasil (EBC). Reprodução autorizada mediante indicação da fonte.', 'licencaLink' => ''],
  'senado' => ['host' => 'www12.senado.leg.br', 'xpath' => '//*[@id="textoMateria"]',
    'licenca' => 'Fonte: Agência Senado. Reprodução autorizada mediante citação da Agência Senado.', 'licencaLink' => ''],
  'camara' => ['host' => 'www.camara.leg.br', 'xpath' => '//*[contains(concat(" ", normalize-space(@class), " "), " materia__corpo ")]',
    'licenca' => 'Fonte: Agência Câmara Notícias. Reprodução autorizada desde que contenha a assinatura "Agência Câmara".', 'licencaLink' => ''],
  'cfc' => ['host' => 'cfc.org.br', 'xpath' => '//*[contains(concat(" ", normalize-space(@class), " "), " post_content ")]',
    'exige' => '/reprodu[çc][ãa]o deste material [ée] permitida/iu',
    'licenca' => 'Fonte: Conselho Federal de Contabilidade (CFC). Reprodução permitida desde que a fonte seja citada.', 'licencaLink' => ''],
];

function falhar(string $motivo, int $status = 200): void { responderJson(['ok' => false, 'motivo' => $motivo], $status, 300); exit; }

function baixarPagina(string $url): ?string {
  $ua = 'ContabilEmpresarialNoticias/1.0 (+https://contabilempresarial.com.br/noticias)';
  if (function_exists('curl_init')) {
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
      CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 12, CURLOPT_USERAGENT => $ua, CURLOPT_ENCODING => '']);
    $r = curl_exec($c);
    $ok = $r !== false && curl_getinfo($c, CURLINFO_HTTP_CODE) < 400;
    curl_close($c);
    return $ok ? (string) $r : null;
  }
  $r = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 12, 'user_agent' => $ua, 'follow_location' => 1]]));
  return $r === false ? null : $r;
}

/** Endereço absoluto e só https (links e fotos da matéria). */
function absoluto(string $u, string $base): string {
  $u = trim(html_entity_decode($u, ENT_QUOTES, 'UTF-8'));
  if ($u === '' || preg_match('#^(javascript|data|mailto|tel):#i', $u)) return preg_match('#^mailto:#i', $u) ? $u : '';
  if (strpos($u, '//') === 0) $u = 'https:' . $u;
  elseif ($u[0] === '/') { $p = parse_url($base); $u = 'https://' . $p['host'] . $u; }
  elseif (!preg_match('#^https?://#i', $u)) $u = rtrim(dirname($base), '/') . '/' . $u;
  $u = preg_replace('#^http://#i', 'https://', $u);
  return preg_match('#^https://[^\s"\x27<>]+$#i', $u) ? $u : '';
}

/** Copia só o que é texto da matéria, com um conjunto pequeno de marcações permitidas. */
function limpar(DOMNode $no, string $base): string {
  static $manter = ['p' => 'p', 'h1' => 'h2', 'h2' => 'h2', 'h3' => 'h3', 'h4' => 'h4', 'h5' => 'h4', 'ul' => 'ul', 'ol' => 'ol', 'li' => 'li',
    'strong' => 'strong', 'b' => 'strong', 'em' => 'em', 'i' => 'em', 'u' => 'u', 'blockquote' => 'blockquote', 'br' => 'br', 'sup' => 'sup', 'sub' => 'sub',
    'table' => 'table', 'thead' => 'thead', 'tbody' => 'tbody', 'tr' => 'tr', 'td' => 'td', 'th' => 'th', 'figure' => 'figure', 'figcaption' => 'figcaption'];
  static $fora = ['script', 'style', 'noscript', 'iframe', 'form', 'input', 'button', 'select', 'textarea', 'svg', 'video', 'audio', 'object', 'embed', 'nav', 'aside', 'header', 'footer', 'link', 'meta'];
  $h = '';
  foreach ($no->childNodes as $f) {
    if ($f instanceof DOMText) { $h .= htmlspecialchars($f->nodeValue, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); continue; }
    if (!$f instanceof DOMElement) continue;
    $tag = strtolower($f->tagName);
    if (in_array($tag, $fora, true)) continue;
    $cls = ' ' . strtolower($f->getAttribute('class') . ' ' . $f->getAttribute('id')) . ' ';
    // blocos de compartilhar, "leia também", áudio para ouvir, publicidade
    if (preg_match('/(share|social|compartilh|tts|audio|leia-tambem|relacionad|related|newsletter|publicidade|banner|heateor|sharedaddy|g-plusone|fb-like)/', $cls)) continue;
    if ($tag === 'img') {
      $src = absoluto($f->getAttribute('data-src') ?: $f->getAttribute('src'), $base);
      // fora: ícones, logos e contadores de acesso (ex.: ebc.png?id=… da Agência Brasil)
      if ($src === '' || preg_match('/(\.svg|\.gif|pixel|spacer|logo|icon|1x1|\/ebc\.(png|gif)(\?|$))/i', $src)) continue;
      $alt = htmlspecialchars($f->getAttribute('alt'), ENT_QUOTES, 'UTF-8');
      $h .= '<img src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '" alt="' . $alt . '" loading="lazy" decoding="async" referrerpolicy="no-referrer">';
      continue;
    }
    $dentro = limpar($f, $base);
    if ($tag === 'a') {
      $href = absoluto($f->getAttribute('href'), $base);
      $h .= $href !== '' && trim(strip_tags($dentro)) !== '' ? '<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener nofollow">' . $dentro . '</a>' : $dentro;
      continue;
    }
    if (!isset($manter[$tag])) { $h .= $dentro; continue; } // div, span, section...: fica só o conteúdo
    $t = $manter[$tag];
    if ($t === 'br') { $h .= '<br>'; continue; }
    if (trim(strip_tags($dentro, '<img>')) === '' && strpos($dentro, '<img') === false) continue; // vazio
    $h .= "<$t>$dentro</$t>";
  }
  return $h;
}

try {
  $id = (string) ($_GET['id'] ?? '');
  if (!preg_match('/^[a-f0-9]{12}$/', $id)) falhar('id', 400);

  $pasta = pastaDados() . '/noticias-texto';
  if (!is_dir($pasta)) @mkdir($pasta, 0750, true);
  $arq = "$pasta/$id.json";
  if (is_file($arq)) {
    $c = json_decode((string) file_get_contents($arq), true);
    // texto guardado vale para sempre; falha de busca tenta de novo depois de 1 hora
    if (!empty($c['ok']) || (time() - filemtime($arq)) < 3600) { responderJson($c, 200, !empty($c['ok']) ? 86400 : 300); exit; }
  }

  $cache = json_decode((string) @file_get_contents(pastaDados() . '/noticias.json'), true);
  $n = null;
  foreach ($cache['itens'] ?? [] as $it) if (($it['id'] ?? '') === $id) { $n = $it; break; }
  if (!$n) falhar('nao-encontrada');
  $regra = COMPLETAS[$n['fonteId'] ?? ''] ?? null;
  if (!$regra) falhar('fonte-sem-autorizacao');
  if (strtolower((string) parse_url($n['link'], PHP_URL_HOST)) !== $regra['host']) falhar('fonte-sem-autorizacao');

  $guardar = function (array $r) use ($arq) { file_put_contents($arq, json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX); responderJson($r, 200, !empty($r['ok']) ? 86400 : 300); exit; };
  $pag = baixarPagina($n['link']);
  if ($pag === null || !class_exists('DOMDocument')) $guardar(['ok' => false, 'motivo' => 'busca']);
  if (!empty($regra['exige']) && !preg_match($regra['exige'], $pag)) $guardar(['ok' => false, 'motivo' => 'fonte-sem-autorizacao']);

  $doc = new DOMDocument();
  libxml_use_internal_errors(true);
  $doc->loadHTML('<?xml encoding="UTF-8">' . $pag, LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_NONET);
  libxml_clear_errors();
  $alvo = (new DOMXPath($doc))->query($regra['xpath'])->item(0);
  if (!$alvo) $guardar(['ok' => false, 'motivo' => 'formato']);

  $html = limpar($alvo, $n['link']);
  // tira a linha de autorização da própria fonte: a página mostra o crédito e a licença logo abaixo
  $html = preg_replace('#<p>(?:(?!</p>).)*reprodu[çc][ãa]o (das not[íi]cias|deste material|autorizada)(?:(?!</p>).)*</p>#isu', '', $html);
  $html = preg_replace('#(\s*<br>\s*)+(</p>)#', '$2', $html);
  $texto = trim(preg_replace('/\s+/u', ' ', strip_tags($html)));
  if (mb_strlen($texto) < 300) $guardar(['ok' => false, 'motivo' => 'curta']); // não achou o corpo (áudio, vídeo, página diferente)

  $guardar(['ok' => true, 'html' => $html, 'fonte' => $n['fonte'], 'link' => $n['link'], 'licenca' => $regra['licenca'], 'licencaLink' => $regra['licencaLink'], 'buscado' => gmdate('c')]);
} catch (Throwable $e) {
  falhar('indisponivel', 503);
}

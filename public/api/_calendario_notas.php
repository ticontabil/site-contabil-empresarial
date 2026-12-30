<?php
/**
 * Notas do calendário (aba "Notas"): cada pessoa (Hiago ou Yasmin) vê, cria, edita e apaga SÓ as suas.
 * O texto vem de um editor no navegador (HTML) e é limpo aqui, com lista de tags permitidas, antes de gravar.
 * Nota de outra pessoa responde 404, como se não existisse. Apagar só marca a linha (apagado = 1).
 * Salvar com "versao" confere se a nota mudou em outro aparelho desde que foi aberta (409); sem "versao", grava direto.
 */
declare(strict_types=1);

const NOTA_CORES = ['padrao', 'amarelo', 'laranja', 'verde', 'azul', 'rosa', 'roxo'];
const NOTA_TITULO_MAX = 120;
const NOTA_CORPO_MAX = 100000;
const NOTA_PREVIA_MAX = 160;
/** tags que ficam; as outras viram só o texto (as perigosas somem com o conteúdo) */
const NOTA_TAGS = ['p', 'div', 'br', 'b', 'strong', 'i', 'em', 'u', 's', 'strike', 'h2', 'h3', 'ul', 'ol', 'li', 'span'];
const NOTA_TAGS_SOME = ['script', 'style', 'iframe', 'object', 'embed', 'img', 'svg', 'math', 'form', 'input', 'button', 'textarea', 'select', 'head', 'title', 'meta', 'link', 'base', 'noscript', 'template', 'video', 'audio', 'canvas', 'frame', 'frameset'];

/** Só cor em hexadecimal ou rgb()/rgba(); qualquer outra coisa é descartada. */
function notaCorValida(string $v): bool {
  return (bool) preg_match('/^(#[0-9a-fA-F]{3,8}|rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*(,\s*(0|1|0?\.\d+)\s*)?\))$/', $v);
}

function notaLimparEstilo(string $css): string {
  $ok = [];
  foreach (explode(';', $css) as $d) {
    $p = explode(':', $d, 2);
    if (count($p) !== 2) continue;
    $nome = strtolower(trim($p[0])); $valor = trim($p[1]);
    if (($nome === 'color' || $nome === 'background-color') && notaCorValida($valor)) $ok[] = $nome . ':' . $valor;
  }
  return implode(';', $ok);
}

function notaLimparNo(DOMNode $pai): void {
  foreach (iterator_to_array($pai->childNodes) as $no) {
    if ($no instanceof DOMElement) {
      $tag = strtolower($no->tagName);
      if (in_array($tag, NOTA_TAGS_SOME, true)) { $pai->removeChild($no); continue; }
      notaLimparNo($no);
      if (!in_array($tag, NOTA_TAGS, true)) {
        while ($no->firstChild) $pai->insertBefore($no->firstChild, $no);
        $pai->removeChild($no);
        continue;
      }
      foreach (iterator_to_array($no->attributes) as $a) {
        $nome = strtolower($a->name); $valor = $a->value; $ficou = null;
        if ($tag === 'span' && $nome === 'style') { $c = notaLimparEstilo($valor); if ($c !== '') $ficou = $c; }
        elseif ($tag === 'ul' && $nome === 'class' && in_array('tarefas', preg_split('/\s+/', trim($valor)) ?: [], true)) $ficou = 'tarefas';
        elseif ($tag === 'li' && $nome === 'data-ok' && ($valor === '0' || $valor === '1')) $ficou = $valor;
        $no->removeAttribute($a->name);
        if ($ficou !== null) $no->setAttribute($nome, $ficou);
      }
    } elseif (!($no instanceof DOMText)) {
      $pai->removeChild($no); // comentário, instrução etc.
    }
  }
}

/** Devolve o HTML só com o que é permitido. */
function notaLimpar(string $html): string {
  if (trim($html) === '') return '';
  $dom = new DOMDocument();
  $antes = libxml_use_internal_errors(true);
  $dom->loadHTML('<?xml encoding="utf-8" ?><body>' . $html . '</body>', LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_HTML_NODEFDTD);
  libxml_clear_errors(); libxml_use_internal_errors($antes);
  $corpo = $dom->getElementsByTagName('body')->item(0);
  if (!$corpo) return '';
  notaLimparNo($corpo);
  $saida = '';
  foreach ($corpo->childNodes as $filho) $saida .= $dom->saveHTML($filho);
  return $saida;
}

/** Texto puro do começo da nota, para o card. */
function notaPrevia(string $html): string {
  $t = preg_replace('/<\/?(p|div|h2|h3|li|ul|ol)\b[^>]*>|<br\s*\/?>/i', ' ', $html) ?? $html;
  $t = html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8');
  $t = trim(preg_replace('/\s+/u', ' ', $t) ?? $t);
  return mb_strlen($t, 'UTF-8') > NOTA_PREVIA_MAX ? rtrim(mb_substr($t, 0, NOTA_PREVIA_MAX - 1, 'UTF-8')) . '…' : $t;
}

function notaFormatar(array $r): array {
  return ['id' => (int) $r['id'], 'titulo' => (string) $r['titulo'], 'corpo' => (string) $r['corpo'], 'cor' => (string) $r['cor'],
    'fixada' => (int) $r['fixada'], 'versao' => (int) $r['versao'], 'criado_em' => (int) $r['criado_em'], 'atualizado_em' => (int) $r['atualizado_em'],
    'previa' => notaPrevia((string) $r['corpo'])];
}

/** A nota, se for de quem pede; senão 404. */
function notaDe(PDO $db, string $papel, int $id): array {
  $st = $db->prepare('SELECT * FROM notas WHERE id = ? AND papel = ? AND apagado = 0');
  $st->execute([$id, $papel]);
  $r = $st->fetch();
  if (!$r) throw new CalErro('Nota não encontrada.', 404);
  return $r;
}

/** Confere e limpa o que veio; campos que não vieram ficam como estavam (em $atual). */
function notaValidar(array $d, array $atual): array {
  calSemListas(array_intersect_key($d, $atual));
  $n = $atual;
  if (array_key_exists('titulo', $d)) {
    $n['titulo'] = trim((string) $d['titulo']);
    if (mb_strlen($n['titulo'], 'UTF-8') > NOTA_TITULO_MAX) throw new CalErro('O título pode ter até ' . NOTA_TITULO_MAX . ' caracteres.', 422);
  }
  if (array_key_exists('corpo', $d)) {
    $bruto = (string) $d['corpo'];
    if (mb_strlen($bruto, 'UTF-8') > NOTA_CORPO_MAX) throw new CalErro('A nota ficou grande demais.', 422);
    $n['corpo'] = notaLimpar($bruto);
  }
  if (array_key_exists('cor', $d)) {
    if (!in_array($d['cor'], NOTA_CORES, true)) throw new CalErro('Cor inválida.', 422);
    $n['cor'] = (string) $d['cor'];
  }
  if (array_key_exists('fixada', $d)) $n['fixada'] = $d['fixada'] ? 1 : 0;
  return $n;
}

function notaCriar(PDO $db, string $papel, array $d): array {
  calPapelValido($papel);
  $n = notaValidar($d, ['titulo' => '', 'corpo' => '', 'cor' => 'padrao', 'fixada' => 0]);
  $t = time();
  $db->prepare('INSERT INTO notas (papel, titulo, corpo, cor, fixada, versao, apagado, criado_em, atualizado_em) VALUES (?, ?, ?, ?, ?, 1, 0, ?, ?)')
     ->execute([$papel, $n['titulo'], $n['corpo'], $n['cor'], $n['fixada'], $t, $t]);
  return notaFormatar(notaDe($db, $papel, (int) $db->lastInsertId()));
}

function notaSalvar(PDO $db, string $papel, int $id, array $d): array {
  calPapelValido($papel);
  $versao = $d['versao'] ?? null; // página aberta desde antes desta regra não manda
  if ($versao !== null && !is_int($versao) && !(is_string($versao) && ctype_digit($versao))) throw new CalErro('Versão da nota inválida.', 422);
  // numa transação só: a versão devolvida é a desta gravação, nunca a de outro aparelho que gravou logo depois
  return calTransacao($db, function () use ($db, $papel, $id, $d, $versao) {
    $atual = notaDe($db, $papel, $id);
    $n = notaValidar($d, $atual);
    $st = $db->prepare('UPDATE notas SET titulo = ?, corpo = ?, cor = ?, fixada = ?, versao = versao + 1, atualizado_em = ? WHERE id = ? AND papel = ? AND versao = ?');
    $st->execute([$n['titulo'], $n['corpo'], $n['cor'], $n['fixada'], time(), $id, $papel, (int) ($versao ?? $atual['versao'])]);
    if ($st->rowCount() !== 1) throw new CalErro('Esta nota foi alterada em outro aparelho ou em outra janela. O que você escreveu aqui ainda não foi salvo.', 409);
    return notaFormatar(notaDe($db, $papel, $id));
  });
}

function notaApagar(PDO $db, string $papel, int $id): void {
  calPapelValido($papel);
  notaDe($db, $papel, $id);
  $db->prepare('UPDATE notas SET apagado = 1, atualizado_em = ? WHERE id = ? AND papel = ?')->execute([time(), $id, $papel]);
}

/** As notas de quem pede: fixadas primeiro, depois as mais recentes. */
function notaListar(PDO $db, string $papel): array {
  calPapelValido($papel);
  $st = $db->prepare('SELECT * FROM notas WHERE papel = ? AND apagado = 0 ORDER BY fixada DESC, atualizado_em DESC, id DESC');
  $st->execute([$papel]);
  return array_map('notaFormatar', $st->fetchAll());
}

<?php
/**
 * Notificação no celular do calendário (Web Push, padrão aberto dos navegadores: RFC 8030, 8291 e 8292).
 * Sem serviço pago e sem senha nova: o próprio servidor assina e cifra a mensagem e entrega no serviço de push
 * do navegador (Google no Android/Chrome, Apple no iPhone com o app instalado, Mozilla, Microsoft).
 * As chaves VAPID nascem aqui na primeira vez e ficam na pasta de dados privada (fora do site e fora do git).
 * Precisa de PHP 7.3+ com OpenSSL (openssl_pkey_derive) e hash_hkdf.
 */
declare(strict_types=1);

require_once __DIR__ . '/_calendario.php';

const PUSH_SUJEITO = 'https://calendario.contabilempresarial.com.br/';
// só entrega para serviços de push conhecidos (o endereço vem do navegador de quem entrou com senha, mas não custa conferir)
const PUSH_HOSTS = ['fcm.googleapis.com', 'android.googleapis.com', 'web.push.apple.com', 'updates.push.services.mozilla.com', 'push.services.mozilla.com', 'notify.windows.com'];

function pushB64(string $b): string { return rtrim(strtr(base64_encode($b), '+/', '-_'), '='); }
function pushDeB64(string $s): string { $r = base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true); return $r === false ? '' : $r; }

function pushArquivoChaves(): string { return (calPastaTeste() ?? pastaDados()) . '/calendario-vapid.json'; }

/** Opções do OpenSSL: no Windows (teste local) às vezes falta o openssl.cnf. */
function pushOpcoesOpenssl(): array {
  $o = ['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC];
  $cnf = getenv('OPENSSL_CONF');
  if ((!$cnf || !is_file($cnf)) && DIRECTORY_SEPARATOR === '\\') {
    foreach ([dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf', dirname(PHP_BINARY) . '/openssl.cnf'] as $c) if (is_file($c)) { $o['config'] = $c; break; }
  }
  return $o;
}

/** Ponto público "cru" (65 bytes: 0x04 + x + y) de uma chave EC P-256. */
function pushPontoPublico($chave): string {
  $d = openssl_pkey_get_details($chave);
  if (!$d || empty($d['ec']['x'])) throw new RuntimeException('push: chave EC inválida');
  return "\x04" . str_pad($d['ec']['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['ec']['y'], 32, "\0", STR_PAD_LEFT);
}

/** Chave pública (PEM) a partir do ponto cru de 65 bytes. */
function pushPemDoPonto(string $ponto): string {
  $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $ponto;
  return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

/** Chaves VAPID do servidor: ['publica' => base64url (65 bytes), 'pem' => privada]. Cria na primeira vez. */
function pushChaves(): array {
  static $c = null;
  if ($c) return $c;
  $arq = pushArquivoChaves();
  $j = is_file($arq) ? json_decode((string) file_get_contents($arq), true) : null;
  if (is_array($j) && !empty($j['publica']) && !empty($j['pem']) && openssl_pkey_get_private($j['pem'])) return $c = $j;
  $k = openssl_pkey_new(pushOpcoesOpenssl());
  if (!$k || !openssl_pkey_export($k, $pem, null, pushOpcoesOpenssl())) throw new RuntimeException('push: não consegui criar as chaves');
  $c = ['publica' => pushB64(pushPontoPublico($k)), 'pem' => $pem, 'criado_em' => time()];
  if (@file_put_contents($arq, json_encode($c), LOCK_EX) === false) throw new RuntimeException('push: não consegui guardar as chaves');
  @chmod($arq, 0600);
  return $c;
}

/** Assinatura ECDSA em DER → formato JWT (r || s, 64 bytes). */
function pushDerParaJose(string $der): string {
  $pos = 2; if (ord($der[1]) & 0x80) $pos += ord($der[1]) & 0x7f; // SEQUENCE (comprimento curto ou longo)
  $partes = [];
  for ($i = 0; $i < 2; $i++) {
    if (ord($der[$pos]) !== 0x02) throw new RuntimeException('push: assinatura inesperada');
    $n = ord($der[$pos + 1]);
    $v = ltrim(substr($der, $pos + 2, $n), "\0");
    $partes[] = str_pad($v, 32, "\0", STR_PAD_LEFT);
    $pos += 2 + $n;
  }
  return $partes[0] . $partes[1];
}

/** Cabeçalho Authorization (VAPID, RFC 8292) para o serviço de push do endereço. */
function pushAutorizacao(string $endpoint): string {
  $ch = pushChaves();
  $u = parse_url($endpoint);
  $cab = pushB64(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
  $corpo = pushB64(json_encode(['aud' => $u['scheme'] . '://' . $u['host'], 'exp' => time() + 12 * 3600, 'sub' => PUSH_SUJEITO], JSON_UNESCAPED_SLASHES));
  if (!openssl_sign($cab . '.' . $corpo, $der, $ch['pem'], OPENSSL_ALGO_SHA256)) throw new RuntimeException('push: falha ao assinar');
  return 'vapid t=' . $cab . '.' . $corpo . '.' . pushB64(pushDerParaJose($der)) . ', k=' . $ch['publica'];
}

/** Cifra a mensagem para o aparelho (aes128gcm, RFC 8291). $p256dh e $auth em base64url, como o navegador entrega. */
function pushCifrar(string $texto, string $p256dh, string $auth): string {
  $ua = pushDeB64($p256dh); $seg = pushDeB64($auth);
  if (strlen($ua) !== 65 || $ua[0] !== "\x04" || strlen($seg) < 16) throw new RuntimeException('push: chaves do aparelho inválidas');
  $efemera = openssl_pkey_new(pushOpcoesOpenssl());
  $as = pushPontoPublico($efemera);
  $segredo = openssl_pkey_derive(openssl_pkey_get_public(pushPemDoPonto($ua)), $efemera);
  if ($segredo === false || strlen($segredo) !== 32) throw new RuntimeException('push: falha no ECDH');
  $ikm = hash_hkdf('sha256', $segredo, 32, "WebPush: info\0" . $ua . $as, $seg);
  $sal = random_bytes(16);
  $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $sal);
  $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $sal);
  $cifrado = openssl_encrypt($texto . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);
  if ($cifrado === false) throw new RuntimeException('push: falha ao cifrar');
  return $sal . pack('N', 4096) . chr(65) . $as . $cifrado . $tag;
}

function pushEnderecoValido(string $endpoint): bool {
  $u = parse_url($endpoint);
  if (!$u || ($u['scheme'] ?? '') !== 'https' || empty($u['host']) || strlen($endpoint) > 1000) return false;
  $host = strtolower($u['host']);
  foreach (PUSH_HOSTS as $h) if ($host === $h || substr($host, -strlen('.' . $h)) === '.' . $h) return true;
  return false;
}

function pushInscrever(PDO $db, string $papel, array $d): void {
  calPapelValido($papel);
  $ep = (string) ($d['endpoint'] ?? '');
  $k = is_array($d['keys'] ?? null) ? $d['keys'] : [];
  $p = (string) ($k['p256dh'] ?? ''); $a = (string) ($k['auth'] ?? '');
  if (!pushEnderecoValido($ep)) throw new CalErro('Este navegador usa um serviço de notificação que o calendário não conhece.', 422);
  if (strlen(pushDeB64($p)) !== 65 || strlen(pushDeB64($a)) < 16) throw new CalErro('Inscrição de notificação inválida.', 422);
  $db->prepare('DELETE FROM push_inscricoes WHERE endpoint = ?')->execute([$ep]);
  $db->prepare('INSERT INTO push_inscricoes (papel, endpoint, p256dh, auth, criado_em) VALUES (?, ?, ?, ?, ?)')->execute([$papel, $ep, $p, $a, time()]);
  // cada papel fica com no máximo 10 aparelhos (os mais novos)
  $db->prepare('DELETE FROM push_inscricoes WHERE papel = ? AND id NOT IN (SELECT id FROM push_inscricoes WHERE papel = ? ORDER BY id DESC LIMIT 10)')->execute([$papel, $papel]);
}

function pushCancelar(PDO $db, string $papel, string $endpoint): void {
  $db->prepare('DELETE FROM push_inscricoes WHERE endpoint = ? AND papel = ?')->execute([$endpoint, $papel]);
}

/** Entrega uma mensagem cifrada. Devolve o código HTTP do serviço de push (0 = sem conexão). */
function pushEntregar(string $endpoint, string $corpo): int {
  $cab = ['Content-Type: application/octet-stream', 'Content-Encoding: aes128gcm', 'TTL: 86400', 'Urgency: high', 'Authorization: ' . pushAutorizacao($endpoint), 'Content-Length: ' . strlen($corpo)];
  if (function_exists('curl_init')) {
    $c = curl_init($endpoint);
    curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $corpo, CURLOPT_HTTPHEADER => $cab, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 4]);
    curl_exec($c); $cod = (int) curl_getinfo($c, CURLINFO_HTTP_CODE); curl_close($c);
    return $cod;
  }
  $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => implode("\r\n", $cab), 'content' => $corpo, 'timeout' => 6, 'ignore_errors' => true]]);
  @file_get_contents($endpoint, false, $ctx);
  $cod = 0;
  foreach ($http_response_header ?? [] as $l) if (preg_match('#^HTTP/\S+\s+(\d{3})#', $l, $m)) $cod = (int) $m[1];
  return $cod;
}

/** Manda a mensagem para todos os aparelhos de um papel. Inscrição vencida (404/410) é apagada. */
function pushEnviarPara(PDO $db, string $papel, array $msg): int {
  $st = $db->prepare('SELECT * FROM push_inscricoes WHERE papel = ?'); $st->execute([$papel]);
  $texto = json_encode($msg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  $ok = 0;
  foreach ($st->fetchAll() as $i) {
    try {
      $cod = pushEntregar($i['endpoint'], pushCifrar($texto, $i['p256dh'], $i['auth']));
      if ($cod === 404 || $cod === 410) $db->prepare('DELETE FROM push_inscricoes WHERE id = ?')->execute([$i['id']]);
      elseif ($cod >= 200 && $cod < 300) $ok++;
      else error_log('calendario push: serviço respondeu ' . $cod);
    } catch (Throwable $e) { error_log('calendario push: ' . $e->getMessage()); }
  }
  return $ok;
}

function pushDataCurta(string $data): string { $p = explode('-', $data); return count($p) === 3 ? $p[2] . '/' . $p[1] : $data; }
function pushCorta(string $t, int $max): string {
  $t = trim(preg_replace('/\s+/u', ' ', $t) ?? $t);
  return mb_strlen($t, 'UTF-8') > $max ? rtrim(mb_substr($t, 0, $max - 1, 'UTF-8')) . '…' : $t;
}

/**
 * Monta o aviso de uma mudança de etapa e diz para quem vai. null = ninguém precisa saber.
 * Yasmin manda para aprovação → Hiago. Hiago aprova ou pede ajustes → Yasmin.
 * Yasmin tira um post já aprovado para corrigir ($de = 'aprovado') → Hiago.
 */
function pushMensagemEtapa(string $papel, string $para, array $posts, string $motivo = '', string $de = ''): ?array {
  if (!$posts) return null;
  if ($papel === 'equipe' && $para === 'rascunho' && $de === 'aprovado') {
    $p = $posts[0];
    return ['destino' => 'master', 'msg' => ['titulo' => CAL_NOMES['equipe'] . ' vai corrigir: ' . pushCorta($p['titulo'], 60),
      'corpo' => 'A aprovação caiu. O post volta para você quando ficar pronto.', 'url' => CAL_ENDERECO . '?post=' . $p['id'], 'tag' => 'cal-corrigir-' . $p['id']]];
  }
  if ($papel === 'equipe' && $para === 'para_aprovar') $destino = 'master';
  elseif ($papel === 'master' && ($para === 'aprovado' || $para === 'ajustes')) $destino = 'equipe';
  else return null;
  if ($destino === 'equipe') $posts = array_values(array_filter($posts, function ($p) { return calVisivelPara('equipe', $p); })); // não avisa a Yasmin dos posts do Hiago
  if (!$posts) return null;
  $quem = CAL_NOMES[$papel];
  $n = count($posts);
  $p0 = $posts[0];
  $soStories = !array_filter($posts, function ($p) { return $p['formato'] !== 'Stories'; });
  $datas = array_unique(array_column($posts, 'data'));
  $quando = count($datas) === 1 ? ' (' . pushDataCurta($p0['data']) . ')' : '';
  $coisa = $soStories ? ($n === 1 ? 'story' : 'stories') : ($n === 1 ? 'post' : 'posts');
  if ($n === 1) {
    $tit = $para === 'para_aprovar' ? $quem . ' enviou para aprovar' : ($para === 'aprovado' ? $quem . ' aprovou' : $quem . ' pediu ajustes');
    $tit .= ': ' . pushCorta($p0['titulo'], 60);
    $corpo = $para === 'ajustes' && $motivo !== '' ? pushCorta($motivo, 140) : ucfirst($coisa) . ' de ' . pushDataCurta($p0['data']) . ($p0['hora'] ? ' às ' . $p0['hora'] : '');
    $url = CAL_ENDERECO . '?post=' . $p0['id'];
  } else {
    $tit = $para === 'para_aprovar' ? "$quem enviou $n $coisa para aprovar$quando" : ($para === 'aprovado' ? "$quem aprovou $n $coisa$quando" : "$quem pediu ajustes em $n $coisa$quando");
    $corpo = $para === 'ajustes' && $motivo !== '' ? pushCorta($motivo, 140) : 'Toque para ver.';
    $url = CAL_ENDERECO . '?avisos=1';
  }
  return ['destino' => $destino, 'msg' => ['titulo' => $tit, 'corpo' => $corpo, 'url' => $url, 'tag' => 'cal-' . $para . '-' . $p0['id']]];
}

/**
 * Aviso de observação nova: comentário ($tipo 'comentario') ou texto no campo Observações ($tipo 'obs').
 * Vai para o outro (Yasmin ↔ Hiago); a Yasmin não é avisada de posts do Hiago. null = ninguém precisa saber.
 */
function pushMensagemObs(string $papel, array $post, string $texto, string $tipo): ?array {
  $texto = trim($texto);
  if ($texto === '' || !in_array($papel, CAL_PAPEIS, true)) return null;
  $destino = $papel === 'master' ? 'equipe' : 'master';
  if (!calVisivelPara($destino, $post)) return null;
  $tit = CAL_NOMES[$papel] . ($tipo === 'comentario' ? ' comentou' : ' escreveu uma observação') . ': ' . pushCorta((string) $post['titulo'], 60);
  return ['destino' => $destino, 'msg' => ['titulo' => $tit, 'corpo' => pushCorta($texto, 140), 'url' => CAL_ENDERECO . '?post=' . $post['id'], 'tag' => 'cal-obs-' . $post['id']]];
}

const PUSH_ATRASO_DIAS = 7; // post esquecido há mais tempo que isso continua com o selo na tela, mas não gera lembrete todo dia

/**
 * Lembrete de publicar, a partir das 8h de Brasília e no máximo um por dia para cada um: os posts aprovados de hoje e os
 * atrasados que quem recebe criou (a Yasmin não fica sabendo dos posts do Hiago). Sem nada para publicar, não avisa.
 * Marca o dia antes de devolver, então dois acessos ao mesmo tempo não avisam duas vezes.
 */
function pushLembretesPublicar(PDO $db, int $agora): array {
  $d = (new DateTime('@' . $agora))->setTimezone(new DateTimeZone('America/Sao_Paulo'));
  if ((int) $d->format('G') < 8) return [];
  $hoje = $d->format('Y-m-d'); $desde = (clone $d)->modify('-' . PUSH_ATRASO_DIAS . ' days')->format('Y-m-d');
  $avisos = [];
  foreach (CAL_PAPEIS as $papel) {
    $st = $db->prepare("SELECT * FROM posts WHERE apagado = 0 AND estado = 'aprovado' AND data BETWEEN ? AND ? AND criado_por " . ($papel === 'master' ? '=' : '<>') . " 'master' ORDER BY data, hora, id");
    $st->execute([$desde, $hoje]);
    $posts = $st->fetchAll();
    if (!$posts) continue;
    $marca = $db->prepare('INSERT OR IGNORE INTO lembretes (papel, dia, em) VALUES (?, ?, ?)');
    $marca->execute([$papel, $hoje, $agora]);
    if ($marca->rowCount() !== 1) continue;
    $deHoje = array_values(array_filter($posts, function ($p) use ($hoje) { return $p['data'] === $hoje; }));
    $nH = count($deHoje); $nA = count($posts) - $nH;
    $atras = $nA === 0 ? '' : ($nA === 1 ? '1 atrasado' : $nA . ' atrasados');
    if ($nH === 1) {
      $p = $deHoje[0];
      $tit = 'Publicar hoje: ' . pushCorta($p['titulo'], 60);
      $corpo = implode(' · ', array_filter([$p['hora'] !== '' ? 'às ' . $p['hora'] : '', $p['formato'] === 'Video' ? 'Vídeo' : $p['formato'], $atras !== '' ? 'e mais ' . $atras : '']));
    } elseif ($nH > 1) {
      $tit = 'Publicar hoje: ' . $nH . ' posts';
      $corpo = pushCorta(implode(', ', array_column($deHoje, 'titulo')), 120) . ($atras !== '' ? ' · e mais ' . $atras : '');
    } else {
      $tit = $nA === 1 ? 'Atrasado: ' . pushCorta($posts[0]['titulo'], 60) : $nA . ' posts atrasados';
      $corpo = ($nA === 1 ? 'Era para ' . pushDataCurta($posts[0]['data']) . '. ' : '') . 'Publique ou marque como publicado.';
    }
    $avisos[] = ['destino' => $papel, 'msg' => ['titulo' => $tit, 'corpo' => $corpo, 'url' => CAL_ENDERECO . (count($posts) === 1 ? '?post=' . (int) $posts[0]['id'] : '?avisos=1'), 'tag' => 'cal-publicar']];
  }
  return $avisos;
}

/** Manda os lembretes de publicar que faltam. $depois: entrega só depois de responder à tela. Nunca derruba quem chamou. */
function pushEnviarLembretesPublicar(PDO $db, bool $depois = false): int {
  try { $avisos = pushLembretesPublicar($db, time()); }
  catch (Throwable $e) { error_log('calendario: lembrete de publicar falhou: ' . $e->getMessage()); return 0; }
  foreach ($avisos as $a) {
    if ($depois) { pushDepoisDeResponder($db, $a); continue; }
    try { pushEnviarPara($db, $a['destino'], $a['msg']); } catch (Throwable $e) { error_log('calendario: lembrete de publicar não saiu: ' . $e->getMessage()); }
  }
  return count($avisos);
}

/** Entrega o aviso depois de responder à tela (quem clicou não espera o serviço de push). */
function pushDepoisDeResponder(PDO $db, ?array $aviso): void {
  if (!$aviso) return;
  register_shutdown_function(function () use ($db, $aviso) {
    if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
    elseif (function_exists('litespeed_finish_request')) @litespeed_finish_request();
    try { pushEnviarPara($db, $aviso['destino'], $aviso['msg']); } catch (Throwable $e) { error_log('calendario push: ' . $e->getMessage()); }
  });
}

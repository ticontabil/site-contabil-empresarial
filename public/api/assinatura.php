<?php
/**
 * Cadastro no boletim diário de notícias.
 *  POST (e-mail, nome, aceite)  → guarda como "pendente" e manda o e-mail de confirmação (dupla confirmação, LGPD).
 *  GET ?confirmar=<token>       → vira "ativo" e volta para /noticias.
 *  GET ?sair=<token>            → vira "cancelado" (link "Não quero mais receber" de cada boletim).
 * Enquanto BOLETIM_LIGADO for false (_boletim.php), o cadastro responde que ainda não está aberto e nada é gravado.
 */
declare(strict_types=1);
require __DIR__ . '/_boletim.php';

function sair(string $msg, int $status = 400): void { responderJson(['ok' => false, 'erro' => $msg], $status); exit; }

function paginaSimples(string $titulo, string $texto): void {
  header('Content-Type: text/html; charset=utf-8');
  header('X-Robots-Tag: noindex');
  $t = htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8');
  $x = htmlspecialchars($texto, ENT_QUOTES, 'UTF-8');
  echo "<!doctype html><html lang=\"pt-BR\"><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width,initial-scale=1\"><title>{$t} · Contábil Empresarial</title></head>"
    . "<body style=\"margin:0;min-height:100vh;display:grid;place-items:center;background:#000;color:#fff;font:17px/1.6 Arial,Helvetica,sans-serif;padding:24px;box-sizing:border-box\">"
    . "<div style=\"max-width:520px\"><img src=\"/logo-negative.png\" width=\"150\" alt=\"Contábil Empresarial\"><h1 style=\"font-size:30px;margin:28px 0 10px\">{$t}</h1><p style=\"color:#c7c7c7;margin:0 0 26px\">{$x}</p>"
    . "<a href=\"/noticias\" style=\"display:inline-block;background:#fb5d02;color:#fff;text-decoration:none;font-weight:700;padding:14px 22px;border-radius:999px\">Ver as notícias</a></div></body></html>";
  exit;
}

if (!BOLETIM_LIGADO) {
  if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') sair('O cadastro das notícias ainda não está aberto.', 503);
  paginaSimples('Em breve', 'O boletim de notícias por e-mail ainda não começou.');
}

// ---- links que vêm no e-mail ----
$token = (string) ($_GET['confirmar'] ?? $_GET['sair'] ?? '');
if ($token !== '') {
  if (!preg_match('/^[a-f0-9]{40}$/', $token)) paginaSimples('Link inválido', 'Confira se o link do e-mail veio inteiro.');
  $db = bancoAssinantes();
  if (isset($_GET['confirmar'])) {
    $u = $db->prepare("UPDATE assinantes SET situacao = 'ativo', confirmado = ? WHERE token = ? AND situacao = 'pendente'");
    $u->execute([time(), $token]);
    $q = $db->prepare('SELECT situacao FROM assinantes WHERE token = ?'); $q->execute([$token]);
    if ($q->fetchColumn() !== 'ativo') paginaSimples('Link inválido', 'Este link de confirmação não vale mais. Faça o cadastro de novo pelo site.');
    header('Location: /noticias?assinatura=confirmada', true, 303); exit;
  }
  $u = $db->prepare("UPDATE assinantes SET situacao = 'cancelado', cancelado = ? WHERE token = ? AND situacao != 'cancelado'");
  $u->execute([time(), $token]);
  paginaSimples('Pronto, você saiu da lista', 'Você não vai mais receber o boletim de notícias. Se mudar de ideia, é só se cadastrar de novo pelo site.');
}

// ---- cadastro pelo site ----
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') sair('Use o formulário do site.', 405);
$origem = (string) ($_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? '');
$host = (string) parse_url($origem, PHP_URL_HOST);
if ($origem !== '' && !preg_match('/(^|\.)contabilempresarial\.com\.br$|^localhost$|^127\.0\.0\.1$/', $host)) sair('Envio não permitido.', 403);
if (trim((string) ($_POST['site'] ?? '')) !== '') { responderJson(['ok' => true]); exit; } // robô

$email = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
$nome = mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) ($_POST['nome'] ?? ''))), 0, 80);
$pagina = mb_substr((string) ($_POST['pagina'] ?? ''), 0, 200);
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 160) sair('Confira o e-mail: parece que falta alguma coisa.');
if (($_POST['aceite'] ?? '') !== 'sim') sair('Marque a caixinha para confirmar que quer receber as notícias.');

$db = bancoAssinantes();
$quem = hash_hmac('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? ''), salServidor());
$q = $db->prepare('SELECT COUNT(*) FROM assinantes WHERE origem = ? AND criado > ?');
$q->execute([$quem, time() - 3600]);
if ((int) $q->fetchColumn() >= 5) sair('Recebemos vários cadastros deste aparelho agora há pouco. Tente de novo mais tarde.', 429);

$q = $db->prepare('SELECT situacao, token FROM assinantes WHERE email = ?'); $q->execute([$email]);
$ja = $q->fetch(PDO::FETCH_ASSOC);
if ($ja && $ja['situacao'] === 'ativo') { responderJson(['ok' => true, 'jaAtivo' => true]); exit; }
$token = bin2hex(random_bytes(20));
if ($ja) {
  $u = $db->prepare("UPDATE assinantes SET situacao = 'pendente', token = ?, nome = ?, criado = ?, consentimento = ?, pagina = ?, origem = ?, cancelado = NULL WHERE email = ?");
  $u->execute([$token, $nome, time(), BOLETIM_CONSENTIMENTO, $pagina, $quem, $email]);
} else {
  $i = $db->prepare("INSERT INTO assinantes (email, nome, situacao, token, criado, consentimento, pagina, origem) VALUES (?, ?, 'pendente', ?, ?, ?, ?, ?)");
  $i->execute([$email, $nome, $token, time(), BOLETIM_CONSENTIMENTO, $pagina, $quem]);
}

// e-mail de confirmação
$link = BOLETIM_SITE . '/api/assinatura.php?confirmar=' . $token;
$ola = $nome !== '' ? 'Olá, ' . explode(' ', $nome)[0] . '!' : 'Olá!';
$corpo = "$ola\r\n\r\nFalta só um passo para receber o boletim diário de notícias da Contábil Empresarial.\r\n"
  . "Confirme o seu e-mail neste link:\r\n\r\n$link\r\n\r\n"
  . "Se não foi você que fez o cadastro, é só ignorar este e-mail: sem a confirmação, nada é enviado.\r\n\r\nContábil Empresarial · Contabilidade desde 1984\r\n";
$cab = [
  'From: =?UTF-8?B?' . base64_encode('Contábil Empresarial') . '?= <' . BOLETIM_REMETENTE . '>',
  'MIME-Version: 1.0',
  'Content-Type: text/plain; charset=UTF-8',
  'Content-Transfer-Encoding: base64',
];
@mail($email, '=?UTF-8?B?' . base64_encode('Confirme o seu e-mail para receber as notícias') . '?=', chunk_split(base64_encode($corpo)), implode("\r\n", $cab), '-f' . BOLETIM_REMETENTE);

responderJson(['ok' => true]);

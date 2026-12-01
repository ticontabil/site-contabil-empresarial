<?php
/**
 * Cadastro de leitores das notícias (ver _leitores.php).
 *  POST (e-mail, nome, avisos)  → e-mail novo: grava e manda UM e-mail de confirmação.
 *                                 e-mail já cadastrado (outro navegador/aparelho): libera na hora, sem novo e-mail.
 *                                 A resposta é a mesma nos dois casos (não revela quem já está cadastrado).
 *  GET ?confirmar=<token>       → marca o e-mail como confirmado.
 *  GET ?sair=<token>            → sai dos avisos importantes (link de cada aviso).
 * Enquanto LEITORES_LIGADO for false, responde que ainda não está aberto e nada é gravado.
 */
declare(strict_types=1);
require __DIR__ . '/_leitores.php';

function falhar(string $msg, int $status = 400): void { responderJson(['ok' => false, 'erro' => $msg], $status); exit; }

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

if (!LEITORES_LIGADO) {
  if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') falhar('O cadastro das notícias ainda não está aberto.', 503);
  paginaSimples('Em breve', 'O cadastro das notícias ainda não começou.');
}

// ---- links que vêm no e-mail ----
$token = (string) ($_GET['confirmar'] ?? $_GET['sair'] ?? '');
if ($token !== '') {
  if (!preg_match('/^[a-f0-9]{40}$/', $token)) paginaSimples('Link inválido', 'Confira se o link do e-mail veio inteiro.');
  $db = bancoLeitores();
  $q = $db->prepare('SELECT id FROM leitores WHERE token = ?'); $q->execute([$token]);
  if (!$q->fetchColumn()) paginaSimples('Link inválido', 'Este link não vale mais.');
  if (isset($_GET['confirmar'])) {
    $db->prepare('UPDATE leitores SET confirmado = COALESCE(confirmado, ?) WHERE token = ?')->execute([time(), $token]);
    paginaSimples('E-mail confirmado', 'Obrigado! Pode seguir lendo as notícias no site.');
  }
  $db->prepare('UPDATE leitores SET avisos = 0, avisos_saiu = ? WHERE token = ? AND avisos = 1')->execute([time(), $token]);
  paginaSimples('Pronto, você saiu dos avisos', 'Você não vai mais receber os avisos por e-mail. As notícias no site continuam liberadas para você.');
}

// ---- cadastro pelo site ----
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') falhar('Use o formulário do site.', 405);
$origem = (string) ($_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? '');
$host = (string) parse_url($origem, PHP_URL_HOST);
if ($origem !== '' && !preg_match('/(^|\.)contabilempresarial\.com\.br$|^localhost$|^127\.0\.0\.1$/', $host)) falhar('Envio não permitido.', 403);
if (trim((string) ($_POST['site'] ?? '')) !== '') { responderJson(['ok' => true]); exit; } // robô

$email = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
$nome = mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) ($_POST['nome'] ?? ''))), 0, 80);
$avisos = ($_POST['avisos'] ?? '') === 'sim';
$pagina = mb_substr((string) ($_POST['pagina'] ?? ''), 0, 200);
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 160) falhar('Confira o e-mail: parece que falta alguma coisa.');
if (!$avisos) falhar('Marque a caixinha para continuar.');

$db = bancoLeitores();
$q = $db->prepare('SELECT id, avisos FROM leitores WHERE email = ?'); $q->execute([$email]);
$ja = $q->fetch(PDO::FETCH_ASSOC);

if ($ja) {
  // já cadastrado: libera de novo (outro navegador, outro aparelho, navegador limpo)
  $db->prepare('UPDATE leitores SET visto = ? WHERE id = ?')->execute([time(), $ja['id']]);
  if ($avisos && !(int) $ja['avisos']) {
    $db->prepare('UPDATE leitores SET avisos = 1, aceite = ?, avisos_saiu = NULL WHERE id = ?')->execute([LEITORES_ACEITE_AVISOS, $ja['id']]);
  }
  responderJson(['ok' => true]); exit;
}

$quem = hash_hmac('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? ''), salServidor());
$q = $db->prepare('SELECT COUNT(*) FROM leitores WHERE origem = ? AND criado > ?');
$q->execute([$quem, time() - 3600]);
if ((int) $q->fetchColumn() >= 5) falhar('Recebemos vários cadastros deste aparelho agora há pouco. Tente de novo mais tarde.', 429);

$token = bin2hex(random_bytes(20));
$db->prepare('INSERT INTO leitores (email, nome, token, criado, visto, avisos, aceite, pagina, origem) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
  ->execute([$email, $nome, $token, time(), time(), $avisos ? 1 : 0, $avisos ? LEITORES_ACEITE_AVISOS : '', $pagina, $quem]);

// o único e-mail automático: confirmação do endereço
$link = LEITORES_SITE . '/api/cadastro-noticias.php?confirmar=' . $token;
$ola = $nome !== '' ? 'Olá, ' . explode(' ', $nome)[0] . '!' : 'Olá!';
$corpo = "$ola\r\n\r\nObrigado por se cadastrar nas notícias da Contábil Empresarial.\r\n"
  . "Confirme o seu e-mail neste link:\r\n\r\n$link\r\n\r\n"
  . "De vez em quando, só quando o assunto for importante (como mudanças de prazos e de impostos), mandamos um aviso por e-mail. Nada de e-mail todo dia.\r\n"
  . "Se não quiser receber esses avisos: " . LEITORES_SITE . "/api/cadastro-noticias.php?sair=$token\r\n\r\n"
  . "Se não foi você que fez o cadastro, é só ignorar este e-mail.\r\n\r\nContábil Empresarial · Contabilidade desde 1984\r\n";
$cab = [
  'From: =?UTF-8?B?' . base64_encode('Contábil Empresarial') . '?= <' . LEITORES_REMETENTE . '>',
  'MIME-Version: 1.0',
  'Content-Type: text/plain; charset=UTF-8',
  'Content-Transfer-Encoding: base64',
];
@mail($email, '=?UTF-8?B?' . base64_encode('Confirme o seu e-mail · Notícias Contábil Empresarial') . '?=', chunk_split(base64_encode($corpo)), implode("\r\n", $cab), '-f' . LEITORES_REMETENTE);

responderJson(['ok' => true]);

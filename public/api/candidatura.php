<?php
/**
 * Recebe a candidatura de uma vaga (/vaga-<slug>): dados básicos + currículo em PDF.
 * 1) confere tudo (vaga existe, campos, PDF de verdade, até 5 MB, robô, limite de envios);
 * 2) guarda o PDF e os dados na pasta de dados do servidor (fora do alcance do navegador);
 * 3) manda por e-mail para vagas@contabilempresarial.com.br com o PDF anexado.
 * Responde JSON: { ok: true } ou { ok: false, erro: "mensagem para a pessoa" }.
 */
declare(strict_types=1);
require __DIR__ . '/_comum.php';

// qualquer erro inesperado vira uma resposta JSON (e fica anotado na pasta de dados), nunca uma página em branco
// a causa fica só no arquivo erros-candidatura.log (pasta de dados), não vai para a pessoa
register_shutdown_function(function () {
  $e = error_get_last();
  if (!$e || !in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) return;
  $txt = preg_replace('#(/[^ :]+/)+#', '', (string) $e['message']) . ' (linha ' . $e['line'] . ')';
  try { @file_put_contents(pastaDados() . '/erros-candidatura.log', date('c') . ' ' . $txt . "
", FILE_APPEND); } catch (Throwable $t) {}
  if (!headers_sent()) { http_response_code(500); header('Content-Type: application/json; charset=utf-8'); }
  echo json_encode(['ok' => false, 'erro' => 'Não conseguimos enviar agora.'], JSON_UNESCAPED_UNICODE);
});
set_exception_handler(function (Throwable $t) {
  $txt = get_class($t) . ': ' . preg_replace('#(/[^ :]+/)+#', '', $t->getMessage()) . ' (linha ' . $t->getLine() . ')';
  try { @file_put_contents(pastaDados() . '/erros-candidatura.log', date('c') . ' ' . $txt . "
", FILE_APPEND); } catch (Throwable $x) {}
  if (!headers_sent()) { http_response_code(500); header('Content-Type: application/json; charset=utf-8'); }
  echo json_encode(['ok' => false, 'erro' => 'Não conseguimos enviar agora.'], JSON_UNESCAPED_UNICODE);
});

const PARA = 'vagas@contabilempresarial.com.br';
const MAX_PDF = 5 * 1024 * 1024;
// slug => título (as vagas com ativa = true em src/data/vagas-abertas.ts; vaga encerrada sai daqui também).
// tests/vagas/candidatura.test.ts confere as duas listas: se abrir uma vaga lá e esquecer aqui, o teste falha.
const VAGAS = [
  'consultor-comercial-goiania' => 'Consultor Comercial',
  'supervisor-de-atendimento' => 'Supervisor de Atendimento',
];

function falhar(string $msg, int $status = 400): void { responderJson(['ok' => false, 'erro' => $msg], $status); exit; }
function texto(string $nome, int $max): string {
  $v = trim((string) ($_POST[$nome] ?? ''));
  $v = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $v) ?? ''; // sem quebras de linha (evita injeção no e-mail)
  return mb_substr($v, 0, $max);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') falhar('Use o formulário da vaga.', 405);

// só aceita envio vindo do próprio site
$origem = (string) ($_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? '');
$host = (string) parse_url($origem, PHP_URL_HOST);
if ($origem !== '' && !preg_match('/(^|\.)contabilempresarial\.com\.br$|^localhost$|^127\.0\.0\.1$/', $host)) falhar('Envio não permitido.', 403);

// PDF maior que o limite do PHP chega sem $_POST nem $_FILES
if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) falhar('O arquivo é grande demais. Envie um PDF de até 5 MB.', 413);

// robô: preencheu o campo escondido → finge que deu certo e não faz nada
if (trim((string) ($_POST['site'] ?? '')) !== '') { responderJson(['ok' => true]); exit; }

$slug = (string) ($_POST['vaga'] ?? '');
if (!isset(VAGAS[$slug])) falhar('Esta vaga não está mais aberta.');
$vaga = VAGAS[$slug];

$nome = texto('nome', 120);
$email = texto('email', 160);
$telefone = texto('telefone', 30);
$cidade = texto('cidade', 80);
if (mb_strlen($nome) < 3 || $cidade === '') falhar('Preencha nome e cidade.');
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) falhar('Confira o seu e-mail.');
if (strlen(preg_replace('/\D/', '', $telefone) ?? '') < 10) falhar('Confira o seu WhatsApp com DDD.');
if (($_POST['aceite'] ?? '') !== '1') falhar('Marque a autorização para enviarmos sua candidatura.');
// link do portfólio (opcional; só a vaga de Vídeo Maker pede): endereço da internet, com https:// se a pessoa não pôs
$portfolio = texto('portfolio', 300);
if ($portfolio !== '') {
  if (!preg_match('#^https?://#i', $portfolio)) $portfolio = 'https://' . $portfolio;
  if (!filter_var($portfolio, FILTER_VALIDATE_URL) || !preg_match('#^https?://[^\s/]+\.[^\s/]+#i', $portfolio)) falhar('Confira o link do portfólio (ex.: instagram.com/seuperfil).');
}

// currículo: PDF de verdade (assinatura %PDF e tipo detectado), até 5 MB
$arq = $_FILES['cv'] ?? null;
if (!$arq || !is_array($arq) || ($arq['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) falhar('Anexe o seu currículo em PDF.');
if (in_array($arq['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) falhar('O arquivo é grande demais. Envie um PDF de até 5 MB.', 413);
if ($arq['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($arq['tmp_name'])) falhar('Não conseguimos receber o arquivo. Tente de novo.');
if ($arq['size'] <= 0 || $arq['size'] > MAX_PDF) falhar('O arquivo é grande demais. Envie um PDF de até 5 MB.', 413);
$inicio = (string) file_get_contents($arq['tmp_name'], false, null, 0, 5);
$tipo = function_exists('finfo_open') ? (string) finfo_file(finfo_open(FILEINFO_MIME_TYPE), $arq['tmp_name']) : 'application/pdf';
if ($inicio !== '%PDF-' || !in_array($tipo, ['application/pdf', 'application/x-pdf', 'application/octet-stream'], true)) falhar('O currículo precisa estar em PDF.');

// limite: até 5 candidaturas por hora do mesmo endereço (código anônimo, não guarda o IP)
$db = banco();
$db->exec('CREATE TABLE IF NOT EXISTS candidaturas (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  ts INTEGER NOT NULL, vaga TEXT NOT NULL, nome TEXT NOT NULL, email TEXT NOT NULL, telefone TEXT NOT NULL, cidade TEXT NOT NULL,
  arquivo TEXT NOT NULL, origem TEXT NOT NULL, email_enviado INTEGER NOT NULL DEFAULT 0
)');
// coluna do portfólio (02/12/2026) em bancos criados antes
$cols = array_column($db->query('PRAGMA table_info(candidaturas)')->fetchAll(PDO::FETCH_ASSOC), 'name');
if (!in_array('portfolio', $cols, true)) $db->exec('ALTER TABLE candidaturas ADD COLUMN portfolio TEXT NOT NULL DEFAULT ""');
$quem = hash_hmac('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? ''), salServidor());
$q = $db->prepare('SELECT COUNT(*) FROM candidaturas WHERE origem = ? AND ts > ?');
$q->execute([$quem, time() - 3600]);
if ((int) $q->fetchColumn() >= 5) falhar('Recebemos várias candidaturas deste aparelho agora há pouco. Tente de novo mais tarde.', 429);

// guarda o PDF fora do alcance do navegador
$pasta = pastaDados() . '/candidaturas/' . date('Y-m');
if (!is_dir($pasta)) @mkdir($pasta, 0750, true);
// nome do arquivo sem acentos (a Hostgator não tem a extensão iconv)
$semAcento = strtr(mb_strtolower($nome), ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
  'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n']);
$base = trim(preg_replace('/[^a-z0-9]+/', '-', $semAcento) ?? '', '-') ?: 'candidato';
$arquivo = date('Ymd-His') . '-' . $slug . '-' . trim($base, '-') . '-' . bin2hex(random_bytes(4)) . '.pdf';
if (!move_uploaded_file($arq['tmp_name'], $pasta . '/' . $arquivo)) falhar('Não conseguimos salvar o arquivo. Tente de novo.', 500);

$ins = $db->prepare('INSERT INTO candidaturas (ts, vaga, nome, email, telefone, cidade, arquivo, origem, portfolio) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
$ins->execute([time(), $slug, $nome, $email, $telefone, $cidade, date('Y-m') . '/' . $arquivo, $quem, $portfolio]);
$id = (int) $db->lastInsertId();

// e-mail para o RH com o PDF anexado
$quando = (new DateTime('now', new DateTimeZone('America/Sao_Paulo')))->format('d/m/Y H:i');
$corpo = "Nova candidatura pelo site\n\n"
  . "Vaga: $vaga\nNome: $nome\nE-mail: $email\nWhatsApp: $telefone\nCidade: $cidade\n"
  . ($portfolio !== '' ? "Portfólio: $portfolio\n" : '')
  . "Recebida em: $quando\n\n"
  . "O currículo está em anexo. A pessoa autorizou o uso dos dados neste processo seletivo.\n"
  . "Responda este e-mail para falar direto com ela.\n";
$limite = 'ce-' . bin2hex(random_bytes(12));
$nomeAnexo = 'Curriculo - ' . preg_replace('/[^\p{L}\p{N} ]+/u', '', $nome) . '.pdf';
$cab = [
  'From: =?UTF-8?B?' . base64_encode('Site Contábil Empresarial') . '?= <' . PARA . '>',
  'Reply-To: ' . $email,
  'MIME-Version: 1.0',
  'Content-Type: multipart/mixed; boundary="' . $limite . '"',
];
$msg = "--$limite\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($corpo))
  . "--$limite\r\nContent-Type: application/pdf; name=\"=?UTF-8?B?" . base64_encode($nomeAnexo) . "?=\"\r\nContent-Transfer-Encoding: base64\r\n"
  . "Content-Disposition: attachment; filename=\"=?UTF-8?B?" . base64_encode($nomeAnexo) . "?=\"\r\n\r\n"
  . chunk_split(base64_encode((string) file_get_contents($pasta . '/' . $arquivo)))
  . "--$limite--\r\n";
$assunto = '=?UTF-8?B?' . base64_encode("Candidatura: $vaga — $nome") . '?=';
$enviado = @mail(PARA, $assunto, $msg, implode("\r\n", $cab), '-f' . PARA);
$db->prepare('UPDATE candidaturas SET email_enviado = ? WHERE id = ?')->execute([$enviado ? 1 : 0, $id]);

// mesmo se o e-mail falhar a candidatura fica guardada no servidor
responderJson(['ok' => true]);

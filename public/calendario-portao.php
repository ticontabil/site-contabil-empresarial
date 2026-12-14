<?php
/**
 * Portão do /calendario: só entrega a página com a senha (ver api/_calendario.php). Duas senhas: a do master (Hiago) e a da equipe (Yasmin).
 * Sem a senha, nada da página sai. O .htaccess manda /calendario para cá; o app fica em api/_calendario/app.html (fechado ao acesso direto).
 */
declare(strict_types=1);

require __DIR__ . '/api/_calendario.php';

const CAL_TENTATIVAS = 5;  // erros permitidos...
const CAL_JANELA = 900;    // ...a cada 15 minutos, por endereço IP

header('X-Robots-Tag: noindex, nofollow, noarchive');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');

$cfg = calConfig();
$sal = ($cfg['master']['sal'] ?? '') . ($cfg['equipe']['sal'] ?? '');
$arqTent = sys_get_temp_dir() . '/ce-calendario-portao-' . hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '0') . $sal) . '.json';
$recentes = array_values(array_filter((array) (@json_decode((string) @file_get_contents($arqTent), true) ?: []), fn($t) => is_int($t) && $t > time() - CAL_JANELA));

$erro = '';
if (!$cfg['ok']) {
  $erro = 'Acesso ainda não configurado.';
} elseif (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['pin'])) {
  if (count($recentes) >= CAL_TENTATIVAS) {
    $erro = 'Muitas tentativas. Tente de novo em ' . (int) ceil(($recentes[0] + CAL_JANELA - time()) / 60) . ' min.';
  } elseif (($papel = calPapelPorSenha((string) $_POST['pin'])) !== null) {
    @unlink($arqTent);
    calEntrar($papel);
    header('Location: /calendario', true, 303);
    exit;
  } else {
    usleep(400000);
    $recentes[] = time();
    @file_put_contents($arqTent, json_encode($recentes), LOCK_EX);
    $restam = CAL_TENTATIVAS - count($recentes);
    $erro = $restam > 0 ? "Senha incorreta. Restam {$restam} tentativa(s)." : 'Muitas tentativas. Tente de novo em 15 min.';
  }
}

if (calPapelAtual() === null) {
  http_response_code(401);
  $e = $erro !== '' ? '<p class="erro" role="alert">' . htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') . '</p>' : '';
  echo <<<HTML
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#000000">
<title>Acesso restrito · Contábil Empresarial</title>
<link rel="icon" href="/favicon.ico">
<style>
  *{box-sizing:border-box;margin:0;padding:0}
  html,body{height:100%;background:#000;color:#fff;font-family:Montserrat,system-ui,-apple-system,"Segoe UI",sans-serif}
  body{display:grid;place-items:center;overflow:hidden;padding:24px}
  .luz{position:fixed;left:50%;top:50%;width:120vmax;height:120vmax;margin:-60vmax 0 0 -60vmax;border-radius:50%;
    background:radial-gradient(closest-side,rgba(251,93,2,.18),rgba(143,53,1,.06) 45%,transparent 70%);pointer-events:none}
  main{position:relative;width:min(420px,100%);display:flex;flex-direction:column;align-items:center;gap:26px;text-align:center}
  img{width:220px;max-width:70%;height:auto}
  h1{font-size:15px;font-weight:700;letter-spacing:.28em;color:#9a9a9a;text-transform:uppercase}
  form{width:100%;display:flex;flex-direction:column;gap:16px}
  input{width:100%;font:700 34px/1 inherit;letter-spacing:.5em;text-align:center;padding:18px 10px 18px 26px;border-radius:18px;
    background:#141414;color:#fff;border:1.5px solid #2c2c2c;outline:none}
  input:focus{border-color:#fb5d02}
  button{font:700 17px inherit;padding:18px;border-radius:999px;border:0;background:#fb5d02;color:#fff;cursor:pointer}
  .erro{color:#ff6b5a;font-size:15px;font-weight:600}
  small{color:#6a6a6a;font-size:13px;line-height:1.5}
</style>
</head>
<body>
<div class="luz"></div>
<main>
  <img src="/logo-negative.png" alt="Contábil Empresarial" width="568" height="229">
  <h1>Calendário de posts</h1>
  {$e}
  <form method="post" autocomplete="off">
    <input name="pin" type="password" inputmode="numeric" pattern="[0-9]*" maxlength="12" placeholder="•••••" aria-label="Senha" autofocus required>
    <button type="submit">Entrar</button>
  </form>
  <small>Uso interno da Contábil Empresarial.</small>
</main>
</body>
</html>
HTML;
  exit;
}

// ---------- liberado: entrega o app ----------
$app = __DIR__ . '/api/_calendario/app.html';
if (is_file($app)) {
  header('Content-Type: text/html; charset=utf-8');
  header('Cache-Control: private, no-cache');
  readfile($app);
  exit;
}
http_response_code(404);

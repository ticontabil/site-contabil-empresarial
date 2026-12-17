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
  } elseif (($papel = calPapelPorSenha((string) $_POST['pin'], in_array($_POST['papel'] ?? '', CAL_PAPEIS, true) ? (string) $_POST['papel'] : null)) !== null) {
    @unlink($arqTent);
    calEntrar($papel);
    header('Location: ' . (preg_match('#^/(?![/\\\\])[A-Za-z0-9/_.\-]*$#', $c = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH)) ? $c : '/'), true, 303); // volta para o mesmo endereço (calendario.contabilempresarial.com.br/ ou /calendario)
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
  $nomeMaster = CAL_NOMES['master'];
  $nomeEquipe = CAL_NOMES['equipe'];
  // quem ainda não tem senha cadastrada aparece apagado (não dá para escolher) até a senha subir pelo GitHub
  $semMaster = !$cfg['master'];
  $semEquipe = !$cfg['equipe'];
  $escolha = in_array($_POST['papel'] ?? '', CAL_PAPEIS, true) ? $_POST['papel'] : 'equipe'; // lembra a escolha após erro; padrão: equipe
  if ($escolha === 'equipe' && $semEquipe) $escolha = 'master';
  if ($escolha === 'master' && $semMaster) $escolha = 'equipe';
  $marcaMaster = ($escolha === 'master' ? 'checked' : '') . ($semMaster ? ' disabled' : '');
  $marcaEquipe = ($escolha === 'equipe' ? 'checked' : '') . ($semEquipe ? ' disabled' : '');
  $notaMaster = $semMaster ? '<em>sem senha ainda</em>' : '';
  $notaEquipe = $semEquipe ? '<em>sem senha ainda</em>' : '';
  $e = $erro !== '' ? '<p class="erro" role="alert">' . htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') . '</p>' : '';
  echo <<<HTML
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="color-scheme" content="light dark">
<meta name="theme-color" content="#f2f2f7" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#000000" media="(prefers-color-scheme: dark)">
<title>Acesso restrito · Contábil Empresarial</title>
<link rel="icon" href="/favicon.ico">
<style>
  html,body,*{scrollbar-width:none;-ms-overflow-style:none} *::-webkit-scrollbar{display:none;width:0;height:0}
  /* segue o tema do aparelho (claro ou escuro), com a mesma paleta do calendário */
  :root{--bg:#f2f2f7;--surf:#fff;--txt:#1c1c1e;--mudo:#636366;--linha:rgba(60,60,67,.22);--acc:#f25a00;--fill:#cc4a00;--sobre:#fff;--erro:#d70015;--foco:#0a84ff;--luz:rgba(242,90,0,.10)}
  @media (prefers-color-scheme:dark){:root{--bg:#000;--surf:#1c1c1e;--txt:#f5f5f7;--mudo:#aeaeb2;--linha:rgba(120,120,128,.5);--acc:#ff6b1a;--fill:#ff6b1a;--sobre:#000;--erro:#ff6961;--foco:#64a8ff;--luz:rgba(255,107,26,.16)}}
  *{box-sizing:border-box;margin:0;padding:0}
  html,body{height:100%;background:var(--bg);color:var(--txt);font-family:-apple-system,BlinkMacSystemFont,"SF Pro Text","Segoe UI Variable","Segoe UI",Roboto,system-ui,sans-serif;-webkit-font-smoothing:antialiased}
  body{display:grid;place-items:center;overflow:hidden;padding:24px}
  .luz{position:fixed;left:50%;top:50%;width:120vmax;height:120vmax;margin:-60vmax 0 0 -60vmax;border-radius:50%;
    background:radial-gradient(closest-side,var(--luz),transparent 70%);pointer-events:none}
  main{position:relative;width:min(400px,100%);display:flex;flex-direction:column;align-items:center;gap:22px;text-align:center;background:var(--surf);border-radius:24px;padding:34px 26px 28px;
    box-shadow:0 1px 2px rgba(0,0,0,.06),0 12px 40px rgba(0,0,0,.08)}
  @media (prefers-color-scheme:dark){main{box-shadow:inset 0 0 0 1px var(--linha)}}
  img{width:150px;max-width:60%;height:auto;border-radius:6px}
  .logo-claro{display:none}
  @media (prefers-color-scheme:light){.logo-escuro{display:none}.logo-claro{display:block}}
  h1{font-size:1.35rem;font-weight:700;letter-spacing:-.01em}
  p.sub{color:var(--mudo);font-size:.9rem;margin-top:-12px}
  form{width:100%;display:flex;flex-direction:column;gap:14px}
  .quem{border:0;display:grid;grid-template-columns:1fr 1fr;gap:6px;background:var(--bg);border-radius:12px;padding:4px}
  .quem legend{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)}
  .quem label{position:relative;display:block}
  .quem input{position:absolute;opacity:0;width:100%;height:100%;inset:0;margin:0;cursor:pointer;font-size:1rem;padding:0;border:0;background:transparent;letter-spacing:0}
  .quem span{display:block;padding:.6rem;border-radius:9px;font-weight:600;font-size:.95rem;color:var(--mudo)}
  .quem input:checked+span{background:var(--surf);color:var(--txt);box-shadow:0 1px 3px rgba(0,0,0,.2)}
  @media (prefers-color-scheme:dark){.quem input:checked+span{background:#636366;color:#fff}}
  .quem input:focus-visible+span{outline:2px solid var(--foco);outline-offset:1px}
  .quem input:disabled{cursor:not-allowed}
  .quem input:disabled+span{opacity:.5}
  .quem em{display:block;font-style:normal;font-weight:500;font-size:.72rem;margin-top:1px}
  input{width:100%;font:700 1.9rem/1 inherit;letter-spacing:.45em;text-align:center;padding:.8rem .6rem .8rem 1.1rem;border-radius:14px;
    background:var(--bg);color:var(--txt);border:2px solid transparent;outline:none;transition:border-color .15s}
  input:focus{border-color:var(--acc)}
  input:focus-visible{outline:none}
  button{font:700 1rem inherit;min-height:48px;padding:.85rem;border-radius:999px;border:0;background:var(--fill);color:var(--sobre);cursor:pointer;transition:filter .15s,transform .1s}
  button:hover{filter:brightness(1.08)}
  button:active{transform:scale(.98)}
  :focus-visible{outline:2px solid var(--foco);outline-offset:2px}
  .erro{color:var(--erro);font-size:.92rem;font-weight:600}
  small{color:var(--mudo);font-size:.8rem;line-height:1.5}
  @media (prefers-reduced-motion:reduce){*{transition:none!important}}
</style>
</head>
<body>
<div class="luz"></div>
<main>
  <img class="logo-escuro" src="/logo-negative.png" alt="Contábil Empresarial" width="568" height="229">
  <img class="logo-claro" src="/logo.png" alt="" width="568" height="229">
  <h1>Calendário de posts</h1>
  {$e}
  <form method="post" autocomplete="off">
    <fieldset class="quem"><legend>Quem está entrando?</legend>
      <label><input type="radio" name="papel" value="master" {$marcaMaster}><span>{$nomeMaster}{$notaMaster}</span></label>
      <label><input type="radio" name="papel" value="equipe" {$marcaEquipe}><span>{$nomeEquipe}{$notaEquipe}</span></label>
    </fieldset>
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

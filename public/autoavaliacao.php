<?php
/** Painel Geral: entrega o painel da gestora (/, com senha) ou o questionário do colaborador (/r/<código>, só com o link). */
declare(strict_types=1);
require __DIR__ . '/api/_autoavaliacao.php';
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');
header('Content-Type: text/html; charset=utf-8');
$c = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
if (preg_match('#/r/[^/]*/?$#', $c)) { header('Referrer-Policy: no-referrer'); readfile(__DIR__ . '/api/_autoavaliacao/responder.html'); exit; }

$erro = ''; $tela = isset($_GET['codigo']) ? 'codigo' : 'entrar'; $pronto = false;
$campo = function (string $k): string { return is_string($_POST[$k] ?? null) ? $_POST[$k] : ''; };
try {
  if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    // só a própria página envia
    $o = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($o !== '' && strcasecmp((string) preg_replace('#^https?://#i', '', $o), (string) ($_SERVER['HTTP_HOST'] ?? '')) !== 0) throw new AaAcesso('Pedido não permitido.', 403);
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    if ($campo('acao') === 'codigo') { $tela = 'codigo'; aaCriarSenha($campo('codigo'), $campo('senha'), $campo('repete'), $ip); }
    elseif ($campo('acao') === 'sair') aaSair();
    else { $tela = 'entrar'; aaEntrar($campo('senha'), $ip); }
    header('Location: ' . (strpos($c, '/autoavaliacao.php') === 0 ? '/autoavaliacao.php' : '/'), true, 303); exit;
  }
  if (aaLiberado()) { readfile(__DIR__ . '/api/_autoavaliacao/painel.html'); exit; }
  $temSenha = aaTemSenha(); $aberto = aaCodigoAberto(); $pronto = $temSenha || $aberto;
  http_response_code($pronto ? 401 : 403);
} catch (AaAcesso $e) { $erro = $e->getMessage(); http_response_code($e->getCode()); $temSenha = aaTemSenha(); $aberto = aaCodigoAberto(); $pronto = $temSenha || $aberto;
} catch (Throwable $e) { error_log('painelgeral: ' . $e->getMessage()); http_response_code(500); $erro = 'O painel está fora do ar por um momento. Tente de novo em alguns minutos.'; $temSenha = $aberto = false; }
if ($pronto && !$temSenha) $tela = 'codigo';
if ($tela === 'codigo' && !$aberto) $tela = 'entrar';
$h = function (string $t): string { return htmlspecialchars($t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
?>
<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex, nofollow"><title>Painel Geral | Contábil Empresarial</title><link rel="icon" href="/favicon.ico"><link rel="manifest" href="/painelgeral.webmanifest"><link rel="apple-touch-icon" href="/aa/icone-180.png"><meta name="theme-color" content="#E9EDF2"><meta name="apple-mobile-web-app-capable" content="yes"><meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-title" content="Painel Geral">
<script>try{var t=localStorage.getItem("aa-tema")}catch(e){}document.documentElement.dataset.theme=t||(matchMedia("(prefers-color-scheme: dark)").matches?"dark":"light")</script><link rel="stylesheet" href="/aa/base.css"><style>
body{min-height:100vh;min-height:100dvh;display:grid;place-items:center;padding:24px 16px}.entra{width:min(420px,100%);display:grid;gap:20px;padding:32px;border-radius:26px;background:var(--bg);box-shadow:var(--out)}
.entra .logo-ce{justify-self:start}.entra h1{font-size:28px;margin:0}.entra form{display:grid;gap:18px}.entra .erro{margin:0;color:var(--alerta);font-weight:600}.entra a{color:var(--acento-t);font-weight:600}.entra p{margin:0}@media (max-width:480px){.entra{padding:24px 20px}}
</style></head><body><main class="entra"><span class="logo-ce"><img src="/aa/logo.png" alt="Contábil Empresarial"></span><h1>Painel Geral</h1>
<?php if ($erro !== ''): ?><p class="erro" role="alert"><?= $h($erro) ?></p><?php endif; ?>
<?php if (!$pronto): if ($erro === ''): ?><p class="suave">Acesso ainda não configurado.</p><?php endif; elseif ($tela === 'codigo'): ?>
<p class="suave">Digite o código que você recebeu e crie a sua senha. O código só funciona uma vez.</p>
<form method="post"><input type="hidden" name="acao" value="codigo"><input type="text" name="u" value="Painel Geral" autocomplete="username" hidden>
<div class="campo"><label for="c">Código</label><input id="c" name="codigo" type="text" autocomplete="one-time-code" autocapitalize="none" spellcheck="false" required maxlength="100" value="<?= $h($campo('codigo')) ?>"></div>
<div class="campo"><label for="s">Nova senha, com 10 caracteres ou mais</label><input id="s" name="senha" type="password" autocomplete="new-password" required minlength="10" maxlength="72"></div>
<div class="campo"><label for="r">Repita a senha</label><input id="r" name="repete" type="password" autocomplete="new-password" required maxlength="72"></div><button class="btn">Criar senha e entrar</button></form>
<?php if ($temSenha): ?><p><a href="?">Já tenho senha</a></p><?php endif; else: ?>
<form method="post" action="?"><input type="hidden" name="acao" value="entrar"><input type="text" name="u" value="Painel Geral" autocomplete="username" hidden>
<div class="campo"><label for="s">Senha</label><input id="s" name="senha" type="password" autocomplete="current-password" required maxlength="72" autofocus></div><button class="btn">Entrar</button></form>
<?php if ($aberto): ?><p><a href="?codigo">Recebi um código</a></p><?php endif; endif; ?>
</main></body></html>

<?php
/**
 * Portão da escala (escala.contabilempresarial.com.br e /escala). O .htaccess manda para cá todo pedido da página.
 * Sem sessão: tela de entrar (nome + senha) ou primeiro acesso (código de uso único e depois a senha nova).
 * O nome é digitado, não escolhido numa lista: a página é pública e a lista contaria a qualquer um quem tem acesso.
 * Com sessão: entrega escala.html SEM os dados de exemplo (nomes, fotos e salários). Se não der para tirar com
 * certeza, não entrega nada. As regras ficam em api/_escala.php.
 */
declare(strict_types=1);

require __DIR__ . '/api/_escala.php';

const ESC_INI = '/*EXEMPLO-INI*/';
const ESC_FIM = '/*EXEMPLO-FIM*/';
const ESC_TROCA = 'const EQUIPE_EX = [], FOTOS_EX = {}, CARGOS_EX = []; window.ESCALA_SERVIDOR = true;';

/** A página sem os dados de exemplo, ou null se os marcadores não estiverem exatamente como o esperado. */
function escPagina(): ?string {
  $h = @file_get_contents(__DIR__ . '/escala.html');
  if (!is_string($h) || substr_count($h, ESC_INI) !== 1 || substr_count($h, ESC_FIM) !== 1) return null;
  $a = strpos($h, ESC_INI); $b = strpos($h, ESC_FIM);
  if ($b <= $a) return null;
  $bloco = substr($h, $a, $b - $a);
  if (strpos($bloco, 'EQUIPE_EX') === false || strpos($bloco, 'FOTOS_EX') === false || strpos($bloco, 'CARGOS_EX') === false) return null;
  $h = substr($h, 0, $a) . ESC_TROCA . substr($h, $b + strlen(ESC_FIM));
  // nenhuma outra lista de exemplo pode ter ficado fora dos marcadores
  return preg_match_all('/\b(?:EQUIPE_EX|FOTOS_EX|CARGOS_EX)\s*=(?![=>])/', $h) === 3 ? $h : null;
}

function escH(string $t): string { return htmlspecialchars($t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

// só o que a página usa: a API daqui, fotos em data: e blob:, e a biblioteca de planilhas no endereço exato (o cdnjs inteiro
// serviria para burlar a regra). Trocou a versão da biblioteca em escala.html, troque aqui: tests/escala/api.mjs confere
const ESC_CSP = "default-src 'none'; connect-src 'self'; img-src 'self' data: blob:; style-src 'unsafe-inline'; "
  . "script-src 'unsafe-inline' https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js; "
  . "form-action 'self'; base-uri 'none'; frame-ancestors 'none'";

header('Content-Security-Policy: ' . ESC_CSP);
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');
header('Cache-Control: private, no-store');
header('Content-Type: text/html; charset=utf-8');

$campo = fn(string $c): string => is_string($_POST[$c] ?? null) ? $_POST[$c] : '';
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($metodo, ['GET', 'HEAD', 'POST'], true)) { http_response_code(405); header('Allow: GET, HEAD, POST'); exit; }

$erro = ''; $http = 401; $u = null; $dono = null;
$tela = isset($_GET['codigo']) ? 'codigo' : 'entrar';
try {
  $db = escBanco();
  if ($metodo === 'POST') {
    // só a própria página envia: um site de fora não consegue fazer alguém entrar com a conta de outro
    $origem = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($origem !== '' && strcasecmp((string) preg_replace('#^https?://#i', '', $origem), (string) ($_SERVER['HTTP_HOST'] ?? '')) !== 0) throw new EscErro('Pedido não permitido.', 403);
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0');
    $novo = null;
    switch ($campo('acao')) {
      case 'entrar': $tela = 'entrar'; $novo = escEntrar($db, $campo('nome'), $campo('senha'), $ip); break;
      case 'codigo': $tela = 'codigo'; $dono = escConferirCodigo($db, $campo('codigo'), $ip); $tela = 'senha'; $http = 200; break;
      case 'criar_senha':
        $tela = 'codigo';
        $dono = escDonoDoCodigo($db, escCodigoHash($db, escCodigoLimpo($campo('codigo')) ?: '-')); // para continuar na tela da senha se ela for recusada
        $novo = escCriarSenha($db, $campo('codigo'), $campo('senha'), $ip);
        break;
    }
    if ($novo) {
      escSair($db); // a sessão anterior deste aparelho não fica para trás
      escIniciarSessao($db, $novo);
      // volta para o mesmo endereço (escala.contabilempresarial.com.br/ ou /escala), sem o ?codigo
      $c = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
      header('Location: ' . (preg_match('#^/(?:escala(?:\.html)?/?)?$#iD', $c) ? $c : '/'), true, 303);
      exit;
    }
  } else $u = escUsuarioAtual($db);
} catch (EscErro $e) {
  $erro = $e->getMessage(); $http = $e->http;
  if ($dono && $e->http === 422) $tela = 'senha';
} catch (Throwable $e) {
  error_log('escala-portao: ' . $e->getMessage());
  $u = null; $erro = 'A escala está fora do ar por um momento. Tente de novo em alguns minutos.'; $http = 500;
}

if ($u) {
  $pagina = escPagina();
  if ($pagina !== null) {
    header('Content-Length: ' . strlen($pagina));
    if ($metodo !== 'HEAD') echo $pagina;
    exit;
  }
  error_log('escala-portao: escala.html sem os marcadores do exemplo; página não entregue');
  $tela = 'fora'; $http = 500;
}

// ---------- telas de entrada ----------
http_response_code($http);
if ($http === 429) header('Retry-After: 900');
$e = $erro !== '' ? '<p class="erro" role="alert">' . escH($erro) . '</p>' : '';
$ver = '<button type="button" class="ver" aria-pressed="false" aria-label="Mostrar a senha" hidden>Mostrar</button>';
if ($tela === 'senha') {
  $n = escH((string) $dono['nome']); $cod = escH(escCodigoLimpo($campo('codigo')));
  $corpo = <<<HTML
  <h1>Olá, {$n}. Crie sua senha</h1>
  <p class="sub">Você vai usar o nome <b>{$n}</b> e esta senha nas próximas vezes.</p>
  {$e}
  <form method="post">
    <input type="hidden" name="acao" value="criar_senha">
    <input type="hidden" name="codigo" value="{$cod}">
    <input name="nome" value="{$n}" autocomplete="username" readonly hidden>
    <label>Nova senha<span class="senha"><input name="senha" type="password" autocomplete="new-password" minlength="8" maxlength="72" aria-describedby="d3" required autofocus>{$ver}</span></label>
    <p class="dica" id="d3">Pelo menos 8 letras ou números. Use uma senha só sua.</p>
    <button class="ir">Criar senha e entrar</button>
  </form>
HTML;
} elseif ($tela === 'codigo') {
  $cod = escH(substr($campo('codigo'), 0, 20));
  $corpo = <<<HTML
  <h1>Primeiro acesso</h1>
  <p class="sub">Digite o código que você recebeu.</p>
  {$e}
  <form method="post" action="?codigo">
    <input type="hidden" name="acao" value="codigo">
    <label>Código<input class="cod" name="codigo" value="{$cod}" maxlength="12" autocomplete="one-time-code" autocapitalize="characters" spellcheck="false" placeholder="XXXX-XXXX" required autofocus></label>
    <button class="ir">Continuar</button>
  </form>
  <div class="pe"><a href="?">Já tenho senha</a></div>
HTML;
} elseif ($tela === 'fora') {
  $corpo = '<h1>Escala em manutenção</h1><p class="sub">A página está fora do ar por um momento. Os dados estão guardados. Tente de novo em alguns minutos.</p>';
} else {
  $n = escH(substr($campo('nome'), 0, 120));
  $focoNome = $n === '' ? ' autofocus' : ''; $focoSenha = $n === '' ? '' : ' autofocus';
  $corpo = <<<HTML
  <h1>Entrar na escala</h1>
  {$e}
  <form method="post" action="?">
    <input type="hidden" name="acao" value="entrar">
    <label>Seu nome<input name="nome" value="{$n}" maxlength="80" autocomplete="username" autocapitalize="words" spellcheck="false" required{$focoNome}></label>
    <label>Senha<span class="senha"><input name="senha" type="password" maxlength="72" autocomplete="current-password" required{$focoSenha}>{$ver}</span></label>
    <button class="ir">Entrar</button>
  </form>
  <div class="pe"><a href="?codigo">Tenho um código</a><p class="dica">Esqueceu a senha? Peça um código novo a quem liberou o seu acesso.</p></div>
HTML;
}
if ($metodo === 'HEAD') exit;
echo <<<HTML
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#E9EDF2">
<title>Entrar · Escala da Contábil Empresarial</title>
<link rel="icon" href="/favicon.ico">
<script>
(function(){var t=null;try{t=localStorage.getItem("ce-tema")}catch(e){}document.documentElement.dataset.theme=t==="dark"?"dark":"light"})();
</script>
<style>
/* Mesma aparência do Portal do Cliente: relevos, tema claro e escuro */
:root{color-scheme:light;--bg:#E9EDF2;--luz:#FFFFFF;--sombra:rgba(163,177,198,.62);--ink:#3D4450;--suave:#5B636F;--lar:#FB5D02;--lar2:#FF7A2E;--lar-t:#B84300;--lar-s:rgba(251,93,2,.32);--bad:#B92B27;--mola:cubic-bezier(.22,.8,.24,1);--viva:cubic-bezier(.34,1.4,.5,1)}
:root[data-theme="dark"]{color-scheme:dark;--bg:#23272E;--luz:rgba(255,255,255,.055);--sombra:rgba(0,0,0,.55);--ink:#E6E9EE;--suave:#B4BCC7;--lar:#FF6A14;--lar2:#FF8740;--lar-t:#FF8740;--lar-s:rgba(0,0,0,.5);--bad:#FF8D80}
:root{--in:inset 4px 4px 9px var(--sombra),inset -4px -4px 9px var(--luz);--in-sm:inset 2px 2px 5px var(--sombra),inset -2px -2px 5px var(--luz);--out-sm:3px 3px 7px var(--sombra),-3px -3px 7px var(--luz)}
@supports (transition-timing-function:linear(0,1)){:root{--mola:linear(0,.006,.025 2.8%,.101 6.1%,.539 18.9%,.721 25.3%,.849 31.5%,.937 38.1%,.968 41.8%,.991 45.7%,1.006 50.1%,1.015 55%,1.017 63.9%,1.001 85.9%,1)}}
*{box-sizing:border-box;margin:0;padding:0}
html{scrollbar-width:none;background:var(--bg)} html::-webkit-scrollbar{display:none}
body{min-height:100vh;background:var(--bg);color:var(--ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;display:grid;place-items:center;padding:72px 20px 32px;overflow-x:hidden}
button,input{font-family:inherit}
main{width:min(400px,100%);display:flex;flex-direction:column;gap:22px;padding:44px 34px 34px;border-radius:26px;background:var(--bg);box-shadow:10px 10px 24px var(--sombra),-10px -10px 24px var(--luz)}
.logo{height:78px;margin:0 auto 6px;padding:12px 20px;border-radius:16px;background:linear-gradient(145deg,var(--lar2),var(--lar));box-shadow:4px 4px 10px var(--lar-s),-4px -4px 10px var(--luz)}
.logo img{display:block;height:100%;width:auto}
h1{font-size:23px;font-weight:700;text-align:center;overflow-wrap:anywhere} .sub{color:var(--suave);font-size:15px;line-height:1.5;text-align:center;margin-top:-12px}
form{display:flex;flex-direction:column;gap:18px}
label{display:flex;flex-direction:column;gap:8px;font-size:13.5px;font-weight:600;color:var(--suave)}
input{width:100%;font-size:16px;font-weight:500;padding:15px 16px;border-radius:14px;background:var(--bg);color:var(--ink);border:0;box-shadow:var(--in)}
input::placeholder{color:var(--suave);opacity:.75}
input:-webkit-autofill{-webkit-text-fill-color:var(--ink);transition:background-color 99999s}
input:focus-visible,button:focus-visible,a:focus-visible{outline:2px solid var(--lar);outline-offset:2px}
.cod{font-size:26px;font-weight:600;letter-spacing:.14em;text-align:center;text-transform:uppercase}
.senha{position:relative;display:block} .senha input{padding-right:108px}
.ver{position:absolute;right:8px;top:8px;bottom:8px;padding:0 13px;border:0;border-radius:10px;background:var(--bg);color:var(--ink);font-size:13px;font-weight:600;cursor:pointer;box-shadow:var(--out-sm)}
.ver:active{box-shadow:var(--in-sm)}
.ir{font-size:16px;font-weight:700;padding:15px;border-radius:14px;border:0;background:linear-gradient(145deg,var(--lar2),var(--lar));color:#fff;cursor:pointer;box-shadow:5px 5px 12px var(--lar-s),-5px -5px 12px var(--luz),inset 1px 1px 0 rgba(255,255,255,.28)}
.ir:active{box-shadow:inset 3px 3px 8px rgba(0,0,0,.22),inset -2px -2px 6px rgba(255,255,255,.22)}
.ir[disabled]{opacity:.6}
.dica{font-size:13.5px;color:var(--suave);font-weight:500;line-height:1.5}
.erro{color:var(--bad);font-size:15px;font-weight:600;line-height:1.45;text-align:center;padding:12px 14px;border-radius:14px;box-shadow:var(--in-sm)}
.pe{display:flex;flex-direction:column;gap:12px;align-items:center;font-size:15px;text-align:center} a{color:var(--lar-t);text-decoration:none;font-weight:600} a:hover{text-decoration:underline;text-underline-offset:3px}
.tema{position:absolute;top:20px;right:20px;display:flex;align-items:center;gap:8px;font-size:14px;color:var(--suave)}
.tg{position:relative;width:64px;height:34px;border:0;border-radius:999px;background:var(--bg);box-shadow:var(--in);cursor:pointer}
.tg::after{content:"";position:absolute;top:4px;left:4px;width:26px;height:26px;border-radius:50%;background:var(--bg);box-shadow:var(--out-sm)}
.tg[aria-checked="true"]{background:linear-gradient(145deg,var(--lar2),var(--lar));box-shadow:inset 3px 3px 7px rgba(0,0,0,.2),inset -2px -2px 6px rgba(255,255,255,.2)}
.tg[aria-checked="true"]::after{transform:translateX(30px);background:#f4f6f9}
[hidden]{display:none!important}
.vt-tema *,.vt-tema *::after{transition:none!important}
.vt-tema::view-transition-old(root){animation:none} .vt-tema::view-transition-new(root){animation:760ms var(--mola) both vt}
@keyframes vt{from{clip-path:circle(0 at var(--vt-x) var(--vt-y))}to{clip-path:circle(150vmax at var(--vt-x) var(--vt-y))}}
@media (prefers-reduced-motion:no-preference){
main{animation:entra 520ms var(--mola) backwards} .logo{animation:salta 520ms var(--viva) 120ms backwards}
@keyframes entra{from{opacity:0;transform:translateY(18px) scale(.96)}} @keyframes salta{0%{transform:scale(.2)}70%{transform:scale(1.08)}}
.ir,.ver{transition:transform 380ms var(--viva),box-shadow 380ms var(--mola)} .ir:hover{transform:translateY(-2px)} .ir:active,.ver:active{transform:scale(.965);transition-duration:110ms}
.tg::after{transition:transform 620ms var(--viva)} input{transition:box-shadow 380ms var(--mola)}
}
@media (max-width:480px){main{padding:34px 22px 28px}}
</style>
</head>
<body>
<div class="tema"><span aria-hidden="true">☀</span><button type="button" class="tg" role="switch" aria-checked="false" aria-label="Tema escuro"></button><span aria-hidden="true">☾</span></div>
<main>
  <span class="logo"><img src="data:image/webp;base64,UklGRuQ7AABXRUJQVlA4TNc7AAAv+cExEP8nFkzmLx1C7/zP/wQkdJyHP+z/XFtp/+/5mpl9ClUEEUGQIoIgNVFjjYpgrFGDJfaarmLsNVaE2GPv3WjsJRprlKJiN/aKNCmidDh7TXn+sdeatfZme5TP5/P9XhH9nwBUWbDunffcfdfdN5+/dycIBKffc9fdd911113rAQ1HP/LOx6//a0/Bb+698+677rj6+M0BJeh5zz333HXXHXefBIXM5vEL3mqACHD40x9MG98RAoVR/3z3vfvHQAGAlp/fc+/vobEGUaE/M2eeCKXxCtM3QY9XmPoUMJ7p9qXNYTCM6VOgK0TWPfpdcnYjRJXuZeVbXZXBcZ6Vp0JV4HnynzBrFvq1uGT2jO9J8noYPOeSb2fMmDmjP55g4p699d/fPQv8zZWXfD07IVneBtjEufKsGdNn3pEiWOsr0oWvG2FwCv2ciZPJf0L6k8tOO3kJOQQKGntxpbtljUPCpX3arLfPp2zhzsAL5KFt12rXXtZZ7nkQgPVGG5xD3tTcaeD40MJPmzCEnL1Ou/btm1Ap6EJ+tJIzGiGlz32yBRo/8Ul/HBk4HjiN/s8wojp8zYS3rYFY0gVA9zkuPJayFyo3aAk8ACgBKddCgOOYcGcMJ2ciUtDxut/0W8mvG4GeK/iFNMml5KH4Df0pwB8994YxuImzlq6Z6CaqEWeQ0xvxIvnnXn026IaGr0KSTOwNlFKuk5LW8mUI52EE+c1GvTbYoF1Kap8kZf0VXNAE3ECejfYfcv7YPedwWpMY7MPlhyxeA6C01lrlWBeiZSdy8Tp4kW7VssXL/wv8lnRcemNvNKTAQONB8iYMJ8PyZYuWHw6TVtL9yhViPvHh6t57LLG8EKrTqyT5dIMYDFjEM7qTt8lPU6IrayNnDHYkF3etIMlPoLHvl2Tgt9sgQv5J3lyRemyWQt8Ug8NIlsmE5wK/+7ri6z9CdXifUzDA8xbon6RqV7Dxr3ff/ddDIHlKcjQ5vREvMtx5/F9P+C3EoP0Rb7DMWR1xbgbeZDgfI8hFJx8/7oQhUHlE4fj55HNXBR6DA8kXNttiMrmneprfbt75l473dmn+CUrQ4dd77PHrMboGDC4lyZthonqYBmBqCI8AL5B7AIACGgTmAp9wNM4nbzBNDdjcOf4Kw8kZiI+AQufNf4aryG3wql/RBxiwyj/emXb5vO8Wkyu/2xr6JyeFESS5uC2kBi50LS3uH3GLG4CGy9jCnWLQeSQqFwe/V8UVAAZ96vhRI4ZUI7X7d35mEz4OS9YCuq4IU7ozctRPUkOdS9yMNjUxntby6qiw8ryTL3+fCW+BwfPB333iKSecOqLL0tv3/Pm2d7iEg3Bu8K+ceNa9S0m3LTAkhEWnn3TSSePaxrSE6Y3Q+PnRG/ba+V3PE4En6S7psNb1jveUdhy1w6jtjnDhqe06Q36CGkZ6zl49AjOv10rjvwysPNEw8zrgXHqmzt8dJQxhZg9IluPMRhiM5cqlJP9d0rJZmfxmHrlsCFL7BN4MwU/Pq1XfJSuWL1my8NN7RgGi8NTKpcuWLPlu6R/Ns0tIhq/P1gZnrFyyfMmSudPO7Q6tMHjFihVLlixeMq9bRJ9FKz9uhMY235GcN7FBRGGbKS3kqv9uCqW1LukhS1feqEtrEgDTvUePHj26GkABQJf1e/To0aP7+u2BHlvustPwNoCg/frde/TosRYADaDUI727Rrbp3qObAEC3rXfZujMggAI22mGHDQGF1FKP9Tvhp+jVKltr5BWkakSKEdSmFgBQAgCi8BP36qUqRZAuKl0ApbVWAgCiKgWZKl2ilJIU0VoLMpXWCpFKyRqHNb3/HwIqb0ldVHGNKqk1xFoNT2mrtIoXEeQ/r+JKrEHeuGKWQoGT806ZNIsh8JtJUyavIZ4y+W2SLL8yOfeUJ7jmfoXLHyqCW4PsU1xu6+ba/D7FrkF2aTZvYudyzX35oLyHHvA4neNzBxx60BriQw48nQz8/siDDj4o58H7IP/ZtJaXYg1yH9JzJoo0eZvMhIprTZNZQ9xgRlbM7mBKJq9GXoPxFVfDYA2xwrCUNhBU+/9mUEYpWQMnyggq1Ro20QYA+v/umZsaoNegidYA9M/OmNxCcnJPmB95orQxxmitpOZEaW2MMVqJtIaUUQDajrrsA5J0znLW1jDyo020EcQqo6V2lNGI1kZVR3IWIbljpPaLEWUEwLr73D6DJK0LJB3LR0KpIqSqNSC5c0nuHyqtAaDT4FFjDz50/9236NsGALSqCdECQPX4+S77HXrwPjuN7K4BwEgVfthFGwDo9/vHvyfprWemJy8BdAFVVsZoVZV6XWeUAOv85trXFzIzmfX8BaPaAFpVTwMY8Mf7Pl7OzGWfPDhuGAAtRem2sW3aiuSTtrlVlrRpW/OlHKI1ADXitEmrSDrrGR0cn+wMk6+pbfHNGqliVGGltnmbczW1zdvwAyQa2PbOb1npnbXOBVZOv3wYoKukgOZDXiiTZHDOWucDSYbXx3UFdCEaW86ZNSd75jf/gsqhsMGMObPnxM6eMxy6QqH7V3Nmz6npGd8cBxOjALTd4ZL3SdK5wPyWHw+DyaHwr29mzil61ufvPn/babv2BKBUIQa/+2bGnNhZcyYJJEbw5Dcz58TO+OYUmB8aBWz1H5LO+sDM4J31pL13MERVQwNHfkLSOh+YGbyzJOed3QG6mFHMuQ10ng2Ze7OsXp41/7c4dPnNrV+TpHWBxVou+Q205JjEqi+fctoAQEshJzHvl7neZt4JPzga7a8mgwvM7y258mwFXZzGsJdJ5wLze0t+vjuUFLF9cD47JOE5qDz9Eu98rAubZvVc4Z2v6SScFyHS49+LSXrrWXgIiQ+nAhL3fLC+4OC9d9Z6ki33bwqoIo4PiY914eNcrwXrY5NwwQ+NwYgPGByLduSLPaALEo2jV9J6FhwsOREiRdAz1nMb6DyWgbGBMasYWNOWF0ZANRy+jKs8CwzBO2utC0x9uruSqBfoWOXgLOmvag9dwF9pGev5Sa5pdIy1vPAHxmDXZbSsYkg4fWPoQkRjAulYRe/4gBGpluNzUDUi6L58tQIw8C3akBW8d9ZaF5jtvv98ygOXnTcCqrZIBhf4/mDoVpbBHo6O1bWcsxFUEQZX0gZWN+GjSkuV6LkldK2su3Q1M2hzO4PzzlrrGFle8NF/77n4uLFb9V9bI3etkLRcuCl0q0pjq3LwrLbjZ2sryWdwLpPAaie8EaZajk9D1a8L4qCAcY6ZK+e898xtF/xxj017d0SkaGPU6kHHBX2hWlFKus+jZ/UtH4fOpbEvbWD1Ex4NXSV6bgFdtybmgGhs/86bT9xw1hG/Gr5+W0QqbYzRSgS5a4mWr5e0tJ40nqVlLVoeBZ1DyQaLvWcNBre8j6gqOT4NVbcuzwNoRCtjjNZKBMXXFBOeAt1q0jiKljXp/cJ1ROI0/k3HmnR8BLpK9GEL6NrouqT2LssHBWhjjFZKUIu1FfziriKtJJHOC7yvDVpeDB2lsTsta9RxK+gqOT4NVRudFtaD3CJKG2O01ANang7TSjI4n5b5Q/ChgBAWd4XEKPNecAUE70MBlk9WjT78AvqHQVSGKKWNMQpVrzEfPjLSOhKsvTCEXM6RZLAhDy2Ph4kw2IOOeYPzJOlcLgY7AKpKlk9A1anL8wBaG2MUIpu7Dx196OlXP34eVB1gCCOhWkUGf6JjzuBJ+83MhSRdHhfeEolQeC7k8iSXzZy1inS5LP8GUyX6sCl0Tcx31sX7fC5ni7s6TtB3A6S36/WzXY8+9+an3p61nKmzGyA1Ely6tS7ks/wrTKtIYVrIE8iXD9uoXePam543ly4HgxsElaHQPwnM6Wlv37lHU3Pvg6YwhByOb4tUy/GJ2lg7Yc3fHmdwztw99/zLRXc9//7cFkZ6a611w6BqJN4VcC90a0hhYxcYH7jqKGSu+wBdDstjYTIMTqTN4fnBpsg8mT7EkbY/VJXow2bQVQNKe+wzNnrfsX+njwpcccTYfcbG/mbfkZAYhacYGZy11nkfWGn5Z5iacHx67H5jx44du89hZz++jD6P5xuQ1pDBONq44MqjoY0SEWWAu+nyPAidofAiXZzn/7rAaBFRRuP3dDkcD4KpluUTNVHgaLoci0qopqDjwmCdtdb5EJjT8kHomrC8BJG9b6bPNasJ0grSeIwuzvFYNCBTq8ZPgo/y/MwgXdBlCUNU8MsHwCBdSriNLs7yyurRh81E14A28Y1m71yL1zUlE6+iNLanZ9Ges5shtXGNaTLpGriALi5wcZfWkKBxBn2U43tiJAsG+9FFBa5aHypFY3t6RluORwnZSq27OIQox+ehqmb5KGohr8ae+bpAULzBubSFMXAz6Nq4CgaZyuBt+hwr14dq/SgMcIy3PBoGkSJt5jLEMPAX0CkG42ijAlf2FBUBjRtpozw/05Bq0fuRouucwkt0xVmeCFNzMPgzbY5VPVtDGrvQRQW29IKKgcZjtFGOe8Nk3JDD8SUoxBrZmT4q8LtONWD5COqcoMsShuIcn4SuPY1fMORYth6k9WPwJ9oozw8E8UYuzWH5+wyFZ+iiLCeKiRJ0X8EQV+4NVTV6P1J0XdPYmZ7FBy5oD6k5hcGMD/ymbevoghyOT0LnwPm5TsoA3qXPcTTylL6kjyE5qBYcH0F9M5hIWwV6bgO9GoxkiPJ8A4LW0HU5LP8Jk+eCXGemCUrTczjulwOCd3ONqAV6P1L06vbdWtUQvEZXDcuzYGrOqP3oomy4FaZVdHf1znMtLrbFnZ7Vbm713lktLB/CavdthyoodF/BUA3H56FqroQHaaMcD24Vafyrepcw7/lZa33LUI/o3VDR9UtjLzpWM3DR2pCakJKk6xJ2cJ6xgcu7QX4MaBzy9JNPxz759G+h65zlA6hjBv+grQo9x0DXBDSyd1wYQpTlfdD4MVDFOkbvhoqpWyLv0OfwIYflhTC1cDVKIiKqucfOd5GB0Y6b/2gQnVfqn+UDKNUrhd5lhhy5HadAVS/w+48+SZ25nGRgtOV90PiRUHg9o3fDpF4ZHEDHaB+mzWSICly2LqRq8d4FRvuwsLtSP91YPoD6dRNtDvY/nTaKjntA10DwmYE5veMu0Pjpht4Okf619Osagv6YPsrzC/wshDjLy2BqoHBLHg2Dn1xCjOV9GFBLv6kdhQGO8ZYXinmHLsrxTcjqw2X7w+CnF4YIerfher5mDA6oHYMjaeOCHwacRhsVuKon1GoSVj4yFBo/tQTOe4Y+wvLWzqyh39aOxl05HN8UjY2SEEXHfWFWDx++6AWtfoJZsNXyELIYVu2xuA4JGr6kj7I8CUZhEl2U5XWrCwOXn62hf3opN15DG8N3l9QhhaEhMDqU+0EZ/Ik2yvN9JasJA/lyL+ifXFau1avFhywG5q0PBn+mjXJ8EQoKPVYwxJDJhlCrCYPljCHQP7UsXx+30UbQ1yONB3NY/tE0GdOon6aNcjwEZnUhLef1h/qppbsMLPsQkbsuCJpn08cELmxA6q/ooixvg159aPlxByU/sXQDbqetaxqbMTDW8/Njjx83btzx486xjPb8zECq5W2kCzloeTf0Ty4yoOxDPTM4kTaqisEPhqpWTpeDlrtA/zhQJq+qYwa309YzjSfpcgSb7vJY/h6mOp4vHPX7o1KPPvvJFfQ5XHi/pH4cFF6fZOPEh9XP85u2xQjaL2DIUbjlfdDVsbwEsRveSRdHx72gfwQobP6XP/wp9g9/+RlU3RKNe2jrwew2xWhsS8/a9JzRCKnSNabJZGrgb3RxNjwN9SPA4FLmvRCmfikZlPhQtwzOoq0RhjASqkpXwSBbGTxFFxW4ogdUK+if1TvPrrKxq+zpWR3m1x9o3E1btxSep6sVy3EwNQQtmwUfRcf9YFo9BjflujffBbSMtTwzq3EmfY5964EMtr5eCdZexFArjo9C1xJgvqCPsry8VXRxDseHoat1apZ8mMPykBwC9UmuIdWDxv20dUpjND1rNXBuW0gtKTxLF+X4NHQr6IRc0yB5JuT6cxoUXqbLcabk6fQ9Q0yg61cLMsT5OmVwIW3NMHBL6FrS8u8cnu8guzUzli4qcFEnSI67czj+NsPgbtoox4eho7RszsC4pV0hVYPG/bT1SWEKXe1YngpTS4K3cn2uIa0dhZEMUfTcVUyUqI/oozy3h844K0fggvYiMQZn00Z5zmisCRnifM3tXxOCdZcx1I7jM1A1pFSPFQw5vjKtH0HHhQxRjo8iSsvmwTM20G0IlaLxa7ooOh4KEyGq4Qv6KMdXIKgeNB6irbWDa0JjDzrWbuDCtSC104BzaJnjE0Fm6wUKk+ii6P22KGVJCU/QRXnOboakKPQuM0T58EWzUlkNOI6O0Za3w9SEjPC+1o6krQGDy2hriJ7bQ1flailJujIGm67wIc7xDUjrx+BC2hzhy3VQkgrRBn+kY7Tj81BIF3mPPoqOt0OMVEgJw5f7kOeY2oDGQ7Q1dkRNCN6kqyXLc2GqciWid/uWgXmegl6NxktJqlhPNLalj6PnuxsBoo0G8IfgQpzleTAZBpfSxtHx+kZAGaOAzebQMz5wU+jakOHO1x+FnqsYasnxZaiq3NxlvXVSu29y8BNkYE7Lq2FWo/NRo6ufoHE6fRw9F53RGwDMVg8xBMZ7/hI6Q2Mr+hx0fGe/jgCw/tkr6RnvOaMJUhPQeIy27hjsS8dobwsMUYFL1oEUR5YXLU5fTjIE5vvdanV5525dCl+nbT2Bwd9pc9CTK16799ZHPiE9c3rOaIJkQMyHweegI7959vbbX1pKeua04UYY1Ij83Ps6dB1tXPU9d4GuRrRzzB/CMKjVhlz1/aLCv108AaaOKAxIQh4Gx9TgmNfyChhkGxxPm4feMdUF5vXcDrpGoPEYbb0R9T59TOCnd91zV967lzLEWP4dpiohm0V6flYSrEbVvaquQOMB2jxkcNY6z/zeDYGKEOn0bfB5yOCsdYG5XXhPC2pGfu59nVHYMGGIsTwCBT5BF+P4GqQq1bX8O8zqFKqYhCvqi5Ih1oVcRTs+Do1Yg1No8xXteChMzUDjCdr6YnAIHWNDGG4aTM4mcyptTODKHlCri3cbQ61O1bS8sr5A42ra2gjOj8ghqs0XwdeGCx82KKkh+UXw9UXjdtoYz68bIcipsQ1DDB33hllNLO+DRutI1Fozg68Jy2uhEa8xhjbUhOUYaNQOFJ6iqycC8xl9jOWD0Mgr6LiQIcbyqtUluJX9RLWSoLEDbagBz686KMkBjUuZ1ELCG6FRSxq/CH41mt6QS2GwD4w7DiYXFJ6ji/F8V2T1SHgsNFpLMDiRSfW8TzaHRl7R+jkm1bN8t1lLTUHjKbrV58tSLoPf00YFbgqdz+BvtDGB5T5Qq0PCu2DQeoLBpbShSt7zQGjkF1nrTSbVspzVGwq1thV9HdG4L87zmzaQfBo70sfQ8QCY2guWj5W0tKZE42IGVxVHHgGDIhU6v0obqpJwxkBo1BgUnqWrG4LGGfQxjk9AI7+gyxKGGMubai9Y8iYtgtYUROM4TxsKC5aL94JBsQpt7yddcc7z9d7QqDmNrejrhsLIEBhreQpMAVCYTBfj+bFGbXlLfnskRNC6AjR++SFpQyHekpMGwaBoBYxbxuBCEcE58h/N0Kg9KDxLWy8MxtFGeW4DXYTBBNqYEOxAqBoJwVtLctnVPaEFrS4YtD3ne9JZH6KCt4Gc9ReBRvGiMPABktaFuOAsyak7AApFbOetj3V+aS6NbZn4SOercbgv+1jrP8+l8bAv+0jnv+0IKUJjNyY+tuwPg8l4zie+ikx/7+y+gEZug+N92cda/1GuV33ia7Xsr6hP0EDPC2eQpLPZniTfP2FtQKGqGtjqn8tIBmczXSBpn9kL0IJCdmTesF4eKLzA+M2r8Dvm/SaPoONS5vwvFIoUrOeY8xHojKmsbsu8N+8+ZrgAWlDEKcw7I9d7rOXr6hREA+33uvUzx9jlb122vQE0qq0U0PtPT85l9IJnTxoEQKNQQafRo3aM374BeQXdx4zaMbYDpCBB9zGjdowevZUgXtB2x/hRYwZACgGw5ehRO0aOGr050gUjR4/asfBRWw/v3R6VRqFIQa8xo3aMHTV6S+TdbPSoHWt11JgBkPoEiAFQGvDrv15+x3333XvDeUdvtz4AGEENKg2g46YHnXntPffdd+dVpx+4WScASuNHsmijBD+w9QYQrZHXaEGNKqOQUxmFKorOXYToeKmC6NwF6LyqOJ1XRShdVaUEVRWdO5fStazqGQBR2hijtTbGaIXaFm2M0VobY4wW/MRdl9aY/v/8UXlL6qKKa1RJrSHWanhKW5VXlCD/+RVXYg3yoIpZBgV2z9ur+z8qbuveq/sa4vW771gxt1/3Ht3zdluZ35KkXbkGeRVJhpW5V6ycyTX3C33+UBH8GuSQEnxe5+dzzf3Ccn5X4ctrkJOKkJTztiRzeufdsPc1dI539t6w9xrivr13IT3nbty7T++cfXoh/3m0lldiDfLGFbM0ClR5G9RFFdeoBrWG2KjhFbPbKa1yI6/B+IqrYZBTqoZKiREULDGC9OoI4qUwEeSXqiFeRCmdqkRQ5RgUW5gICoxDsRKBYiVKUEWFYSltIKh2cauhFFT7YoxEVFMZoyWuhkUbhXhtVDUEkVJMNbUxKkdNSzE1u/oJug8fOqyqgxQg6Dl86LDUocPXhRQh0jgsc+jwTpCUgcOKH9ijGQC0ShGsM3zosOyhgzMHbbj+WgaVWkuGoOfwocOqOjBDawDQXTYcue2YnXYZs/WgrgIARooSbDh8WOXQ4etDipCNh8VuMjh9kwF91m2DVKMiGoYOixxaKkLQcfjQYZXDN4EUIOg+fOiw9KHDe0Lql8HlDKxi4Jw2EIM7GJj5xVpKFWBwPzMDD4YBBPIpq7h81tTr9u8K6AqDvzKw0JXzP5t02wm/7AhApxnczsAqBn6qIIASYL29L33u80WO6X7RB/cfOwSAlkI0hq9k5jfrisolaJzFgr+f/d4TFx8wAICWFIW+npHlHlC5RKvJzD4MOp/B5QxMD7wZpp5dSlsNcmHKbbQZjvfA5DM4ii7D8qCMj+kLcY6ZC6/rB51yPG2G52cnnnTiiSeeeOolD37G9Ln/3E2gM26lrQb5dYUGRj+wiKkhcRWp7rW/dAKkANHmTbo0xwdgiviaPiPwxhNPOvHEE08858ZJS5hq3zqrH6AyEoa0wJVFGJxMl+bDou6iCriUNsPyxh+KwEXvf/B+zv998EJTnmB5AHQehY2WO1+VwPlfz0idl5AuMHhnHbnk99B5LJ9Gdmmr+2it9SRf3xUiuQK/ff+D93P+74MnFERjyNMknXU+eJJfv/LCf9+dk7ByxrENkHwGZ9Ey03Jf6Ko4/gLZ3f4wnYl1JJf/owt0TWgManEhjZaPwbQOLO+ERqFxDH5RL1FxovVrdKyK4x6NbZqampoaO/Q/5GUGpgZLngGVw/EF02BSNYCjggsMzpFXipI8lhOgUaTCnsvpXSDJwOSSEc0A0G6jfW/9ni3ka11F8mgMS1zI8n7eOkpVw3Nn02hSFdD1ZXoGb8npW0HVgGiZQsdsy4OgWw2mBuj4PIxEGVxAy2rtBEH2ifQppLccA53neSikiy7hAjqSdJY3QxVhitAyIqFlavDfbwtAlELl+rdwwRVbNgpyitZv0HmfQcf7YKozBhrpUsLac4InGRIu/zl09QxOoA0+K/iF3ZRqRdHyBJgYjV8GG6q2ixhJVUbjOto02vAyVHGA0u3nM5BkSLgbdI3g37RMt/wzmpQAgChtgN26oUCD02kDGTLouDd0jQAlnEjLSst3jKqawsBVPpA+g44Pw7SGQkZw5WHQWUp1nB4cq7YzNDKN3oI+I/D7TihVARr301bQ+ntgakLQYWEIEcfDmJRKpQCtcmkMKTvLWybRZ3g/t4tStaJkkA8p9BwGVSXRMoUJP72EPoOW+0O3giId32vUkmFwNy1rS20XtbhLdYy6PsP5J6BrZJ2lzAp+5ZEAtFEpgBbkFq1fZxJm6KHOhTQ63gVTO73KDBnbQFfJ4Hhax93xFl2G9wvWVarVs2olQxotL4NJMziY1vvlNSOiS7iVNsP5/ykxVcE0upSEZ8DUBER/4F1G5ZSDOgOA0YJiDU6ldRwDXEibQcdfQ9eIwRh6Vnq/tAukOgoDVnrL26CGJy6k0fF+mNbAXapB5Y1IOPd3wYW0YDkaukKhzxKf8O8v09dI5R+8Z3oo8yjoKqgG/JqelQlndhbJNVE1qLwADI5hOSJ4ct49B/cDAGWkAI3BLc7yGhjd+AF9hg9zOimpBTHAS3QVIeFp0KiOlkm0YWZHVcI5tBm03Ae6FXAbCk5rabyANo0+zOykBBAjk5jwi6Y3q7YTJEV13e1xBqYGS94KhXzapAuw85IQSDrH2cOhkOsCFKvM07Q+g/SOZMtbl+/RFYDWeUSrV5nwi7ZaNLbwLqTR8XaYajSYVA0030FPMljyOmhUx+A4WsdfQYsuvUuf4f28Lkr90Dk+vMGGvXNuoGNWdFdv0KXR8V4YwOAsWsvt8X6VyC/febfynY8XkT4weGcduepsKCkgcpPrSe+dJflYLyjkcbxugw175+wpAESabiedC2lkcI4kv3vi6PUBUXEGp9A6/hIaMLiENoOOu0JXIbv9/u/TeWcdufAPUKiOwobLfcLrYQCNTZ0LaXS8F+aHjnSrWuJXtXzXFZK1vCc2WuZDGi0PgtbYwjvLqyDvVC3W2RCYOv/6QRAg1wvoddDe++yz758vf8WRgSTDC7sDCrlIt6olfmXLl00QQICx75K0zqeQDN56kkvuHwXoGIWNV7mEl8EAEN38CX2GDzM7KilqJ+y2z2/22eeQ0++bSTpWzr24JxSqpPESE37ZTgkAg4toM2i5F/QPXoGuW1R3wSG0GcEv3kB0u8+ZhC/badRS6opZk67cqzOgUcjabzDTMXz87sMnDweUoIgCF6ZAFMy+/2khSWt9YHpwjuRzI6GzRMtUJvyoSQsAaPySLoOOt8AUtTMOYKZz/O5/k6/dZ21Ao0oax9Jabg8NAKIbP6TP8OGbtZX80C2fMTN+xsxPusShhDto0+j4AnArreMomKp5HjNy05/FDlq/GQC0QhHPA+3fD2VnrQv04RwAEI30PEtmzIz/eubrjSmABtD/2Cdns9L6FJLBebYcAJ1hcCKt5za60aQ24Tq6DDruBF3QGOBIrrLWWs8QpvcGAC2okpJ+y33Ca9BkUhv1thF0vAvmh83ynqZ2TfHNTQJEad3uU/o0Wv5hF1rLa2Ckao7bI7cyWpCer4QNv6VnqucxaFLIjrO8pKldU3xzI7JFKwDtfvb7O94n6UIaSUtuD52iMHCVs+EkRL9Fn+HD1x20FNWI8UyY6vnReqpBkFmcxgtM+Cqiz6DLoOXu0D9wd0Ch0Ailsal1IS2EVcuCC9PbK1ULu6qSihfE5lMG25R9SAmOh6JU2EVQqKYyCgBk+FkfkT6Ljp81iQAQLZPpWL768ssvy7zi4hcjaHk9TFHG4F7aFDq+1RGqahp/pvV85pIrLsu8/PLrLLN9mN1JyQ/bnVKSvLlgcAJtWmVwHA2NWtgZGsUXAIMDaEMFg+PeMEVNkJLkjQMgymgAjUfMo8+i41gYAAZ/pQ3WMqd1WXQcDV2QFt0whS6Fli83i6qSkn7LXHCWOa0NGXS8FeYHDgaFRsHg33QZITheD4M6hBLOYJJC75MxMEXBoGBRaZWiDNDvC/osG66tUBiw0gUWGbJ8+KqdkoKg0PVL+hRa/lsrqY7Gc3SBVbXcBbq1o2TducGn0YcZHZTUJTG4iTaFPizfEqaWRGtAIgBIA36exPABaEBjEm1YdfbJp5wcfeqJlzFk0PJqmKKgMXhR8Cm0vA9aqqHxBzrPu0489eT4U06ZHXyGDzM6KGnlQONXtBmWv4JGXYJo9SxtCj2/HwZTQwA69ICOAjSm0mWFO2BgcByt5XEo8D66DDpuD10UDEZ7F1KY8CYYKU5Jn6Xe8hUUuDttBh1vhGntwGAibYrjTTCoU1DS8QO6FDrO6Q9dKyLddr5+9oz1YbTEGLwYwyNglPRf4S2fQ0PJ5Gww6y70PsOHz9pqKQoGR9GmMeFlMMVpPEvrVg6QBpO3EffSZdByDPQP2F26UedX+UTrV+lI+jCro5K6BY2+8+lT6PhlD+gCJupGnd/IniT55WgA2mglIko3oO/yENIsZ7QX0XiJ1i/eQBRyaxxCl0HLK2EKQwkXMEljwnNgitI4mtbyLzDIrVTXBd5n+DC9vZJcN+lGnVfq1S0oOA8U+i31gXTcBRr1CxpblX1IoeX7naHynYdCFX69gJZ8Yq9OiBz4Dj0rQ8KWbaE0/kJreRg0CtR4mi6DLmwDXZgY3E2bFiz/ilIxSjZY4i2fgUGBGgfRZdDyOphc16CK9cXx6S233Srvllv3geSCwYG0dLwVBvUMBr+lDSm0fK0dVA7Hu7bcdqu8W27dExobPkoGcu5jp+0+ZL0OHXuPuWoZA8ngLTlze2gl/ZZ7y4dgUKSS3st8yPD8tFmroiC6NIk2hcHyKJQK0fgPrV/UU1QR0HiSLoOOO0DHOT625bZbxW+5dRdI/bjEtbh071jolTAGt7hVbkkEDG5li5/dSUnWWy5x6S3uwIwPXeLSy+5XVRrnWlx62T0bgRJOZeJSfQufNRCDm12LS/eOhZ4Lo4Gdnw1MDUvmLVhF0nprHckV13SFhsJzbPHzuypVCDSOYdml+zInwqDxK5e49MSNzoJCl8+ZeOec8zbx+0Ar9F3lrEu1blkPlHAEywkPhkahSjZYaq1LT9xnzdKAS1yLS/eOBe4HUz+uYrWvrriXJHtEiG77Mbk7NLI+YexhGTMYu1uVTmbs1BgY3MDY59urEu5htc+HgVLAyAvfTpg7efPsDQENjZNJci9oFKxlCqPHQBoXMHbnCGhs/D1j94XBhoxeHzIgIfkADArW+BOjb0EjrmJ1968fGsdNmzot+7UCp04bB61x1rSp015aJwIaw6f9HRoRd017dVr61Gm/gk65f9qr09JfmbYFVBU0fjtt6rT0V6ZdHSVK3THt1WnpU/53LEo4c9rUadmvFTh12pHQALQAGHjQpU++O3PhshUrFs/74rWHLtpvIwBaIOg8+Z0337sMGkUrDJ766mvT0l+ZdruRhkenvTot/dVpm0NlwWDUq6++Ni311dde6i3oMXXaa9NSX5v28jrARe+/+e7LXUQVBYW7pr06LfW1116ZNgA4btrUadmv5X5l2ijoerH6CgDBD65BLSuD1ObO63Vfr0t7g1SjUKlRKahZQTUV4g0K1KhtjdqtB1L9CqmMgxKFaInOkuiqSXQOURILAFL9DADKGI1s0cYoxCtUU+IBQKJzQEksKiUa6SJVURINQKpcV370iogSEcGPz59AfsT+/4NQlbmUhtIpqjJFK2iVS1XWgCillLRqVOVqIUZEt+YKFVRKRaSgUvL8FFo3tNEi2qj6Ij379unTtzlO0PPGN188HAKU+vTp07e3BhRGP/HWg5tDxZneffr06VOqlmDtvn369O1aA2K0iNZSnGijRGmj6o/06tunT9+m2hN0+ccbk48V+QHQgkylakwZY3RRgoZPk5aWZDR0hEibD0nyMDRg4yQpJ993g8GmgeTyfqIiFHotS8rJyr5Q1TG4IFm5MrkTuloKmVKURraW+iJonp60tCTbQgNQxhhTK8q8TJInQdc9DWx2xoNTXnn87J8DuraqKmiYTpJjojS2ZeLL7lmUMIgkV6yHBvzdr/KreAxM1AYJSd+vehPoPe+tmkLbo+6fOvmuAzSkEBE07XrJU69O/udfNgBUvZlDkr9MqWWFQbQuse9C6p3Cdi8w88khkBpS2O3iCy/+A6SwL4NzIU5hGJ1dxQfQgEEh+LC04lS22BYelGdV8CGpgYtCkoR7qqWw2SdMndxNVAEKOPpTpi+9vCOkzswKzoUKhU0vHv/3MxogtdHL+6SFL0PVOY1zyGCTcjmxgcuO1Kp2DB4j+S5UYV/Re8ZBya0kl2wmJQwiA5etBy3dPiU5rb1IXAsDbS3QWlZLSf9FTCzpEr6oChB0fJx0NimXE0t+sLmo+jKb3rPC4DySK9rVBhQuJtkyBrq+aVxO74IjyeBbONVkiDZaS4SISIXSRkuaYIpdYf8rWiRNlDZaSy6jjVZpIhj799P6Q1SECDr/5eKj2kKQKspok0uUNlpLnGijS/mUNlrl0niM5cB/PxZCwu2h84hq9yoTHzxJOr+KZ0KnKW20ihERASDaaBWltNFK0qQyRSpzyc12pZ3RTpRkiNJGqwgRkQqljRLBrhPOHgpBumhttKo7GkcyCQz87rlH3iP51TpIURqpWjLStaBSVygpTWfCl5GpDNK1RO2kBQBEVWQKoiCI1qiUvlHKIF1LlmhU6glxWlApOk6hZzlYngncyFXhbJg8GvezzEB++dgTMxj4TyhUakGqzkrXqBSVoZFupKLAKNF4jgnnNCNTDFKVzkgXjVhBpRhBqlL1Rcl6S7wPnhO6ArLD+3YYNABooMs2++z18zaASlHNzc1NooFBe47dogEKleuvoOWU5rbNTYBSgOo/et+9t+gISMwOaP7FPrtvBKiUxvbt27fVedq0b9++WVIU1M/G7rkJOq6gTxMFSP8x++69xVqApCmg25h9R62DM2NEAf133e9XfQEdpTGajsu7KHMUV4VLcmnsyYSB3x/cBLQ9esU7zUoAiAL67LTfbhsDkBTTpqm5pICGzcfuuQkgKQrYaOf99hhqAA1IU3Nzc7NUlNo0N7cpxQHmUzp+07m5TbMAUIDaZPf9RvcEVFpDm6Y2WoC+e/5mhJbGdu3btzMVGsB6W++97449AVVXDCbQ0nEcoLRg7S2hAEBj2N0LSfLriV2hAYWBs2bNnLkxdp7kSH68B5Tg8je+IsmWWTNmvdEMYMSlHyYk+c1lHSAZwY88+nOSyTMjoQDBk7O/nj57LBoiDPrPmjVz1pc9oACFA94j6Z8a8VUWMOKSDxKSnHtZB0iFwjrXfU9y/jFHR4hgz0kJyZbnt4eO2yVYftdF42G2cFwupd8JLvhlmwJaA0P7QAEQYK//riLp3vq9QAEGh8/+avYk4NhPSfpn+0EBUNh/WkKSH5+zDhS6fjpr5qxZ/aEMLp49ffrsc1CKkOOmfexJutkzZ83oB6XQMO79QHL5MztBBNC4efaXsy9GhxtXkgs74J+zv54++yhoAN3GTVpKkssfHwFVRwTNs4J3/A9KCoAGFABoHFcmfZIEcuZ20FAYSpJ7n0EG5zy5PUp4i5EL2mHIfY5kkthAvtVZSRrL/yOddeTK0VAQvEOSh+UYzMoNoKBxKRmc9Vy8iKHCyJD7HckksYF8q7MSQKH/56S3lpxFponSN5JMWhKSx0BHKIxgCGE4TqBzbiOoOI1f0NPxBDQKIBoQACKNd5J0iSX5QjcoGIwjuWLwU6R3LvCrziJQuIJk0tLiydm/FXRPSHJwxe0keXUU7mDsQBj0nUbSJo7kVaIEGk+SfKrxVbLsJgMvkeQJKEmnC74lacvWkytGQdUPja0Z6DlKDCpFA4DGCQzWB9L7hKu2gFIY4r33C2gdHZnwXa3xsrcpwYVZ7bEvXYslyRBaeC90BpmQ9LT8vocowTSflP3BOQZ57/zKXlAaJzPxdKQj00rYh67FkmQILbwXGqI6fsYkeJIJszTupnWeZLCev4LOEjTNZMIbrqIv81JoMcYYlWFwHm3g/PZKUKkUANHqcVrnSDqf8H9rKTH4iy/7lu/YEujJFk6AMTiYiQskmazkEcB6S73zflDFTb5c9pfHXe+TlOCDGwDV/Wsm3pF0zvI2aGg87Fv85Ou50pbdNcAzPin741BCtzJbyiTpQ8J5nUXqhsE4Ws+5bSApqRqb0QaSn88iafl1e9EYwkpHWpL0HAlMCjFtBM+TnPf6e2SgC4Ogs/jddDIw4bUwgtfpLA/JQwa29IKRjRIXGLjgazKkKYXnSM57/T0y0IVBUBqXMWEgpy9klsbRTAI55bZJpAsflUQyYHAVLUlv+URJCeI1nqKz/Bc0YjVOZZmBLZ8sYmCZd0EbHEPLSkeSPnzZIEre8i7wlfHXfUxeDoP1ljOQKTfTWl6RI8ThaSYMXPipZWCZh0NrPEJHR0uSfwKepbMcB6PxF5LL3n19CQMTngRTR66idXwJCrEKz9IFP390qc2fvGfCk9GQEjyvHNHvDHpa/g6678Cz6TzfHLjxwA2VwubuqV07QW//fQiWJ6GUEvzKcV0at/gq+BAWdoSqTgnX0dLzzLXajHwo+DSNzd2/d+0Evf33IViehAast9wHzy+2aOx8yJwQKox0mOu9dwcD+CO9447QMb1bAr0lbyuJQvvj/nrcX3eBSoF8QG95hpgYQdclPnhO3qih2+30dPwZGlMCvz9mwOBH6QJdf6DLYjp+DqD05yeMUlVS3QceSO85f8TAjQc2YwwtPf/RpbTJ2/Tez2orJoWOL+235QF9JEJU41ef/6GnSO/JwbkwCaqO3FPxMHSMwgAXguOBUMCNtD58qFVF8PZQAHiP3vI8GOAIWseXkDkMqefTWt4Dk+J4FKCwMz09d4SpjjTPDt7yXkDQtcw0AMOQej6t5T1oxBG09G5zCDCetqIR+9NZXoLK19kSJsJkKHS613oGv+IQiBjZkyRPhqkQNM+qOApRBn+gDWFpDyioj+ktr0JThQ+zBwPok4TguQ3QdRl9+HYE0qVKGtisYrYCoPCvYB3fABQGtgQ67oXGFMe7UKkiINhoLVQOpfec2xZSLzTuq3gozuAo2sAFbbUy+hf0gW4jpHBxW61L6n5ay8tgGtQfKiYpoxQADaD7mBNueIvB8QXoFM/ttFGqeS6DDcehVB0MZwie2yijVZ+WCA2g+5gTbnibwfEFNOCWYB1fhZGSvijrpmA9DxoydPCwTZ5kmY9Dpyl0f58huOBbxqIBGg/YlcmidSBpbedUHBmn8UCwlo+ghAacRev5npgKx2fQoFWbOfSeO8Ko97wLXHHtNgrQ1TPqlxVz2iut0TST3vIYKcHgRTobrknz/LJZStpIFBSA9pv/7vKnyMBV60OtJiFJQg6Dmyueh4q7hNZxKgSCdZYweO6csaQbROPeisthDH6fAgUACm0Of3YJUx0nQWXsBA3BNDrLCVXbiy5w2boQhQ0iFNoc/uwSpjq+BIP/0lleLQYGGSVMoiMD0x0nQaWIanydCUkfyCPQoPq1BMs7oZGmv6g4OU7wDr3lOWKg5dd0gd91QtqLSgkav64YhQbsR+cCyXeObQNVNY1tUtpCFPokDJ47QMPIZbSOz6FUYXk+SgAQJcAOd8xiaqDtlyMEF2qFzjHXubSeX5UgUTdXPCkagrZzGSwPyOpaBYUt/0fSFzAGGkr+W3F51Q6hDfymTQ6FLd4n6SM03qK3PBdRBu/Qk8Gll93LGQbHMAn87l90wfNk4F5a70dkQPAKneUtUQL1ecWxMNDYlj5wRY+MF1AxI00rnEZ6mwTyg59D19QQMpAjoWDwt4rXYdLOEJNH0OlfJF1RZOCcWkmSfPvSMfhhSqdpgcH1Fc9AQdB+PoPjPjWg8bOVtJZ884p/0ecTvFZxUdUOqljQIa4kI1fQWvLNKx6gT3u94qI8b1bEPgudIvK2d46H4X4mwfHqfekt74dGusHNwXp+blSaaAjkk4oTUnaoWNatICjsOJmk8wm/7yNxt1RrUGAI3CzlvIpXss5CnpJq8xqdJb+686JyESG4MKsWBOtsPHDgxutCYhR6rmKwvBYNFUoAGJwVrOf7IlDSu8zguXV1XhYFKExi4vnyZoJDaON+BS3SNJvehj9XbWf6wHJvUQp9MoxMYuL58qaCw2krDP5DZ3lnhUxIa8DTdIGn77X3nql7DYdUCLospuP0kjaPM6En6UO5r6iIg+jouTsaKjSgoDCJzvIKMTDqEFrPWc2qIGkAtr3hOwaWeRMyhkGV1PXFzW4LEXRdyuC4pzIwuJXW8mE0pJ2ZqwknsOzDvP3boFNLLqBx4MCBG2+osJoqPBMcfbIdlDEKOK6DlLArXQjl3qqhCfvTBS7pUtjvKl6F0SX0SoIPszuiuXR4nl/qxkZsQU/PrWFyLe2hojb2DI5j0dSg1slAryT4MKcjmktHpzXgmmA9P4MxTTg3rQkTgrX8G3Ir9FxBx09Q0g0P0NMHOn84GnSGoMuiEHz4rBO0MYKef4Y2uCpYx7dRMo24k9aF59BQEAAD9Lid3oePFNZdwuC5lW40eJQubjudtaC91kbkneAsr0SjMfI5veWZaCyqAZO989wdpcbuRdSyKKWU5NAYTcvAxfsLgMGP8n4o6fht8I63Amh+L3gbnkSpqH3pQviuAwBsyuD4JgBcSxf3JwDyAp0Pc9pAxQyuWLkWYqThy+BdeKME4K/Bp23K4PgWAFxHl/ZbOnoeDWDtt4KvaMCW9MG3bJfWWes0QfsF9N7vDADnOU8ytBzXBZEal9LS882RALDL5/w9GrADHT0PBDBiRQiWf0ZTIUaVLugNCDCPjl8ZtJnDYHkJgL96zxjHrWAUhpEh+BEADM6jDWFRfwB/oqcPQ1EqyuBDuhB6AdjD+QJUZW0Uq/EAEwbyf7dd+0LCMi9UDTiPCT3/te/h0xhouUNRCiMY6PnkllvvgYGeIbjTBm97Pz1j6N0/DzvyZXpaXgQjMRuUGXy4ZHhMAy6jZeArvzv4XnqmDfQMwZ4+eNv76Vmh0WWxDyHYf/z2hM/oWWGUTKUNXHHOz3putO/zb2glKdD4T3AhLDpmQO8dr3OBPpCcd9ueImmi1p5NR0//0nW3vENatzOMfp0uhPLEvU+ez+D9gk5SKqQBF/Lbc4eutfaRZe/8a9B4LTgGf/eFz9OFDP0JvQsPb6cEnRYxeL49erN9GtBzhQuBs8btfYXztHwKShdVwpvBez788+F/a/GhgNVcVKcPmITgWemc40jodh8zYSDJEMq8FVoVI9LwhXcMJOeWGqZ7z+yodE/HBeuIijBomO49LZ8HBmdo6bPKeQaSdExTDV95z+wKpXEhy4ys0BojbXCB5ApH8mCYrJ2YBJJ+FUnvSBsc+SBMGjS2KdPSszL4Mue00djUBcfU4C1/C20KwW6uheS8hWQo869owkVMmOrIFKPxpLf0XNAAjaeDZer6wLFMQmCq5bKNpLgmXMOE2fUGCt1fJb2zSWKdJ08ySmPATAaXWGsd+VSTEoVNnLPu+5S7XUuLuxQGGkfTueCcW7kRjqf1wXrLVd+5snup4nNXdrMYWhLnHcNO0BC85sot7mAYg3+wHJz9UGOwc9at6AWl8QfSBZeUPZc461r6oYRjaX2w3nLVd67sXoQS1eYtWu+TpIV2hWtxd0FDYz9P75JAlsv8rr1IChQuJZ2zpC178vW5pG/xe0ZAY/S3pHM2Sawjvx0lSuOAQO8SmzhHng0Ng7+4lrJ7LuUrlyRuB8iDpCsH0jnP15uVRt8ybQhJS+ClM90qdxmMwSFMfHAreqGEbUkXnEuSndCAK0lnE5s4z1U7QUHjIVducWdk/ceVW9xxaMAgRxucd+RcZ11LfYFCw1nfMPPNMRBAoceDganLLjIQKAwjybBuxSMkeR0MoHAZ0w+Evomp7428m+SbFQtIHnDgclZ+/StoQPAhSR4JI9L1Q1b2xlBW9oaCxjHLWJmcegBJ9odSciNT3xt5N8nXoaDQ9RmmfrzlKyQfhgY0tn6Nme8d2ijIVDjpO2Z+9Eese95X5PJ1IFnQ2OCOFUx3D/SFABrbvc306QdAAwYnkOSrKd+R5E4wTcd/xcwHO0OgcWCZlcuOxSckr4eBMo+zcmdohT+XmToBJYXfz2H61E2hAY3/kOT5WVNI8mQYjQNXsvK7g8eSZP/6AgV0+9Mjn86f/+HdYw00AChgh5s/mD/39QmDAAEE3SZMuGjCOe0gCvtPHD9+4m5QAAS7PfTVgrlvXDtMFA5+ee7cyX9pgzETL5j4ewj0yRPGT+iF4bdPn/fWuV2hUfmXiePHTxwJBcG6V386f85LG6DbhAkXTbhgLQigMeTaD+dNv3tLrDfhognjO0NEcNBLc+dN/ksbjJ54wcTfQQAFHPrMrPlvnNIR+028YOL+UAA09Nh7Ppo/771b9ighWqHPWS/N+nbu27f8phkCdDzwqfshiNXAkL+9MOPbuW9cuRWgAUCj4eBHvlww87nj1oYGoLDlxPHjJx4NAcypEy66aOKGUEDHQ+7/dMG8924eDQgAja0f/Hr+pzcNgzps4gUTd4eCoOGs9+Z/8/o20FDY/I5P5s97944doaDQ7aT/zl7w+QP7KmgACgdPHD9+4g5QFYIjJ44fP3FrKGhsdt/0+R9cuiHWn3DRhPGdITUBAA==" alt="Contábil Empresarial" width="506" height="200"></span>
{$corpo}
</main>
<script>
(function () {
  var h = document.documentElement, b = document.querySelector(".tg");
  function por(t) { h.dataset.theme = t; b.setAttribute("aria-checked", t === "dark"); }
  por(h.dataset.theme);
  b.onclick = function () {
    var t = h.dataset.theme === "dark" ? "light" : "dark", r = b.getBoundingClientRect();
    function fazer() { try { localStorage.setItem("ce-tema", t); } catch (e) {} por(t); }
    if (!document.startViewTransition || matchMedia("(prefers-reduced-motion: reduce)").matches) return fazer();
    h.style.setProperty("--vt-x", r.left + r.width / 2 + "px"); h.style.setProperty("--vt-y", r.top + r.height / 2 + "px");
    h.classList.add("vt-tema");
    document.startViewTransition(fazer).finished.catch(function () {}).finally(function () { h.classList.remove("vt-tema"); });
  };
})();
document.querySelectorAll(".ver").forEach(function (b) {
  var i = b.parentNode.querySelector("input");
  b.hidden = false;
  b.onclick = function () {
    var ver = i.type === "password";
    i.type = ver ? "text" : "password";
    b.textContent = ver ? "Esconder" : "Mostrar";
    b.setAttribute("aria-label", ver ? "Esconder a senha" : "Mostrar a senha");
    b.setAttribute("aria-pressed", ver);
    i.focus();
  };
});
document.querySelectorAll("form").forEach(function (f) {
  f.onsubmit = function () { var b = f.querySelector(".ir"); setTimeout(function () { b.disabled = true; }, 0); };
});
addEventListener("pageshow", function () { document.querySelectorAll(".ir").forEach(function (b) { b.disabled = false; }); });
</script>
</body>
</html>
HTML;

<?php
// Roteador SÓ para teste local (php -S): imita as regras do public/.htaccess que importam para o /onboard.
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$root = rtrim($_SERVER['DOCUMENT_ROOT'], '/\\');
if (strpos($uri, '/api/_') === 0 || preg_match('#^/onboard-config\.php$#', $uri)) { http_response_code(403); exit('403'); }
if (preg_match('#^/onboard/?$#', $uri)) { require $root . '/onboard-portao.php'; return true; }
if (preg_match('#^/onboard-teste/?$#', $uri)) { require $root . '/onboard-teste-portao.php'; return true; }
// pasta compartilhada /equipe/: nos testes vem de uma pasta com gente inventada (ONBOARD_EQUIPE), nunca da pasta real
if (strpos($uri, '/equipe/') === 0) {
  $d = getenv('ONBOARD_EQUIPE');
  if (!$d) return false; // servidor aberto à mão, sem a variável: vale a pasta gerada em dist/
  $f = $d . '/' . basename($uri);
  if (is_file($f)) { header('Content-Type: ' . (substr($f, -5) === '.json' ? 'application/json' : 'image/webp')); readfile($f); return true; }
  http_response_code(404); exit('404');
}
return false;

<?php
// Roteador SÓ para teste local (php -S): imita as regras do public/.htaccess que importam para o /onboard.
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$root = rtrim($_SERVER['DOCUMENT_ROOT'], '/\\');
if (strpos($uri, '/api/_') === 0 || preg_match('#^/onboard-config\.php$#', $uri)) { http_response_code(403); exit('403'); }
if (preg_match('#^/onboard/?$#', $uri)) { require $root . '/onboard-portao.php'; return true; }
if (preg_match('#^/onboard-teste/?$#', $uri)) { require $root . '/onboard-teste-portao.php'; return true; }
return false;

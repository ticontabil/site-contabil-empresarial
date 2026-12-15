<?php
// Roteador SÓ para teste local (php -S): imita as regras do public/.htaccess que importam para o /calendario.
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$root = rtrim($_SERVER['DOCUMENT_ROOT'], '/\\');
if (strpos($uri, '/api/_') === 0 || preg_match('#^/calendario-config\.php$#', $uri)) { http_response_code(403); exit('403'); }
if (preg_match('#^/calendario/?$#', $uri)) { require $root . '/calendario-portao.php'; return true; }
if (preg_match('#^/painel/?$#', $uri)) { require $root . '/painel.php'; return true; }
if (preg_match('#^/pedidos/?$#', $uri)) { require $root . '/pedidos.php'; return true; }
return false;

<?php
// Roteador SÓ para teste local: imita as regras do public/.htaccess que importam para a escala.
// Usado pelo php.mjs (PHP em WebAssembly) e também serve ao php -S.
$uri = rawurldecode(explode('?', $_SERVER['REQUEST_URI'], 2)[0]);
$root = rtrim($_SERVER['DOCUMENT_ROOT'], '/\\');
$naEscala = stripos((string) ($_SERVER['HTTP_HOST'] ?? ''), 'escala.') === 0;
if (strpos($uri, '/api/_') === 0 || preg_match('#^/[a-z-]+-config\.php$#', $uri)) { http_response_code(403); exit('403'); }
if (($uri === '/' && $naEscala) || preg_match('#^/*escala(?:\.html)?(?:/.*)?$#i', $uri) || $uri === '/escala-portao.php') { require $root . '/escala-portao.php'; return true; }
if ($uri === '/api/escala.php') { require $root . '/api/escala.php'; return true; }
if ($uri === '/apresentacao-portao.php') { require $root . '/apresentacao-portao.php'; return true; }
if (preg_match('#^/(comercial|integracao)/?$#', $uri, $m)) { $_GET['arquivo'] = $m[1]; require $root . '/apresentacao-portao.php'; return true; }
if (PHP_SAPI === 'cli-server') return false;
header('X-Estatico: 1');
http_response_code(404);

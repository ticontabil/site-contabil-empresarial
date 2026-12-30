<?php
// Servidor SÓ para desenvolvimento, só neste computador (na raiz do projeto):
//   AUTOAVALIACAO_TESTE=<pasta dos dados> php -S 127.0.0.1:8795 -t public tests/autoavaliacao/roteador.php
$u = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (stripos($u, '/api/_') === 0) { http_response_code(403); exit('403'); }
if ($u === '/' || preg_match('#^/r/[^/]*/?$#', $u)) { require $_SERVER['DOCUMENT_ROOT'] . '/autoavaliacao.php'; return true; }
return false;

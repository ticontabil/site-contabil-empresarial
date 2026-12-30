<?php
/** Entrega o painel da gestora (/) ou o questionário do colaborador (/r/<código>). Sem senha nesta fase: só abre no servidor local. */
declare(strict_types=1);
require __DIR__ . '/api/_autoavaliacao.php';
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');
header('Content-Type: text/html; charset=utf-8');
if (!aaLiberado()) { http_response_code(403); echo '<!doctype html><meta charset="utf-8"><meta name="robots" content="noindex"><title>Acesso restrito</title><p>Acesso ainda não configurado.</p>'; exit; }
$c = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
readfile(__DIR__ . '/api/_autoavaliacao/' . (preg_match('#/r/[^/]*/?$#', $c) ? 'responder' : 'painel') . '.html');

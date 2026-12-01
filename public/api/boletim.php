<?php
/**
 * Prévia do boletim diário: /api/boletim.php mostra no navegador como fica o e-mail de hoje,
 * com as notícias reais do cache. Não envia nada (o envio fica para quando a ferramenta for escolhida).
 * Pela linha de comando grava a prévia em boletim-previa.html na pasta de dados.
 */
declare(strict_types=1);
require __DIR__ . '/_boletim.php';

$html = str_replace('{{DESCADASTRAR}}', '#', htmlBoletim(noticiasDoBoletim()));
if (PHP_SAPI === 'cli') { file_put_contents(pastaDados() . '/boletim-previa.html', $html); echo "ok\n"; exit; }
header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
echo $html;

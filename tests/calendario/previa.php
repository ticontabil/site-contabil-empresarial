<?php
// Testes da prévia de link do calendário (sem internet): php tests/calendario/previa.php
declare(strict_types=1);
require __DIR__ . '/../../public/api/_calendario_previa.php';

$falhas = 0; $total = 0;
function ok(bool $c, string $msg): void { global $falhas, $total; $total++; if (!$c) { $falhas++; echo "FALHOU: $msg\n"; } }

// ---- links aceitos e recusados
ok(calPreviaUrl('https://www.youtube.com/watch?v=dQw4w9WgXcQ') !== null, 'youtube https aceito');
ok(calPreviaUrl('http://exemplo.com.br/pagina') !== null, 'http comum aceito');
foreach (['ftp://exemplo.com/a', 'javascript:alert(1)', 'file:///etc/passwd', 'data:text/html,x', '//exemplo.com', 'exemplo.com', ''] as $ruim)
  ok(calPreviaUrl($ruim) === null, "esquema recusado: $ruim");
foreach (['http://localhost/x', 'http://127.0.0.1/x', 'http://10.0.0.5/x', 'http://192.168.1.10/x', 'http://172.16.0.1/x', 'http://169.254.169.254/latest/meta-data/', 'http://0.0.0.0/', 'http://[::1]/x', 'http://servidor/x'] as $interno)
  ok(calPreviaUrl($interno) === null, "rede interna recusada: $interno");
ok(calPreviaUrl('http://usuario:senha@exemplo.com/') === null, 'usuário e senha no link recusados');
ok(calPreviaUrl('http://exemplo.com:8080/') === null, 'porta diferente de 80/443 recusada');
ok(calPreviaUrl('https://exemplo.com/a b') === null, 'espaço no link recusado');
ok(calPreviaUrl('https://exemplo.com/' . str_repeat('a', 600)) === null, 'link longo demais recusado');
ok(calPreviaUrl('http://8.8.8.8/') !== null, 'IP público aceito');
ok(calIpPublico('8.8.8.8') && !calIpPublico('127.0.0.1') && !calIpPublico('10.1.2.3') && !calIpPublico('100.64.0.1') === !calIpPublico('100.64.0.1'), 'IPs públicos e internos');
ok(calPreviaResolver('127.0.0.1') === null && calPreviaResolver('8.8.8.8') === '8.8.8.8', 'resolver recusa IP interno');
ok(calPreviaGet('http://127.0.0.1:80/') === null, 'busca recusa a própria máquina');

// ---- YouTube
foreach ([
  'https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=10s' => 'dQw4w9WgXcQ', 'https://youtu.be/dQw4w9WgXcQ?si=abc' => 'dQw4w9WgXcQ',
  'https://www.youtube.com/shorts/dQw4w9WgXcQ' => 'dQw4w9WgXcQ', 'https://m.youtube.com/watch?v=dQw4w9WgXcQ' => 'dQw4w9WgXcQ',
  'https://www.youtube.com/embed/dQw4w9WgXcQ' => 'dQw4w9WgXcQ',
] as $u => $id) ok(calYoutubeId($u) === $id, "youtube id de $u");
ok(calYoutubeId('https://www.youtube.com/watch?v=curto') === null, 'id curto demais não vale');
ok(calYoutubeId('https://falso-youtube.com/watch?v=dQw4w9WgXcQ') === null, 'site parecido não vale');
ok(calYoutubeId('https://exemplo.com/') === null, 'outro site não tem id');

// ---- meta
$html = '<html><head><title>Título da aba &amp; mais</title>'
  . '<meta property="og:title" content="Dica de MEI &quot;2027&quot; &amp; prazos">'
  . "<meta content='/imagens/capa.jpg?x=1&amp;y=2' property='og:image'>"
  . '<meta property="og:type" content="video.other"></head><body></body></html>';
$m = calPreviaMeta($html, 'https://www.exemplo.com/pagina/video');
ok($m['titulo'] === 'Dica de MEI "2027" & prazos', 'título do og:title decodificado: ' . $m['titulo']);
ok($m['imagem'] === 'https://www.exemplo.com/imagens/capa.jpg?x=1&y=2', 'imagem relativa vira endereço completo: ' . $m['imagem']);
$m2 = calPreviaMeta('<title>Só o título</title>', 'https://a.com/');
ok($m2['titulo'] === 'Só o título' && $m2['imagem'] === '', 'sem meta: usa <title> e sem imagem');
$m3 = calPreviaMeta('<meta property="og:image" content="http://inseguro.com/a.jpg"><meta property="og:title" content="x">', 'https://a.com/');
ok($m3['imagem'] === '', 'imagem http (sem cadeado) é descartada');
$m4 = calPreviaMeta('<meta property="og:title" content="&lt;script&gt;alert(1)&lt;/script&gt;Olá">', 'https://a.com/');
ok(strpos($m4['titulo'], '<') === false && strpos($m4['titulo'], 'Olá') !== false, 'tags no título são removidas');
$longo = calPreviaMeta('<meta property="og:title" content="' . str_repeat('palavra ', 60) . '">', 'https://a.com/');
ok(mb_strlen($longo['titulo']) <= 160, 'título longo é cortado');
$latin = calPreviaMeta('<title>' . mb_convert_encoding('Contabilidade é ação', 'ISO-8859-1', 'UTF-8') . '</title>', 'https://a.com/');
ok($latin['titulo'] === 'Contabilidade é ação', 'texto em Latin-1 vira UTF-8: ' . $latin['titulo']);

// ---- nomes de site e endereços relativos
ok(calPreviaSite('www.youtube.com') === 'YouTube' && calPreviaSite('vm.tiktok.com') === 'TikTok' && calPreviaSite('www.canva.com') === 'Canva' && calPreviaSite('www.meusite.com.br') === 'meusite.com.br', 'nome amigável do site');
ok(calPreviaAbsoluto('capa.jpg', 'https://a.com/x/y/pagina') === 'https://a.com/x/y/capa.jpg', 'relativo simples');
ok(calPreviaAbsoluto('//cdn.a.com/c.jpg', 'https://a.com/') === 'https://cdn.a.com/c.jpg', 'relativo ao protocolo');
ok(calPreviaBuscar('http://localhost/x') === null && calPreviaBuscar('lixo') === null, 'buscar recusa links inválidos');

echo $falhas ? "FALHARAM $falhas de $total\n" : "OK ($total verificacoes)\n";
exit($falhas ? 1 : 0);

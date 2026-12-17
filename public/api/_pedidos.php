<?php
/**
 * Pedidos ao marketing (ordens de serviço, "OS"). Quem trabalha na empresa pede pela página /pedidos (sem senha, link interno);
 * o pedido aparece em "Pedidos" no /calendario do Hiago (master), que aceita e passa para ele mesmo ou para a Yasmin (equipe),
 * pede mais informação ou recusa. A Yasmin só vê o que foi passado para ela e envia para revisão; o Hiago aprova e entrega.
 * Quem pediu acompanha pelo link da OS (/pedidos?os=TOKEN), sem login: o link é o segredo (24 caracteres aleatórios).
 * Mesmo banco do calendário (tabelas pedidos e pedidos_eventos, criadas em calBanco). Toda mudança gera evento na mesma transação.
 */
declare(strict_types=1);

require_once __DIR__ . '/_calendario.php';

// áreas do marketing: quem pede escolhe a área e escreve na descrição qual é o serviço.
// "grav" = mostra dia, horário e local (opcionais: na captação também entra edição de vídeo já gravado). "exemplo" vira o texto de ajuda da descrição.
const OS_SERVICOS = [
  ['id' => 'design', 'nome' => 'Design', 'dica' => 'Artes, placas, cartões de visita, posts, vagas e apresentações', 'arquivos' => true,
    'exemplo' => 'Diga qual é o serviço e os detalhes. Ex.: arte da vaga de auxiliar fiscal, com requisitos e como se candidatar. Ou: placa de 1,20 x 0,60 m para a sala nova.'],
  ['id' => 'captacao', 'nome' => 'Captação de imagem', 'dica' => 'Gravação e edição de vídeo, reels, reunião, fotos e eventos', 'grav' => true,
    'exemplo' => 'Diga o que precisa e quem aparece. Ex.: reels com o sócio sobre a reforma tributária. Ou: editar a gravação da palestra de ontem em 3 vídeos para o Instagram.'],
  ['id' => 'endomarketing', 'nome' => 'Endomarketing', 'dica' => 'Comunicação com a equipe: aniversariantes, TV interna, murais, campanhas e datas',
    'exemplo' => 'Diga o que precisa comunicar para a equipe e quando. Ex.: campanha do Outubro Rosa com arte para o mural e a TV. Ou: boas-vindas para quem entrou no fiscal.'],
  ['id' => 'web', 'nome' => 'Web design', 'dica' => 'Site, página de evento ou campanha, ajustes no site',
    'exemplo' => 'Diga o que precisa no site. Ex.: trocar a foto da equipe na página Quem somos. Ou: página de inscrição para o evento de março.'],
  ['id' => 'outro', 'nome' => 'Outra coisa', 'dica' => 'Não sabe em qual área encaixar? Conte aqui',
    'exemplo' => 'Conte o que você precisa, para quem é e o que não pode faltar.'],
];
const OS_PROJETOS = ['Contábil Empresarial', 'Capacita', 'Nexxo BPO'];
const OS_ESTADOS = ['nova', 'aguardando', 'producao', 'revisao', 'entregue', 'recusada'];
// como quem pediu vê cada etapa
const OS_ROTULO_PUBLICO = ['nova' => 'Recebido', 'aguardando' => 'Precisamos de mais informação', 'producao' => 'Em produção', 'revisao' => 'Em revisão', 'entregue' => 'Entregue', 'recusada' => 'Não vai ser feito'];
const OS_LIMITE_HORA = 6;   // pedidos por endereço, por hora
const OS_LIMITE_DIA = 80;   // pedidos no total, por dia (trava de segurança contra robô)

function osServico(string $id): ?array {
  foreach (OS_SERVICOS as $s) if ($s['id'] === $id) return $s;
  return null;
}

function osData(string $v, string $nome): string {
  if ($v === '') return '';
  $dt = DateTime::createFromFormat('!Y-m-d', $v);
  if (!$dt || $dt->format('Y-m-d') !== $v) throw new CalErro("$nome inválida.", 422);
  return $v;
}

function osLinks(string $v): string {
  $v = calTexto($v, 1500, 'Os links');
  if ($v === '') return '';
  foreach (preg_split('/\s+/', $v) as $l) {
    if ($l !== '' && !preg_match('#^https?://[^\s<>"\']+$#i', $l)) throw new CalErro('Coloque só links que começam com http:// ou https://, um por linha.', 422);
  }
  return $v;
}

/** Campos do pedido (página pública ou demanda criada pelo Hiago). */
function osValidar(array $d, bool $interno): array {
  $s = osServico((string) ($d['servico'] ?? ''));
  if (!$s) throw new CalErro('Escolha o serviço.', 422);
  $o = ['servico' => $s['id']];
  $o['projeto'] = in_array($d['projeto'] ?? '', OS_PROJETOS, true) ? (string) $d['projeto'] : OS_PROJETOS[0];
  $o['nome'] = calTexto($d['nome'] ?? '', 80, 'O nome');
  if ($o['nome'] === '') { if ($interno) $o['nome'] = 'Hiago'; else throw new CalErro('Diga seu nome.', 422); }
  $o['setor'] = calTexto($d['setor'] ?? '', 60, 'O setor');
  if ($o['setor'] === '') { if ($interno) $o['setor'] = 'Marketing'; else throw new CalErro('Diga seu setor.', 422); }
  $o['contato'] = calTexto($d['contato'] ?? '', 100, 'O contato');
  $o['descricao'] = calTexto($d['descricao'] ?? '', 4000, 'A descrição');
  if ($o['descricao'] === '') throw new CalErro('Conte o que você precisa.', 422);
  $o['uso'] = calTexto($d['uso'] ?? '', 200, 'Onde vai usar');
  $o['prazo'] = osData((string) ($d['prazo'] ?? ''), 'A data de entrega');
  $o['links'] = osLinks((string) ($d['links'] ?? ''));
  $o['grav_data'] = osData((string) ($d['grav_data'] ?? ''), 'A data da gravação');
  $o['grav_hora'] = trim((string) ($d['grav_hora'] ?? ''));
  if ($o['grav_hora'] !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $o['grav_hora'])) throw new CalErro('Hora inválida (use HH:MM).', 422);
  $o['grav_local'] = calTexto($d['grav_local'] ?? '', 160, 'O local');
  // dia e local da gravação são opcionais: a captação também cobre edição de vídeo já gravado
  if (!$interno && !empty($d['urgente']) && $d['urgente'] !== 'false') {
    $o['urgencia_motivo'] = osMotivoUrgencia($d['urgencia_motivo'] ?? '');
    $o['urgencia'] = 'pedida';
  }
  return $o;
}

function osMotivoUrgencia($v): string {
  $t = calTexto($v, 500, 'A justificativa');
  if ($t === '') throw new CalErro('Escreva por que é urgente.', 422);
  return $t;
}

function osTipos(array $p): array {
  foreach (['id', 'versao', 'apagado', 'criado_em', 'atualizado_em', 'encerrado_em', 'anexos_apagados_em'] as $k) $p[$k] = (int) ($p[$k] ?? 0);
  $s = osServico($p['servico']);
  $p['servico_nome'] = $s['nome'] ?? $p['servico'];
  unset($p['ip']);
  return $p;
}

function osPedido(PDO $db, int $id): array {
  $st = $db->prepare('SELECT * FROM pedidos WHERE id = ? AND apagado = 0');
  $st->execute([$id]);
  $p = $st->fetch();
  if (!$p) throw new CalErro('Pedido não encontrado.', 404);
  return osComArquivos($db, [osTipos($p)])[0];
}

/* ---------- anexos (só na área Design) ---------- */
const OS_ARQ_MAX = 5;                      // arquivos por pedido
const OS_ARQ_LIMITE = 15 * 1048576;        // por arquivo (public/api/.user.ini deixa o servidor aceitar isso)
const OS_ARQ_DIA = 400 * 1024 * 1024;      // trava: no máximo 400 MB de anexos por dia, somando todos
const OS_ARQ_TIPOS = [
  'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif', 'heic' => 'image/heic',
  'pdf' => 'application/pdf', 'svg' => 'image/svg+xml', 'ai' => 'application/postscript', 'eps' => 'application/postscript',
  'psd' => 'image/vnd.adobe.photoshop', 'cdr' => 'application/octet-stream',
  'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
  'xls' => 'application/vnd.ms-excel', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
  'ppt' => 'application/vnd.ms-powerpoint', 'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
  'txt' => 'text/plain', 'zip' => 'application/zip',
];
const OS_ARQ_IMAGEM = ['jpg', 'jpeg', 'png', 'webp', 'gif']; // abrem direto no navegador (o resto baixa)

function osBytesIni(string $v): int {
  $v = trim($v); if ($v === '') return PHP_INT_MAX;
  $n = (int) $v; $u = strtolower(substr($v, -1));
  return $u === 'g' ? $n * 1073741824 : ($u === 'm' ? $n * 1048576 : ($u === 'k' ? $n * 1024 : $n));
}
/** Tamanho máximo de cada arquivo: 15 MB, ou menos se o servidor não aceitar tanto. */
function osArqLimite(): int {
  return (int) min(OS_ARQ_LIMITE, osBytesIni((string) ini_get('upload_max_filesize')), osBytesIni((string) ini_get('post_max_size')));
}
function osArqPasta(): string { return (calPastaTeste() ?? pastaDados()) . '/pedidos-arquivos'; }
function osArqNome(string $n): string {
  $n = basename(str_replace('\\', '/', $n));
  $n = preg_replace('/[\x00-\x1f\x7f"<>]/u', '', $n) ?? '';
  $n = trim($n);
  if (mb_strlen($n, 'UTF-8') > 120) { $e = pathinfo($n, PATHINFO_EXTENSION); $n = mb_substr(pathinfo($n, PATHINFO_FILENAME), 0, 110, 'UTF-8') . ($e !== '' ? '.' . $e : ''); }
  return $n !== '' ? $n : 'arquivo';
}

/** Lê e confere os anexos de $_FILES['arquivos'] (antes de criar o pedido). Devolve a lista pronta para guardar. */
function osArquivosDoEnvio(array $files): array {
  $f = $files['arquivos'] ?? null;
  if (!is_array($f) || !isset($f['name'])) return [];
  $lista = [];
  $n = is_array($f['name']) ? count($f['name']) : 1;
  for ($i = 0; $i < $n; $i++) {
    $pega = fn($k) => is_array($f[$k]) ? $f[$k][$i] : $f[$k];
    $erro = (int) $pega('error');
    if ($erro === UPLOAD_ERR_NO_FILE) continue;
    $nome = osArqNome((string) $pega('name'));
    if ($erro === UPLOAD_ERR_INI_SIZE || $erro === UPLOAD_ERR_FORM_SIZE) throw new CalErro("O arquivo \"$nome\" é grande demais.", 413);
    if ($erro !== UPLOAD_ERR_OK) throw new CalErro("Não consegui receber o arquivo \"$nome\". Tente de novo.", 422);
    $lista[] = ['nome' => $nome, 'tmp' => (string) $pega('tmp_name'), 'tamanho' => (int) $pega('size')];
  }
  if (count($lista) > OS_ARQ_MAX) throw new CalErro('Mande no máximo ' . OS_ARQ_MAX . ' arquivos. Se tiver mais, junte num ZIP ou mande o link do Drive.', 422);
  $lim = osArqLimite();
  foreach ($lista as &$a) {
    $ext = strtolower(pathinfo($a['nome'], PATHINFO_EXTENSION));
    if (!isset(OS_ARQ_TIPOS[$ext])) throw new CalErro("O tipo do arquivo \"{$a['nome']}\" não é aceito. Use imagem, PDF, arquivo de design, Office ou ZIP.", 422);
    if ($a['tamanho'] <= 0) throw new CalErro("O arquivo \"{$a['nome']}\" está vazio.", 422);
    if ($a['tamanho'] > $lim) throw new CalErro("O arquivo \"{$a['nome']}\" passa de " . round($lim / 1048576) . ' MB. Mande o link do Drive no campo de referências.', 413);
    if (!is_uploaded_file($a['tmp'])) throw new CalErro('Envio de arquivo inválido.', 422);
    // o conteúdo tem que bater com o tipo: imagem tem que abrir como imagem, PDF tem que começar como PDF
    if (in_array($ext, OS_ARQ_IMAGEM, true) && @getimagesize($a['tmp']) === false) throw new CalErro("O arquivo \"{$a['nome']}\" não parece ser uma imagem.", 422);
    if ($ext === 'pdf' && (string) @file_get_contents($a['tmp'], false, null, 0, 5) !== '%PDF-') throw new CalErro("O arquivo \"{$a['nome']}\" não parece ser um PDF.", 422);
    $a['ext'] = $ext;
  }
  unset($a);
  return $lista;
}

function osConferirVolume(PDO $db, array $lista): void {
  if (!$lista) return;
  $st = $db->prepare('SELECT COALESCE(SUM(tamanho), 0) FROM pedidos_arquivos WHERE criado_em > ?'); $st->execute([time() - 86400]);
  if ((int) $st->fetchColumn() + array_sum(array_column($lista, 'tamanho')) > OS_ARQ_DIA) throw new CalErro('Muitos arquivos enviados hoje. Mande o link do Drive no campo de referências.', 429);
}

/** Guarda os anexos do pedido (já conferidos). Nome no disco é aleatório; o nome original fica só no banco. */
function osGuardarArquivos(PDO $db, int $pedidoId, array $lista): void {
  if (!$lista) return;
  $pasta = osArqPasta() . '/' . $pedidoId;
  if (!is_dir($pasta) && !@mkdir($pasta, 0750, true)) throw new RuntimeException('pedidos: não consegui criar a pasta dos anexos');
  $base = osArqPasta() . '/.htaccess';
  if (!is_file($base)) @file_put_contents($base, "Require all denied\n");
  foreach ($lista as $a) {
    $arq = bin2hex(random_bytes(12)) . '.' . $a['ext'];
    if (!move_uploaded_file($a['tmp'], $pasta . '/' . $arq)) { error_log('pedidos: não consegui guardar ' . $a['nome']); continue; }
    @chmod($pasta . '/' . $arq, 0640);
    $db->prepare('INSERT INTO pedidos_arquivos (pedido_id, nome, arquivo, ext, tamanho, criado_em) VALUES (?, ?, ?, ?, ?, ?)')
       ->execute([$pedidoId, $a['nome'], $arq, $a['ext'], $a['tamanho'], time()]);
  }
}

/* ---------- limpeza: anexos saem do servidor 30 dias depois que a OS foi entregue ou recusada ---------- */
const OS_ANEXOS_DIAS = 30;

/** Tira do disco e do banco os anexos de um pedido (arquivo que já sumiu não dá erro). Devolve quantos eram. */
function osTirarAnexos(PDO $db, int $pedidoId): int {
  $st = $db->prepare('SELECT arquivo FROM pedidos_arquivos WHERE pedido_id = ?'); $st->execute([$pedidoId]);
  $lista = $st->fetchAll(PDO::FETCH_COLUMN);
  if (!$lista) return 0;
  $pasta = osArqPasta() . '/' . $pedidoId;
  foreach ($lista as $arq) { $c = $pasta . '/' . basename((string) $arq); if (is_file($c)) @unlink($c); }
  if (is_dir($pasta) && count(scandir($pasta)) <= 2) @rmdir($pasta);
  $db->prepare('DELETE FROM pedidos_arquivos WHERE pedido_id = ?')->execute([$pedidoId]);
  return count($lista);
}

/** Limpeza automática de uma OS: apaga os anexos, marca a data e registra no histórico. */
function osApagarAnexos(PDO $db, int $pedidoId): int {
  $n = osTirarAnexos($db, $pedidoId);
  if ($n === 0) return 0;
  $db->prepare('UPDATE pedidos SET anexos_apagados_em = ?, versao = versao + 1 WHERE id = ?')->execute([time(), $pedidoId]);
  osEvento($db, $pedidoId, 'sistema', 'anexos_apagados', ['quantos' => $n, 'dias' => OS_ANEXOS_DIAS]);
  return $n;
}

/** Apaga os anexos de todas as OS encerradas há pelo menos OS_ANEXOS_DIAS dias. Devolve quantas OS foram limpas. */
function osLimparAnexos(PDO $db, int $agora): int {
  $st = $db->prepare("SELECT DISTINCT p.id FROM pedidos p JOIN pedidos_arquivos a ON a.pedido_id = p.id
                      WHERE p.estado IN ('entregue', 'recusada') AND p.encerrado_em > 0 AND p.encerrado_em <= ?");
  $st->execute([$agora - OS_ANEXOS_DIAS * 86400]);
  $limpas = 0;
  foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
    calTransacao($db, function () use ($db, $id, &$limpas) { if (osApagarAnexos($db, (int) $id) > 0) $limpas++; });
  }
  return $limpas;
}

/** No máximo uma vez por dia (marcador na pasta dos anexos), roda a limpeza. Nunca derruba quem chamou. */
function osLimpezaDiaria(PDO $db): void {
  try {
    $pasta = osArqPasta(); if (!is_dir($pasta)) return;
    $marca = $pasta . '/.limpeza';
    if (is_file($marca) && filemtime($marca) > time() - 86400) return;
    @touch($marca);
    osLimparAnexos($db, time());
  } catch (Throwable $e) { error_log('pedidos: limpeza dos anexos falhou: ' . $e->getMessage()); }
}

/**
 * Lembretes de prazo para o Hiago, a partir das 8h de Brasília: "vence amanhã" e "vence hoje", uma vez para cada prazo,
 * só de OS ainda não entregues nem recusadas que não estão com a Yasmin. Vale o prazo interno; sem ele, o prazo de quem pediu.
 * Marca a OS antes de devolver o aviso, então dois acessos ao mesmo tempo não avisam duas vezes.
 */
function osLembretesPendentes(PDO $db, int $agora): array {
  $d = (new DateTime('@' . $agora))->setTimezone(new DateTimeZone('America/Sao_Paulo'));
  if ((int) $d->format('G') < 8) return [];
  $hoje = $d->format('Y-m-d'); $amanha = (clone $d)->modify('+1 day')->format('Y-m-d');
  $st = $db->prepare("SELECT * FROM pedidos WHERE apagado = 0 AND estado IN ('nova', 'aguardando', 'producao', 'revisao') AND responsavel <> 'equipe'
    AND ((prazo_interno <> '' AND prazo_interno IN (?, ?)) OR (prazo_interno = '' AND prazo IN (?, ?))) ORDER BY id");
  $st->execute([$hoje, $amanha, $hoje, $amanha]);
  $msgs = [];
  foreach ($st->fetchAll() as $r) {
    $prazo = $r['prazo_interno'] !== '' ? $r['prazo_interno'] : $r['prazo'];
    $col = $prazo === $hoje ? 'lembrete_hoje' : 'lembrete_amanha';
    $up = $db->prepare("UPDATE pedidos SET $col = ? WHERE id = ? AND $col <> ?");
    $up->execute([$prazo, $r['id'], $prazo]);
    if ($up->rowCount() !== 1) continue;
    $p = osTipos($r);
    $msgs[] = ['titulo' => ($prazo === $hoje ? 'Vence hoje' : 'Vence amanhã') . ' · OS ' . $p['numero'], 'corpo' => $p['nome'] . ' · ' . osTitulo($p), 'url' => CAL_ENDERECO . '?os=' . $p['id'], 'tag' => 'os-prazo-' . $p['id']];
  }
  return $msgs;
}

/** Manda os lembretes pendentes para os aparelhos do Hiago. $depois: entrega só depois de responder à tela (acesso normal). */
function osEnviarLembretes(PDO $db, bool $depois = false): int {
  try { $msgs = osLembretesPendentes($db, time()); }
  catch (Throwable $e) { error_log('pedidos: lembretes falharam: ' . $e->getMessage()); return 0; }
  foreach ($msgs as $m) {
    if ($depois) { pushDepoisDeResponder($db, ['destino' => 'master', 'msg' => $m]); continue; }
    try { pushEnviarPara($db, 'master', $m); } catch (Throwable $e) { error_log('pedidos: lembrete não saiu: ' . $e->getMessage()); }
  }
  return count($msgs);
}

/** Junta a lista de anexos (sem o nome no disco) em cada pedido. */
function osComArquivos(PDO $db, array $pedidos): array {
  if (!$pedidos) return $pedidos;
  $ids = array_column($pedidos, 'id');
  $st = $db->prepare('SELECT id, pedido_id, nome, ext, tamanho FROM pedidos_arquivos WHERE pedido_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY id');
  $st->execute($ids);
  $por = [];
  foreach ($st->fetchAll() as $a) $por[(int) $a['pedido_id']][] = ['id' => (int) $a['id'], 'nome' => $a['nome'], 'ext' => $a['ext'], 'tamanho' => (int) $a['tamanho'], 'imagem' => in_array($a['ext'], OS_ARQ_IMAGEM, true)];
  foreach ($pedidos as &$p) $p['arquivos'] = $por[$p['id']] ?? [];
  unset($p);
  return $pedidos;
}

/** Abre um anexo para quem está no calendário (a Yasmin só os das demandas dela). Imagem abre; o resto baixa. */
function osArquivo(PDO $db, string $papel, int $id): array {
  $st = $db->prepare('SELECT * FROM pedidos_arquivos WHERE id = ?'); $st->execute([$id]);
  $a = $st->fetch();
  if (!$a) throw new CalErro('Arquivo não encontrado.', 404);
  $p = osPedido($db, (int) $a['pedido_id']);
  if ($papel === 'equipe' && $p['responsavel'] !== 'equipe') throw new CalErro('Sem permissão.', 403);
  $caminho = osArqPasta() . '/' . (int) $a['pedido_id'] . '/' . basename($a['arquivo']);
  if (!is_file($caminho)) throw new CalErro('Arquivo não encontrado.', 404);
  return ['caminho' => $caminho, 'nome' => $a['nome'], 'imagem' => in_array($a['ext'], OS_ARQ_IMAGEM, true), 'tipo' => OS_ARQ_TIPOS[$a['ext']] ?? 'application/octet-stream'];
}

function osEvento(PDO $db, int $id, string $usuario, string $acao, array $detalhe = []): void {
  $db->prepare('INSERT INTO pedidos_eventos (pedido_id, ts, usuario, acao, detalhe) VALUES (?, ?, ?, ?, ?)')
     ->execute([$id, time(), $usuario, $acao, json_encode($detalhe, JSON_UNESCAPED_UNICODE)]);
}

function osIp(): string {
  return substr(hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '0') . salServidor()), 0, 32);
}

function osConferirLimite(PDO $db, string $ip): void {
  $st = $db->prepare("SELECT COUNT(*) FROM pedidos WHERE origem = 'site' AND ip = ? AND criado_em > ?");
  $st->execute([$ip, time() - 3600]);
  if ((int) $st->fetchColumn() >= OS_LIMITE_HORA) throw new CalErro('Você já mandou vários pedidos agora há pouco. Espere um pouco ou fale direto com o marketing.', 429);
  $st = $db->prepare("SELECT COUNT(*) FROM pedidos WHERE origem = 'site' AND criado_em > ?");
  $st->execute([time() - 86400]);
  if ((int) $st->fetchColumn() >= OS_LIMITE_DIA) throw new CalErro('Muitos pedidos hoje. Fale direto com o marketing.', 429);
}

/** Pedido novo. $papel null = veio da página pública; 'master' = demanda criada pelo Hiago (já entra em produção). */
function osCriar(PDO $db, ?string $papel, array $d, string $ip = ''): array {
  if ($papel !== null && $papel !== 'master') throw new CalErro('Só o Hiago cria demandas.', 403);
  $o = osValidar($d, $papel !== null);
  if ($papel !== null) {
    $o['responsavel'] = (string) ($d['responsavel'] ?? '');
    if (!in_array($o['responsavel'], CAL_PAPEIS, true)) throw new CalErro('Escolha quem vai fazer.', 422);
    $o['prioridade'] = ($d['prioridade'] ?? '') === 'alta' ? 'alta' : 'normal';
    $o['prazo_interno'] = osData((string) ($d['prazo_interno'] ?? ''), 'O prazo');
    $o['estado'] = 'producao';
    $o['origem'] = 'interno';
  } else {
    $o['estado'] = 'nova';
    $o['origem'] = 'site';
    $o['ip'] = $ip;
  }
  return calTransacao($db, function () use ($db, $papel, $o, $ip) {
    if ($papel === null) osConferirLimite($db, $ip);
    $ano = agoraBrasilia()->format('Y');
    $st = $db->prepare('SELECT MAX(CAST(substr(numero, 6) AS INTEGER)) FROM pedidos WHERE numero LIKE ?');
    $st->execute([$ano . '-%']);
    $o['numero'] = $ano . '-' . str_pad((string) (((int) $st->fetchColumn()) + 1), 3, '0', STR_PAD_LEFT);
    $o['token'] = bin2hex(random_bytes(12));
    $o['criado_em'] = $o['atualizado_em'] = time();
    $cols = array_keys($o);
    $db->prepare('INSERT INTO pedidos (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')')->execute(array_values($o));
    $id = (int) $db->lastInsertId();
    osEvento($db, $id, $papel ?? 'site', 'criou', $papel ? ['responsavel' => $o['responsavel']] : []);
    if (($o['urgencia'] ?? '') === 'pedida') osEvento($db, $id, 'site', 'urgencia_pedida', ['motivo' => $o['urgencia_motivo']]);
    return osPedido($db, $id);
  });
}

/**
 * Fila do marketing: OS abertas (nova, producao, revisao; "aguardando" está parada esperando quem pediu e fica fora).
 * Ordem: urgente > já começou > prazo mais próximo (o do Hiago, senão o pedido; sem prazo no fim) > chegada.
 * Devolve [id => quantas vêm antes]. É a mesma conta para o calendário (posição) e para quem pediu ("na sua frente").
 */
function osFila(PDO $db): array {
  $l = $db->query("SELECT id, estado, prioridade, prazo, prazo_interno, criado_em FROM pedidos WHERE apagado = 0 AND estado IN ('nova', 'producao', 'revisao')")->fetchAll();
  $chave = fn(array $p): array => [$p['prioridade'] === 'alta' ? 0 : 1, $p['estado'] === 'nova' ? 1 : 0, ($p['prazo_interno'] ?: $p['prazo']) ?: '9999-99-99', (int) $p['criado_em'], (int) $p['id']];
  usort($l, fn($a, $b) => $chave($a) <=> $chave($b));
  $fila = [];
  foreach ($l as $i => $p) $fila[(int) $p['id']] = $i;
  return $fila;
}

/** Lista de "Pedidos" no calendário: o master vê tudo; a equipe, só o que foi passado para ela. Encerrados há mais de 60 dias saem. */
function osListar(PDO $db, string $papel): array {
  calPapelValido($papel);
  $sql = 'SELECT p.*, (SELECT MAX(ts) FROM pedidos_eventos e WHERE e.pedido_id = p.id) AS mexido_em FROM pedidos p
          WHERE p.apagado = 0 AND (p.estado NOT IN (\'entregue\', \'recusada\') OR p.atualizado_em > ?)';
  $args = [time() - 60 * 86400];
  if ($papel === 'equipe') { $sql .= " AND p.responsavel = 'equipe' AND p.estado IN ('producao', 'revisao', 'entregue')"; }
  $st = $db->prepare($sql . ' ORDER BY p.criado_em DESC');
  $st->execute($args);
  $fila = osFila($db);
  return osComArquivos($db, array_map(function ($p) use ($fila) {
    $p = osTipos($p);
    $p['mexido_em'] = (int) $p['mexido_em'];
    $p['posicao'] = isset($fila[$p['id']]) ? $fila[$p['id']] + 1 : null;
    return $p;
  }, $st->fetchAll()));
}

function osHistorico(PDO $db, string $papel, int $id): array {
  $p = osPedido($db, $id);
  if ($papel === 'equipe' && $p['responsavel'] !== 'equipe') throw new CalErro('Sem permissão.', 403);
  $st = $db->prepare('SELECT ts, usuario, acao, detalhe FROM pedidos_eventos WHERE pedido_id = ? ORDER BY id');
  $st->execute([$id]);
  return array_map(function ($e) { $e['ts'] = (int) $e['ts']; $e['detalhe'] = json_decode($e['detalhe'], true) ?: []; return $e; }, $st->fetchAll());
}

/**
 * Mudança de etapa ou de dados do andamento.
 * master: aceitar (nova/aguardando → producao, com responsável), pedir_info (→ aguardando, recado para quem pediu),
 *         recusar (→ recusada, recado), passar (troca responsável/prazo/prioridade), ajustes (revisao → producao, motivo para a Yasmin),
 *         entregar (producao/revisao → entregue, link e recado), reabrir (entregue/recusada → producao ou nova).
 * equipe (só no que é dela): revisao (producao → revisao, com o link do que fez).
 */
function osAcao(PDO $db, string $papel, int $id, int $versao, string $acao, array $in): array {
  calPapelValido($papel);
  return calTransacao($db, function () use ($db, $papel, $id, $versao, $acao, $in) {
    $p = osPedido($db, $id);
    if ($papel === 'equipe' && $p['responsavel'] !== 'equipe') throw new CalErro('Este pedido não está com você.', 403);
    if ($p['versao'] !== $versao) throw new CalErro('Este pedido foi alterado por outra pessoa. Recarregue para ver a versão nova.', 409);
    $de = $p['estado'];
    $mud = [];
    $det = ['de' => $de];
    $exige = function (array $estados) use ($de) { if (!in_array($de, $estados, true)) throw new CalErro('Este pedido já mudou de etapa. Recarregue.', 409); };
    $texto = function (string $campo, int $max, string $nome, bool $obrig) use ($in) {
      $t = calTexto($in[$campo] ?? '', $max, $nome);
      if ($obrig && $t === '') throw new CalErro("Escreva $nome.", 422);
      return $t;
    };
    $link = function () use ($in, $p) {
      $l = calTexto($in['entrega'] ?? '', 500, 'O link da entrega');
      if ($l !== '' && !preg_match('#^https?://[^\s<>"\']+$#i', $l)) throw new CalErro('O link precisa começar com http:// ou https://.', 422);
      return $l !== '' ? $l : $p['entrega'];
    };
    $andamento = function () use ($in, $p, &$mud) {
      if (array_key_exists('responsavel', $in)) {
        if (!in_array($in['responsavel'], CAL_PAPEIS, true)) throw new CalErro('Escolha quem vai fazer.', 422);
        $mud['responsavel'] = (string) $in['responsavel'];
      } elseif ($p['responsavel'] === '') throw new CalErro('Escolha quem vai fazer.', 422);
      if (array_key_exists('prioridade', $in)) $mud['prioridade'] = $in['prioridade'] === 'alta' ? 'alta' : 'normal';
      if (array_key_exists('prazo_interno', $in)) $mud['prazo_interno'] = osData((string) $in['prazo_interno'], 'O prazo');
    };
    if ($papel === 'equipe') {
      if ($acao !== 'revisao') throw new CalErro('Sem permissão.', 403);
      $exige(['producao']);
      $mud = ['estado' => 'revisao', 'entrega' => $link()];
      $det['obs'] = $texto('obs', 1000, 'a observação', false);
    } else {
      switch ($acao) {
        case 'aceitar': $exige(['nova', 'aguardando']); $andamento(); $mud['estado'] = 'producao'; break;
        case 'pedir_info': $exige(['nova', 'aguardando', 'producao']); $mud = ['estado' => 'aguardando', 'recado' => $texto('recado', 1000, 'o que falta saber', true)]; break;
        case 'recusar': $exige(['nova', 'aguardando', 'producao', 'revisao']); $mud = ['estado' => 'recusada', 'recado' => $texto('recado', 1000, 'o motivo', true), 'encerrado_em' => time()]; break;
        case 'passar': $exige(['producao', 'revisao']); $andamento(); break;
        case 'revisao': $exige(['producao']); $mud = ['estado' => 'revisao', 'entrega' => $link()]; break;
        case 'ajustes': $exige(['revisao']); $mud = ['estado' => 'producao']; $det['motivo'] = $texto('motivo', 1000, 'o que ajustar', true); break;
        case 'entregar': $exige(['producao', 'revisao']); $mud = ['estado' => 'entregue', 'entrega' => $link(), 'recado' => $texto('recado', 1000, 'o recado', false), 'encerrado_em' => time()]; break;
        case 'apagar_anexos':
          $exige(['entregue', 'recusada']);
          if (!$p['arquivos']) throw new CalErro('Esta OS não tem anexos para apagar.', 409);
          $det['quantos'] = osTirarAnexos($db, $id);
          $mud = ['anexos_apagados_em' => time()];
          break;
        case 'urgencia':
          $exige(['nova', 'aguardando', 'producao', 'revisao']); // depois de entregue/recusada não há mais o que decidir
          if ($p['urgencia'] !== 'pedida') throw new CalErro('Não há pedido de urgência para decidir.', 409);
          $dec = (string) ($in['decisao'] ?? '');
          if (!in_array($dec, ['aceitar', 'negar'], true)) throw new CalErro('Decisão inválida.', 422);
          $mud = $dec === 'aceitar' ? ['urgencia' => 'aceita', 'prioridade' => 'alta'] : ['urgencia' => 'negada'];
          break;
        case 'reabrir': $exige(['entregue', 'recusada']); $mud = ['estado' => $p['responsavel'] !== '' ? 'producao' : 'nova', 'recado' => '', 'encerrado_em' => 0]; break;
        default: throw new CalErro('Ação desconhecida.', 404);
      }
    }
    foreach ($mud as $k => $v) if (!in_array($k, ['estado', 'encerrado_em', 'anexos_apagados_em'], true) && $v !== $p[$k]) $det[$k] = $v;
    if (isset($mud['estado'])) $det['para'] = $mud['estado'];
    $mud['versao'] = $p['versao'] + 1;
    $mud['atualizado_em'] = time();
    $sets = implode(', ', array_map(fn($k) => "$k = ?", array_keys($mud)));
    $db->prepare("UPDATE pedidos SET $sets WHERE id = ?")->execute([...array_values($mud), $id]);
    osEvento($db, $id, $papel, $acao, $det);
    return osPedido($db, $id);
  });
}

/**
 * Apaga uma OS (ex.: as de teste). Só o master. Fica marcada como apagada no banco (some da lista, do arquivo das O.S.
 * e do link de quem pediu), os anexos saem do disco e os avisos no celular de quem pediu param. O número não volta a ser usado.
 */
function osApagar(PDO $db, string $papel, int $id, int $versao): void {
  calPapelValido($papel);
  if ($papel !== 'master') throw new CalErro('Só o Hiago apaga OS.', 403);
  calTransacao($db, function () use ($db, $papel, $id, $versao) {
    $p = osPedido($db, $id);
    if ($p['versao'] !== $versao) throw new CalErro('Este pedido foi alterado por outra pessoa. Recarregue para ver a versão nova.', 409);
    $n = osTirarAnexos($db, $id);
    $db->prepare('DELETE FROM pedidos_avisos WHERE pedido_id = ?')->execute([$id]);
    $db->prepare('UPDATE pedidos SET apagado = 1, versao = versao + 1, atualizado_em = ? WHERE id = ?')->execute([time(), $id]);
    osEvento($db, $id, $papel, 'apagar', ['de' => $p['estado'], 'anexos' => $n]);
  });
}

// ---------------- lado de quem pediu (pelo link da OS) ----------------

function osPorToken(PDO $db, string $token): array {
  if (!preg_match('/^[a-f0-9]{24}$/', $token)) throw new CalErro('Link de pedido inválido.', 404);
  $st = $db->prepare('SELECT * FROM pedidos WHERE token = ? AND apagado = 0');
  $st->execute([$token]);
  $p = $st->fetch();
  if (!$p) throw new CalErro('Pedido não encontrado.', 404);
  return osTipos($p);
}

/** O que quem pediu pode ver: sem nomes internos, sem motivos internos. */
function osPublico(PDO $db, array $p): array {
  $st = $db->prepare("SELECT ts, acao, detalhe FROM pedidos_eventos WHERE pedido_id = ? ORDER BY id");
  $st->execute([$p['id']]);
  $linha = [['ts' => $p['criado_em'], 'texto' => 'Pedido recebido']];
  foreach ($st->fetchAll() as $e) {
    $d = json_decode($e['detalhe'], true) ?: [];
    $para = $d['para'] ?? null;
    if ($e['acao'] === 'complemento') $linha[] = ['ts' => (int) $e['ts'], 'texto' => 'Você mandou mais informação'];
    elseif ($e['acao'] === 'urgencia_pedida') $linha[] = ['ts' => (int) $e['ts'], 'texto' => 'Você pediu urgência'];
    elseif ($e['acao'] === 'urgencia' && isset($d['urgencia'])) $linha[] = ['ts' => (int) $e['ts'], 'texto' => $d['urgencia'] === 'aceita' ? 'Entrou como urgente' : 'Segue na fila normal'];
    elseif ($para && in_array($para, ['aguardando', 'producao', 'entregue', 'recusada'], true) && end($linha)['texto'] !== OS_ROTULO_PUBLICO[$para]) $linha[] = ['ts' => (int) $e['ts'], 'texto' => OS_ROTULO_PUBLICO[$para]];
  }
  $estado = $p['estado'] === 'revisao' ? 'producao' : $p['estado']; // revisão é etapa interna: para quem pediu, segue "em produção"
  return [
    'numero' => $p['numero'], 'servico' => $p['servico_nome'], 'projeto' => $p['projeto'], 'nome' => $p['nome'], 'setor' => $p['setor'],
    'descricao' => $p['descricao'], 'prazo' => $p['prazo'], 'grav_data' => $p['grav_data'], 'grav_hora' => $p['grav_hora'], 'grav_local' => $p['grav_local'],
    'estado' => $estado, 'rotulo' => OS_ROTULO_PUBLICO[$estado], 'criado_em' => $p['criado_em'],
    'recado' => in_array($p['estado'], ['aguardando', 'recusada', 'entregue'], true) ? $p['recado'] : '',
    'entrega' => $p['estado'] === 'entregue' ? $p['entrega'] : '',
    'previsao' => in_array($p['estado'], ['producao', 'revisao'], true) ? $p['prazo_interno'] : '',
    'arquivos' => array_column(osComArquivos($db, [['id' => (int) $p['id']]])[0]['arquivos'], 'nome'),
    'frente' => osFila($db)[(int) $p['id']] ?? null, // só o número: nada dos outros pedidos sai para quem pediu
    'urgencia' => $p['urgencia'],
    'urgencia_motivo' => $p['urgencia_motivo'], // a justificativa do próprio pedido
    'linha' => $linha,
  ];
}

/** Quem pediu responde quando o marketing pede mais informação: o texto entra no pedido e ele volta para "nova". */
function osComplementar(PDO $db, string $token, string $texto): array {
  $texto = calTexto($texto, 2000, 'A resposta');
  if ($texto === '') throw new CalErro('Escreva a resposta.', 422);
  return calTransacao($db, function () use ($db, $token, $texto) {
    $p = osPorToken($db, $token);
    if ($p['estado'] !== 'aguardando') throw new CalErro('Este pedido não está esperando resposta.', 409);
    $quando = agoraBrasilia()->format('d/m H:i');
    $desc = calTexto($p['descricao'] . "\n\nResposta de " . $p['nome'] . " ($quando): " . $texto, 8000, 'O pedido');
    $db->prepare("UPDATE pedidos SET descricao = ?, estado = 'nova', versao = versao + 1, atualizado_em = ? WHERE id = ?")->execute([$desc, time(), $p['id']]);
    osEvento($db, $p['id'], 'site', 'complemento', ['de' => 'aguardando', 'para' => 'nova', 'texto' => $texto]);
    return osPorToken($db, $token);
  });
}

/** Quem pediu pede urgência pelo link (uma vez por OS, com justificativa). Não muda a fila: o Hiago decide. */
function osPedirUrgencia(PDO $db, string $token, string $motivo): array {
  return calTransacao($db, function () use ($db, $token, $motivo) {
    $p = osPorToken($db, $token);
    $motivo = osMotivoUrgencia($motivo);
    if (!in_array($p['estado'], ['nova', 'aguardando', 'producao', 'revisao'], true)) throw new CalErro('Este pedido já foi encerrado.', 409);
    if ($p['urgencia'] !== '') throw new CalErro('A urgência deste pedido já foi pedida.', 409);
    $db->prepare("UPDATE pedidos SET urgencia = 'pedida', urgencia_motivo = ?, versao = versao + 1, atualizado_em = ? WHERE id = ?")->execute([$motivo, time(), $p['id']]);
    osEvento($db, $p['id'], 'site', 'urgencia_pedida', ['motivo' => $motivo]);
    return osPorToken($db, $token);
  });
}

// ---------------- avisos no celular ----------------

function osTitulo(array $p): string {
  $d = trim(preg_replace('/\s+/', ' ', strtok($p['descricao'], "\n") ?: ''));
  if (mb_strlen($d, 'UTF-8') > 40) $d = rtrim(mb_substr($d, 0, 39, 'UTF-8')) . '…';
  return $p['servico_nome'] . ($d !== '' ? ': ' . $d : '');
}

/**
 * Arquivo com todas as OS (menos as apagadas), para o Painel de Marketing do Hiago (botão "Baixar O.S." → "Importar O.S." no programa).
 * Leva só o que o resumo do mês precisa: nada de contato, link secreto, endereço, descrição completa nem link da entrega.
 * Datas no dia de Brasília. "prazo" é o combinado com o Hiago (ou o pedido, se não houver); "entregue" só para as entregues.
 */
function osExportar(PDO $db): array {
  $nomes = ['nova' => 'Novo', 'aguardando' => 'Aguardando quem pediu', 'producao' => 'Em produção', 'revisao' => 'Em revisão', 'entregue' => 'Entregue', 'recusada' => 'Recusada'];
  $tz = new DateTimeZone('America/Sao_Paulo');
  $dia = fn(int $ts) => $ts > 0 ? (new DateTimeImmutable('@' . $ts))->setTimezone($tz)->format('Y-m-d') : '';
  $saida = [];
  foreach ($db->query('SELECT * FROM pedidos WHERE apagado = 0 ORDER BY criado_em')->fetchAll() as $linha) {
    $p = osTipos($linha);
    $saida[] = [
      'numero' => $p['numero'], 'servico' => $p['servico'], 'area' => $p['servico_nome'], 'projeto' => $p['projeto'],
      'nome' => $p['nome'], 'setor' => $p['setor'], 'titulo' => osTitulo($p),
      'estado' => $p['estado'], 'estado_nome' => $nomes[$p['estado']] ?? $p['estado'],
      'responsavel' => $p['responsavel'] === 'equipe' ? 'Yasmin' : 'Hiago',
      'prioridade' => $p['prioridade'], 'urgencia' => (string) ($p['urgencia'] ?? ''),
      'criado' => $dia($p['criado_em']),
      'prazo' => $p['prazo_interno'] !== '' ? $p['prazo_interno'] : $p['prazo'], 'prazo_pedido' => $p['prazo'],
      'encerrado' => in_array($p['estado'], ['entregue', 'recusada'], true) ? $dia($p['encerrado_em']) : '',
      'entregue' => $p['estado'] === 'entregue' ? $dia($p['encerrado_em']) : '',
    ];
  }
  return ['tipo' => 'os-marketing', 'versao' => 1, 'gerado_em' => agoraBrasilia()->format('c'), 'pedidos' => $saida];
}

/** Liga o aviso no aparelho de quem pediu (até 5 aparelhos por OS). Precisa de _calendario_push.php carregado. */
function osInscreverAviso(PDO $db, string $token, array $d): void {
  $p = osPorToken($db, $token);
  $ep = (string) ($d['endpoint'] ?? '');
  $k = is_array($d['keys'] ?? null) ? $d['keys'] : [];
  $chave = (string) ($k['p256dh'] ?? ''); $seg = (string) ($k['auth'] ?? '');
  if (!pushEnderecoValido($ep)) throw new CalErro('Este navegador usa um serviço de notificação que a página não conhece.', 422);
  if (strlen(pushDeB64($chave)) !== 65 || strlen(pushDeB64($seg)) < 16) throw new CalErro('Inscrição de notificação inválida.', 422);
  $db->prepare('DELETE FROM pedidos_avisos WHERE pedido_id = ? AND endpoint = ?')->execute([$p['id'], $ep]);
  $db->prepare('INSERT INTO pedidos_avisos (pedido_id, endpoint, p256dh, auth, criado_em) VALUES (?, ?, ?, ?, ?)')->execute([$p['id'], $ep, $chave, $seg, time()]);
  $db->prepare('DELETE FROM pedidos_avisos WHERE pedido_id = ? AND id NOT IN (SELECT id FROM pedidos_avisos WHERE pedido_id = ? ORDER BY id DESC LIMIT 5)')->execute([$p['id'], $p['id']]);
}

/** Aviso para quem pediu pela página (ou null). $antes = a OS antes da mudança, para saber se o prazo mudou. */
function osMensagemQuemPediu(string $acao, array $p, ?array $antes = null): ?array {
  if (($p['origem'] ?? '') !== 'site') return null;
  $corta = function (string $t, int $n): string { $t = trim(preg_replace('/\s+/', ' ', $t)); return mb_strlen($t, 'UTF-8') > $n ? rtrim(mb_substr($t, 0, $n - 1, 'UTF-8')) . '…' : $t; };
  $prazo = $p['prazo_interno'] !== '' ? 'Previsão de entrega: ' . date('d/m', strtotime($p['prazo_interno'])) . '.' : '';
  $os = 'OS ' . $p['numero'];
  $m = null;
  if ($acao === 'aceitar') $m = ['Seu pedido começou · ' . $os, ($prazo ?: 'O marketing já está fazendo.') . ' Toque para acompanhar.'];
  elseif ($acao === 'passar' && $antes && $prazo && $antes['prazo_interno'] !== $p['prazo_interno'] && in_array($p['estado'], ['producao', 'revisao'], true)) $m = ['Prazo atualizado · ' . $os, $prazo];
  elseif ($acao === 'pedir_info') $m = ['O marketing precisa de mais informação · ' . $os, $corta($p['recado'], 130)];
  elseif ($acao === 'entregar') $m = ['Seu pedido está pronto · ' . $os, $p['recado'] !== '' ? $corta($p['recado'], 130) : 'Toque para abrir o que foi entregue.'];
  elseif ($acao === 'recusar') $m = ['Seu pedido não vai ser feito · ' . $os, $corta($p['recado'], 130)];
  elseif ($acao === 'urgencia' && $p['urgencia'] === 'aceita') $m = ['Seu pedido entrou como urgente · ' . $os, 'O marketing vai priorizar o seu pedido. Toque para acompanhar.'];
  elseif ($acao === 'urgencia' && $p['urgencia'] === 'negada') $m = ['Seu pedido segue na fila normal · ' . $os, 'Ele continua na fila na ordem de prazo e chegada. Toque para acompanhar.'];
  if (!$m) return null;
  return ['pedido_id' => (int) $p['id'], 'msg' => ['titulo' => $m[0], 'corpo' => $m[1], 'url' => PEDIDOS_ENDERECO . '?os=' . $p['token'], 'tag' => 'pedido-' . $p['id']]];
}

/** Entrega o aviso nos aparelhos de quem pediu depois de responder à tela. Inscrição vencida (404/410) é apagada. */
function osAvisarQuemPediuDepois(PDO $db, ?array $aviso): void {
  if (!$aviso) return;
  register_shutdown_function(function () use ($db, $aviso) {
    if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
    elseif (function_exists('litespeed_finish_request')) @litespeed_finish_request();
    try {
      $st = $db->prepare('SELECT * FROM pedidos_avisos WHERE pedido_id = ?'); $st->execute([$aviso['pedido_id']]);
      $texto = json_encode($aviso['msg'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
      foreach ($st->fetchAll() as $i) {
        try {
          $cod = pushEntregar($i['endpoint'], pushCifrar($texto, $i['p256dh'], $i['auth']));
          if ($cod === 404 || $cod === 410) $db->prepare('DELETE FROM pedidos_avisos WHERE id = ?')->execute([$i['id']]);
        } catch (Throwable $e) { error_log('pedidos push: ' . $e->getMessage()); }
      }
    } catch (Throwable $e) { error_log('pedidos push: ' . $e->getMessage()); }
  });
}

/** Quem recebe o aviso de cada mudança (ou null). */
function osMensagem(?string $papel, string $acao, array $p, array $in = []): ?array {
  $corta = function (string $t, int $n): string { $t = trim(preg_replace('/\s+/', ' ', $t)); return mb_strlen($t, 'UTF-8') > $n ? rtrim(mb_substr($t, 0, $n - 1, 'UTF-8')) . '…' : $t; };
  $url = CAL_ENDERECO . '?os=' . $p['id'];
  $tag = 'os-' . $p['id'];
  if ($papel === null && ($acao === 'urgencia' || ($acao === 'criou' && $p['urgencia'] === 'pedida'))) {
    return ['destino' => 'master', 'msg' => ['titulo' => 'Pediu urgência · OS ' . $p['numero'] . ($acao === 'criou' ? ' (pedido novo)' : ''), 'corpo' => $p['nome'] . ' · ' . $corta($p['urgencia_motivo'], 120), 'url' => $url, 'tag' => $tag]];
  }
  if ($papel === null && $acao === 'criou') return ['destino' => 'master', 'msg' => ['titulo' => 'Novo pedido: ' . $corta(osTitulo($p), 60), 'corpo' => $p['nome'] . ' · ' . $corta($p['descricao'], 110), 'url' => $url, 'tag' => $tag]];
  if ($papel === null && $acao === 'complemento') return ['destino' => 'master', 'msg' => ['titulo' => $p['nome'] . ' respondeu a OS ' . $p['numero'], 'corpo' => $corta((string) ($in['texto'] ?? ''), 130), 'url' => $url, 'tag' => $tag]];
  if ($papel === 'master' && $p['responsavel'] === 'equipe' && in_array($acao, ['criou', 'aceitar', 'passar'], true)) {
    return ['destino' => 'equipe', 'msg' => ['titulo' => 'Hiago passou uma demanda: ' . $corta(osTitulo($p), 50), 'corpo' => ($p['prazo_interno'] ? 'Prazo ' . date('d/m', strtotime($p['prazo_interno'])) . ' · ' : '') . $corta($p['descricao'], 110), 'url' => $url, 'tag' => $tag]];
  }
  if ($papel === 'master' && $acao === 'ajustes' && $p['responsavel'] === 'equipe') return ['destino' => 'equipe', 'msg' => ['titulo' => 'Hiago pediu ajustes: ' . $corta(osTitulo($p), 50), 'corpo' => $corta((string) ($in['motivo'] ?? ''), 130), 'url' => $url, 'tag' => $tag]];
  if ($papel === 'master' && $acao === 'entregar' && $p['responsavel'] === 'equipe') return ['destino' => 'equipe', 'msg' => ['titulo' => 'Hiago aprovou e entregou: ' . $corta(osTitulo($p), 50), 'corpo' => 'OS ' . $p['numero'], 'url' => $url, 'tag' => $tag]];
  if ($papel === 'equipe' && $acao === 'revisao') return ['destino' => 'master', 'msg' => ['titulo' => 'Yasmin enviou para revisão: ' . $corta(osTitulo($p), 50), 'corpo' => 'OS ' . $p['numero'] . ' · toque para ver', 'url' => $url, 'tag' => $tag]];
  return null;
}

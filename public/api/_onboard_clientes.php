<?php
/**
 * Fichas dos clientes novos do /onboard (mini sistema da Marina): banco SQLite, ficha, histórico e estados.
 * Os dados ficam FORA da pasta pública (pastaDados(), arquivo onboard.sqlite) e nunca no repositório.
 * Em teste, a pasta vem da variável de ambiente ONBOARD_TESTE (como o calendário usa CALENDARIO_TESTE).
 * A ficha inteira é guardada como JSON (coluna dados); histórico e estados têm tabela própria.
 * "Excluir" não existe: só inativar e anonimizar (LGPD). Compatível com PHP 7.4.
 */
declare(strict_types=1);

require_once __DIR__ . '/_comum.php';

const ONBOARD_USUARIOS = ['Marina', 'Hiago']; // "Quem é você?" — ampliar com quem o Hiago indicar
const OC_REGIMES = ['mei', 'simples', 'presumido', 'real'];
const OC_FUNDOS = ['claro', 'escuro', 'nenhum'];
const OC_ESTADOS = ['ativo', 'inativo', 'anonimizado'];
const OC_DEPARTAMENTOS = ['legalizacao', 'fiscal', 'pessoal', 'contabil', 'atendimento'];
const OC_ATIVIDADES = ['servico', 'comercio', 'industria'];
const OC_DIAS_AGENDA = ['folha', 'salarios', 'impostos', 'honorarios'];
const OC_ACOES = ['apresentada', 'resumo-pdf', 'resumo-jpg', 'logo'];

class OcConflito extends RuntimeException {
  /** @var array a ficha como está agora no servidor */
  public $atual = [];
}

function ocAgora(): string {
  return (new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d H:i:s');
}

function ocBanco(): PDO {
  static $db = null, $arq = null;
  $t = getenv('ONBOARD_TESTE');
  $dest = (($t !== false && $t !== '') ? $t : pastaDados()) . '/onboard.sqlite';
  if ($db !== null && $arq === $dest) return $db;
  $db = new PDO('sqlite:' . $dest, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
  $db->exec('PRAGMA busy_timeout=5000');
  $db->exec('PRAGMA journal_mode=WAL');
  $db->exec('CREATE TABLE IF NOT EXISTS clientes (
    id INTEGER PRIMARY KEY AUTOINCREMENT, versao INTEGER NOT NULL, nome TEXT NOT NULL, regime TEXT NOT NULL,
    status TEXT NOT NULL, dados TEXT NOT NULL, criado_em TEXT NOT NULL, atualizado_em TEXT NOT NULL)');
  $db->exec('CREATE TABLE IF NOT EXISTS historico (
    id INTEGER PRIMARY KEY AUTOINCREMENT, cliente_id INTEGER NOT NULL, quando TEXT NOT NULL, quem TEXT NOT NULL,
    acao TEXT NOT NULL, detalhe TEXT NOT NULL DEFAULT \'\')');
  $db->exec('CREATE INDEX IF NOT EXISTS historico_cliente ON historico (cliente_id, id)');
  $arq = $dest;
  return $db;
}

function ocQuem(string $quem): string {
  if (!in_array($quem, ONBOARD_USUARIOS, true)) throw new InvalidArgumentException('Escolha quem você é.');
  return $quem;
}

/** texto numa linha só, sem caracteres de controle nem espaços repetidos, cortado por letra (sem depender do mbstring) */
function ocTexto($s, int $max): string {
  $s = preg_replace('/[\p{C}]+/u', ' ', is_scalar($s) ? (string) $s : '') ?? '';
  $s = trim(preg_replace('/\s+/u', ' ', $s) ?? '');
  return preg_match('/^.{0,' . $max . '}/u', $s, $m) ? trim($m[0]) : '';
}

function ocData($v, string $campo): ?string {
  if ($v === null || $v === '') return null;
  if (!is_string($v) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
    throw new InvalidArgumentException("Data inválida em $campo.");
  }
  return $v;
}

function ocLista($v, int $maxItens, int $maxLetras): array {
  $o = [];
  foreach (is_array($v) ? $v : [] as $x) {
    $t = ocTexto($x, $maxLetras);
    if ($t !== '') $o[] = $t;
    if (count($o) >= $maxItens) break;
  }
  return $o;
}

function ocInteiro($v, int $min, int $max, string $erro): ?int {
  if ($v === null || $v === '') return null;
  if (!is_numeric($v) || (float) $v != (int) $v || (int) $v < $min || (int) $v > $max) throw new InvalidArgumentException($erro);
  return (int) $v;
}

/** tira o que ficou vazio (null, texto ou lista vazios); o zero fica */
function ocSoCheios(array $a): array {
  return array_filter($a, function ($v) { return $v !== null && $v !== '' && $v !== []; });
}

/** dados reais do cliente que aparecem nas telas (espelha dadosDoCliente, em onboard-regras.ts); todos opcionais */
function ocDadosDoCliente(array $f): array {
  $g = function (string $k) use ($f): array { return is_array($f[$k] ?? null) ? $f[$k] : []; };
  $e = $g('empresa'); $h = $g('honorarios'); $c = $g('custo'); $a = $g('agenda'); $r = $g('responsaveis');
  $reais = 'Escreva os valores em reais, só o número, sem centavos.';
  $cnpj = preg_replace('/[^A-Z0-9]/', '', strtoupper(ocTexto($e['cnpj'] ?? '', 40)));
  if ($cnpj !== '') {
    if (!preg_match('/^([A-Z0-9]{2})([A-Z0-9]{3})([A-Z0-9]{3})([A-Z0-9]{4})(\d{2})$/', $cnpj, $m)) throw new InvalidArgumentException('O CNPJ tem 14 caracteres. Confira ou deixe em branco.');
    $cnpj = "$m[1].$m[2].$m[3]/$m[4]-$m[5]";
  }
  $dias = [];
  foreach (OC_DIAS_AGENDA as $k) $dias[$k] = ocInteiro($a[$k] ?? null, 1, 31, 'Os dias do calendário vão de 1 a 31.');
  return ocSoCheios([
    'canalEnvio' => ocTexto($f['canalEnvio'] ?? '', 40),
    'empresa' => ocSoCheios(['cnpj' => $cnpj, 'atividades' => ocTexto($e['atividades'] ?? '', 80), 'limite' => ocInteiro($e['limite'] ?? null, 1, 999999999, $reais),
      'reserva' => ocInteiro($e['reserva'] ?? null, 0, 10000, 'O valor para separar de impostos vai de 0 a 10.000.'), 'licencas' => ocLista($e['licencas'] ?? [], 4, 40)]),
    'honorarios' => ocSoCheios(['incluidos' => ocLista($h['incluidos'] ?? [], 6, 32), 'aparte' => ocLista($h['aparte'] ?? [], 6, 32)]),
    'custo' => ocSoCheios(['salario' => ocInteiro($c['salario'] ?? null, 1, 999999, $reais), 'encargos' => ocInteiro($c['encargos'] ?? null, 0, 999999, $reais), 'beneficios' => ocInteiro($c['beneficios'] ?? null, 0, 999999, $reais)]),
    'agenda' => ocSoCheios($dias),
    'responsaveis' => ocSoCheios(['envio' => ocTexto($r['envio'] ?? '', 40), 'pagamento' => ocTexto($r['pagamento'] ?? '', 40), 'autorizados' => ocLista($r['autorizados'] ?? [], 3, 40)]),
  ]);
}

/** valida e limpa a ficha vinda do navegador; devolve só os campos que ficam em "dados" (sem id, versao e status) */
function ocLimpar(array $f, ?int $idCliente = null): array {
  $o = [];
  $o['nome'] = ocTexto($f['nome'] ?? '', 60);
  if ($o['nome'] === '') throw new InvalidArgumentException('Escreva o nome da empresa.');
  if (!in_array($f['regime'] ?? null, OC_REGIMES, true)) throw new InvalidArgumentException('Escolha o regime tributário.');
  $o['regime'] = $f['regime'];
  if (!array_key_exists('funcionarios', $f)) throw new InvalidArgumentException('Informe se a empresa tem funcionários.');
  $o['funcionarios'] = (bool) $f['funcionarios'];
  if (!$o['funcionarios'] && ($f['vaiContratar'] ?? false) === true) $o['vaiContratar'] = true;
  if (in_array($f['atividade'] ?? null, OC_ATIVIDADES, true)) $o['atividade'] = $f['atividade'];
  foreach (['internet', 'estoque'] as $k) if (array_key_exists($k, $f)) $o[$k] = (bool) $f[$k];
  if (is_array($f['atendimento'] ?? null)) {
    foreach (OC_DEPARTAMENTOS as $d) {
      $p = ocTexto($f['atendimento'][$d] ?? '', 40);
      if ($p === '') continue;
      $o['atendimento'][$d] = $p;
      $c = is_array($f['cargos'] ?? null) ? ocTexto($f['cargos'][$d] ?? '', 36) : ''; // cargo só existe junto com a pessoa
      if ($c !== '') $o['cargos'][$d] = $c;
    }
  }
  if (is_array($f['contato'] ?? null)) {
    $n = ocTexto($f['contato']['nome'] ?? '', 60); $p = ocTexto($f['contato']['papel'] ?? '', 60);
    if ($n !== '') $o['contato'] = ['nome' => $n, 'papel' => $p];
  }
  if (($f['diaEnvio'] ?? '') !== '' && ($f['diaEnvio'] ?? null) !== null) {
    $d = $f['diaEnvio'];
    if (!is_numeric($d) || (int) $d < 1 || (int) $d > 31) throw new InvalidArgumentException('O dia de envio vai de 1 a 31.');
    $o['diaEnvio'] = (int) $d;
  }
  $o += ocDadosDoCliente($f);
  if (($d = ocData($f['dataReuniao'] ?? null, 'a data da reunião')) !== null) $o['dataReuniao'] = $d;
  if (($d = ocData($f['proximoAcompanhamento'] ?? null, 'o próximo acompanhamento')) !== null) $o['proximoAcompanhamento'] = $d;
  foreach (['combinados', 'pendencias'] as $k) { $l = ocLista($f[$k] ?? [], 20, 200); if ($l) $o[$k] = $l; }
  $off = [];
  foreach (is_array($f['blocosOff'] ?? null) ? $f['blocosOff'] : [] as $b) if (is_string($b) && preg_match('/^[a-z0-9-]{1,40}$/', $b)) $off[] = $b;
  if ($off) $o['blocosOff'] = array_slice(array_values(array_unique($off)), 0, 40);
  if (is_array($f['logo'] ?? null)) {
    $fundo = in_array($f['logo']['fundo'] ?? '', OC_FUNDOS, true) ? $f['logo']['fundo'] : 'claro';
    // o arquivo da logo precisa ser deste cliente (c<id>-...): ficha nova ainda não tem logo enviada
    if ($idCliente !== null && is_string($f['logo']['arquivo'] ?? null) && preg_match('/^c' . $idCliente . '-\d+\.(png|jpg|webp)$/', $f['logo']['arquivo'])) $o['logo'] = ['arquivo' => $f['logo']['arquivo'], 'fundo' => $fundo];
    elseif (!empty($f['logo']['nomeNoLugar'])) $o['logo'] = ['nomeNoLugar' => true, 'fundo' => $fundo];
  }
  return $o;
}

function ocLinha(int $id): ?array {
  $st = ocBanco()->prepare('SELECT * FROM clientes WHERE id = ?');
  $st->execute([$id]);
  $r = $st->fetch();
  return $r ?: null;
}

function ocMontar(array $linha): array {
  $d = json_decode($linha['dados'], true);
  $d = is_array($d) ? $d : [];
  $apresentada = $d['apresentadaEm'] ?? null;
  unset($d['apresentadaEm'], $d['cnpj'], $d['ramo']); // CNPJ e ramo saíram da ficha em 23/12/2026: o que foi guardado antes não aparece mais
  return ['id' => (int) $linha['id'], 'versao' => (int) $linha['versao'], 'status' => $linha['status']] + $d + ['apresentadaEm' => $apresentada];
}

function ocRotulo($v): string {
  if (is_bool($v)) return $v ? 'sim' : 'não';
  if ($v === null) return '—';
  if (is_array($v)) return 'alterado';
  return (string) $v;
}

/** nome de cada campo no histórico, como aparece na ficha (e não o nome técnico) */
const OC_ROTULOS = ['canalEnvio' => 'por onde envia', 'empresa' => 'dados da empresa', 'honorarios' => 'honorários', 'custo' => 'custo de funcionário', 'agenda' => 'calendário', 'responsaveis' => 'responsáveis no cliente',
  'funcionarios' => 'tem funcionários', 'vaiContratar' => 'vai contratar', 'atividade' => 'o que a empresa faz', 'internet' => 'vende pela internet', 'estoque' => 'tem estoque', 'atendimento' => 'quem participa', 'cargos' => 'cargo na reunião',
  'diaEnvio' => 'dia de envio', 'dataReuniao' => 'data da reunião', 'proximoAcompanhamento' => 'próximo acompanhamento', 'pendencias' => 'pendências', 'blocosOff' => 'telas da reunião'];

function ocDiferenca(array $antes, array $depois): string {
  $partes = [];
  foreach (array_unique(array_merge(array_keys($antes), array_keys($depois))) as $k) {
    $a = $antes[$k] ?? null; $b = $depois[$k] ?? null;
    if ($a === $b) continue;
    $r = OC_ROTULOS[$k] ?? $k;
    $partes[] = (is_array($a) || is_array($b)) ? "$r: alterado" : "$r: " . ocRotulo($a) . ' → ' . ocRotulo($b);
  }
  return implode('; ', $partes);
}

function ocRegistrarLinha(int $id, string $quem, string $acao, string $detalhe = ''): void {
  ocBanco()->prepare('INSERT INTO historico (cliente_id, quando, quem, acao, detalhe) VALUES (?,?,?,?,?)')
    ->execute([$id, ocAgora(), $quem, $acao, ocTexto($detalhe, 500)]);
}

/** cria (sem id) ou edita (com id + versao). Devolve a ficha completa. */
function ocSalvar(array $ficha, string $quem): array {
  ocQuem($quem);
  $dados = ocLimpar($ficha, isset($ficha['id']) ? (int) $ficha['id'] : null);
  $db = ocBanco();
  $agora = ocAgora();
  if (!isset($ficha['id'])) {
    $db->prepare('INSERT INTO clientes (versao, nome, regime, status, dados, criado_em, atualizado_em) VALUES (1,?,?,?,?,?,?)')
      ->execute([$dados['nome'], $dados['regime'], 'ativo', json_encode($dados, JSON_UNESCAPED_UNICODE), $agora, $agora]);
    $id = (int) $db->lastInsertId();
    ocRegistrarLinha($id, $quem, 'criada');
    return ocMontar(ocLinha($id));
  }
  $id = (int) $ficha['id'];
  $db->exec('BEGIN IMMEDIATE');
  try {
    $linha = ocLinha($id);
    if ($linha === null) throw new RuntimeException('Cliente não encontrado.');
    if ($linha['status'] !== 'ativo') throw new RuntimeException('Este cliente foi removido da lista: devolva para a lista antes de editar.');
    if ((int) ($ficha['versao'] ?? 0) !== (int) $linha['versao']) {
      $e = new OcConflito('Outra pessoa salvou antes.');
      $e->atual = ocMontar($linha);
      throw $e;
    }
    $antes = json_decode($linha['dados'], true) ?: [];
    unset($antes['cnpj'], $antes['ramo']); // ficha antiga: os campos que saíram somem ao salvar, sem deixar o número escrito no histórico
    if (isset($antes['apresentadaEm'])) $dados['apresentadaEm'] = $antes['apresentadaEm'];
    $mudou = ocDiferenca($antes, $dados);
    $db->prepare('UPDATE clientes SET versao = versao + 1, nome = ?, regime = ?, dados = ?, atualizado_em = ? WHERE id = ?')
      ->execute([$dados['nome'], $dados['regime'], json_encode($dados, JSON_UNESCAPED_UNICODE), $agora, $id]);
    if ($mudou !== '') ocRegistrarLinha($id, $quem, 'editada', $mudou);
    $db->exec('COMMIT');
  } catch (Throwable $e) {
    $db->exec('ROLLBACK');
    throw $e;
  }
  return ocMontar(ocLinha($id));
}

function ocVer(int $id): ?array {
  $linha = ocLinha($id);
  if ($linha === null) return null;
  $st = ocBanco()->prepare('SELECT quando, quem, acao, detalhe FROM historico WHERE cliente_id = ? ORDER BY id DESC');
  $st->execute([$id]);
  return ['ficha' => ocMontar($linha), 'historico' => $st->fetchAll()];
}

function ocListar(bool $comInativos): array {
  $sql = 'SELECT * FROM clientes' . ($comInativos ? '' : " WHERE status = 'ativo'");
  $linhas = [];
  foreach (ocBanco()->query($sql) as $l) {
    $f = ocMontar($l);
    $linhas[] = [
      'id' => $f['id'], 'nome' => $f['nome'], 'regime' => $f['regime'], 'status' => $f['status'],
      'dataReuniao' => $f['dataReuniao'] ?? null, 'apresentadaEm' => $f['apresentadaEm'],
      'temLogo' => !empty($f['logo']), 'pronta' => !empty($f['logo']) && !empty($f['dataReuniao']), '_atualizado' => $l['atualizado_em'],
    ];
  }
  $hoje = substr(ocAgora(), 0, 10);
  usort($linhas, function ($a, $b) use ($hoje) {
    $fa = $a['dataReuniao'] !== null && $a['dataReuniao'] >= $hoje; $fb = $b['dataReuniao'] !== null && $b['dataReuniao'] >= $hoje;
    if ($fa !== $fb) return $fa ? -1 : 1;
    if ($fa) return strcmp($a['dataReuniao'], $b['dataReuniao']);
    return strcmp($b['_atualizado'], $a['_atualizado']);
  });
  foreach ($linhas as &$l) unset($l['_atualizado']);
  return $linhas;
}

/** roda $fn dentro de uma transação que já segura a escrita: ler e gravar sem ninguém no meio */
function ocTransacao(callable $fn) {
  $db = ocBanco();
  $db->exec('BEGIN IMMEDIATE');
  try {
    $r = $fn();
    $db->exec('COMMIT');
    return $r;
  } catch (Throwable $e) {
    $db->exec('ROLLBACK');
    throw $e;
  }
}

/** ativo ⇄ inativo, e (ativo|inativo) → anonimizado, que não volta. Devolve ['ficha' => ..., 'logoRemovida' => ?string]. */
function ocEstado(int $id, string $novo, string $quem): array {
  ocQuem($quem);
  if (!in_array($novo, OC_ESTADOS, true)) throw new InvalidArgumentException('Estado inválido.');
  $logoRemovida = ocTransacao(function () use ($id, $novo, $quem) {
    $linha = ocLinha($id);
    if ($linha === null) throw new RuntimeException('Cliente não encontrado.');
    if ($linha['status'] === 'anonimizado') throw new RuntimeException('Cliente anonimizado não volta.');
    $dados = json_decode($linha['dados'], true) ?: [];
    $logo = null;
    if ($novo === 'anonimizado') {
      $logo = isset($dados['logo']['arquivo']) ? $dados['logo']['arquivo'] : null;
      // só empresa e datas ficam: o resto pode citar pessoas ("ligar para o João sobre o RG")
      $dados = array_intersect_key($dados, array_flip(['nome', 'regime', 'funcionarios', 'internet', 'estoque', 'dataReuniao', 'proximoAcompanhamento', 'apresentadaEm']));
    }
    if ($novo !== $linha['status']) {
      ocBanco()->prepare('UPDATE clientes SET versao = versao + 1, status = ?, dados = ?, atualizado_em = ? WHERE id = ?')
        ->execute([$novo, json_encode($dados, JSON_UNESCAPED_UNICODE), ocAgora(), $id]);
      ocRegistrarLinha($id, $quem, ['ativo' => 'reativada', 'inativo' => 'inativada', 'anonimizado' => 'anonimizada'][$novo]);
    }
    return $logo;
  });
  return ['ficha' => ocMontar(ocLinha($id)), 'logoRemovida' => $logoRemovida];
}

/** apresentada, ficha-resumo baixada, logo trocada. Não muda a versão da ficha (não atrapalha quem está editando). */
function ocRegistrar(int $id, string $quem, string $acao, string $detalhe = ''): void {
  ocQuem($quem);
  if (!in_array($acao, OC_ACOES, true)) throw new InvalidArgumentException('Ação inválida.');
  ocTransacao(function () use ($id, $quem, $acao, $detalhe) {
    $linha = ocLinha($id);
    if ($linha === null) throw new RuntimeException('Cliente não encontrado.');
    if ($acao === 'apresentada') {
      $dados = json_decode($linha['dados'], true) ?: [];
      $dados['apresentadaEm'] = ocAgora();
      ocBanco()->prepare('UPDATE clientes SET dados = ? WHERE id = ?')->execute([json_encode($dados, JSON_UNESCAPED_UNICODE), $id]);
    }
    ocRegistrarLinha($id, $quem, $acao, $detalhe);
  });
}

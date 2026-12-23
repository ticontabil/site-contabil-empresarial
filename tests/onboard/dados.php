<?php
// Testa a camada de dados das fichas do /onboard (sem servidor): php tests/onboard/dados.php
declare(strict_types=1);

$falhas = 0; $total = 0;
function ok(bool $c, string $msg): void { global $falhas, $total; $total++; if (!$c) { $falhas++; echo "FALHOU: $msg\n"; } }
function lanca(callable $f, string $classe): ?Throwable { try { $f(); } catch (Throwable $e) { return $e instanceof $classe ? $e : null; } return null; }

$tmp = sys_get_temp_dir() . '/onb-dados-' . bin2hex(random_bytes(4));
mkdir($tmp);
putenv('ONBOARD_TESTE=' . $tmp);
require dirname(__DIR__, 2) . '/public/api/_onboard_clientes.php';

// ---- criar e ver
$r = ocSalvar(['nome' => 'Padaria Teste', 'regime' => 'mei', 'funcionarios' => false], 'Marina');
$id = $r['id'];
ok($id >= 1 && $r['versao'] === 1 && $r['status'] === 'ativo', 'criar devolve id, versao 1 e status ativo');
$v = ocVer($id);
ok($v['ficha']['nome'] === 'Padaria Teste' && $v['ficha']['regime'] === 'mei' && $v['ficha']['funcionarios'] === false, 'ver devolve a mesma ficha');
ok(count($v['historico']) === 1 && $v['historico'][0]['acao'] === 'criada' && $v['historico'][0]['quem'] === 'Marina', 'histórico: criada por Marina');
ok(ocVer(9999) === null, 'ver id que não existe devolve null');

// ---- editar com versão
$r2 = ocSalvar(['id' => $id, 'versao' => 1, 'nome' => 'Padaria Teste', 'regime' => 'simples', 'funcionarios' => false], 'Hiago');
ok($r2['versao'] === 2 && $r2['regime'] === 'simples', 'editar com a versão certa sobe para 2');
$h = ocVer($id)['historico'];
ok($h[0]['acao'] === 'editada' && strpos($h[0]['detalhe'], 'regime') !== false && strpos($h[0]['detalhe'], 'mei') !== false && strpos($h[0]['detalhe'], 'simples') !== false, 'histórico lista só o que mudou (regime mei → simples)');
ok(strpos($h[0]['detalhe'], 'nome') === false, 'campo que não mudou não aparece no histórico');
$e = lanca(fn() => ocSalvar(['id' => $id, 'versao' => 1, 'nome' => 'Outro', 'regime' => 'real', 'funcionarios' => true], 'Marina'), OcConflito::class);
ok($e instanceof OcConflito && $e->atual['versao'] === 2, 'versão velha lança OcConflito com a ficha atual');
ok(ocVer($id)['ficha']['nome'] === 'Padaria Teste', 'conflito não grava nada');

// ---- validação
ok(lanca(fn() => ocSalvar(['nome' => 'X', 'regime' => 'mei', 'funcionarios' => false], 'Fulano'), InvalidArgumentException::class) !== null, 'quem fora da lista é recusado');
ok(lanca(fn() => ocSalvar(['nome' => '', 'regime' => 'mei', 'funcionarios' => false], 'Marina'), InvalidArgumentException::class) !== null, 'nome vazio é recusado');
ok(lanca(fn() => ocSalvar(['nome' => 'X', 'regime' => 'lucro', 'funcionarios' => false], 'Marina'), InvalidArgumentException::class) !== null, 'regime fora da lista é recusado');
ok(lanca(fn() => ocSalvar(['nome' => 'X', 'regime' => 'mei', 'funcionarios' => false, 'diaEnvio' => 40], 'Marina'), InvalidArgumentException::class) !== null, 'diaEnvio 40 é recusado');
$long = ocSalvar(['nome' => str_repeat('A', 200) . "\n\x07", 'regime' => 'real', 'funcionarios' => true, 'dataReuniao' => '2026-12-18', 'combinados' => ['Enviar extratos até dia 5']], 'Marina');
ok(strlen($long["nome"]) === 60 && strpos($long['nome'], "\n") === false, 'nome é cortado em 60 e sem caracteres de controle');
ok($long['combinados'] === ['Enviar extratos até dia 5'] && $long['dataReuniao'] === '2026-12-18', 'campos opcionais guardados');
$xss = ocSalvar(['nome' => '<b>&"x"</b>', 'regime' => 'mei', 'funcionarios' => false], 'Marina');
ok($xss['nome'] === '<b>&"x"</b>', 'a camada guarda o texto como veio (a tela é que usa textContent)');

$v = ocSalvar(['nome' => 'Vai Contratar', 'regime' => 'mei', 'funcionarios' => false, 'vaiContratar' => true, 'atividade' => 'servico'], 'Marina');
ok($v['vaiContratar'] === true && $v['atividade'] === 'servico', 'guarda vai contratar e o que a empresa faz');
$v = ocSalvar(['id' => $v['id'], 'versao' => 1, 'nome' => 'Vai Contratar', 'regime' => 'mei', 'funcionarios' => true, 'vaiContratar' => true, 'atividade' => 'fazenda'], 'Marina');
ok(!isset($v['vaiContratar']) && !isset($v['atividade']), 'com funcionários, vai contratar sai; atividade fora da lista é descartada');

$v = ocSalvar(['nome' => 'Com Dados', 'regime' => 'simples', 'funcionarios' => true, 'empresa' => ['cnpj' => '12345678000190', 'reserva' => '0', 'licencas' => []], 'agenda' => ['folha' => '25', 'impostos' => ''], 'responsaveis' => ['envio' => 'Fulana'], 'custo' => []], 'Marina');
ok($v['empresa'] === ['cnpj' => '12.345.678/0001-90', 'reserva' => 0] && $v['agenda'] === ['folha' => 25] && !isset($v['custo']), 'dados do cliente: guarda o que veio, tira o que ficou em branco');
$v = ocSalvar(['id' => $v['id'], 'versao' => 1, 'nome' => 'Com Dados', 'regime' => 'simples', 'funcionarios' => true, 'empresa' => ['cnpj' => '99.999.999/0001-99'], 'responsaveis' => ['envio' => 'Beltrano']], 'Marina');
ok(strpos(json_encode(ocVer($v['id'])['historico']), '99.999') === false && strpos(json_encode(ocVer($v['id'])['historico']), 'Beltrano') === false, 'o histórico diz que mudou, sem escrever CNPJ nem nomes');
foreach ([['empresa' => ['cnpj' => '123']], ['agenda' => ['folha' => 32]], ['custo' => ['salario' => '20.5']]] as $ruim) ok(lanca(fn() => ocSalvar($ruim + ['nome' => 'X', 'regime' => 'mei', 'funcionarios' => false], 'Marina'), InvalidArgumentException::class) !== null, 'dado inválido é recusado: ' . json_encode($ruim));
ok(!array_intersect(['empresa', 'responsaveis', 'honorarios', 'custo', 'agenda'], array_keys(ocEstado($v['id'], 'anonimizado', 'Marina')['ficha'])), 'anonimizar apaga os dados do cliente');

// ---- estados
$a = ocSalvar(['nome' => 'Loja Estado', 'regime' => 'presumido', 'funcionarios' => true, 'contato' => ['nome' => 'Joana', 'papel' => 'sócia'], 'logo' => ['arquivo' => 'c7-1.png', 'fundo' => 'claro']], 'Marina')['id'];
ok(!isset(ocVer($a)['ficha']['logo']), 'ficha nova não aceita arquivo de logo (ainda não houve envio)');
ocSalvar(['id' => $a, 'versao' => 1, 'nome' => 'Loja Estado', 'regime' => 'presumido', 'funcionarios' => true, 'contato' => ['nome' => 'Joana', 'papel' => 'sócia'], 'logo' => ['arquivo' => 'c' . ($a + 1) . '-1.png', 'fundo' => 'claro']], 'Marina');
ok(!isset(ocVer($a)['ficha']['logo']), 'logo de outro cliente é descartada na ficha');
ocSalvar(['id' => $a, 'versao' => 2, 'nome' => 'Loja Estado', 'regime' => 'presumido', 'funcionarios' => true, 'contato' => ['nome' => 'Joana', 'papel' => 'sócia'], 'logo' => ['arquivo' => "c$a-1.png", 'fundo' => 'claro']], 'Marina');
ok(ocVer($a)['ficha']['logo']['arquivo'] === "c$a-1.png", 'logo do próprio cliente é aceita');
ocEstado($a, 'inativo', 'Marina');
ok(!in_array($a, array_column(ocListar(false), 'id'), true), 'inativo some da lista padrão');
ok(in_array($a, array_column(ocListar(true), 'id'), true), 'inativo aparece com inativos');
ok(lanca(fn() => ocSalvar(['id' => $a, 'versao' => ocVer($a)['ficha']['versao'], 'nome' => 'Loja', 'regime' => 'presumido', 'funcionarios' => true], 'Marina'), RuntimeException::class) !== null, 'ficha inativa não é editada');
ocEstado($a, 'ativo', 'Marina');
ok(in_array($a, array_column(ocListar(false), 'id'), true), 'reativar volta para a lista');
$res = ocEstado($a, 'anonimizado', 'Hiago');
$f = ocVer($a)['ficha'];
ok(!isset($f['contato']) && !isset($f['logo']) && $f['nome'] === 'Loja Estado' && $f['regime'] === 'presumido' && $f['status'] === 'anonimizado', 'anonimizar apaga contato e logo e mantém empresa e regime');
ok($res['logoRemovida'] === "c$a-1.png", 'anonimizar informa o arquivo da logo para o endpoint apagar');
ok(count(ocVer($a)['historico']) >= 4, 'histórico continua depois de anonimizar');
ok(lanca(fn() => ocEstado($a, 'ativo', 'Marina'), RuntimeException::class) !== null, 'anonimizado não volta a ativo');

// quem vai no lugar da gestora leva o cargo; cargo sem pessoa é descartado
$sub = ocSalvar(['nome' => 'Loja Substituta', 'regime' => 'simples', 'funcionarios' => false, 'atendimento' => ['contabil' => 'Fulana'], 'cargos' => ['contabil' => 'Analista de marketing', 'fiscal' => 'Sobra']], 'Marina');
ok(($sub['cargos'] ?? null) === ['contabil' => 'Analista de marketing'], 'cargo guardado só junto com a pessoa');
ocBanco()->prepare('DELETE FROM clientes WHERE id = ?')->execute([$sub['id']]);

// CNPJ saiu da ficha: ficha antiga não devolve o número, e salvar apaga sem escrever o número no histórico
$velho = ocSalvar(['nome' => 'Loja Antiga', 'regime' => 'simples', 'funcionarios' => false, 'cnpj' => '00.000.000/0001-00'], 'Marina');
ok(!isset($velho['cnpj']), 'CNPJ enviado é descartado');
ocBanco()->prepare('UPDATE clientes SET dados = ? WHERE id = ?')->execute([json_encode(['nome' => 'Loja Antiga', 'regime' => 'simples', 'funcionarios' => false, 'cnpj' => '00.000.000/0001-00']), $velho['id']]);
ok(!isset(ocVer($velho['id'])['ficha']['cnpj']), 'CNPJ guardado antes não aparece mais');
ocSalvar(['id' => $velho['id'], 'versao' => $velho['versao'], 'nome' => 'Loja Antiga', 'regime' => 'simples', 'funcionarios' => true], 'Marina');
$linhaVelha = ocLinha($velho['id']);
ok(strpos($linhaVelha['dados'], 'cnpj') === false && strpos(json_encode(ocVer($velho['id'])['historico'], JSON_UNESCAPED_UNICODE), '00.000') === false, 'salvar apaga o CNPJ antigo sem deixar no histórico');
ocBanco()->prepare('DELETE FROM clientes WHERE id = ?')->execute([$velho['id']]);

// anonimizar guarda só empresa e datas: combinados, pendências, atendimento e dia de envio podem citar pessoas
$b = ocSalvar(['nome' => 'Loja Anon', 'regime' => 'simples', 'funcionarios' => false, 'combinados' => ['Ligar para o João sobre o RG'], 'pendencias' => ['Trazer documento da Joana'], 'atendimento' => ['fiscal' => 'Ludmila'], 'diaEnvio' => 5, 'dataReuniao' => '2026-12-20', 'blocosOff' => ['golpes']], 'Marina')['id'];
ocEstado($b, 'anonimizado', 'Hiago');
$g = ocVer($b)['ficha'];
ok(!isset($g['combinados']) && !isset($g['pendencias']) && !isset($g['atendimento']) && !isset($g['diaEnvio']) && !isset($g['blocosOff']), 'anonimizar apaga combinados, pendências, atendimento, dia de envio e blocos');
ok($g['nome'] === 'Loja Anon' && $g['regime'] === 'simples' && $g['dataReuniao'] === '2026-12-20', 'anonimizar mantém empresa, regime e datas');

// registrar "apresentada" não desfaz uma edição: lê e grava dentro da mesma transação, com os dados do momento
$c = ocSalvar(['nome' => 'Loja Corrida', 'regime' => 'mei', 'funcionarios' => false], 'Marina');
ocSalvar(['id' => $c['id'], 'versao' => $c['versao'], 'nome' => 'Loja Corrida', 'regime' => 'mei', 'funcionarios' => false, 'combinados' => ['Item novo']], 'Marina');
ocRegistrar($c['id'], 'Marina', 'apresentada', 'teste');
$cc = ocVer($c['id'])['ficha'];
ok(($cc['combinados'] ?? []) === ['Item novo'] && isset($cc['apresentadaEm']), 'apresentada mantém os combinados salvos antes');

// ---- registros do histórico e lista
ocRegistrar($id, 'Marina', 'apresentada', '12 telas');
ok(ocVer($id)['historico'][0]['acao'] === 'apresentada' && ocVer($id)['ficha']['apresentadaEm'] !== null, 'apresentada entra no histórico e marca a data na ficha');
ok(ocVer($id)['ficha']['versao'] === 2, 'registrar não muda a versão da ficha');
ok(lanca(fn() => ocRegistrar($id, 'Marina', 'apagou-tudo', ''), InvalidArgumentException::class) !== null, 'ação de histórico fora da lista é recusada');
$lista = ocListar(false);
$linha = array_values(array_filter($lista, fn($x) => $x['id'] === $id))[0];
ok($linha['nome'] === 'Padaria Teste' && $linha['regime'] === 'simples' && $linha['pronta'] === false && $linha['apresentadaEm'] !== null, 'lista traz resumo da ficha');
$linha2 = array_values(array_filter($lista, fn($x) => $x['id'] === $long['id']))[0];
ok($linha2['pronta'] === false && $linha2['temLogo'] === false, 'sem logo não está pronta e a lista avisa que falta a logo');

echo $falhas === 0 ? "OK ($total verificacoes)\n" : "$falhas FALHA(S) de $total\n";
exit($falhas === 0 ? 0 : 1);

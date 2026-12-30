<?php
// Banco de exemplo com gente FICTÍCIA: AUTOAVALIACAO_TESTE=<pasta nova> php tests/autoavaliacao/exemplo.php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || !getenv('AUTOAVALIACAO_TESTE')) exit("Defina AUTOAVALIACAO_TESTE.\n");
require __DIR__ . '/../../public/api/_autoavaliacao.php';
if (aaPessoas()) exit("Esta pasta já tem dados.\n");
$ids = [];
foreach ([['Alice Exemplo', 'Recepção', 'Geral'], ['Bento Exemplo', 'Motorista', 'Geral'], ['Clara Exemplo', 'Financeiro', 'Geral'], ['Davi Exemplo', 'Suporte', 'TI'], ['Elisa Exemplo', 'Auxiliar', 'Geral'], ['Fábio Exemplo', 'Ajudante', 'Geral']] as $p) $ids[] = aaPessoaSalvar(['nome' => $p[0], 'cargo' => $p[1], 'setor' => $p[2], 'whatsapp' => ''])['id'];
$d = ['prazo' => (new DateTime('+12 days'))->format('Y-m-d'), 'perguntas' => aaModelo(), 'pessoas' => $ids];
$resp = function (array $n): array { return array_combine(['prazos', 'qualidade', 'comunicacao', 'organizacao', 'equipe', 'proatividade'], $n) + [
  'positivos' => ['m' => ['Pontualidade', 'Trabalho em equipe'], 't' => 'Consigo resolver a maior parte dos pedidos no mesmo dia.'], 'melhorar' => ['m' => ['Organização'], 't' => 'Às vezes anoto em vários lugares e perco tempo procurando.'], 'evoluir' => ['m' => [], 't' => 'Usar uma agenda só e revisar toda sexta.'], 'apoio' => ['m' => [], 't' => 'Um treinamento curto do sistema novo.']]; };
$a = aaRodadaCriar(['titulo' => 'Exemplo anterior'] + $d);
aaResponder($a['envios'][0]['token'], $resp([3, 4, 3, 2, 5, 3]), true); aaCombinadoSalvar(['envio_id' => $a['envios'][0]['id'], 'texto' => 'Organizar os contatos numa lista única']); aaRodadaSalvar($a['id'], ['encerrada' => true]);
$b = aaRodadaCriar(['titulo' => 'Exemplo atual'] + $d); $e = $b['envios'];
aaResponder($e[0]['token'], $resp([4, 5, 4, 4, 5, 3]), true); aaResponder($e[2]['token'], $resp([5, 4, 3, 5, 4, 4]), true); aaResponder($e[3]['token'], $resp([3, 4, 2, 3, 4, 5]), true);
aaAbrir($e[1]['token']); aaResponder($e[4]['token'], ['prazos' => 4], false); aaFichaSalvar($e[2]['id'], ['conversa_em' => (new DateTime('+15 days'))->format('Y-m-d')]);
$h = new DateTime(aaHoje()); $em = function (int $n) use ($h): string { return (clone $h)->modify("$n days")->format('Y-m-d'); };
foreach ([0, 4, 19, 70, 130] as $i => $n) aaPessoaSalvar(['id' => $ids[$i], 'aniversario' => (new DateTime($em($n)))->format('d/m')]);
aaFeriasSalvar(['pessoa_id' => $ids[5], 'inicio' => $em(-5), 'dias' => 15, 'confirmada' => true]); aaFeriasSalvar(['pessoa_id' => $ids[2], 'inicio' => $em(20), 'dias' => 20, 'confirmada' => true, 'obs' => 'Alice cobre os pagamentos']);
aaFeriasSalvar(['pessoa_id' => $ids[3], 'inicio' => $em(33), 'dias' => 15]); aaFeriasSalvar(['pessoa_id' => $ids[0], 'inicio' => $em(150), 'dias' => 30]);
aaAnotacaoSalvar(['texto' => "Conferir o estoque de material de escritório\nPedir orçamento se faltar papel", 'dia' => $em(0)]); aaAnotacaoSalvar(['texto' => 'Combinar quem abre a recepção na semana que vem', 'pessoa_id' => $ids[0], 'dia' => $em(3)]); aaAnotacaoSalvar(['texto' => 'Ideias para a reunião do setor', 'fixa' => true]);
aaOsSalvar(['titulo' => 'Trocar a lâmpada da recepção', 'pessoa_id' => $ids[1], 'prazo' => $em(2), 'urgente' => true]); aaOsSalvar(['titulo' => 'Renovar o contrato do bebedouro', 'detalhe' => 'Pedir desconto pelo tempo de casa', 'prazo' => $em(5)]); aaOsSalvar(['titulo' => 'Comprar café e copos', 'pessoa_id' => $ids[2], 'prazo' => $em(-1), 'estado' => 'andamento']);
aaEventoSalvar(['tipo' => 'dayoff', 'pessoa_id' => $ids[4], 'dia' => $em(6)]); aaEventoSalvar(['tipo' => 'reuniao', 'titulo' => 'Reunião do setor', 'dia' => $em(1), 'hora' => '09:00']);
echo "Exemplo pronto\n";

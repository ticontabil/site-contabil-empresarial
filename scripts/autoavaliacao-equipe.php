<?php
/**
 * Põe a equipe no banco LOCAL da autoavaliação, a partir do cargos.csv (que nunca vai para o git).
 *   AUTOAVALIACAO_TESTE=<pasta> php scripts/autoavaliacao-equipe.php <cargos.csv> "Geral,TI" "Nome a mais,Outro" "Nome de fora"
 * Quem já está no banco (mesmo nome) é atualizado, sem duplicar.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
if (!getenv('AUTOAVALIACAO_TESTE') || $argc < 3) { fwrite(STDERR, "Defina AUTOAVALIACAO_TESTE e passe o cargos.csv e os setores.\n"); exit(2); }
require __DIR__ . '/../public/api/_autoavaliacao.php';
$lista = function (int $i) use ($argv): array { return array_filter(array_map('trim', explode(',', $argv[$i] ?? ''))); };
$setores = $lista(2); $mais = $lista(3); $fora = $lista(4);
$fotos = [];
foreach (json_decode((string) @file_get_contents(__DIR__ . '/../public/equipe/colaboradores.json'), true) ?: [] as $c) $fotos[$c['nome']] = basename((string) $c['foto']);
$ja = array_column(aaPessoas(), 'id', 'nome');
$f = fopen($argv[1], 'r'); $cab = fgetcsv($f, 0, ';', '"', '\\'); $cab[0] = preg_replace('/^\xEF\xBB\xBF/', '', $cab[0]); $n = 0;
while (($l = fgetcsv($f, 0, ';', '"', '\\')) !== false) {
  if (count($l) < 3) continue;
  [$nome, $cargo, $setor] = array_map('trim', $l);
  if ($cargo === 'SAIU' || in_array($nome, $fora, true) || !(in_array($setor, $setores, true) || in_array($nome, $mais, true))) continue;
  $d = ['nome' => $nome, 'cargo' => $cargo, 'setor' => $setor, 'foto' => $fotos[$nome] ?? ''];
  if (isset($ja[$nome])) $d['id'] = $ja[$nome];
  aaPessoaSalvar($d); $n++; echo $nome . (isset($fotos[$nome]) ? '' : '  (sem foto)') . "\n";
}
echo "$n pessoas\n";

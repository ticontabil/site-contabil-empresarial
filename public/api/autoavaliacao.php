<?php
/** API da autoavaliação. Painel: ?acao=... · Colaborador: ?acao=responder&c=<código>. Regras em _autoavaliacao.php. */
declare(strict_types=1);
require __DIR__ . '/_autoavaliacao.php';

$acao = is_string($_GET['acao'] ?? null) ? $_GET['acao'] : '';
$id = (int) ($_GET['id'] ?? 0);
try {
  // só o questionário (com o código do link) abre sem a senha da gestora
  if ($acao !== 'responder' && !aaLiberado()) { responderJson(['erro' => 'Sua entrada venceu. Recarregue a página e digite a senha.'], 401); exit; }
  if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    // cabeçalho próprio: outro site não consegue mandar este pedido pelo navegador da pessoa
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'fetch') { responderJson(['erro' => 'Pedido recusado.'], 403); exit; }
    $bruto = (string) file_get_contents('php://input', false, null, 0, 300001);
    $d = strlen($bruto) > 300000 ? null : json_decode($bruto, true);
    if (!is_array($d)) throw new InvalidArgumentException('Pedido inválido.');
    switch ($acao) {
      case 'responder': $r = aaResponder((string) ($_GET['c'] ?? ''), is_array($d['respostas'] ?? null) ? $d['respostas'] : [], ($d['enviar'] ?? false) === true); break;
      case 'pessoa': $r = aaPessoaSalvar($d); break;
      case 'rodada-criar': $r = aaRodadaCriar($d); break;
      case 'rodada': $r = aaRodadaSalvar($id, $d); break;
      case 'incluir': aaIncluir($id, (int) ($d['pessoa'] ?? 0)); $r = aaRodada($id); break;
      case 'tirar': aaTirar($id); $r = ['ok' => true]; break;
      case 'ficha': aaFichaSalvar($id, $d); $r = ['ok' => true]; break;
      case 'reabrir': aaReabrir($id); $r = aaFicha($id); break;
      case 'combinado': $r = aaCombinadoSalvar($d); break;
      case 'combinado-excluir': aaCombinadoExcluir($id); $r = ['ok' => true]; break;
      case 'ferias': $r = aaFeriasSalvar($d); break;
      case 'ferias-excluir': aaFeriasExcluir($id); $r = ['ok' => true]; break;
      case 'os': $r = aaOsSalvar($d); break;
      case 'os-excluir': aaOsExcluir($id); $r = ['ok' => true]; break;
      case 'push': aaPushInscrever($d); $r = ['ok' => true]; break;
      case 'evento': $r = aaEventoSalvar($d); break;
      case 'evento-excluir': aaEventoExcluir($id); $r = ['ok' => true]; break;
      case 'avisos-padrao': $r = aaAvisosPadraoSalvar($d); break;
      case 'aviso-visto': aaAvisoVisto(is_array($d['chaves'] ?? null) ? $d['chaves'] : []); $r = ['ok' => true]; break;
      case 'anotacao': $r = aaAnotacaoSalvar($d); break;
      case 'anotacao-excluir': aaAnotacaoExcluir($id); $r = ['ok' => true]; break;
      default: throw new AaNaoAchei('Não encontrado.');
    }
  } else {
    switch ($acao) {
      case 'responder': $r = aaAbrir((string) ($_GET['c'] ?? '')); break;
      case 'inicio': aaSemear(); $r = ['pessoas' => aaPessoas(), 'rodadas' => aaRodadas(), 'modelo' => aaModelo(), 'hoje' => aaHoje(), 'gestora' => AA_GESTORA, 'gestoraFoto' => aaCadastro()[AA_GESTORA]['foto'] ?? ''] + aaCentral(); break;
      case 'push-chave': require_once __DIR__ . '/_calendario_push.php'; $r = ['chave' => pushChaves()['publica']]; break;
      case 'avisos': $r = aaAvisos(substr(aaAgora(), 0, 16)); break;
      case 'rodada': $r = aaRodada($id); break;
      case 'ficha': $r = aaFicha($id); break;
      default: throw new AaNaoAchei('Não encontrado.');
    }
  }
  responderJson($r);
} catch (InvalidArgumentException $e) { responderJson(['erro' => $e->getMessage()], 400);
} catch (AaNaoAchei $e) { responderJson(['erro' => $e->getMessage()], 404);
} catch (AaFechado $e) { responderJson(['erro' => $e->getMessage()], 409);
} catch (Throwable $e) { error_log('autoavaliacao: ' . $e->getMessage()); responderJson(['erro' => 'Algo falhou no servidor. Tente de novo.'], 500); }

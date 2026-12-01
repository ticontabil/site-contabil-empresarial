<?php
/**
 * Boletim diário de notícias por e-mail (assinatura do portal de notícias).
 * PRONTO, MAS DESLIGADO: nada é enviado enquanto BOLETIM_LIGADO for false
 * (e a janela de cadastro do site só aparece quando src/data/boletim.ts tiver ativo: true).
 *
 * Aqui ficam: a chave liga/desliga, a tabela de assinantes e o HTML do e-mail.
 * O envio em si vai por uma ferramenta de e-mail marketing (Brevo, Mailchimp, RD…) — a escolher.
 * O e-mail leva só título, resumo curto, fonte e link (como o site), nunca o texto inteiro da matéria.
 */
declare(strict_types=1);
require_once __DIR__ . '/_comum.php';

if (!defined('BOLETIM')) {
  define('BOLETIM', 1);

  define('BOLETIM_LIGADO', false);          // muda para true só quando a empresa decidir começar
  define('BOLETIM_SITE', 'https://contabilempresarial.com.br');
  define('BOLETIM_QTD', 6);                 // notícias por e-mail
  define('BOLETIM_WHATSAPP', 'https://wa.me/556434316397');
  // caixa que manda o e-mail de confirmação do cadastro: CRIAR no cPanel antes de ligar
  define('BOLETIM_REMETENTE', 'noticias@contabilempresarial.com.br');
  // texto que a pessoa aceita no cadastro (fica gravado junto com o e-mail, para a LGPD); igual ao de src/data/boletim.ts
  define('BOLETIM_CONSENTIMENTO', 'Aceito receber por e-mail o boletim diário de notícias da Contábil Empresarial e sei que posso sair da lista quando quiser.');

  /** Tabela de assinantes (no mesmo banco SQLite da medição, fora do alcance do navegador). */
  function bancoAssinantes(): PDO {
    $db = banco();
    $db->exec('CREATE TABLE IF NOT EXISTS assinantes (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      email TEXT NOT NULL UNIQUE,
      nome TEXT NOT NULL DEFAULT "",
      situacao TEXT NOT NULL,        -- pendente (falta confirmar) | ativo | cancelado
      token TEXT NOT NULL UNIQUE,    -- link de confirmar e de descadastrar
      criado INTEGER NOT NULL,       -- unix
      confirmado INTEGER,            -- unix
      cancelado INTEGER,             -- unix
      consentimento TEXT NOT NULL,   -- texto exato que a pessoa aceitou (LGPD)
      pagina TEXT NOT NULL DEFAULT "",
      origem TEXT NOT NULL DEFAULT "" -- código anônimo do aparelho (limite de cadastros; não guarda o IP)
    )');
    return $db;
  }

  function dataPorExtenso(DateTime $d): string {
    $dias = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
    $meses = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
    return ucfirst($dias[(int) $d->format('w')]) . ', ' . (int) $d->format('j') . ' de ' . $meses[(int) $d->format('n') - 1] . ' de ' . $d->format('Y');
  }

  /** As notícias do dia: últimas 24 h, sem repetir tema enquanto der; se o dia foi fraco, as mais recentes. */
  function noticiasDoBoletim(int $qtd = BOLETIM_QTD): array {
    $arq = pastaDados() . '/noticias.json';
    $cache = is_file($arq) ? json_decode((string) file_get_contents($arq), true) : null;
    $itens = $cache['itens'] ?? [];
    usort($itens, fn($a, $b) => ($b['ts'] ?? 0) <=> ($a['ts'] ?? 0));
    $limite = time() - 86400;
    $doDia = array_values(array_filter($itens, fn($n) => ($n['ts'] ?? 0) >= $limite));
    if (count($doDia) < 3) $doDia = array_slice($itens, 0, 30);

    $escolhidas = []; $temas = [];
    foreach ($doDia as $n) {                       // 1ª volta: um de cada tema
      if (count($escolhidas) >= $qtd) break;
      if (isset($temas[$n['tema'] ?? ''])) continue;
      $temas[$n['tema'] ?? ''] = 1; $escolhidas[$n['id']] = $n;
    }
    foreach ($doDia as $n) {                       // 2ª volta: completa com as mais recentes
      if (count($escolhidas) >= $qtd) break;
      $escolhidas[$n['id']] ??= $n;
    }
    $lista = array_values($escolhidas);
    usort($lista, fn($a, $b) => ($b['ts'] ?? 0) <=> ($a['ts'] ?? 0));
    // a de destaque (com foto) vai para o topo: de preferência uma fonte oficial que publicou foto
    foreach ($lista as $i => $n) {
      if (!empty($n['imagem'])) { array_unshift($lista, ...array_splice($lista, $i, 1)); break; }
    }
    return $lista;
  }

  /**
   * HTML do e-mail (tabelas e estilos na linha, que é o que os programas de e-mail entendem).
   * {{DESCADASTRAR}} é trocado pelo link de cada pessoa na hora do envio.
   */
  function htmlBoletim(array $noticias, ?DateTime $dia = null): string {
    $dia = $dia ?: agoraBrasilia();
    $h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $utm = 'utm_source=boletim&utm_medium=email&utm_campaign=boletim-' . $dia->format('Y-m-d');
    $link = fn($n) => BOLETIM_SITE . '/noticia?id=' . rawurlencode($n['id']) . '&' . $utm;
    $qtd = count($noticias);
    $resumoTopo = $qtd ? $h($noticias[0]['titulo']) : '';

    $blocos = '';
    foreach ($noticias as $i => $n) {
      $tema = $h(mb_strtoupper($n['tema'] ?? 'Notícia'));
      $titulo = $h($n['titulo']);
      $resumo = $h($n['resumo'] ?? '');
      $fonte = $h($n['fonte'] ?? '');
      $url = $h($link($n));
      $foto = '';
      if ($i === 0 && !empty($n['imagem'])) {
        $foto = '<tr><td style="padding:0 0 18px 0;"><a href="' . $url . '"><img src="' . $h($n['imagem']) . '" width="536" alt="" style="display:block;width:100%;max-width:536px;height:auto;border:0;border-radius:10px;"></a>'
          . (!empty($n['credito']) ? '<div style="font:12px/1.4 Arial,Helvetica,sans-serif;color:#8a8a8a;padding-top:6px;">Foto: ' . $h($n['credito']) . '</div>' : '')
          . '</td></tr>';
      }
      $tamTitulo = $i === 0 ? '24px' : '19px';
      $separador = $i < $qtd - 1 ? '<tr><td style="padding:26px 0 0 0;border-bottom:1px solid #e6e3df;font-size:0;line-height:0;">&nbsp;</td></tr><tr><td style="height:26px;font-size:0;line-height:0;">&nbsp;</td></tr>' : '';
      $blocos .= $foto
        . '<tr><td style="font:700 11px/1.4 Arial,Helvetica,sans-serif;letter-spacing:1.4px;color:#fb5d02;padding:0 0 8px 0;">' . $tema . '</td></tr>'
        . '<tr><td style="padding:0 0 10px 0;"><a href="' . $url . '" style="font:700 ' . $tamTitulo . '/1.3 Arial,Helvetica,sans-serif;color:#0e0e0e;text-decoration:none;">' . $titulo . '</a></td></tr>'
        . ($resumo ? '<tr><td style="font:16px/1.6 Arial,Helvetica,sans-serif;color:#4a4a4a;padding:0 0 12px 0;">' . $resumo . '</td></tr>' : '')
        . '<tr><td style="font:13px/1.4 Arial,Helvetica,sans-serif;color:#8a8a8a;">' . $fonte . ' &nbsp;·&nbsp; <a href="' . $url . '" style="color:#fb5d02;font-weight:700;text-decoration:none;">Ler a notícia →</a></td></tr>'
        . $separador;
    }

    $data = $h(dataPorExtenso($dia));
    $site = BOLETIM_SITE;
    $zap = BOLETIM_WHATSAPP;
    $todas = $h($site . '/noticias?' . $utm);
    return <<<HTML
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light only">
<title>As notícias de hoje · Contábil Empresarial</title>
<style>
  @media (max-width: 620px) { .caixa { width: 100% !important; } .miolo { padding-left: 22px !important; padding-right: 22px !important; } }
</style>
</head>
<body style="margin:0;padding:0;background:#f4f2ef;">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;">{$resumoTopo}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f4f2ef;">
<tr><td align="center" style="padding:28px 12px;">
  <table role="presentation" class="caixa" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px;max-width:600px;background:#ffffff;border-radius:16px;overflow:hidden;">
    <tr><td style="background:#000000;padding:26px 32px;" class="miolo">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
        <td><a href="{$site}?{$utm}"><img src="{$site}/logo-negative.png" width="150" alt="Contábil Empresarial" style="display:block;width:150px;height:auto;border:0;"></a></td>
        <td align="right" style="font:13px/1.4 Arial,Helvetica,sans-serif;color:#c7c7c7;">{$data}</td>
      </tr></table>
    </td></tr>
    <tr><td style="padding:34px 32px 8px 32px;" class="miolo">
      <div style="font:700 12px/1.4 Arial,Helvetica,sans-serif;letter-spacing:1.6px;color:#fb5d02;">BOLETIM DIÁRIO</div>
      <div style="font:700 30px/1.2 Arial,Helvetica,sans-serif;color:#0e0e0e;padding:8px 0 10px 0;">As notícias de hoje</div>
      <div style="font:16px/1.6 Arial,Helvetica,sans-serif;color:#5f5f5f;">Tributos, Receita Federal, trabalhista e contabilidade: o que saiu nas últimas 24 horas, de fontes oficiais e especializadas.</div>
    </td></tr>
    <tr><td style="padding:28px 32px 8px 32px;" class="miolo">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">{$blocos}</table>
    </td></tr>
    <tr><td style="padding:30px 32px 8px 32px;" class="miolo">
      <a href="{$todas}" style="font:700 15px/1.4 Arial,Helvetica,sans-serif;color:#0e0e0e;text-decoration:underline;">Ver todas as notícias no site</a>
    </td></tr>
    <tr><td style="padding:26px 32px 34px 32px;" class="miolo">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f4f2ef;border-radius:12px;"><tr><td style="padding:24px;">
        <div style="font:700 18px/1.35 Arial,Helvetica,sans-serif;color:#0e0e0e;padding-bottom:8px;">Alguma dessas mudanças afeta a sua empresa?</div>
        <div style="font:15px/1.6 Arial,Helvetica,sans-serif;color:#5f5f5f;padding-bottom:16px;">Fale com a nossa equipe e a gente explica o que muda no seu caso.</div>
        <a href="{$zap}" style="display:inline-block;background:#fb5d02;color:#ffffff;font:700 15px/1 Arial,Helvetica,sans-serif;text-decoration:none;padding:14px 22px;border-radius:999px;">Falar no WhatsApp</a>
      </td></tr></table>
    </td></tr>
    <tr><td style="background:#000000;padding:26px 32px;" class="miolo">
      <div style="font:700 14px/1.5 Arial,Helvetica,sans-serif;color:#ffffff;">Contábil Empresarial · Contabilidade desde 1984</div>
      <div style="font:13px/1.6 Arial,Helvetica,sans-serif;color:#9a9a9a;padding-top:4px;">Itumbiara · Goiânia · Uberlândia · Cachoeira Dourada</div>
      <div style="font:12px/1.6 Arial,Helvetica,sans-serif;color:#9a9a9a;padding-top:16px;">Você recebe este e-mail porque se cadastrou para receber as notícias em <a href="{$site}" style="color:#c7c7c7;">contabilempresarial.com.br</a>. As notícias são de outros veículos; cada uma leva o nome da fonte e o link da matéria original.</div>
      <div style="font:12px/1.6 Arial,Helvetica,sans-serif;color:#9a9a9a;padding-top:10px;"><a href="{{DESCADASTRAR}}" style="color:#c7c7c7;">Não quero mais receber</a> &nbsp;·&nbsp; <a href="{$site}/privacidade" style="color:#c7c7c7;">Política de Privacidade</a></div>
    </td></tr>
  </table>
</td></tr>
</table>
</body>
</html>
HTML;
  }
}

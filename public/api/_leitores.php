<?php
/**
 * Cadastro de leitores das notícias: a pessoa lê uma notícia livre; para seguir lendo, deixa o e-mail.
 * NÃO há boletim diário (decisão de 01/12/2026). O e-mail serve para:
 *  - confirmar o endereço (um único e-mail, logo após o primeiro cadastro);
 *  - avisos importantes, só quando houver algo que valha o e-mail (nada de envio diário). A pessoa marca a caixinha
 *    concordando com isso ao se cadastrar (texto gravado com o cadastro, LGPD) e pode sair pelo link de cada aviso.
 * Modelo do e-mail de aviso: htmlAviso() abaixo; prévia em /painel?previa=aviso.
 * Quem já se cadastrou e abre o site em outro navegador ou aparelho só digita o mesmo e-mail:
 * é reconhecido na hora, sem novo e-mail de confirmação.
 * LIGADO em 01/12/2026 (pelo WhatsApp), só coletando os números. Para desligar: LEITORES_LIGADO = false aqui e ativo: false em src/data/cadastro-noticias.ts.
 */
declare(strict_types=1);
require_once __DIR__ . '/_comum.php';

if (!defined('LEITORES')) {
  define('LEITORES', 1);

  define('LEITORES_LIGADO', true);      // ligado em 01/12/2026: só coletar os números (avisos virão depois, pela API do WhatsApp)
  define('LEITORES_SITE', 'https://contabilempresarial.com.br');
  define('LEITORES_NOTICIAS', 'https://noticias.contabilempresarial.com.br/'); // subdomínios desde 17/12/2026
  define('LEITORES_PRIVACIDADE', 'https://privacidade.contabilempresarial.com.br/');
  define('LEITORES_WHATSAPP', 'https://wa.me/556434316397');
  // caixa que manda os e-mails (confirmação e avisos): CRIAR no cPanel antes de ligar
  define('LEITORES_REMETENTE', 'noticias@contabilempresarial.com.br');
  // texto da caixinha de aceite (obrigatória; fica gravado com o cadastro); igual ao de src/data/cadastro-noticias.ts
  define('LEITORES_ACEITE_AVISOS', 'Concordo em receber da Contábil Empresarial, de vez em quando, e-mails com avisos importantes, como mudanças de prazos e de impostos. Nada de e-mail todo dia, e posso sair quando quiser.');

  // ---- DESDE 01/12/2026 O CADASTRO PEDE O WHATSAPP (não mais o e-mail) ----
  // Sem mensagem de confirmação: o site não manda WhatsApp sozinho. Os avisos importantes saem do WhatsApp da empresa,
  // pela planilha do painel (/painel?baixar=leitores). Quem responder SAIR a equipe tira da lista de transmissão.
  // A estrutura do e-mail (tabela leitores, htmlAviso, links ?confirmar e ?sair) fica guardada para o futuro.
  define('LEITORES_ACEITE_WHATS', 'Concordo em receber da Contábil Empresarial, de vez em quando, mensagens no WhatsApp com avisos importantes, como mudanças de prazos e de impostos. Nada de mensagem todo dia, e para sair é só responder SAIR.');

  /** Leitores pelo WhatsApp. Número gravado só com dígitos, com 55 na frente (ex.: 5564999998888). */
  function bancoLeitoresWhats(): PDO {
    $db = banco();
    $db->exec('CREATE TABLE IF NOT EXISTS leitores_whats (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      whatsapp TEXT NOT NULL UNIQUE,
      nome TEXT NOT NULL DEFAULT "",
      criado INTEGER NOT NULL,            -- unix
      visto INTEGER,                      -- unix: última vez que entrou com o número
      confirmado INTEGER,                 -- unix: o dono do número respondeu "Sim" no WhatsApp (só então recebe avisos); NULL = ainda não
      avisos INTEGER NOT NULL DEFAULT 1,  -- 1 = aceitou receber avisos importantes
      aceite TEXT NOT NULL DEFAULT "",    -- texto exato que aceitou (LGPD)
      pagina TEXT NOT NULL DEFAULT "",
      origem TEXT NOT NULL DEFAULT ""     -- código anônimo do aparelho (limite de cadastros; não guarda o IP)
    )');
    return $db;
  }

  /** Número brasileiro com DDD → "55" + 10 ou 11 dígitos; null se não parecer um número válido. */
  function normalizarWhats(string $bruto): ?string {
    $d = preg_replace('/\D+/', '', $bruto);
    if (strlen($d) >= 12 && substr($d, 0, 2) === '55') $d = substr($d, 2);
    $d = ltrim($d, '0');
    if (!preg_match('/^[1-9][1-9]\d{8,9}$/', $d)) return null;
    if (strlen($d) === 11 && $d[2] !== '9') return null; // celular com 11 dígitos começa com 9
    return '55' . $d;
  }

  /** 5564999998888 → (64) 99999-8888 */
  function whatsLegivel(string $n): string {
    $d = substr($n, 2);
    return '(' . substr($d, 0, 2) . ') ' . substr($d, 2, -4) . '-' . substr($d, -4);
  }

  /** Tabela de leitores por e-mail (GUARDADA; no mesmo banco SQLite da medição, fora do alcance do navegador). */
  function bancoLeitores(): PDO {
    $db = banco();
    $db->exec('CREATE TABLE IF NOT EXISTS leitores (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      email TEXT NOT NULL UNIQUE,
      nome TEXT NOT NULL DEFAULT "",
      token TEXT NOT NULL UNIQUE,         -- link de confirmar o e-mail e de sair dos avisos
      criado INTEGER NOT NULL,            -- unix
      confirmado INTEGER,                 -- unix: clicou no link do e-mail de confirmação
      avisos INTEGER NOT NULL DEFAULT 0,  -- 1 = aceitou receber avisos importantes
      aceite TEXT NOT NULL DEFAULT "",    -- texto exato que aceitou (vazio se não marcou)
      avisos_saiu INTEGER,                -- unix: saiu dos avisos pelo link do e-mail
      visto INTEGER,                      -- unix: última vez que entrou com o e-mail
      pagina TEXT NOT NULL DEFAULT "",
      origem TEXT NOT NULL DEFAULT ""     -- código anônimo do aparelho (limite de cadastros; não guarda o IP)
    )');
    return $db;
  }

  function dataPorExtenso(DateTime $d): string {
    $dias = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
    $meses = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
    return ucfirst($dias[(int) $d->format('w')]) . ', ' . (int) $d->format('j') . ' de ' . $meses[(int) $d->format('n') - 1] . ' de ' . $d->format('Y');
  }

  /**
   * Modelo do e-mail de AVISO IMPORTANTE (só quando houver algo que valha o e-mail; nada de envio diário).
   * Tabelas e estilos na linha, que é o que os programas de e-mail entendem.
   * $texto: parágrafos separados por linha em branco. $noticias: notícias do site ligadas ao aviso (pode ser vazio).
   * {{SAIR}} é trocado pelo link de cada pessoa na hora do envio (?sair=<token>).
   */
  function htmlAviso(string $titulo, string $texto, array $noticias = [], ?DateTime $dia = null): string {
    $dia = $dia ?: agoraBrasilia();
    $h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $utm = 'utm_source=aviso&utm_medium=email&utm_campaign=aviso-' . $dia->format('Y-m-d');
    $link = fn($n) => LEITORES_NOTICIAS . '?id=' . rawurlencode($n['id']) . '&' . $utm;
    $qtd = count($noticias);
    $resumoTopo = $h(mb_substr(preg_replace('/\s+/u', ' ', $texto), 0, 140));
    $paragrafos = '';
    foreach (preg_split('/\R\s*\R/u', trim($texto)) as $par) $paragrafos .= '<p style="margin:0 0 16px 0;font:17px/1.65 Arial,Helvetica,sans-serif;color:#3a3a3a;">' . nl2br($h(trim($par))) . '</p>';
    $tituloH = $h($titulo);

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

    $blocoNoticias = $blocos ? '<tr><td style="padding:16px 32px 0 32px;" class="miolo"><div style="font:700 12px/1.4 Arial,Helvetica,sans-serif;letter-spacing:1.6px;color:#8a8a8a;padding:18px 0 22px 0;border-top:1px solid #e6e3df;">SAIBA MAIS</div><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">' . $blocos . '</table></td></tr>' : '';
    $data = $h(dataPorExtenso($dia));
    $site = LEITORES_SITE;
    $zap = LEITORES_WHATSAPP;
    $todas = $h(LEITORES_NOTICIAS . '?' . $utm);
    $privacidade = LEITORES_PRIVACIDADE;
    return <<<HTML
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light only">
<title>{$tituloH} · Contábil Empresarial</title>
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
      <div style="font:700 12px/1.4 Arial,Helvetica,sans-serif;letter-spacing:1.6px;color:#fb5d02;">AVISO IMPORTANTE</div>
      <div style="font:700 30px/1.2 Arial,Helvetica,sans-serif;color:#0e0e0e;padding:8px 0 18px 0;">{$tituloH}</div>
      {$paragrafos}
    </td></tr>
    {$blocoNoticias}
    <tr><td style="padding:30px 32px 8px 32px;" class="miolo">
      <a href="{$todas}" style="font:700 15px/1.4 Arial,Helvetica,sans-serif;color:#0e0e0e;text-decoration:underline;">Ver todas as notícias no site</a>
    </td></tr>
    <tr><td style="padding:26px 32px 34px 32px;" class="miolo">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f4f2ef;border-radius:12px;"><tr><td style="padding:24px;">
        <div style="font:700 18px/1.35 Arial,Helvetica,sans-serif;color:#0e0e0e;padding-bottom:8px;">Isso afeta a sua empresa?</div>
        <div style="font:15px/1.6 Arial,Helvetica,sans-serif;color:#5f5f5f;padding-bottom:16px;">Fale com a nossa equipe e a gente explica o que muda no seu caso.</div>
        <a href="{$zap}" style="display:inline-block;background:#fb5d02;color:#ffffff;font:700 15px/1 Arial,Helvetica,sans-serif;text-decoration:none;padding:14px 22px;border-radius:999px;">Falar no WhatsApp</a>
      </td></tr></table>
    </td></tr>
    <tr><td style="background:#000000;padding:26px 32px;" class="miolo">
      <div style="font:700 14px/1.5 Arial,Helvetica,sans-serif;color:#ffffff;">Contábil Empresarial · Contabilidade desde 1984</div>
      <div style="font:13px/1.6 Arial,Helvetica,sans-serif;color:#9a9a9a;padding-top:4px;">Itumbiara · Goiânia · Uberlândia · Cachoeira Dourada</div>
      <div style="font:12px/1.6 Arial,Helvetica,sans-serif;color:#9a9a9a;padding-top:16px;">Você recebe este e-mail porque se cadastrou para ler as notícias em <a href="{$site}" style="color:#c7c7c7;">contabilempresarial.com.br</a>. Só mandamos e-mail quando o assunto é importante.</div>
      <div style="font:12px/1.6 Arial,Helvetica,sans-serif;color:#9a9a9a;padding-top:10px;"><a href="{{SAIR}}" style="color:#c7c7c7;">Não quero mais receber</a> &nbsp;·&nbsp; <a href="{$privacidade}" style="color:#c7c7c7;">Política de Privacidade</a></div>
    </td></tr>
  </table>
</td></tr>
</table>
</body>
</html>
HTML;
  }
}

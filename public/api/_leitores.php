<?php
/**
 * Cadastro de leitores das notícias: a pessoa lê uma notícia livre; para seguir lendo, deixa o e-mail.
 * NÃO há boletim diário (decisão de 01/12/2026). O e-mail serve para:
 *  - confirmar o endereço (um único e-mail, logo após o primeiro cadastro);
 *  - avisos importantes de vez em quando, SÓ para quem marcou a caixinha de avisos (opcional, LGPD).
 * Quem já se cadastrou e abre o site em outro navegador ou aparelho só digita o mesmo e-mail:
 * é reconhecido na hora, sem novo e-mail de confirmação.
 * PRONTO, MAS DESLIGADO: LEITORES_LIGADO = false aqui e ativo: false em src/data/cadastro-noticias.ts.
 */
declare(strict_types=1);
require_once __DIR__ . '/_comum.php';

if (!defined('LEITORES')) {
  define('LEITORES', 1);

  define('LEITORES_LIGADO', false);     // muda para true só quando a empresa decidir começar
  define('LEITORES_SITE', 'https://contabilempresarial.com.br');
  // caixa que manda o e-mail de confirmação: CRIAR no cPanel antes de ligar
  define('LEITORES_REMETENTE', 'noticias@contabilempresarial.com.br');
  // texto da caixinha de avisos (fica gravado com o cadastro de quem marcou); igual ao de src/data/cadastro-noticias.ts
  define('LEITORES_ACEITE_AVISOS', 'Quero receber por e-mail avisos importantes da Contábil Empresarial, como mudanças de prazos e de impostos, de vez em quando. Posso sair quando quiser.');

  /** Tabela de leitores (no mesmo banco SQLite da medição, fora do alcance do navegador). */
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
}

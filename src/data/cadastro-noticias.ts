// Cadastro de leitores das notícias (janela na página de cada notícia). Sem boletim diário (decisão de 01/12/2026).
// PRONTO, MAS DESLIGADO. Para começar: ativo: true aqui E LEITORES_LIGADO = true em public/api/_leitores.php
// (e criar a caixa noticias@contabilempresarial.com.br, que manda o e-mail de confirmação).
// Prévia mesmo desligado: abra uma notícia com &previa-cadastro no fim do endereço.
export const cadastroNoticias = {
  ativo: false,
  /** quantas notícias a pessoa lê livre; na seguinte aparece a janela pedindo o e-mail */
  livres: 1,
  /** caixinha OBRIGATÓRIA: a pessoa concorda em receber avisos importantes de vez em quando; mesmo texto de LEITORES_ACEITE_AVISOS em _leitores.php (fica gravado, LGPD) */
  aceiteAvisos: "Concordo em receber da Contábil Empresarial, de vez em quando, e-mails com avisos importantes, como mudanças de prazos e de impostos. Nada de e-mail todo dia, e posso sair quando quiser.",
};

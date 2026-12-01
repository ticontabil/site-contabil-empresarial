// Cadastro de leitores das notícias (janela na página de cada notícia). Sem boletim diário (decisão de 01/12/2026).
// Pede o WHATSAPP (decisão de 01/12/2026); a estrutura por e-mail fica guardada em public/api/_leitores.php.
// LIGADO em 01/12/2026 só para coletar os números (avisos virão depois). Para desligar: ativo: false aqui E LEITORES_LIGADO = false em public/api/_leitores.php
// Prévia mesmo desligado: abra uma notícia com &previa-cadastro no fim do endereço.
export const cadastroNoticias = {
  ativo: true,
  /** quantas notícias a pessoa lê livre; na seguinte aparece a janela pedindo o WhatsApp */
  livres: 1,
  /** caixinha OBRIGATÓRIA: a pessoa concorda em receber avisos importantes de vez em quando; mesmo texto de LEITORES_ACEITE_WHATS em _leitores.php (fica gravado, LGPD) */
  aceiteAvisos: "Concordo em receber da Contábil Empresarial, de vez em quando, mensagens no WhatsApp com avisos importantes, como mudanças de prazos e de impostos. Nada de mensagem todo dia, e para sair é só responder SAIR.",
};

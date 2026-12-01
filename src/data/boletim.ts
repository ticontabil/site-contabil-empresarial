// Assinatura do boletim diário de notícias (janela de cadastro na página de cada notícia).
// PRONTO, MAS DESLIGADO. Para começar: ativo: true aqui E BOLETIM_LIGADO = true em public/api/_boletim.php
// (e criar a caixa noticias@contabilempresarial.com.br, que manda o e-mail de confirmação).
// Prévia mesmo desligado: abra uma notícia com &previa-assinatura no fim do endereço.
export const boletim = {
  ativo: false,
  /** quantas notícias a pessoa lê livre; na seguinte aparece a janela pedindo o e-mail */
  livres: 1,
  /** mesmo texto de BOLETIM_CONSENTIMENTO em _boletim.php (fica gravado com o cadastro, para a LGPD) */
  consentimento: "Aceito receber por e-mail o boletim diário de notícias da Contábil Empresarial e sei que posso sair da lista quando quiser.",
};

# Apresentação de integração (RH) — desenho

**Pedido (Hiago, 02/12/2026):** apresentação para o RH mostrar a cada pessoa admitida. Mesmo estilo e identidade da
apresentação comercial do Pedro, interativa, passada com as setas do teclado do notebook enquanto a pessoa assiste.
Antes dela, uma página de abertura com "Seja bem-vinda, Tathiana" e o botão "Iniciar apresentação".

## Conteúdo
- Até Missão, Visão e Valores: as telas da apresentação comercial (capa com texto de boas-vindas, Quem somos, O time,
  Missão/Visão/Valores com o texto atual de `src/data/apresentacao.ts`).
- Depois disso, tudo novo, com as informações do PDF "Seja muito bem-vindo ao time" (RH):
  cidades onde atuamos, organograma (feito do zero, animado, passo a passo), horário e pontualidade, apresentação
  pessoal, regimento interno, conduta e convivência, Programa 5S, benefícios, convênios e encerramento.
- Nada inventado: só o que está no PDF ou já aprovado no site.

## Como foi feito (abordagem)
- **Escolhida:** página nova `/apresentacao/integracao` usando o mesmo motor (`deck.ts`), layout e CSS da comercial.
  Fica atrás da mesma senha do servidor (tudo que começa com /apresentacao). Telas novas em
  `src/components/integracao/`, textos em `src/data/integracao.ts`, estilos em `src/styles/integracao.css`.
- Descartadas: página solta fora do motor (perderia teclado, toque, tela cheia, progresso e modo sem internet) e
  "telas extras" dentro da comercial (misturaria os dois roteiros e as telas desligadas do Pedro).
- A abertura é uma camada sobre o palco: o clique (ou Enter/seta) entra em tela cheia e começa na capa.
- Telas desligadas na configuração do Pedro não afetam a integração (chave própria no aparelho).

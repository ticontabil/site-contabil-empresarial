# Papel de boas-vindas na integração (central de opções)

Pedido do Hiago em 08/12/2026, a partir de um pedido da Tathiana (RH).

## Para quê

Antes de apresentar a integração, a Tathiana quer imprimir uma folha com uma mensagem acolhedora para quem está
chegando. Hoje a abertura de /integracao só serve para escrever o nome e iniciar a apresentação. Ela passa a ser
uma pequena central: o nome é escrito uma vez e serve para as duas coisas.

## O que muda

**Abertura de /integracao (a central)**
- Continuam lá o nome de quem chega e a escolha entre "bem-vinda" e "bem-vindo".
- Ao lado de **Iniciar apresentação** entra o botão **Papel de boas-vindas**. Ele abre uma janela (a central) com
  as 4 frases aprovadas e a opção "Escrever a minha" (texto livre, até 400 caracteres), uma prévia do papel e o
  botão **Imprimir**. A escolha fica salva no aparelho.
- No menu da logo, durante a apresentação, entra também a opção de abrir essa janela.

**O papel: a arte do Hiago ("Boas vindas.ai", 08/12/2026)**
- A4 deitado, fundo branco, tudo em preto (#1d1d1b) e a logo colorida. Posições medidas no arquivo do Illustrator.
- "Seja Bem Vindo!" / "Seja Bem Vinda!" em Freestyle Script, com o traço de pincel embaixo. A fonte vem com o
  Windows e não pode ir para o site como arquivo: o título e o traço entram como desenho (caminhos SVG tirados da
  arte e da fonte).
- Abaixo, a frase escolhida (Montserrat 700, centralizada), a logo, "Com carinho / equipe da contábil empresarial"
  no canto esquerdo e a data do dia da impressão ("08 de Dezembro") no direito.
- O nome de quem chega entra acima do título (Montserrat 700, 30pt), pedido do Hiago em 08/12/2026. Ele vem do
  campo da abertura e também pode ser trocado na central; os dois ficam iguais.
- Na impressão aparece só o papel.

**As frases** (a opção 4 da lista original foi descartada pelo Hiago; ficam estas 4)
1. Hoje começa uma nova etapa, e ficamos felizes que ela seja aqui com a gente. Pergunte, aprenda e conte com o
   time: seu lugar já está pronto.
2. Desde 1984, a Contábil Empresarial cresce com pessoas que chegam para somar. Agora você faz parte dessa
   história. Que seja um caminho de aprendizado, parceria e conquistas.
3. Que bom ter você aqui! Cada pessoa que chega traz um jeito novo de enxergar as coisas, e a gente quer conhecer
   o seu. Não tenha receio de perguntar: aqui ninguém caminha sozinho.
4. Todo primeiro dia tem um pouco de ansiedade e muita novidade. Respire fundo: você está cercada de pessoas
   dispostas a ajudar. Seja muito bem-vinda à nossa equipe. (Os femininos viram masculinos com "bem-vindo".)

## Regras

- O nome e o texto próprio ficam só no navegador do aparelho (como o nome já fica hoje). Nada disso vai para o
  git: o repositório do site é público.
- Sem "o melhor", "líder", "incrível".

## Abordagens consideradas

- **Papel dentro da própria /integracao, montado no navegador (escolhida):** a Tathiana já está nessa página, o
  nome já é digitado ali e não há servidor nem dado guardado.
- Página separada só para o papel: duplica o campo do nome e mais um endereço atrás da senha, sem ganho.
- Gerar PDF no servidor: precisaria de PHP com biblioteca de PDF e o nome passaria pelo servidor, à toa.

## Fica a critério de quem constrói

O desenho da janela da central e a animação dos botões.

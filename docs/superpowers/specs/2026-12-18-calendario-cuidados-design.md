# Cards de cuidados e botões das redes no /calendario — desenho

Escolhido pelo Hiago em 18/12/2026: "Uma por dia (rodízio)" e "coloque 3 botões com as logos de cada rede social para clicarmos e irmos direto para elas dentro do calendário".

## Para que serve

Educar a Yasmin e ajudá-la a lembrar dos cuidados com os equipamentos da empresa, sem o Hiago repetir a orientação em conversa. Os botões das redes dão acesso rápido ao calendário de cada rede.

## Objetivos

- Um card de "Cuidado do dia" no topo do calendário da Yasmin (papel `equipe`), com texto curto e simpático. A dica muda a cada dia, em rodízio entre as dicas (hoje cinco). Depois o Hiago pediu que as dicas passem na horizontal, sozinhas, com bolinhas embaixo: a dica do dia é a primeira, troca a cada 6 s e para com mouse em cima, toque, janela aberta ou "reduzir movimento".
- Sem botão "Entendi" (o Hiago dispensou): o card do dia fica sempre à vista. "Ver todas" mostra todas de uma vez.
- Três botões com a logo do Instagram, TikTok e LinkedIn. Clicar mostra só os posts daquela rede; clicar de novo na rede que já está sozinha volta a mostrar todas. Valem para o Hiago e para a Yasmin.

## Fora do escopo

- Editar as dicas pela tela (precisaria de tabela no banco e formulário). Para mudar um texto, o Hiago pede.
- Mostrar os cards ao Hiago. Guardar qualquer coisa no servidor sobre os cards.

## Anti-objetivos

- Card que parece bronca ou que cobre o calendário no celular (por isso só um por vez).
- Faixa lateral colorida em cartão; fonte acima de peso 700; barra de rolagem visível.
- Dado privado no repositório (é público): os textos são genéricos.

## Decisões minhas (o Hiago pode trocar)

- Os botões das redes aparecem para os dois, porque ele disse "clicarmos". Só o card de dica é exclusivo da Yasmin.
- "Ir direto para elas dentro do calendário" foi lido como filtrar por rede, e não como abrir o Instagram/TikTok/LinkedIn em outra aba. O menu "Redes" continua existindo.
- A faixa fica entre o topo e as abas, aparece em todas as abas. Os botões das redes somem em Programas, Pedidos e Métricas, que não têm filtro.
- Rodízio por dia do calendário (dias desde 01/01/1970 em UTC, módulo 4): igual para todos os aparelhos no mesmo dia.
- Mudança só na tela (`public/api/_calendario/app.html`). Nenhuma mudança no servidor nem no banco.

## Textos das dicas

1. Celular da empresa: não deixe no carregador e vá embora. Antes de sair, desconecte e guarde.
2. Bateria cheia: com 100%, tire do carregador. Carregar à toa gasta a bateria e esquenta o aparelho.
3. Carregador na tomada: sem uso, desligue da tomada. Carregador esquecido ligado esquenta e gasta energia.
4. Fio no chão: carregador e fio solto onde passa gente dão tropeço. Deixe preso na mesa ou guardado.
5. Microfone: ao gravar alguém, o microfone vai na roupa da pessoa, não na mão dela. Solto, cai e quebra. (Pedido do Hiago em 18/12/2026; texto escrito por mim.)

## Abordagens

1. **Tudo na tela, dicas fixas no código (escolhida).** Rápida, sem risco para os dados, testável.
2. Dicas no banco com tela de edição para o Hiago. Mais flexível, mas é um projeto à parte para quatro frases.
3. Imagem pronta por dica. Mais bonito, mas pesa e não muda texto fácil.

# Alertas de observação no /calendario — desenho

Pedido do Hiago em 18/12/2026: avisar quando ele escrever uma observação para a Yasmin, ou ela para ele, "para a gente saber que tem alguma novidade ali".

## O que é "observação"

Duas coisas que já existem no post: o **comentário** (conversa do post) e o texto no campo **Observações**. Quem não escreveu é avisado.

## Como funciona

- **Servidor:** cada post tem `obs_novo` (quantas novidades) e `obs_novo_texto` (o que o outro escreveu por último) para quem pede. Conta comentários do outro e edições do campo Observações pelo outro (texto não vazio), feitas depois da última vez que quem pede abriu o post. Tabela nova `leituras (papel, post_id, ts)`. Ação nova `lido` marca o post como lido.
- **Piso:** o que foi escrito antes de o recurso entrar no ar não vira aviso (migração `obs-avisos` guarda a hora de ativação).
- **Tela:** o sino do Hiago e o da Yasmin passam a contar posts com observação nova; o texto do sino diz "N posts com observação nova". Os cards ganham uma bolinha com balão. A lista do sino ganha a seção "Observações novas" com o que foi escrito e quem escreveu. Abrir o post marca como lido.
- **Celular:** aviso por push (o mesmo "Ligar" que já existe no sino), com "Fulano comentou: título" ou "Fulano escreveu uma observação: título" e o começo do texto. Toque abre o post.
- Posts do Hiago não geram aviso para a Yasmin (ela nem os vê).

## Fora do escopo

- Observação de pedidos de serviço (OS) e do campo "recado": não mexi.
- Contar observação escrita já na criação do post (só comentário e edição depois).
- Aviso por e-mail ou WhatsApp.

## Decisões minhas

- Abrir o post já conta como lido (não há botão "marcar como lido").
- Apagar o texto das observações não gera aviso.
- Só o servidor decide o que é novo; a tela apenas mostra.

## Abordagens

1. **Leitura por post no servidor (escolhida):** funciona em qualquer aparelho, sem perder o aviso ao trocar de celular para computador.
2. Só no aparelho (`localStorage`): mais simples, mas cada aparelho teria um aviso diferente.

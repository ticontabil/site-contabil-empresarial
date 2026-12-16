# Pedidos ao Marketing: fila, urgência, cards "Para fazer" e limpeza dos anexos

## Por quê
Quem pede uma OS em /pedidos não sabe quanto vai esperar e não tem como dizer que algo não pode esperar.
O Hiago quer que a pessoa veja quantos pedidos tem na frente, e que urgência seja um pedido justificado que ele aprova ou não.

## O que o Hiago decidiu
- Quem pediu vê **quantos pedidos tem na frente** do seu. Só o número: sem lista da fila, sem nomes nem descrições de outros pedidos.
- O Hiago vê a fila completa, na ordem, com os nomes de quem pediu.
- Para pedir urgência a pessoa **escreve a justificativa**; o pedido vai para o Hiago, que **aprova ou não** se entra em caráter de urgência. Pedir urgência não muda a fila sozinho.

## Não fazer
- Lista pública da fila.
- Urgência automática.
- Reordenar a fila arrastando (o Hiago já controla a ordem pelo Urgente e pelo prazo).

## Como funciona
**Fila** = OS abertas (Novo, Em produção, Em revisão; inclui as demandas que o Hiago cria). "Aguardando resposta" fica fora: está parada esperando quem pediu.
Ordem: 1) urgentes (prioridade alta); 2) as que já começaram antes das que não começaram; 3) prazo mais próximo (o prazo definido pelo Hiago, senão o pedido pela pessoa; sem prazo vai para o fim); 4) ordem de chegada (mais antigo primeiro).
"Na sua frente" = quantas OS da fila vêm antes desta. Calculado no servidor.

**Página de acompanhamento** (`/pedidos?os=…`), enquanto a OS está na fila:
- quadro "Na sua frente: N pedidos" (N = 0 → "Seu pedido é o próximo da fila"; se já começou e N = 0 → "Seu pedido está sendo feito agora").
- botão "Pedir urgência" → campo "Por que é urgente?" (obrigatório, até 500 caracteres) → envia. Só uma vez por OS.
- depois de pedir: "Urgência pedida · o Hiago vai avaliar"; depois da decisão: "Entrou como urgente" ou "Segue na fila normal".

**Formulário de pedido**: opção "É urgente?" que abre o mesmo campo de justificativa obrigatória.

**Calendário (Hiago)**: o Hiago vê a fila inteira, com nomes.
- na aba Pedidos, as seções Novos / Em revisão / Em produção viram uma seção só, **Fila**, numerada (1º, 2º…), na mesma ordem e com o mesmo número que quem pediu vê; cada linha mantém OS, área, nome · setor de quem pediu, situação e selos (Urgente, Pediu urgência). Abaixo continuam Aguardando resposta, Entregues e Recusados.
- a Yasmin continua vendo só as demandas dela (Para fazer / Em revisão / Entregues).
- a posição vem do servidor (mesma conta da página de quem pediu), então os dois lados sempre batem.
- na lista, selo "Pediu urgência" na OS com urgência esperando decisão; ela conta como algo para ver (número da aba).
- na OS, quadro "Pediu urgência: <justificativa>" com **Aceitar urgência** (vira Urgente) e **Manter na fila normal**.
- o Urgente que o Hiago já marca ao iniciar continua igual.

**Avisos no celular**:
- para o Hiago: "Pediu urgência · OS N" com a justificativa (também quando vem marcado no formulário).
- para quem pediu (se ligou o aviso): "Seu pedido entrou como urgente" / "Seu pedido segue na fila normal".

**Cards "Para fazer" (Hiago)** — pedido de 15/12: "os cards das atividades que eu tenho que fazer, de nível de urgência, data mais próxima para ser encerrado … ir marcando que foi produzido".
- Onde: no painel "Agendado" ao lado do mês, abaixo do que está agendado no dia, uma seção **Para fazer**, que aparece qualquer que seja o dia escolhido. No celular (onde o painel não aparece) fica logo abaixo da grade do mês.
- Quais: as OS em produção com responsável = Hiago ("Eu mesmo"). As da Yasmin e os pedidos novos (ainda não iniciados) não entram.
- Ordem: a mesma da fila (urgente, depois prazo mais próximo, sem prazo no fim).
- Card: OS + área, começo da descrição, quem pediu, prazo com selo "Atrasado" / "Hoje" / "Amanhã", selo "Urgente". Clicar abre a OS.
- **✓ Produzido = entregar na hora** (decisão do Hiago, opção "a"): abre um campo opcional para o link da entrega; ao confirmar, o card sai e aparece "OS N entregue · Desfazer" por 6 segundos. A entrega só é enviada ao servidor quando esse tempo acaba (desfazer não manda nada nem avisa ninguém). Depois de enviada, quem pediu é avisado como em qualquer entrega.
- Sem nada para fazer: "Nada com você agora".

**Limpeza dos anexos** — pedido de 15/12: "depois que uma O.S foi encerrada e entregue … podemos apagar para não encher nosso servidor".
- Anexos de OS entregue ou recusada são apagados **30 dias depois do encerramento** (o Hiago pode mudar o número). Se a OS for reaberta antes, ficam.
- Na OS encerrada, botão **Apagar anexos agora** (só o Hiago, com confirmação).
- Depois de apagar: some o arquivo e a linha do anexo; a OS mostra "Anexos apagados em dd/mm" e o histórico registra.
- A limpeza automática roda no máximo uma vez por dia, quando o calendário carrega os pedidos. Sem cron.
- As entregas são links (Drive, Canva…) e não ficam no servidor; só os anexos de quem pediu ocupam espaço.

## Dados
Na tabela `pedidos`: `urgencia` ('' | 'pedida' | 'aceita' | 'negada') e `urgencia_motivo` (texto). Também `encerrado_em` (INTEGER, quando virou entregue/recusada; zera ao reabrir) e `anexos_apagados_em` (INTEGER). Colunas novas via `ALTER TABLE` quando não existem, como já é feito em `posts`.

## Decisões minhas (o Hiago pode mudar)
- Demandas criadas pelo Hiago contam na fila (ocupam o marketing do mesmo jeito).
- "Aguardando resposta" não conta na frente de ninguém.
- A Yasmin não decide urgência; só o Hiago.

## Abordagens consideradas
1. **Número calculado no servidor a partir da ordem do calendário** (escolhida): sempre bate com o que o Hiago vê, nada a manter à mão.
2. Posição fixa guardada no pedido: sairia do lugar a cada urgência ou prazo novo.
3. Fila só por ordem de chegada: simples, mas mentiria quando o Hiago prioriza por prazo ou urgência.

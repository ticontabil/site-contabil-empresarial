# Aba "Notas" no /calendario — desenho

Pedido do Hiago em 18/12/2026: "uma sessão de anotações estilo Samsung Notes, os cards com o título; a pessoa abre e escreve, com os recursos básicos de edição de texto". Escolha dele: **cada um vê só as suas**.

## Para que serve

Bloco de anotações rápido dentro do calendário, para o Hiago e a Yasmin não precisarem de outro aplicativo. Funciona no computador e no celular.

## Objetivos

- Aba **Notas** ao lado de Pedidos: grade de cards (título, primeiras linhas, data da última edição, cor, alfinete de fixada).
- "+ Nova nota" e busca por título e texto.
- Tocar no card abre o editor: título e texto com barra de ferramentas (negrito, itálico, sublinhado, tachado, título, subtítulo, lista com marcadores, lista numerada, lista de tarefas com caixinhas, cor do texto, destaque, desfazer, refazer).
- Salva sozinho (sem botão Salvar), mostra "Salvo". Cor do card, fixar no topo e apagar (com confirmação) dentro do editor.

## Fora do escopo

Imagens e arquivos na nota, pastas e etiquetas, desenho à caneta, compartilhar nota, links clicáveis, lixeira para recuperar.

## Anti-objetivos

- Uma pessoa ler ou mexer na nota da outra (nem pela API, nem sabendo o número).
- Código estranho colado na nota rodar (limpeza no servidor com lista de tags permitidas).
- Perder texto ao fechar a janela rápido (grava antes de fechar).
- Faixa lateral colorida em cartão; fonte acima de peso 700; barra de rolagem visível.

## Decisões

**Dados (servidor, SQLite do calendário):** tabela `notas (id, papel, titulo, corpo, cor, fixada, versao, apagado, criado_em, atualizado_em)`. Toda leitura e escrita filtra por `papel` de quem pede; nota de outra pessoa responde 404, como se não existisse. Apagar marca `apagado` (não destrói).

**Texto:** HTML limpo. Tags permitidas: `p div br b strong i em u s strike h2 h3 ul ol li span`; `span` só com `color` e `background-color` em formato de cor; `ul` só com a classe `tarefas`; `li` só com `data-ok` 0 ou 1. Todo o resto some (script, estilo, evento, link). Limite: título 120 caracteres, corpo 100 000.

**Ação na API:** `notas_listar` (GET, só as minhas, fixadas primeiro e depois as mais recentes, com `previa` em texto puro de até 160 caracteres), `nota_criar`, `nota_salvar` (grava o que mandou: título, corpo, cor, fixada; vale o último a gravar, porque a nota é só de uma pessoa), `nota_apagar`. Gravações exigem POST e o cabeçalho `X-Requested-With`, como as demais.

**Tela:** `Notas` entra em `VISTAS`; atalho de teclado 7; sem filtros do calendário nem botão flutuante de novo post. Editor numa janela (`dialog`) grande, quase tela cheia no celular. Salvar automático 700 ms depois de parar de digitar, e ao fechar. Barra de ferramentas com `document.execCommand` (suficiente para o básico; o servidor limpa o resultado). Paleta de 6 cores de card suaves.

## Abordagens

1. **Editável nativo (`contenteditable`) + limpeza no servidor (escolhida).** Sem biblioteca, leve, combina com o resto do app (JS sem framework).
2. Biblioteca de editor (Quill/Tiptap): mais recursos, mas pesa e traz dependência e estilo próprio.
3. Markdown em caixa de texto: simples, mas não é "estilo Samsung Notes" para quem não conhece a sintaxe.

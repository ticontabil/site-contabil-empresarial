# Autoavaliação da equipe: projeto

Aprovado pelo Hiago na conversa de 29 e 30/12/2026.

## Para que serve
A gestora do Geral envia um questionário de autoanálise, cada colaborador responde pelo celular e ela usa as respostas,
junto com as próprias anotações, para dar o feedback pessoalmente a cada um.

## Objetivos
- Colaborador responde em cerca de 5 minutos, sem criar conta nem senha.
- A gestora vê quem respondeu, compara a nota da pessoa com a dela, anota e sai com um roteiro de conversa pronto.
- Os combinados ficam guardados e aparecem na rodada seguinte.

## Fora do escopo
- Mostrar o feedback ao colaborador pelo site: a conversa é pessoal.
- Enviar WhatsApp ou e-mail sozinho: a página abre o WhatsApp com a mensagem pronta e a gestora envia.
- Ranking ou comparação entre colegas.

## O que não pode acontecer
- Anotação, nota da gestora ou resposta de outra pessoa chegar ao colaborador.
- Página ou dados no Google, ou nomes e respostas no repositório (é público).
- Painel aberto na internet sem senha.

## Caminhos considerados
1. **PHP + SQLite no servidor atual (escolhido):** igual ao calendário e ao onboard; dados fora da pasta pública.
2. Google Forms + planilha: rápido, mas sem ficha, comparação, histórico nem a identidade da empresa.
3. Artes para imprimir: nada fica guardado ou comparável.

## Colaborador (`/r/<código>`)
- Link pessoal com código aleatório de 32 caracteres hexadecimais por pessoa e por rodada.
- Abertura com o primeiro nome, o prazo e o aviso: "Só a sua gestora vai ler".
- Notas de 1 a 5 e perguntas abertas, uma etapa por vez. O rascunho é salvo no servidor; dá para continuar depois.
- Revisão e envio. Depois do envio não edita; a gestora pode reabrir.
- Rodada encerrada: o link avisa que o prazo terminou.

## Gestora (`/`)
- **Rodada:** título, prazo, perguntas (modelo pronto, editável) e quem recebe. Depois da primeira resposta, as perguntas travam.
- **Lista:** situação (não abriu, abriu, respondendo, respondeu), data da conversa, copiar link e abrir WhatsApp.
- **Ficha:** Respostas | Minhas anotações | Feedback. Nota dela ao lado da nota da pessoa; diferença de 1 ou mais vira assunto da conversa.
- **Feedback:** pontos fortes, pontos a desenvolver, combinados com prazo e situação, data da conversa, marcar como conversado. Imprime sem as anotações privadas.
- **Histórico:** notas da rodada anterior e combinados em aberto.
- **Equipe:** incluir, editar e desativar pessoas (nome, cargo, setor, WhatsApp opcional).

## Modelo inicial
Notas: prazos, qualidade, comunicação, organização, trabalho em equipe, proatividade.
Abertas: O que eu faço bem? O que preciso melhorar? O que vou fazer para evoluir? De que apoio eu preciso?

## Acesso
- Nesta fase não há senha, a pedido do Hiago. Por isso o painel só abre no servidor local de desenvolvimento
  (variável `AUTOAVALIACAO_TESTE` e endereço 127.0.0.1). Em qualquer outro lugar responde 403.
- Senha da gestora: próxima etapa, obrigatória antes de publicar.
- Quem administra o servidor tecnicamente alcança o banco. A gestora precisa saber disso.

## Dados
`autoavaliacao.sqlite` na pasta de dados do servidor. A equipe real é cadastrada pelo painel ou importada de arquivo local,
nunca do git. Exemplos e testes usam gente fictícia.

## Visual
Estilo e animações do Portal do Cliente, a pedido do Hiago (30/12/2026): relevo que emerge e afunda, molas, slide entre etapas,
claro e escuro com troca em círculo. Na lista, quem respondeu fica em relevo e quem falta fica afundado.
Títulos no máximo em Bold; sem barra de rolagem aparente; sem faixa lateral colorida.
Celular primeiro no questionário; computador primeiro no painel.

## Publicação (depois)
`autoavaliacao.contabilempresarial.com.br`, criado pelo Renan, com raiz em `/home/hiago/public_html`; regras no `.htaccess`,
`noindex` e `robots.txt`. Compatível com PHP 7.4.

## Ampliação: Central da gestora (30/12/2026)
A página virou uma central, a pedido do Hiago: Início, Calendário, Férias, Anotações, Avaliações e Equipe.
- Aniversário guarda só dia e mês. 29/02 é lembrado em 28/02 nos anos comuns.
- Férias em dias corridos, contando o primeiro; avisa quem fica fora ao mesmo tempo, sem impedir. Não calcula direito a férias nem regras da CLT.
- Marcações: day off (exige pessoa; não repete nem cai nas férias dela), reunião, treinamento e outro.
- Avisos: padrão por tipo e, em férias, marcações e anotações, um aviso próprio (dias antes e horário). Aparecem no sino e, se ela permitir, como notificação do navegador com a central aberta.
- Aviso com a página fechada (push) depende de publicar com HTTPS e senha: ainda não existe.

## Publicação como Painel Geral (30/12/2026)
Endereço painelgeral.contabilempresarial.com.br (subdomínio com raiz em /home/hiago/public_html). A gestora cria a própria senha com o código
de uso único do secret PAINEL_GERAL_CODIGO; trocar o código e publicar permite criar outra. Sem código, o painel fica fechado.
A equipe e as fotos vão direto ao servidor, nunca pelo repositório.

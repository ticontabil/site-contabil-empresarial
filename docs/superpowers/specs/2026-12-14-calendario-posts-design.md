# Calendário de posts (/calendario) — desenho

Aprovado pelo Hiago em 14/12/2026 ("faça o nosso"), a partir do desenho proposto na conversa.

## Para que serve

Tirar o planejamento de posts do WhatsApp e das planilhas e deixar num lugar só: quem criou, o que espera aprovação, o que já foi aprovado e o que já foi publicado. Duas pessoas usam: a Yasmin (cria e edita) e o Hiago (usuário master, aprova). Tudo o que for feito fica gravado, com quem fez e quando.

## Objetivos

- Calendário mensal e quadro por etapa, no estilo Notion, só para Instagram, TikTok e LinkedIn.
- Fluxo de aprovação em que só o master aprova.
- Histórico completo e inapagável de tudo (criar, editar, mudar de etapa, comentar, apagar).
- Funciona bem no celular (o Hiago aprova de qualquer lugar) e no computador.

## Fora do escopo (não fazer)

- Publicar sozinho nas redes (exige integração com cada rede; projeto à parte).
- Avisos por e-mail ou WhatsApp. O master vê um contador "aguardando aprovação" ao entrar.
- Subir arte ou vídeo para dentro da página: a arte entra como link (Drive, Canva etc.). Decisão do desenho aprovado; evita encher o servidor com vídeo de TikTok.
- Mais de dois usuários, cadastro de usuários, recuperação de senha.
- Qualquer coisa fora do Google: a página não é indexada.

## Anti-objetivos (seria falha mesmo funcionando)

- Perder dados num deploy: o banco fica FORA da pasta pública e o envio por FTP nunca o toca.
- A Yasmin conseguir aprovar, ou o texto mudar depois da aprovação sem a aprovação cair.
- Senha em código, commit ou chat. Dados reais de post no repositório (o repositório é público).

## Decisões de projeto

**Um card = um post em uma rede.** Legenda e formato mudam de rede para rede e a aprovação é por post. Botão "Duplicar para outra rede" copia o card (volta a rascunho).

**Campos do card:** título; rede (Instagram | TikTok | LinkedIn); data; hora (opcional); formato (Feed, Reels, Stories, Carrossel para Instagram; Vídeo, Foto para TikTok; Texto, Imagem, Vídeo, Documento para LinkedIn); legenda; link da arte; observações.

**Etapas:** Rascunho → Para aprovar → Aprovado → Publicado. E "Ajustes pedidos" (voltou do master com motivo).

**Regras do fluxo (servidor decide, a tela só reflete):**
- Yasmin: cria; edita card em Rascunho ou Ajustes pedidos; envia para aprovar; marca Publicado só se estiver Aprovado; apaga só card em Rascunho.
- Master (Hiago): tudo que a Yasmin faz, e também aprova, pede ajustes (motivo obrigatório), reabre Publicado, apaga qualquer card.
- Mudar qualquer campo de conteúdo de um card Para aprovar ou Aprovado devolve o card a Rascunho e registra isso (a aprovação cai). Mudar só a data/hora de um Aprovado também derruba a aprovação.
- Publicado fica travado (só o master reabre).
- Apagar não destrói: o card some das telas e continua no histórico.
- Comentários: conversa por card, entre os dois.
- Edição ao mesmo tempo: cada card tem um número de versão; quem salva com versão velha recebe aviso e não sobrescreve.

**Telas:** entrada por senha; Calendário (mês, setas, "hoje", card colorido por rede, selo da etapa; clicar no dia vazio cria card naquele dia); Quadro (colunas por etapa, arrastar muda de etapa quando a regra permite); filtros por rede e etapa; contador "aguardando aprovação" em destaque para o master; painel do card (campos, botões de etapa, comentários, histórico do card); botão do master "Baixar cópia (JSON)" com tudo, inclusive histórico e apagados.

**Entrada e acesso:** dois acessos, cada um com a sua senha própria (só números, mínimo 6), cadastradas como secrets no GitHub pela empresa: `CALENDARIO_PIN_MASTER` e `CALENDARIO_PIN_EQUIPE`. O workflow de envio gera `calendario-config.php` com sal + HMAC de cada uma (mesmo padrão do /onboard); a senha nunca aparece em texto. A senha identifica a pessoa; cookie assinado com papel e validade de 30 dias; no máximo 5 erros por 15 min por IP. Sem os secrets, a página responde "Acesso ainda não configurado".

**Dados:** SQLite próprio `calendario.sqlite` em `pastaDados()` (fora do `public_html`). Tabelas: posts (estado atual), eventos (histórico, só acrescenta), comentários. Toda gravação de post e seu evento acontecem na mesma transação.

**Endereço e proteção:** `/calendario`, entregue pelo portão PHP (a página só sai depois da senha), com noindex, `Disallow` no robots.txt e fora do sitemap. API JSON em `api/calendario.php`, exige cookie válido e o cabeçalho `X-Requested-With` (barra envio de outro site).

**Visual:** mesmo estilo do site (fundo escuro, laranja da marca, Montserrat), peso máximo 700; cor própria por rede.

## Abordagens consideradas

1. **PHP + SQLite no servidor atual (escolhida).** Usa o que o site já tem (portão por senha, `pastaDados()`, deploy por FTP). Um endereço só, dados no servidor da empresa. Custo: teste do lado servidor com o PHP local em `.ferramentas/php82`.
2. **Ferramenta pronta (Notion, Trello).** Rápido, mas o fluxo de aprovação com papéis e o histórico inapagável ficam limitados ou pagos, e foge do pedido de "uma página no site".
3. **Página estática com dados no navegador.** Não grava de verdade nem compartilha entre os dois. Descartada pelo requisito de "tudo gravado".

## O que fica para quem constrói

Estrutura dos arquivos, layout exato, biblioteca de arrastar (preferir JS puro), formato do JSON da cópia, textos da interface em português claro.

## Publicação

Só com aprovação explícita do Hiago ("Pode publicar"). Antes de publicar, as duas senhas precisam existir como secrets no GitHub (a empresa cadastra; eu não peço nem vejo).

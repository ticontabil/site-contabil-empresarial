# Boas-vindas de cliente novo: ficha do cliente + apresentação que se molda

Data: 17/12/2026 · Pedido: Márcio (gerente), trazido pelo Hiago · Quem preenche: Marina (Atendimento)
Endereço: onboard.contabilempresarial.com.br (conta "hiago" do cPanel; ver "Publicação")

## 1. Por que

Hoje a reunião de boas-vindas é igual para todo cliente: 8 telas (abertura, capa, boas-vindas, escritório,
5 departamentos, encerramento); só a logo muda. O Márcio acha que não faz sentido a mesma apresentação para
todos e mandou um esboço de 15 partes. O objetivo principal, nas palavras do Hiago: **educar o cliente sobre
com quem falar e qual papel é de quem** (contabilidade × empresário), e deixar claro o que nem é da
contabilidade (perguntas de direito).

Sucesso = a Marina prepara cada cliente em poucos minutos, a reunião mostra só o que serve para aquele cliente,
e depois o cliente recebe uma ficha de 1 página que responde "com quem eu falo e o que é meu".

## 2. Objetivos, fora do escopo e o que não pode acontecer

Objetivos
- Abertura redesenhada do zero como **mini sistema de clientes novos**: lista, ficha de cada cliente,
  histórico das reuniões, botão Apresentar.
- A apresentação **monta as telas a partir da ficha** (regime, tem funcionários, quem atende).
- Telas novas de educação: "Quem faz o quê", "Com quem eu falo", "Isso não é com a contabilidade",
  "Teste rápido", "Combinados".
- **Ficha-resumo de 1 página** em PDF e JPG para mandar ao cliente (WhatsApp/e-mail).

Fora do escopo (agora)
- Números de imposto calculados por cliente (exemplo "vendeu R$ 10 mil, separe X", simulação de custo de
  funcionário com encargos reais, demonstração de lucro com valores do cliente). Ficam para a Etapa 3 e
- O cargo padrão vem de `cargos.csv` (Nome;Cargo), na pasta de fotos, fora do git; `scripts/equipe-fotos.py` o leva para `colaboradores.json`. Sem cargo escrito, a tela mostra só o setor.
  dependem do Fiscal (ver seção 8).
- Integração com o sistema contábil/folha, portal do cliente ou chamados (só links).
- Calendário de obrigações gerado por cliente com datas reais (Etapa 3).

Não pode acontecer
- Número de imposto, alíquota ou limite **inventado** ou desatualizado na TV. Só entra número que o Fiscal
  conferiu, com a data da conferência guardada.
- Tela que **dê orientação jurídica**. A tela de direito só diz "isso é com advogado".
- Dado de cliente no repositório (é público). Tudo de cliente fica só no servidor.
- Percentual de economia de imposto, "o melhor", "líder", "incrível" (regra do site).
- Faixa lateral colorida grossa em cartões; fonte acima de 700 de peso; barra de rolagem visível (regras do Hiago).
- Ficar lento no PC fraco da sala (palco fixo 1920×1080 com zoom, só opacidade/deslocamento, como hoje).

## 3. Como fica para quem usa

### 3.1 Entrada
Mesma senha de hoje para entrar na página (ONBOARD_PIN). Logo depois, **"Quem é você?"** com a lista
curta da equipe que usa (Marina e quem mais o Hiago indicar), guardada no aparelho. Serve só para o
histórico dizer quem fez o quê. *Decisão minha:* não criar senha por pessoa agora (mais trabalho para a
equipe, pouco ganho: todos são da casa); o registro "quem" é declarado. Se quiserem senha por pessoa, é
uma troca só na entrada.

### 3.2 Lista de clientes
```
Clientes novos                                   [+ Novo cliente] [buscar…]
Padaria X       MEI      reunião 18/12/2026  ● pronta        [Abrir]
Barcelos Adv.   Simples  reunião 09/12/2026  ✓ apresentada   [Abrir]
Loja Y          Presumido —                  ○ falta a logo  [Abrir]
                                    [mostrar inativos]
```
Ordem: próximas reuniões primeiro, depois as mais recentes. Busca por nome.

### 3.3 Ficha do cliente (o que a Marina preenche)
Obrigatórios: **nome da empresa**, **regime** (MEI · Simples Nacional · Lucro Presumido · Lucro Real),
**tem funcionários?** (sim / ainda não, mas vai contratar / não) e **o que a empresa mais faz** (serviço, comércio ou indústria).
Opcionais:
- Logo (como hoje: PNG/JPG/WEBP até 2,5 MB, fundo claro/escuro/sem) ou só o nome.
- ~~CNPJ~~: retirado em 23/12/2026 (decisão do Hiago; não era usado em nenhuma tela).
- ~~Ramo~~: retirado em 23/12/2026 (não mudava nenhuma tela; quem liga as linhas são "vende pela internet" e "tem estoque").
- Vende pela internet? · Tem estoque? (ligam linhas nas telas de notas/estoque).
- Quem participa da reunião por setor (padrão = gestora). Se ela não puder ir, troca-se por alguém dos cinco departamentos,
  que aparece na tela do setor com o cargo dele, nunca como gestora. "Com quem eu falo" e a ficha-resumo continuam
  com a gestora (23/12/2026, regra explicada pelo Hiago).
- Contato do cliente: nome e papel de quem fala pela empresa (sem CPF, sem endereço; LGPD, seção 7).
- Dia combinado de envio dos documentos.
- Data da reunião.
- Combinados e pendências (preenchidos durante ou depois da reunião; ver 3.5).
- Próximo acompanhamento (data; sugestão automática: 30 dias depois da reunião).

### 3.4 Histórico (dentro da ficha)
Linha do tempo automática: ficha criada · editada (o quê) · apresentada (data, por quem, quantas telas) ·
ficha-resumo baixada · inativada. Não se apaga; serve de registro (LGPD art. 37).

### 3.5 Apresentar
Salvar a ficha volta para a lista de clientes; o botão **Apresentar** fica só na lista, na frente de cada cliente, e abre a apresentação daquele cliente na tela cheia (mesma tecnologia de hoje: setas,
espaço, PageUp/PageDown, passador, toque). Ao chegar ao fim, grava "apresentada" no histórico.
Tela final "Combinados": mostra o que a Marina preencheu; ela pode completar na hora (campo editável fora
da tela da TV, pelo notebook, ou depois pela ficha).

### 3.6 Ficha-resumo (PDF e JPG)
Uma página A4, para o cliente guardar:
```
[logo]  Padaria X · Simples Nacional            Reunião de boas-vindas 18/12/2026
COM QUEM EU FALO            Impostos e notas → Fiscal · Ludmila · (canal oficial)
                            Funcionários → DP · Naiara …
O QUE É NOSSO / O QUE É SEU  (6 a 8 linhas de cada lado, conforme regime e funcionários)
ENVIE TODO MÊS ATÉ O DIA X   extratos · relatórios de cartão · notas · …
ISSO É COM SEU ADVOGADO      3 ou 4 exemplos
CUIDADO COM GOLPES           "Não pagamos nada que chegue só por WhatsApp" …
COMBINADOS                   … · Próximo acompanhamento: 17/01/2027
Canais oficiais: telefone · site · portal                                   CRC GO …
```
*Decisão minha* (perguntei e ficou em aberto): ficha de 1 página, não a apresentação inteira. A pesquisa
reforça: o resumo escrito enviado em até 24 h depois da reunião é prática recomendada (Jettax; Beancount),
e 15–20 páginas ninguém lê no celular.

## 4. Conteúdo: o esboço do Márcio, parte por parte

Legenda: **Base** = sempre · **R** = muda com o regime · **F** = só se tem funcionários · **E3** = Etapa 3.

| # | Parte do esboço | Onde entra | Observação |
|---|---|---|---|
| 1 | Conhecendo a parceria | Base (telas de hoje) + **"Quem faz o quê"** nova | Inclui "serviços incluídos × cobrados à parte": **texto vem do contrato/tabela da casa**, não de mim |
| 2 | Entendendo sua empresa | Capa (R) + 1 tela "Seu regime em 1 minuto" (R) | Limites e regras gerais só depois de o Fiscal conferir; números do cliente = E3 |
| 3 | Dinheiro da empresa ≠ pessoal | Base, 2 telas | Pró-labore e distribuição de lucros mudam com regime (R); MEI não tem pró-labore |
| 4 | Vendas, compras e notas | Base, 1–2 telas | Linhas de estoque/internet pelos campos da ficha; nota de serviço muda em 2027 (seção 8) |
| 5 | Contratação de funcionários | F, 2 telas | Exemplo do Márcio "contratar amanhã" como chamada |
| 6 | Quanto custa um funcionário | F, 1 tela **sem números** (lista do que entra no custo) | Valores = E3, com o Fiscal/DP |
| 7 | O que enviar todo mês | Base, 1 tela + "até o dia X" da ficha | "Onde enviar": portal/canal oficial |
| 8 | Calendário de obrigações | Base genérico (o que vence todo mês) | Calendário com datas reais = E3 |
| 9 | Está dando lucro? | Base, 1 tela com o exemplo do Márcio (valores ilustrativos, marcados "exemplo") | Faturamento × lucro × saldo no banco |
| 10 | Consultar antes de decidir | Base, 1 tela | |
| 11 | Golpes | Base, 1 tela | Fontes: Sebrae, Receita (via imprensa), Fenacon; sugere procuração eletrônica no e-CAC em vez de passar certificado e senha |
| 12 | Nossas ferramentas | Base, 1 tela de links/QR (demonstração ao vivo fica com a Marina) | |
| 13 | Com quem eu falo | Base, **tela-chave**, com foto e nome de quem atende *este* cliente | Linhas de DP somem se não tem funcionários |
| — | **Isso não é com a contabilidade** (pedido novo do Márcio) | Base, 1–2 telas | Pergunta → clique → "Advogado" (ou "advogado trabalhista", "INPI"). Base: Lei 8.906/94 art. 1º (consultoria jurídica é privativa de advogado). **Lista real vem da equipe** |
| 14 | Teste rápido | Base, 1 tela por pergunta, resposta no clique | Perguntas do Márcio; as de funcionário só com F |
| 15 | Combinados finais | Base, tela final + ficha-resumo | |

**Estrutura revista em 23/12/2026 (aprovada pelo Hiago).** A ordem das telas é a ordem da lista `blocos` em
`src/data/onboard-blocos.ts`, dividida em cinco capítulos (na TV, tecla C ou toque no nome do capítulo pula entre eles):

| Capítulo | Telas |
|---|---|
| Quem somos | capa, boas-vindas, escritório, departamentos (o Departamento Pessoal só para quem tem ou vai ter funcionários), Atendimento |
| Sua empresa | quem faz o quê, regime, dinheiro da empresa, lucro |
| Seu mês | vendas e notas, o que enviar + o que acontece (uma tela só: junta as partes 7 e 8), ferramentas |
| Cuidados | contratação (só para quem tem ou vai ter funcionários), antes de decidir, golpes, isso não é com a contabilidade |
| Combinados | com quem eu falo, teste rápido (3 perguntas), combinados, obrigado |

**Completada em 23/12/2026 (o Hiago reenviou o esboço e pediu o que faltava).** Voltaram ou entraram: o que está nos honorários,
dados da empresa (CNPJ, atividades, limite, licenças), quanto separar para os impostos, retiradas (pró-labore e lucros), compras,
calendário do cliente, funcionário no dia a dia, custo de um funcionário, as seis perguntas do teste e quem cuida de quê no cliente.
Os números e nomes vêm da ficha, preenchidos pela equipe; sem o dado, a tela não entra (o calendário mostra "A combinar" e o custo, o
exemplo de R$ 2.000). Os textos em revisão vêm ligados; `?rascunho=0` mostra só o aprovado.

Com todos os blocos e dados: 37 telas com funcionários, 31 para o MEI sem funcionários. A ficha mostra o número antes de apresentar.

**Tamanho (previsão original):** com tudo ligado dá ~30 telas (base 8 + ~22). Uma reunião de ~1 h. *Decisão minha:* cada bloco
novo pode ser **desligado na ficha** (caixinhas "Mostrar nesta reunião"), para reuniões curtas. Padrão: tudo ligado.

**Textos:** eu escrevo a 1ª versão a partir do esboço; o Hiago passa ao Márcio; só vai ao ar aprovado. Os
textos ficam num arquivo de conteúdo único (como hoje `src/data/onboard.ts`), separado do código, para
trocar sem mexer no resto.

**Leitura na TV:** máx. ~6 linhas por tela, corpo ≥ 44 px no palco de 1920×1080, títulos ≥ 64 px
(referências: Extron/UWaterloo, regra 6×6). Teste final na sala.

## 5. Abordagens consideradas

1. **Estender a página de hoje (Astro) + API PHP/SQLite própria, no modelo do calendário** — escolhida.
   A página continua sendo gerada pelo site (mesmas fotos, fontes, logo de Natal), a lista/ficha/histórico
   viram uma tela de abertura nova, e um `api/onboard.php` guarda tudo em SQLite fora do public_html.
   Reaproveita o portão de senha, o envio da logo e a navegação de slides que já funcionam.
2. App de página única servido pelo portão (como o calendário: `api/_calendario/app.html`). Mais isolado,
   mas teria de refazer as telas da apresentação fora do Astro (fotos otimizadas, fontes) — retrabalho grande.
3. Ferramenta pronta (Karbon, TaxDome, Content Snare) ou Google Forms + Slides. Custo mensal, dados de
   cliente fora da casa, e a apresentação na TV continuaria separada. Descartada.

## 6. Como é construído (o que já está decidido)

- **Dados:** SQLite em `/home/hiago/dados-site/onboard.sqlite` (fora do public_html, como o calendário).
  Tabelas: `clientes` (dados da PJ, regime, campos da ficha, status ativo/inativo), `atendimento`
  (departamento → pessoa, por cliente), `contatos` (nome e papel; sem CPF/endereço), `reunioes`
  (data, quem conduziu, telas mostradas, combinados, pendências, próximo acompanhamento), `historico`
  (quem, o quê, quando, valor antes/depois).
- **Logos:** passam a ser por cliente (`onboard-logo/<id>-<versao>.webp`), não mais uma só para todos.
  O `?cliente=` de hoje e as logos já guardadas continuam funcionando (migração das existentes).
- **Acesso:** mesma senha ONBOARD_PIN e cookie de hoje; toda leitura de dados de cliente exige o cookie.
  Hoje a logo abre por endereço direto — continua assim só para a logo (não é dado pessoal).
- **Apresentação:** os blocos são definidos no arquivo de conteúdo com regras simples de exibição
  (`regimes: [...]`, `soComFuncionarios`, `campo da ficha`). A página monta a lista de telas na hora.
- **PDF:** ficha-resumo em HTML A4 + `window.print()` com `@page { size: A4 }` (texto nítido, acentos ok,
  sem servidor). **JPG:** mesma ficha capturada com `html-to-image` (pixelRatio 2, JPG 0,92, ~1654×2339 px,
  bom para WhatsApp em HD). Sem Dompdf.
- **Pessoas da equipe** (fotos e nomes para "Com quem eu falo"): as mesmas fotos de gestores já usadas;
  pessoa extra só com foto real de funcionário (regra do site).
- **Testes:** suíte PHP da API (como as do calendário/pedidos) e roteiro de navegador (Playwright) cobrindo
  criar cliente → apresentar MEI sem funcionário × Presumido com funcionário → baixar PDF/JPG.

## 7. LGPD e segurança

- Guardar o **mínimo**: dados da empresa (não são dados pessoais) + nome e papel do contato. Nada de CPF,
  RG, endereço residencial ou dados de funcionários do cliente (ficam nos sistemas contábil/folha).
- Base legal: execução de contrato (art. 7º, V). Registrar isso numa nota interna.
- "Remover" (botão na lista, na frente de cada cliente, e na ficha) = **inativar**: sai da lista, a ficha fica guardada e volta com "Mostrar removidos" > "Devolver". Botão "Anonimizar" apaga contato e logo e mantém só empresa e datas.
  Prazo para anonimizar: definir com o jurídico (não inventamos).
- Histórico de alterações (art. 37) e acesso só com a senha (art. 46).
- Cópia de segurança: o banco entra no mesmo esquema da pasta dados-site (zip periódico pelo cPanel).

## 8. Fatos para o Fiscal conferir antes de entrar na TV (Etapa 3)

A pesquisa achou mudanças grandes em 2026/2027 que um cliente novo agora precisa ouvir, mas várias fontes
não batem. Nenhum destes vai ao ar sem conferência:
- MEI: teto R$ 81 mil (2026) → R$ 110 mil (2027) e até 2 empregados (LC 238/2026; Res. CGSN 198/2026);
  faixa R$ 97,2–110 mil precisa pedir a opção de novo em jan/2027.
- Simples: R$ 4,8 mi (sublimite ICMS/ISS R$ 3,6 mi). Presumido: R$ 78 mi.
- Distribuição de lucros: retenção de 10% acima de R$ 50 mil/mês por pessoa (Lei 15.270/2025); se vale
  para sócios do Simples não está confirmado.
- Reforma: CBS cobrada a partir de 2027, fim de PIS/Cofins, NFS-e nacional, apuração pré-preenchida,
  Simples "puro × híbrido" (janelas e prazos divergem entre Receita e Agência Gov), alíquota da CBS 2027 divergente.
- Resolução CFC 1.590/2020 (contrato) possivelmente revogada pela 1.703/2023 — conferir antes de citar.

## 9. Etapas

0. **Publicação na conta "hiago"** (antes de tudo): hoje a publicação do GitHub não chega a essa conta e a
   página de boas-vindas é gerada pelo site (muitos arquivos). Precisa de um acesso FTP na conta "hiago",
   criado pelo Hiago (senha dele), e dos secrets no GitHub; eu ajusto a publicação para mandar as páginas
   internas para lá. Sem isso, cada mudança vira upload manual de dezenas de arquivos.
1. **Mini sistema + apresentação que se molda**: lista, ficha, histórico, telas novas de educação
   (sem números de imposto), apresentação montada pela ficha.
2. **Ficha-resumo PDF/JPG.**
3. **Conteúdo com números** (regime em detalhe, custo de funcionário, lucro, calendário com datas),
   depois da conferência do Fiscal.

## 10. O que fica para quem constrói

Layout exato das telas novas (seguindo o visual atual da apresentação), nomes de arquivos e funções,
formato interno das regras de exibição, ordem fina das telas dentro de cada bloco, texto dos rótulos da
interface da Marina.

## 11. Decisões minhas depois da revisão (conferir)

- **Combinados sem sincronizar ao vivo:** não importa se a TV e o notebook são o mesmo computador. A Marina
  preenche combinados na ficha (antes, durante em outro aparelho, ou depois); a tela final da TV relê a ficha
  do servidor quando chega nela. Nada de duas telas conversando.
- **Precisa de internet:** a apresentação passa a buscar a ficha no servidor (como o calendário). Sem conexão,
  mostra a apresentação base de hoje com a última logo guardada no aparelho.
- **Equipe de "Com quem eu falo":** lista fixa no arquivo de conteúdo (fotos reais já usadas); a Marina escolhe
  dentro dessa lista. Pessoa nova = publicar. Sem tela de administração de equipe.
- **Contato mostrado ao cliente:** só canais oficiais do escritório/departamento. Nunca WhatsApp pessoal
  (regra do site).
- **Textos pendentes:** cada bloco tem a marca `aprovado`. Bloco sem aprovação fica escondido na TV e na
  ficha-resumo; a Etapa 1 vai ao ar com o que estiver aprovado.
- **Links antigos (`?cliente=` e a logo única):** continuam funcionando no modo antigo (só a base). Nenhum
  cliente é criado automaticamente; a Marina cadastra quem quiser.
- **Onde fica:** tudo na conta "hiago" (o onboard. já é servido de lá). O `/onboard` do domínio principal
  segue redirecionando para onboard.contabilempresarial.com.br, como hoje.

## Visual das telas de ensino (24 e 26/12/2026)

Caminhos mostrados ao Hiago: A, tudo laranja como os departamentos (junta com o resto, cansa em 25 telas); B, claro com a foto da gestora do assunto e números grandes (lê melhor na TV e mostra quem cuida); C, escuro com números (forte, mas pesado). Ele escolheu o **B**. Capa, boas-vindas, escritório, departamentos e encerramento não mudaram.

- Fundo branco; foto da gestora do setor na lateral quando o assunto tem dona; tela dividida em branco e laranja quando há dois lados (nós/você, incluído/à parte); cartões com ícone nas listas; gráficos simples só com os números da tela ou da ficha.
- Teste rápido virou jogo, a pedido dele ("mais lúdica"): desenho que muda com a resposta, botões de palpite e "Pergunta 2 de 5". Tocar num palpite mostra a resposta; a seta também. As opções erradas são só o contrário da resposta, sem afirmar nada novo.
- Só opacidade e deslocamento animam (o computador da sala é fraco). Logo, capítulo e barra mudam de cor conforme o fundo.

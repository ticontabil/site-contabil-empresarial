# Calendário de posts (/calendario) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Página privada `/calendario` onde Yasmin (equipe) cria posts para Instagram, TikTok e LinkedIn e o Hiago (master) aprova, com tudo gravado em histórico inapagável.

**Architecture:** PHP + SQLite no servidor atual. Regras do fluxo vivem em `api/_calendario.php` (funções puras sobre PDO, testáveis por linha de comando). `api/calendario.php` é só o roteador JSON. `calendario-portao.php` pede a senha e entrega o app (`api/_calendario/app.html`, bloqueado ao acesso direto). Front-end é uma página HTML única com JS puro.

**Tech Stack:** PHP 7.4+ (local: `.ferramentas/php82/php.exe`), PDO SQLite, HTML/CSS/JS puro, Playwright (scratchpad) para o teste de navegador.

**Spec:** `docs/superpowers/specs/2026-12-14-calendario-posts-design.md`

## Global Constraints

- Repositório público: nenhuma senha, nenhum dado real de post no git.
- Banco `calendario.sqlite` em `pastaDados()` (de `api/_comum.php`), fora da pasta pública; o envio por FTP nunca o toca.
- Papéis: `master` (Hiago) e `equipe` (Yasmin). Redes: `instagram`, `tiktok`, `linkedin`. Etapas: `rascunho`, `para_aprovar`, `ajustes`, `aprovado`, `publicado`.
- Senhas só como secrets `CALENDARIO_PIN_MASTER` e `CALENDARIO_PIN_EQUIPE` (só números, mínimo 6), gravadas como sal + HMAC-SHA256 em `calendario-config.php`; cookie assinado de 30 dias; 5 erros por 15 min por IP.
- Histórico só acrescenta; apagar é lógico; nenhuma gravação de post sem o evento correspondente na mesma transação.
- Página noindex (cabeçalho, robots.txt, fora do sitemap). Textos da interface em português. Peso de fonte máximo 700.
- Publicar só com "Pode publicar" do Hiago.

## Review Focus

- Equipe tenta aprovar/pedir ajustes/apagar post não-rascunho/reabrir publicado direto na API: servidor recusa com 403 (Task 1 e 2).
- Dois salvamentos com a mesma versão: o segundo recebe 409 e nada é sobrescrito (Task 1).
- Master edita card aprovado: volta a rascunho e o histórico registra (Task 1).
- Texto com `<script>` ou aspas no título/legenda/comentário aparece como texto, nunca executa (Task 3).
- Pedido sem cookie, com cookie adulterado/vencido ou sem `X-Requested-With`: 401/403 sem dados (Task 2).

---

### Task 1: Regras do fluxo e banco

**Files:**
- Create: `public/api/_calendario.php`
- Test: `tests/calendario/regras.php` (script que sai com código 1 se algo falhar)

**Interfaces:**
- Produces (todas em `_calendario.php`):
  - `class CalErro extends RuntimeException { public int $http; }` — construtor `(string $msg, int $http)`.
  - `calBanco(?string $arquivo = null): PDO` — abre `pastaDados()/calendario.sqlite` (ou `$arquivo`, `':memory:'` nos testes), cria tabelas `posts(id, titulo, rede, formato, data, hora, legenda, arte, obs, estado, versao, apagado, criado_por, criado_em, atualizado_em)`, `eventos(id, post_id, ts, usuario, acao, detalhe)`, `comentarios(id, post_id, ts, usuario, texto)`.
  - `calCriar(PDO $db, string $papel, array $d): array` — `$d` com titulo, rede, formato, data (AAAA-MM-DD), hora?, legenda?, arte?, obs?; cria em `rascunho`; devolve o post.
  - `calEditar(PDO $db, string $papel, int $id, int $versao, array $d): array`
  - `calMudarEtapa(PDO $db, string $papel, int $id, int $versao, string $para, string $motivo = ''): array`
  - `calApagar(PDO $db, string $papel, int $id, int $versao): void`
  - `calDuplicar(PDO $db, string $papel, int $id, string $redeNova): array` — copia como `rascunho` na outra rede.
  - `calComentar(PDO $db, string $papel, int $id, string $texto): array`
  - `calListar(PDO $db): array` (posts não apagados, com `comentarios` e contagem), `calHistorico(PDO $db, int $id): array`, `calExportar(PDO $db): array` (tudo, inclusive apagados e histórico).
  - Papel gravado nos eventos como `usuario` = `'master'|'equipe'`.

- [ ] **Step 1: Escrever `tests/calendario/regras.php` (falhando)** com asserts sobre banco `:memory:`, cobrindo: criar nasce em `rascunho` e gera evento `criou`; validação (título vazio, rede inválida, data inválida → `CalErro` 422); equipe edita rascunho e ajustes mas não `para_aprovar` (403) nem `publicado` (403); equipe `rascunho→para_aprovar` ok; equipe `para_aprovar→aprovado` 403; equipe `ajustes` 403; master `para_aprovar→ajustes` sem motivo 422, com motivo grava motivo no evento e como comentário; master `rascunho|ajustes|para_aprovar→aprovado` ok; equipe `aprovado→publicado` ok; equipe `publicado→rascunho` 403, master ok; transição inválida (ex.: `rascunho→publicado`) 422; versão velha → 409 e post inalterado; master edita `aprovado` → estado `rascunho` + evento `aprovacao_caiu`; mudar só data/hora de `aprovado` também derruba; equipe apaga só `rascunho` (403 nos outros), master apaga qualquer; apagado some de `calListar` mas aparece em `calExportar` e seus eventos permanecem; `calDuplicar` gera rascunho na rede nova e rejeita a mesma rede; comentário vazio 422; toda gravação aumenta `versao` e cria evento.
- [ ] **Step 2: Rodar e ver falhar** — `.ferramentas/php82/php.exe tests/calendario/regras.php`. Expected: erro de arquivo/funções inexistentes.
- [ ] **Step 3: Implementar `_calendario.php`** com as assinaturas acima. Tabela de transições em um array (`papel → de → [para]`); `calEditar` e `calMudarEtapa` rodam em transação (`BEGIN IMMEDIATE`) conferindo `versao` antes de gravar. Campos de conteúdo que derrubam aprovação: titulo, rede, formato, data, hora, legenda, arte, obs.
- [ ] **Step 4: Rodar** o mesmo comando. Expected: `OK` e código 0.
- [ ] **Step 5: Commit** (`git add public/api/_calendario.php tests/calendario/regras.php`).

### Task 2: Acesso, API e portão

**Files:**
- Create: `public/api/calendario.php`, `public/calendario-portao.php`, `public/api/_calendario/app.html` (provisório, só um título; o real vem na Task 3)
- Modify: `public/api/_calendario.php` (auth), `public/.htaccess`, `public/robots.txt`, `.github/workflows/deploy-hostgator-ftp.yml`
- Test: `tests/calendario/api.php` (sobe `php -S` numa porta livre com `calendario-config.php` de teste e usa curl via PHP)

**Interfaces:**
- Consumes: todas as funções da Task 1.
- Produces (em `_calendario.php`): `calConfig(): array` (`['ok'=>bool,'master'=>['sal','hash'],'equipe'=>[...]]`, lê `dirname(__DIR__).'/calendario-config.php'`); `calPapelPorSenha(string $pin): ?string`; `calEntrar(string $papel): void` (cookie `ce_calendario`, formato `papel.expira.assinatura`, HttpOnly, SameSite=Lax, 30 dias); `calPapelAtual(): ?string` (valida cookie).
- API `POST|GET /api/calendario.php?acao=...`: `eu`, `listar`, `historico&id=`, `criar`, `editar`, `etapa`, `apagar`, `duplicar`, `comentar`, `exportar` (só master), `sair`. Corpo JSON; resposta JSON `{ok:true,...}` ou `{ok:false,erro}` com o código HTTP do `CalErro`; sem cookie → 401; método POST sem `X-Requested-With: fetch` → 403.

- [ ] **Step 1: Escrever `tests/calendario/api.php` (falhando):** sem cookie `eu` → 401; senha errada no portão não entra; senha da equipe entra como `equipe`, do master como `master`; cookie adulterado ou vencido → 401; POST sem `X-Requested-With` → 403; equipe chamando `exportar` → 403; equipe `etapa` para `aprovado` → 403 via API; fluxo feliz criar → enviar → master aprovar → equipe publicar, e `historico` lista os 4 eventos em ordem; 6ª tentativa de senha errada em 15 min → bloqueio.
- [ ] **Step 2: Rodar** `.ferramentas/php82/php.exe tests/calendario/api.php`. Expected: FAIL.
- [ ] **Step 3: Implementar** `calConfig/calPapelPorSenha/calEntrar/calPapelAtual`, `calendario.php` (roteador; converte `CalErro` em resposta, qualquer outra exceção em 500 sem detalhe) e `calendario-portao.php` (copiar o padrão de `onboard-portao.php`: formulário só de senha, limite de tentativas por IP, `noindex`, `Cache-Control: no-store`; logado, entrega `api/_calendario/app.html` com `readfile`).
- [ ] **Step 4: `.htaccess`** — regra `RewriteRule ^calendario/?$ calendario-portao.php [L,QSA]` antes da regra genérica; incluir `calendario` na regex do `X-Robots-Tag`; `robots.txt` com `Disallow: /calendario`. **Workflow** — passo novo que gera `dist/calendario-config.php` a partir de `CALENDARIO_PIN_MASTER` e `CALENDARIO_PIN_EQUIPE` (mesmo `node -e` do onboard, duas entradas, mínimo 6 números; falta de qualquer um em modo `enviar` só avisa e deixa a página "não configurada").
- [ ] **Step 5: Rodar** o teste. Expected: `OK`. Conferir `curl` direto em `/api/_calendario/app.html` no `php -S` com o roteador do projeto (`.ferramentas/roteador.php`) ou pelo teste: acesso direto deve falhar (regra `^api/_`).
- [ ] **Step 6: Commit.**

### Task 3: Tela (calendário, quadro, card)

**Files:**
- Create/replace: `public/api/_calendario/app.html` (HTML + CSS + JS inline, sem bibliotecas)

**Interfaces:**
- Consumes: API da Task 2 (`eu` devolve `{papel, nome}`; `listar` devolve posts com comentários).
- Produces: nada além da página.

- [ ] **Step 1: Montar a tela** conforme a spec: cabeçalho (logo, nome, contador "aguardando aprovação" para o master, abas Calendário | Quadro, filtros de rede e etapa, "Baixar cópia" só master, Sair); calendário mensal (semana começa no domingo, setas, "Hoje", dias com cards coloridos por rede e selo da etapa, clicar em dia vazio abre novo card naquela data, "+N mais" quando passar de 3); quadro com 5 colunas e arrastar-e-soltar (pelo mouse e toque; se a regra recusar, o card volta e mostra a mensagem do servidor); painel do card (campos, botões de etapa só os permitidos ao papel, motivo obrigatório ao pedir ajustes, "Duplicar para outra rede", comentários, histórico do card, aviso de conflito 409 com botão "Recarregar"). Todo texto vindo do servidor entra via `textContent`. Visual da marca (fundo `#0b0b0b`, laranja `#fb5d02`, Montserrat, peso ≤ 700), cores por rede, responsivo (≤ 700 px: calendário vira lista por dia, quadro rola na horizontal).
- [ ] **Step 2: Teste de navegador** (Playwright do scratchpad, servidor PHP local com config de teste): fluxo equipe → master em 2 contextos (criar pelo clique no dia, enviar, aprovar, publicar); botões proibidos não aparecem para a equipe; título `<img src=x onerror=alert(1)>` e `"'><script>` aparece literal e nenhum diálogo abre; arrastar no quadro; 409 mostrado; telas em 1280, 768 e 390 px sem rolagem horizontal da página; sem erros no console.
- [ ] **Step 3: Corrigir** o que o teste achar até passar; olhar as capturas de tela.
- [ ] **Step 4: Commit.**

### Task 4: Revisão final e entrega

- [ ] **Step 1:** Rodar `tests/calendario/regras.php` e `api.php` de novo; `git status` só com arquivos do calendário.
- [ ] **Step 2:** Revisar o diff inteiro contra a spec e o Review Focus (eu mesmo, sem subagente: registrar isso ao Hiago).
- [ ] **Step 3:** Enviar as capturas de tela ao Hiago e avisar que falta (a) ele aprovar o visual, (b) cadastrar os dois secrets no GitHub, (c) "Pode publicar". Não publicar antes.

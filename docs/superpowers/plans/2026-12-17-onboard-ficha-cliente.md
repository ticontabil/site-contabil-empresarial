# Ficha do cliente e apresentação de boas-vindas que se molda — Plano

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Trocar a abertura do `/onboard` por um mini sistema de clientes novos (lista, ficha, histórico) que monta a apresentação de boas-vindas conforme a ficha e gera uma ficha-resumo A4 em PDF e JPG.

**Architecture:** A página continua sendo gerada pelo Astro (todas as telas, base e novas, existem no HTML, cada uma com regras de exibição em atributos `data-*`). Um script filtra as telas conforme a ficha escolhida. Uma API PHP nova guarda as fichas em SQLite fora do `public_html` (mesmo molde do calendário) e protege tudo com o cookie do `ONBOARD_PIN` que já existe. PDF sai por `window.print()` e JPG por `html-to-image`, a partir do mesmo HTML.

**Tech Stack:** Astro 5 (build estático), TypeScript sem biblioteca no cliente, PHP 8.2 local (`.ferramentas/php82/php.exe`) / PHP 7.4+ na Hostgator, SQLite (PDO), `html-to-image` (única dependência nova), Playwright (a mesma do `reanimate`) para o teste de navegador.

**Spec:** `docs/superpowers/specs/2026-12-17-onboard-ficha-cliente-design.md` (Etapas 1 e 2; Etapa 0 = FTP da conta "hiago" e Etapa 3 = números de imposto ficam fora deste plano).

## Global Constraints

- Idioma de toda a interface e dos textos: português do Brasil. Código: nomes em português, como o resto do repositório.
- O repositório é PÚBLICO: nenhum dado de cliente em arquivo versionado, em teste ou em exemplo (testes usam nomes inventados como "Padaria Teste").
- Texto novo na TV: máximo ~6 linhas por tela; corpo ≥ 44 px e títulos ≥ 64 px no palco fixo de 1920×1080. Peso de fonte no máximo 700.
- PC da sala é fraco: só animações de `opacity`/`transform`, sem desfoque, vídeo ou 3D; sem biblioteca nova no navegador além de `html-to-image` (e só carregada ao baixar a ficha).
- Proibido: percentual de economia de imposto, "o melhor", "líder", "incrível"; WhatsApp pessoal de alguém; faixa lateral colorida grossa em cartões (`border-left`/`inset` grosso); barra de rolagem visível (esconder com CSS).
- Nenhum número de imposto, alíquota ou limite de faturamento nas telas desta etapa.
- Tela de direito NÃO dá resposta jurídica: só diz para quem levar o assunto.
- "Excluir" não existe: só inativar e anonimizar. Todo evento grava linha no histórico.
- Textos novos nascem com `aprovado: false` e ficam escondidos na TV e na ficha-resumo; `?rascunho=1` na URL mostra tudo para revisão do Márcio.
- Banco em `pastaDados()` (`_comum.php`), arquivo `onboard.sqlite`; testes usam a variável de ambiente `ONBOARD_TESTE` (pasta temporária), como o calendário usa `CALENDARIO_TESTE`.
- Gravações da API só por POST JSON com cabeçalho `X-Requested-With: fetch` (envio da logo é a exceção: `multipart/form-data` com o mesmo cabeçalho).
- Commits só dos arquivos do plano, nunca `docs/prototipo-escala.html` nem `materiais/`; trabalhar em ramo `onboard-ficha-cliente`; terminar o commit com `Co-Authored-By: Claude Sonnet 5.5 <noreply@anthropic.com>`.
- Publicar só com "Pode publicar" do Hiago, e a conta "hiago" ainda não recebe a publicação automática (Etapa 0): este plano termina com tudo testado localmente, não com deploy.

## Review Focus

1. Cliente MEI sem funcionários: nenhuma tela, linha ou pergunta de folha/DP aparece; "Com quem eu falo" não lista Departamento Pessoal.
2. Nome, contato ou combinado com `<script>`, aspas ou `&`: aparece como texto na TV, na lista e na ficha-resumo, nunca vira HTML.
3. Ficha mínima (só nome, regime e funcionários, sem logo, sem CNPJ): capa, "Com quem eu falo" e ficha-resumo não quebram nem mostram "undefined".
4. Duas pessoas editam a mesma ficha: a segunda gravação recebe 409 com a ficha atual e não apaga a primeira.
5. API fora do ar ou sem internet na sala: a abertura mostra aviso e a apresentação base (8 telas, logo guardada no aparelho) ainda inicia pelo modo antigo.
6. Cliente inativo ou anonimizado: some da lista padrão, não pode ser apresentado, e anonimizar apaga contato e logo mas mantém empresa, datas e histórico.
7. Upload de logo inválido (SVG, mais de 2,5 MB, arquivo que não é imagem) é recusado sem gravar nada.

---

## File Structure

| Arquivo | Responsabilidade |
|---|---|
| `public/api/_onboard.php` (modificar) | Aceitar `ONBOARD_TESTE` para achar o `onboard-config.php` em pasta de teste |
| `public/api/_onboard_clientes.php` (novo) | Camada de dados: banco, fichas, histórico, estados |
| `public/api/onboard-clientes.php` (novo) | Endpoint JSON (listar, ver, salvar, estados, apresentada, resumo, logo) |
| `tests/onboard/roteador.php`, `dados.php`, `api.php` (novos) | Testes PHP do mesmo estilo de `tests/calendario/` |
| `src/lib/onboard-regras.ts` (novo) | Funções puras: `visivel`, `telasVisiveis`, `montarResumo`, `validarFicha` |
| `tests/onboard/regras.test.ts` (novo) | Testes das funções puras (`node --test`) |
| `src/data/onboard-blocos.ts` (novo) | Blocos novos: título, `aprovado`, textos das telas novas, equipe fixa |
| `src/pages/onboard.astro` (modificar) | Telas novas + atributos de regra + reserva de fotos da equipe + áreas da abertura nova e da ficha-resumo |
| `src/scripts/onboard-clientes.ts` (novo) | Abertura nova: lista, ficha, histórico, chamadas à API |
| `src/scripts/onboard.ts` (modificar) | Navegação filtrada pela ficha; modo antigo preservado |
| `src/scripts/onboard-resumo.ts` (novo) | Ficha-resumo: renderizar, imprimir (PDF), baixar JPG |
| `src/styles/onboard-clientes.css` (novo), `onboard.css` (modificar) | Visual da abertura nova, telas novas e impressão A4 |
| `package.json` (modificar) | `html-to-image` |

**Contrato entre as partes (usado por várias tarefas)**

```ts
// src/lib/onboard-regras.ts
export type Regime = "mei" | "simples" | "presumido" | "real";
export type Ficha = {
  id?: number; versao?: number; nome: string; cnpj?: string; regime: Regime; funcionarios: boolean;
  ramo?: "comercio" | "servico" | "industria" | "misto"; internet?: boolean; estoque?: boolean;
  atendimento?: Record<"legalizacao" | "fiscal" | "pessoal" | "contabil" | "atendimento", string>; // nome de pessoa da lista fixa
  contato?: { nome: string; papel: string }; diaEnvio?: number; dataReuniao?: string;
  combinados?: string[]; pendencias?: string[]; proximoAcompanhamento?: string; blocosOff?: string[];
  logo?: { arquivo: string; fundo: "claro" | "escuro" | "nenhum" } | { nomeNoLugar: true; fundo: "claro" | "escuro" | "nenhum" };
  status?: "ativo" | "inativo" | "anonimizado"; apresentadaEm?: string;
};
export type Regra = { regimes?: Regime[]; func?: boolean; campo?: "internet" | "estoque"; bloco?: string };
export function visivel(r: Regra, f: Ficha, opt?: { rascunho?: boolean; aprovados?: Record<string, boolean> }): boolean;
export function validarFicha(x: unknown): { ok: true; ficha: Ficha } | { ok: false; erro: string };
export function montarResumo(f: Ficha, ctx: { equipe: Record<string, { nome: string; departamento: string }>; blocos: ResumoBloco[]; hoje: string }): ResumoModelo;
```

```php
// public/api/_onboard_clientes.php  (tudo devolve arrays simples)
function ocBanco(): PDO;                                   // abre/cria o schema; usa ONBOARD_TESTE se definido
function ocSalvar(array $ficha, string $quem): array;      // cria (sem id) ou edita (com id + versao); lança OcConflito se versao velha
function ocVer(int $id): ?array;                           // ['ficha' => ..., 'historico' => [...]]
function ocListar(bool $comInativos): array;               // linhas resumidas
function ocEstado(int $id, string $novo, string $quem): array;  // 'inativo' | 'ativo' | 'anonimizado'
function ocRegistrar(int $id, string $quem, string $acao, string $detalhe = ''): void; // 'apresentada', 'resumo-pdf', 'resumo-jpg', 'logo'
class OcConflito extends RuntimeException { public array $atual; }
const ONBOARD_USUARIOS = ['Marina', 'Hiago'];              // "Quem é você?"; ampliar com quem o Hiago indicar
```

---

### Task 1: Base de testes PHP e senha em pasta de teste

**Files:**
- Modify: `public/api/_onboard.php`
- Create: `tests/onboard/roteador.php`, `tests/onboard/api.php` (só o esqueleto + teste de acesso)

**Interfaces:**
- Produces: `onboardConfig()` passa a procurar `onboard-config.php` em `getenv('ONBOARD_TESTE') ?: dirname(__DIR__)`; `tests/onboard/api.php` expõe `ok()`, `pedir()`, `entrar()` (copiar o estilo de `tests/calendario/api.php`, cookie `ce_onboard`).

- [ ] **Step 1: Write the failing test** em `tests/onboard/api.php`: sobe `php -S` com `ONBOARD_TESTE=<tmp>` e `onboard-config.php` de senha `4444`; afirma que `GET /api/onboard-clientes.php?acao=listar` sem cookie dá 401, e que `entrar('4444')` (POST `pin=4444` em `/onboard`) devolve cookie `ce_onboard`.
- [ ] **Step 2: Run** `.ferramentas/php82/php.exe tests/onboard/api.php` — Expected: FALHOU (o endpoint ainda não existe; `/onboard` não está no roteador).
- [ ] **Step 3: Implement** `tests/onboard/roteador.php` (igual ao do calendário, mapeando `/onboard` → `onboard-portao.php`, bloqueando `/api/_*`) e a troca de caminho em `onboardConfig()`.
- [ ] **Step 4: Run** de novo — Expected: só o teste do 401 depende do endpoint (Task 3); o do cookie passa. Marcar o 401 como pendente com comentário `// Task 3`.
- [ ] **Step 5: Commit** `git add public/api/_onboard.php tests/onboard && git commit -m "Onboard: senha em pasta de teste e base dos testes PHP"`

### Task 2: Camada de dados das fichas

**Files:**
- Create: `public/api/_onboard_clientes.php`, `tests/onboard/dados.php`

**Interfaces:**
- Consumes: `pastaDados()` de `_comum.php`.
- Produces: as funções `oc*` e `OcConflito` do contrato acima. Tabelas: `clientes(id INTEGER PK, versao INT, nome TEXT, regime TEXT, status TEXT, dados TEXT /*JSON da ficha sem id/versao/status*/, criado_em TEXT, atualizado_em TEXT)` e `historico(id PK, cliente_id INT, quando TEXT, quem TEXT, acao TEXT, detalhe TEXT)`.

- [ ] **Step 1: Write the failing tests** em `tests/onboard/dados.php` (sem servidor; define `ONBOARD_TESTE` e inclui o arquivo):
  - criar ficha `{nome:'Padaria Teste', regime:'mei', funcionarios:false}` devolve `id>=1`, `versao=1`; `ocVer` traz a mesma ficha e uma linha de histórico `criada` por `Marina`.
  - editar com `versao` correta sobe para 2 e grava `editada` com `detalhe` listando só os campos que mudaram (ex.: `regime: mei → simples`).
  - editar com `versao` velha lança `OcConflito` e `->atual['versao'] === 2`; nada é gravado.
  - `quem` fora de `ONBOARD_USUARIOS` lança `InvalidArgumentException`.
  - `ocEstado($id,'inativo',..)`: some de `ocListar(false)`, aparece em `ocListar(true)`; `ocEstado($id,'ativo',..)` volta.
  - `ocEstado($id,'anonimizado',..)`: `contato` e `logo` somem da ficha, `nome`, `regime`, `dataReuniao` e o histórico ficam; voltar para `ativo` depois de anonimizado lança erro.
  - ficha com `nome` de 200 letras é cortada em 60 e com caracteres de controle é limpa (mesma regra de `limparNome` de `onboard-logo.php`).
- [ ] **Step 2: Run** `.ferramentas/php82/php.exe tests/onboard/dados.php` — Expected: erro "arquivo não encontrado" / FALHOU em tudo.
- [ ] **Step 3: Implement** `_onboard_clientes.php` conforme o contrato. `ocBanco()` cria o schema com `CREATE TABLE IF NOT EXISTS` e `PRAGMA journal_mode=WAL`; `ocSalvar` valida com a mesma lista de campos de `Ficha` (regime, ramo, fundo e status em listas fechadas; `diaEnvio` 1–31; datas `YYYY-MM-DD`; listas de combinados/pendências até 20 itens de 200 letras) e grava o diff no histórico. Reaproveitar o padrão de abertura de banco de `public/api/_calendario.php:40`.
- [ ] **Step 4: Run** — Expected: `OK` com todas as afirmações passando.
- [ ] **Step 5: Commit** `git add public/api/_onboard_clientes.php tests/onboard/dados.php && git commit -m "Onboard: banco das fichas dos clientes e histórico"`

### Task 3: Endpoint JSON e logo por cliente

**Files:**
- Create: `public/api/onboard-clientes.php`
- Modify: `tests/onboard/api.php`
- Modify: `public/.htaccess` (só se `onboard-clientes.php` precisar de regra; `/api/_*` já é bloqueado)

**Interfaces:**
- Consumes: `onboardLiberado()` (`_onboard.php`), funções `oc*` (Task 2).
- Produces: `GET ?acao=listar[&inativos=1]` → `{ok, clientes:[{id,nome,regime,status,dataReuniao,apresentadaEm,pronta}]}` (`pronta` = tem logo ou nome no lugar, e tem data de reunião); `GET ?acao=ver&id=` → `{ok, ficha, historico}`; `POST salvar` `{ficha, quem}` → `{ok, ficha}` ou 409 `{ok:false, erro, atual}`; `POST estado` `{id, estado, quem}`; `POST apresentada` `{id, quem, telas}`; `POST resumo` `{id, quem, formato:'pdf'|'jpg'}`; `POST logo` (multipart `id`, `quem`, `arquivo`, `fundo`) → grava `public/onboard-logo/c<id>-<versao>.<ext>` e devolve `{ok, logo:{arquivo, fundo}}`. Erros sempre `{ok:false, erro}` com 400/401/403/404/405/409/413.

- [ ] **Step 1: Write the failing tests** (acrescentar a `tests/onboard/api.php`): sem cookie 401; com cookie mas sem `X-Requested-With` numa gravação 403; criar → listar → ver; edição com `versao` velha 409; `estado` inativo some da lista; `apresentada` e `resumo` entram no histórico; `quem` inválido 400; logo PNG válido de 1×1 px é aceito e aparece em `ver`; logo SVG, arquivo de texto renomeado `.png` e arquivo de 3 MB recusados (400/413) sem criar arquivo em `onboard-logo/` (em teste a pasta vem de `ONBOARD_TESTE`).
- [ ] **Step 2: Run** `.ferramentas/php82/php.exe tests/onboard/api.php` — Expected: FALHOU nas afirmações novas.
- [ ] **Step 3: Implement** `onboard-clientes.php` com os mesmos cabeçalhos de `public/api/calendario.php` (JSON, `no-store`, `noindex`). Validação de imagem igual à de `public/onboard-logo.php` (PNG/JPG/WEBP até 2 621 440 bytes, conferida com `getimagesize`, nunca SVG); pasta de destino `ONBOARD_TESTE.'/onboard-logo'` em teste, `public/onboard-logo/` em produção; sem limite por IP (quem chega aqui já tem cookie).
- [ ] **Step 4: Run** — Expected: `OK`, incluindo o 401 deixado pendente na Task 1.
- [ ] **Step 5: Commit** `git add public/api/onboard-clientes.php tests/onboard/api.php && git commit -m "Onboard: API das fichas e logo por cliente"`

### Task 4: Regras de exibição e validação (funções puras)

**Files:**
- Create: `src/lib/onboard-regras.ts`, `tests/onboard/regras.test.ts`

**Interfaces:**
- Produces: `visivel`, `validarFicha`, tipos `Ficha`/`Regra`/`Regime` (contrato acima).

- [ ] **Step 1: Write the failing tests** com `node:test` + `node:assert/strict`:
  - `visivel({}, f)` é `true` para qualquer ficha.
  - `visivel({regimes:['simples','presumido']}, {regime:'mei'})` é `false`; com `regime:'simples'` é `true`.
  - `visivel({func:true}, {funcionarios:false})` é `false`; `{func:false}` com `funcionarios:true` é `false` (linhas "só se NÃO tem funcionário").
  - `visivel({campo:'estoque'}, {estoque:undefined})` é `false`.
  - `visivel({bloco:'golpes'}, f)`: `false` se `f.blocosOff` contém `golpes`; `false` se `aprovados.golpes !== true` sem `rascunho`; `true` com `rascunho:true`.
  - `validarFicha({nome:'', regime:'mei', funcionarios:false})` → `ok:false`; regime fora da lista → `ok:false`; `nome` com `<b>` fica como texto (a função não remove, só limita tamanho e controle); `diaEnvio:40` → `ok:false`.
- [ ] **Step 2: Run** `node --test tests/onboard/regras.test.ts` — Expected: falha por módulo ausente.
- [ ] **Step 3: Implement** `onboard-regras.ts` sem dependências, com as mesmas listas fechadas que a Task 2 usa no PHP (duplicar os valores é aceito; um teste na Task 9 compara as duas listas).
- [ ] **Step 4: Run** — Expected: todos os testes passam.
- [ ] **Step 5: Commit** `git add src/lib/onboard-regras.ts tests/onboard/regras.test.ts && git commit -m "Onboard: regras de exibição e validação da ficha"`

### Task 5: Conteúdo e telas novas da apresentação

**Files:**
- Create: `src/data/onboard-blocos.ts`
- Modify: `src/pages/onboard.astro`, `src/styles/onboard.css`

**Interfaces:**
- Consumes: `Regra` (Task 4).
- Produces: `export const blocos: Record<string, { titulo: string; aprovado: boolean }>`; `export const equipe: Record<string, { nome: string; foto: string; enquadrar: string; departamento: string }>` (as gestoras já usadas em `departamentos`, mais quem o Hiago indicar depois); cada tela nova é uma `<section class="slide ..." data-tela="<id>" data-bloco="<id>" data-regimes="..." data-func="sim|nao" data-campo="...">`; elementos internos podem carregar as mesmas `data-*` (linhas de tabela, perguntas).

Blocos desta etapa (ids): `quem-faz-o-que`, `regime-em-1-minuto`, `dinheiro-da-empresa`, `notas-e-vendas`, `contratacao` (func), `o-que-enviar`, `calendario-geral`, `lucro-exemplo`, `antes-de-decidir`, `golpes`, `ferramentas`, `com-quem-falo`, `nao-e-contabilidade`, `teste-rapido`, `combinados`. Posição: depois das telas de departamento e antes do encerramento, nessa ordem. As telas-base (`capa`, `boas`, `escritorio`, `dep-*`, `fim`) ganham só `data-tela`.

- [ ] **Step 1: Write the failing check** — script `tests/onboard/estrutura.test.ts` que lê `dist/onboard.html` e afirma: cada id de bloco acima aparece em `data-bloco`; toda tela tem `data-tela` único; `data-regimes` só usa valores de `Regime`; nenhuma tela de `contratacao` sem `data-func="sim"`; texto não contém `%` de economia, "melhor", "líder", "incrível".
- [ ] **Step 2: Run** `npm run build && node --test tests/onboard/estrutura.test.ts` — Expected: falha (blocos não existem).
- [ ] **Step 3: Implement** o conteúdo em `onboard-blocos.ts` a partir do esboço do Márcio (spec seção 4), todos `aprovado:false`:
  - Textos curtos (≤6 linhas), tom do site, sem números de imposto.
  - `quem-faz-o-que`: duas colunas (Contabilidade faz / Você faz), linhas com `data-func`/`data-regimes` onde mudam.
  - `nao-e-contabilidade`: 4 perguntas-exemplo marcadas `rascunho` (a lista real vem da equipe) → "Advogado" etc., com rodapé "Aqui ajudamos a entender os números; a decisão jurídica é com o seu advogado."
  - `com-quem-falo`: uma linha por departamento (assunto → departamento → foto/nome); o nome e a foto vêm do `data-pessoa` preenchido pelo script (Task 7); linha de Departamento Pessoal com `data-func="sim"`.
  - `teste-rapido`: uma tela por pergunta do Márcio, resposta oculta até o clique; as de funcionário com `data-func="sim"`.
  - Reserva `<div id="pessoas" hidden>` com um `<figure data-pessoa="Nome">` (componente `Foto`) para cada integrante de `equipe`.
  - CSS no palco 1920×1080, mesmo vocabulário visual das telas `dep`/`boas`; sem `border-left` grosso.
- [ ] **Step 4: Run** `npm run build && node --test tests/onboard/estrutura.test.ts` — Expected: passa; `npm run build` termina sem erro.
- [ ] **Step 5: Commit** `git add src/data/onboard-blocos.ts src/pages/onboard.astro src/styles/onboard.css tests/onboard/estrutura.test.ts && git commit -m "Onboard: telas novas de educação (rascunho, escondidas até aprovar)"`

### Task 6: Abertura nova (lista, ficha, histórico)

**Files:**
- Create: `src/scripts/onboard-clientes.ts`, `src/styles/onboard-clientes.css`
- Modify: `src/pages/onboard.astro` (markup da abertura nova dentro de `#abertura`), `src/scripts/onboard.ts` (só o necessário para conviver)

**Interfaces:**
- Consumes: API da Task 3, `validarFicha`/`Ficha` (Task 4), `blocos` (Task 5).
- Produces: evento `document.dispatchEvent(new CustomEvent("onboard:apresentar", { detail: { ficha, rascunho } }))`; evento ouvido `"onboard:baixar-resumo"` fica para a Task 8. Se `GET listar` falhar (rede ou 5xx), mostrar o aviso "Sem conexão com o servidor: só a apresentação básica" e o botão **Apresentação básica** que dispara o fluxo antigo (`iniciar(0)` com a logo guardada, exatamente como hoje).

- [ ] **Step 1: Write the failing browser test** `tests/onboard/e2e.mjs` (primeira parte; roda com o servidor de teste da Task 1 + `npm run build`): entra com a senha; vê lista vazia e botão **Novo cliente**; preenche nome, regime Simples, funcionários Sim; salva; o cliente aparece na lista como "falta a logo"; abrir a ficha mostra histórico com "ficha criada por Marina"; editar o regime mostra nova linha no histórico; inativar tira da lista e **Mostrar inativos** devolve.
- [ ] **Step 2: Run** `node tests/onboard/e2e.mjs` — Expected: falha (abertura antiga ainda no lugar).
- [ ] **Step 3: Implement** a abertura: "Quem é você?" (lista de `ONBOARD_USUARIOS` entregue pela API em `eu`/`listar`, guardada em `localStorage`); lista com busca por nome e ordem (próximas reuniões, depois recentes); ficha com os campos da spec seção 3.3, caixas "Mostrar nesta reunião" por bloco; botão **Salvar** (409 mostra "Outra pessoa salvou antes; recarregar?"); histórico em linha do tempo; botões **Apresentar**, **Baixar PDF**, **Baixar JPG**; logo por upload com as mesmas dicas de fundo claro/escuro/sem fundo e opção "Nome no lugar da logo". Todo texto vindo do servidor entra com `textContent`, nunca `innerHTML`. Manter o mini tutorial só se ainda fizer sentido (ajustar passos para a ficha).
- [ ] **Step 4: Run** `node tests/onboard/e2e.mjs` — Expected: parte 1 passa.
- [ ] **Step 5: Commit** `git add src/scripts/onboard-clientes.ts src/styles/onboard-clientes.css src/pages/onboard.astro src/scripts/onboard.ts tests/onboard/e2e.mjs && git commit -m "Onboard: abertura com lista de clientes, ficha e histórico"`

### Task 7: Apresentação montada pela ficha

**Files:**
- Modify: `src/scripts/onboard.ts`, `src/pages/onboard.astro` (ganchos `data-ficha-*` nas telas), `src/styles/onboard.css`

**Interfaces:**
- Consumes: evento `onboard:apresentar` (Task 6), `visivel` (Task 4), reserva `#pessoas` (Task 5), `POST apresentada` (Task 3).
- Produces: `slides` passa a ser reconstruído a cada `onboard:apresentar` com as telas visíveis na ordem do HTML; elementos internos que não se aplicam são removidos do DOM; `[data-ficha="nome|cnpj|regime"]` recebem texto; `[data-cliente]` usa a logo daquele cliente; `[data-pessoa-slot="<departamento>"]` recebe um clone do `<figure data-pessoa>` escolhido em `ficha.atendimento` (padrão = gestora do departamento); tela `combinados` relê `ver` do servidor ao chegar nela; ao chegar na última tela envia `apresentada` com o número de telas.

- [ ] **Step 1: Write the failing browser test** (segunda parte de `e2e.mjs`): cliente MEI sem funcionários + blocos aprovados via `?rascunho=1` → total de telas é menor que o de um cliente Presumido com funcionários; nenhuma tela com `data-func="sim"` no DOM do MEI; "Com quem eu falo" do MEI não tem Departamento Pessoal; capa mostra o nome do cliente; nome `<img src=x onerror=alert(1)>` aparece como texto e nenhum `alert` dispara; sem `?rascunho=1` e com blocos `aprovado:false`, só as 8 telas-base aparecem; no fim, o histórico do cliente ganha "apresentada".
- [ ] **Step 2: Run** `node tests/onboard/e2e.mjs` — Expected: falha na parte 2.
- [ ] **Step 3: Implement** a montagem. Navegação e atalhos de hoje (setas, espaço, PageUp/PageDown, toque, F, L, barra de progresso, hash `#n`) continuam iguais, agora sobre a lista filtrada. Recarregar no meio (F5) com `#n` volta para a mesma tela só se a ficha ainda existir; senão volta para a abertura. Fluxo antigo (`?cliente=` e logo única) intacto quando a apresentação é iniciada por **Apresentação básica**.
- [ ] **Step 4: Run** `node tests/onboard/e2e.mjs` — Expected: partes 1 e 2 passam.
- [ ] **Step 5: Commit** `git add src/scripts/onboard.ts src/pages/onboard.astro src/styles/onboard.css tests/onboard/e2e.mjs && git commit -m "Onboard: apresentação montada a partir da ficha do cliente"`

### Task 8: Ficha-resumo em PDF e JPG

**Files:**
- Create: `src/scripts/onboard-resumo.ts`
- Modify: `src/lib/onboard-regras.ts` (`montarResumo`), `tests/onboard/regras.test.ts`, `src/pages/onboard.astro` (`#resumo`), `src/styles/onboard-clientes.css` (impressão), `package.json`

**Interfaces:**
- Consumes: `Ficha`, `equipe` (Task 5), eventos de download (Task 6), `POST resumo` (Task 3).
- Produces: `montarResumo(f, ctx)` → `{ titulo, empresa:{nome,cnpj?,regime}, reuniao:string, comQuemFalo:{assunto,pessoa,departamento}[], nosso:string[], seu:string[], envieAte:string, direito:string[], golpes:string[], combinados:string[], proximoAcompanhamento?:string }` com as mesmas regras de exibição das telas; `baixarPdf(ficha)` e `baixarJpg(ficha)` em `onboard-resumo.ts`.

- [ ] **Step 1: Write the failing tests** (em `regras.test.ts`): ficha MEI sem funcionários → `comQuemFalo` sem DP e `nosso`/`seu` sem linhas de folha; ficha mínima → campos opcionais ausentes viram `undefined` ou lista vazia, nunca a string `"undefined"`; blocos `aprovado:false` sem `rascunho` ficam fora; `montarResumo` nunca devolve HTML (só texto).
- [ ] **Step 2: Run** `node --test tests/onboard/regras.test.ts` — Expected: falha nos casos novos.
- [ ] **Step 3: Implement** `montarResumo`; `#resumo` é um `<article>` de 794×1123 px montado com `textContent` a partir do modelo (layout da spec seção 3.6, sem `border-left` grosso); `@page { size: A4; margin: 0 }` e `@media print` escondendo tudo menos `#resumo`. PDF: classe `imprimindo-resumo` + `window.print()`. JPG: `npm install html-to-image` e `toJpeg(#resumo, { pixelRatio: 2, quality: 0.92, backgroundColor: "#fff" })` depois de `await document.fonts.ready`, importado dinamicamente só no clique; nome do arquivo `ficha-<nome-sem-acento>-<AAAA-MM-DD>.jpg`. Cada download chama `POST resumo`.
- [ ] **Step 4: Run** `node --test tests/onboard/regras.test.ts && npm run build` — Expected: passa. Conferir o JPG gerado pelo navegador: ~1588×2246 px, acentos corretos.
- [ ] **Step 5: Commit** `git add src package.json package-lock.json tests/onboard && git commit -m "Onboard: ficha-resumo A4 em PDF e JPG"`

### Task 9: Regressão e fechamento

**Files:**
- Modify: `tests/onboard/e2e.mjs` (terceira parte), `tests/onboard/regras.test.ts` (igualdade das listas PHP × TS)

- [ ] **Step 1: Write the failing tests**:
  - Lista de regimes/ramos/fundos/status do PHP (extraída por regex de `_onboard_clientes.php`) é igual à do TS.
  - E2E: ficha mínima não mostra "undefined" na capa, em "Com quem eu falo" nem na ficha-resumo; API derrubada no meio (servidor de teste encerrado) → abertura mostra o aviso e **Apresentação básica** inicia as 8 telas; cliente anonimizado some da lista e não tem botão Apresentar; baixar JPG cria registro no histórico.
- [ ] **Step 2: Run** `.ferramentas/php82/php.exe tests/onboard/dados.php && .ferramentas/php82/php.exe tests/onboard/api.php && node --test tests/onboard && node tests/onboard/e2e.mjs` — Expected: falha só nos casos novos.
- [ ] **Step 3: Implement** o que faltar para passar (esperado: pequenos ajustes de aviso/estado vazio).
- [ ] **Step 4: Run** a bateria acima **e** as suítes existentes (`tests/calendario/regras.php`, `pedidos.php`, `api.php`, `previa.php`) e `npm run build` — Expected: tudo `OK`, nada do calendário alterado.
- [ ] **Step 5: Commit** `git add tests/onboard && git commit -m "Onboard: testes de regressão da ficha do cliente"`
- [ ] **Step 6: Entrega** (sem publicar): salvar prints da abertura, da lista, da ficha, de uma apresentação MEI e de uma Presumido, e o PDF/JPG de exemplo em `G:\Meu Drive\onboard\`; mandar ao Hiago com a lista do que depende dele (acesso FTP da conta "hiago", perguntas de direito reais, texto dos honorários, aprovação do Márcio) e perguntar se pode publicar.

---

## Self-review (feita ao escrever)

- **Cobertura da spec:** lista/ficha/histórico (T2, T3, T6) · apresentação pela ficha, `blocosOff`, `?rascunho` e `aprovado` (T4, T5, T7) · telas de educação e "Isso não é com a contabilidade" (T5) · ficha-resumo PDF/JPG (T8) · LGPD: inativar/anonimizar/histórico/mínimo (T2, T3) · modo antigo e `?cliente=` (T6, T7, T9) · TV 4K e PC fraco (Constraints, T5) · logo por cliente (T3, T6) · Etapas 0 e 3 explicitamente fora.
- **Decisão deste plano:** a ficha fica numa coluna JSON (`clientes.dados`) em vez de tabelas separadas de contatos/atendimento/reuniões; o histórico e os estados são tabelas próprias. Motivo: nada nesta etapa busca por contato ou por departamento; separar custa migração sem ganho. Se a Etapa 3 precisar consultar por esses campos, migrar então.
- **Pendências que não travam a construção:** lista final de `ONBOARD_USUARIOS` (hoje Marina e Hiago), lista real de perguntas de direito, texto de honorários, aprovação do Márcio. Cada uma é só troca de conteúdo em `onboard-blocos.ts` ou na constante PHP.

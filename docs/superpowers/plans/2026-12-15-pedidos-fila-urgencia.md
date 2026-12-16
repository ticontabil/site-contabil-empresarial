# Fila, urgência, cards "Para fazer" e limpeza dos anexos nos Pedidos ao Marketing — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Quem pediu uma OS vê quantos pedidos tem na frente e pode pedir urgência com justificativa; o Hiago vê a fila numerada com nomes, aprova ou não a urgência, trabalha pelos cards "Para fazer" ao lado do mês, e os anexos de OS encerradas são apagados depois de 30 dias.

**Architecture:** Uma função no servidor (`osFila`) calcula a ordem da fila; a página pública mostra só "na sua frente" e o calendário mostra a posição de cada OS. A urgência é um estado próprio do pedido (`urgencia`), decidido pelo Hiago numa ação nova de `osAcao`.

**Tech Stack:** PHP 8.2 + SQLite (PDO), JS sem framework em `public/pedidos.php` e `public/api/_calendario/app.html`, testes PHP em `tests/calendario/`, ponta a ponta com Playwright (`os-e2e.mjs` no scratchpad).

**Spec:** `docs/superpowers/specs/2026-12-15-pedidos-fila-urgencia-design.md`

## Global Constraints

- Quem pediu nunca recebe nome, setor ou descrição de outros pedidos: só o número `frente`.
- Urgência só muda a fila quando o Hiago aceita (`prioridade = 'alta'`). Só o papel `master` decide; `equipe` recebe 403.
- Justificativa obrigatória, até 500 caracteres (`calTexto(..., 500, 'A justificativa')`); vazia → 422 "Escreva por que é urgente."
- Pedir urgência: uma vez por OS (`urgencia !== ''` → 409), só com a OS em `nova`, `aguardando` ou `producao`/`revisao`.
- Ordem da fila: 1) `prioridade = 'alta'`; 2) já começou (`producao`, `revisao`) antes de `nova`; 3) prazo mais próximo (`prazo_interno`, senão `prazo`; vazio vai para o fim); 4) `criado_em` crescente, empate por `id` crescente. Fila = estados `nova`, `producao`, `revisao`, sem `apagado`. `aguardando` fica fora.
- Textos fixos: "Na sua frente: N pedidos" (1 → "Na sua frente: 1 pedido"); N = 0 e `nova` → "Seu pedido é o próximo da fila"; N = 0 e começou → "Seu pedido está sendo feito agora"; "Urgência pedida · o Hiago vai avaliar"; "Entrou como urgente"; "Segue na fila normal"; selo "Pediu urgência"; botões "Aceitar urgência" e "Manter na fila normal".
- "✓ Produzido" = ação `entregar` existente, enviada só depois de 6 s sem "Desfazer" (constante `OS_DESFAZER_MS = 6000` no app).
- Limpeza: `OS_ANEXOS_DIAS = 30`; roda no máximo 1x a cada 24 h (marcador `<osArqPasta()>/.limpeza`, pelo mtime).
- Repo público: nada de dados reais em testes; sem faixa lateral colorida em cartões (usar selo ou ponto).

## Review Focus

1. Pedir urgência duas vezes (clique duplo, aba duplicada) → segunda vez 409, nada muda.
2. Hiago decide uma urgência que já foi decidida ou que não foi pedida → 409.
3. OS em "Aguardando resposta" → página não mostra "na sua frente" (`frente` = null) e ela não conta para ninguém.
4. Justificativa com HTML/script → aparece como texto no calendário e na página (só `textContent`/`h()`).
5. Demanda interna (criada pelo Hiago) entra na conta de quem pediu, mas a página nunca expõe dados dela.
6. Clicar "Desfazer" depois de "✓ Produzido" → nada vai ao servidor e ninguém é avisado; fechar a aba antes dos 6 s também não entrega (é o comportamento esperado: avisar no texto do toast).
7. Arquivo de anexo que já sumiu do disco na hora da limpeza → limpeza segue sem erro e apaga a linha.

---

### Task 1: Colunas e cálculo da fila

**Files:**
- Modify: `public/api/_calendario.php` (em `calBanco`, depois do `CREATE TABLE pedidos`)
- Modify: `public/api/_pedidos.php`
- Test: `tests/calendario/pedidos.php`

**Interfaces:**
- Produces: colunas `pedidos.urgencia TEXT NOT NULL DEFAULT ''` e `pedidos.urgencia_motivo TEXT NOT NULL DEFAULT ''` (via `PRAGMA table_info(pedidos)` + `ALTER TABLE`, como em `posts`).
- Produces: `osFila(PDO $db): array` → `[id => frente]` (int, 0 = primeiro) para toda OS na fila.
- Produces: `osListar` devolve `posicao` (int 1-based, ou `null` fora da fila) em cada item.
- Produces: `osPublico` devolve `frente` (int ou `null`), `urgencia` (string) — nunca `urgencia_motivo` de outros.

- [ ] **Step 1: Testes que falham** (bloco novo "fila" em `tests/calendario/pedidos.php`, banco `calBanco(':memory:')` próprio):

```php
$f = calBanco(':memory:');
$a = osCriar($f, null, pedido(['prazo' => '']), 'f1');               // nova, sem prazo
$b = osCriar($f, null, pedido(['prazo' => '2026-12-20']), 'f2');     // nova, prazo
$c = osCriar($f, 'master', pedido(['responsavel' => 'equipe', 'prazo_interno' => '2026-12-30']), ''); // interna, começou
$d = osCriar($f, null, pedido(['prazo' => '']), 'f3');               // nova, sem prazo, mais nova que $a
$fila = osFila($f);
ok(array_keys($fila) === [$c['id'], $b['id'], $a['id'], $d['id']], 'fila: começou > prazo > chegada');
ok($fila[$a['id']] === 2 && $fila[$c['id']] === 0, 'frente conta quem vem antes');
osAcao($f, 'master', $d['id'], 1, 'aceitar', ['responsavel' => 'equipe', 'prioridade' => 'alta']);
ok(array_key_first(osFila($f)) === $d['id'], 'urgente vai para o começo');
osAcao($f, 'master', $b['id'], 1, 'pedir_info', ['recado' => 'Qual tamanho?']);
ok(!isset(osFila($f)[$b['id']]) && osPublico($f, osPorToken($f, $b['token']))['frente'] === null, 'aguardando fica fora da fila');
ok(osPublico($f, osPorToken($f, $a['token']))['frente'] === 2, 'página recebe só o número');
ok(!preg_match('/"posicao"|"fila"/', json_encode(osPublico($f, osPorToken($f, $a['token'])))), 'página não recebe a fila, só o número');
ok(array_column(osListar($f, 'master'), 'posicao', 'id')[$a['id']] === 3, 'calendário recebe a posição 1-based');
```

- [ ] **Step 2: Rodar e ver falhar** — `.ferramentas/php82/php.exe tests/calendario/pedidos.php` → FALHOU / "Call to undefined function osFila".
- [ ] **Step 3: Implementar** a migração em `calBanco` e `osFila` em `_pedidos.php` (uma consulta das OS da fila + `usort` com a ordem dos Global Constraints); `osListar` e `osPublico` usam `osFila` (chamar uma vez por requisição).
- [ ] **Step 4: Rodar e ver passar** — mesmo comando → `OK (N verificacoes)`; `tests/calendario/api.php` e `regras.php` continuam OK.
- Sem commit aqui: o commit sai junto na publicação (Task 5), registrar no ledger.

### Task 2: Regras da urgência e avisos

**Files:**
- Modify: `public/api/_pedidos.php`
- Test: `tests/calendario/pedidos.php`

**Interfaces:**
- Consumes: colunas da Task 1.
- Produces: `osValidar` aceita `urgente` (bool) + `urgencia_motivo` só para pedido do site → grava `urgencia = 'pedida'`.
- Produces: `osPedirUrgencia(PDO $db, string $token, string $motivo): array` (OS atualizada; evento `urgencia_pedida` com `motivo`).
- Produces: `osAcao(..., 'urgencia', ['decisao' => 'aceitar'|'negar'])` — exige `urgencia === 'pedida'` (senão 409); aceitar → `urgencia='aceita'`, `prioridade='alta'`; negar → `urgencia='negada'`.
- Produces: `osMensagem(null, 'urgencia', $p)` e `osMensagem(null, 'criou', $p)` com urgência → destino `master`, título `'Pediu urgência · OS ' . numero`, corpo = justificativa cortada em 130.
- Produces: `osMensagemQuemPediu('urgencia', $p)` → `'Seu pedido entrou como urgente · OS N'` ou `'Seu pedido segue na fila normal · OS N'`.

- [ ] **Step 1: Testes que falham:**

```php
$u = osCriar($f, null, pedido(['urgente' => true, 'urgencia_motivo' => 'Evento amanhã']), 'u1');
ok($u['urgencia'] === 'pedida' && $u['prioridade'] === 'normal', 'urgência no formulário não sobe sozinha');
erro(fn() => osCriar($f, null, pedido(['urgente' => true, 'urgencia_motivo' => ' ']), 'u1'), 422, 'urgência sem justificativa');
$v = osCriar($f, null, pedido(), 'u2');
ok(osPedirUrgencia($f, $v['token'], 'Cliente pediu para hoje')['urgencia'] === 'pedida', 'pede urgência pelo link');
erro(fn() => osPedirUrgencia($f, $v['token'], 'De novo'), 409, 'só uma vez');
erro(fn() => osPedirUrgencia($f, $v['token'], str_repeat('a', 501)), 422, 'justificativa longa');
erro(fn() => osAcao($f, 'equipe', $v['id'], 1, 'urgencia', ['decisao' => 'aceitar']), 403, 'Yasmin não decide');
$va = osAcao($f, 'master', $v['id'], 1, 'urgencia', ['decisao' => 'aceitar']);
ok($va['urgencia'] === 'aceita' && $va['prioridade'] === 'alta' && array_key_first(osFila($f)) === $v['id'], 'aceita sobe na fila');
erro(fn() => osAcao($f, 'master', $v['id'], 2, 'urgencia', ['decisao' => 'negar']), 409, 'não decide duas vezes');
$un = osAcao($f, 'master', $u['id'], 1, 'urgencia', ['decisao' => 'negar']);
ok($un['urgencia'] === 'negada' && $un['prioridade'] === 'normal', 'negada segue normal');
ok(osMensagem(null, 'urgencia', $v)['destino'] === 'master' && str_starts_with(osMensagem(null, 'criou', $u)['msg']['titulo'], 'Pediu urgência'), 'Hiago é avisado');
ok(str_starts_with(osMensagemQuemPediu('urgencia', $va)['msg']['titulo'], 'Seu pedido entrou como urgente') && str_starts_with(osMensagemQuemPediu('urgencia', $un)['msg']['titulo'], 'Seu pedido segue na fila normal'), 'quem pediu é avisado da decisão');
$e = osCriar($f, null, pedido(), 'u3'); osAcao($f, 'master', $e['id'], 1, 'recusar', ['recado' => 'Fora do escopo']);
erro(fn() => osPedirUrgencia($f, $e['token'], 'Por favor'), 409, 'recusada não pede urgência');
```

- [ ] **Step 2: Rodar e ver falhar** — `.ferramentas/php82/php.exe tests/calendario/pedidos.php` → FALHOU.
- [ ] **Step 3: Implementar** as funções acima. Na `osPublico`, `linha` ganha "Você pediu urgência", "Entrou como urgente" / "Segue na fila normal" pelos eventos `urgencia_pedida` e `urgencia`.
- [ ] **Step 4: Rodar e ver passar** — `OK`.

### Task 3: Rotas das APIs

**Files:**
- Modify: `public/api/pedidos.php` (ação `urgencia`, POST, campos `os` e `motivo`)
- Modify: `public/api/calendario.php` (nada novo além de `os_acao` com `passo: 'urgencia'`; o aviso a quem pediu já passa por `osMensagemQuemPediu`)
- Test: `tests/calendario/api.php`

**Interfaces:**
- Consumes: `osPedirUrgencia`, `osMensagem(null,'urgencia',…)`.
- Produces: `POST /api/pedidos.php?acao=urgencia` → `{ok:true, pedido: osPublico}`; erros no formato `{ok:false, erro}` com 404/409/422.

- [ ] **Step 1: Testes HTTP que falham:** pedido criado pelo `enviar` → `urgencia` 200 com `pedido.urgencia === 'pedida'`; repetir → 409; token inválido → 404; `ver` traz `frente` inteiro; `os_acao` com `passo: 'urgencia', decisao: 'aceitar'` (cookie do Hiago) → 200 e `ver` mostra `urgencia === 'aceita'`.
- [ ] **Step 2: Ver falhar** — `.ferramentas/php82/php.exe tests/calendario/api.php`.
- [ ] **Step 3: Implementar** o `case 'urgencia'` (incluir na lista de ações aceitas) com `pushDepoisDeResponder($db, osMensagem(null, 'urgencia', $p))`.
- [ ] **Step 4: Ver passar.**

### Task 4: Página `/pedidos`

**Files:**
- Modify: `public/pedidos.php`
- Test: `os-e2e.mjs` (scratchpad)

**Interfaces:**
- Consumes: `pedido.frente`, `pedido.urgencia`, `pedido.estado` de `ver`; ação `urgencia`.

- [ ] **Step 1: Casos e2e que falham:** formulário tem "É urgente?"; marcado sem justificativa não envia; com justificativa, a página do pedido mostra "Urgência pedida · o Hiago vai avaliar" e não mostra o botão "Pedir urgência"; outro pedido mostra "Na sua frente: N pedido(s)" com N igual ao da API; botão "Pedir urgência" → justificativa → status pedido; OS aguardando não mostra o quadro da fila; no celular (390 px) o quadro cabe.
- [ ] **Step 2: Ver falhar** — `node os-e2e.mjs`.
- [ ] **Step 3: Implementar** o quadro da fila (mesmo estilo de `.previsao`), o botão/campo de urgência e o status, com os textos dos Global Constraints.
- [ ] **Step 4: Ver passar.**

### Task 5: Calendário do Hiago

**Files:**
- Modify: `public/api/_calendario/app.html`
- Test: `os-e2e.mjs`, `cal-pacote.mjs`, `cal-e2e.mjs`, `cal-cel.mjs`

**Interfaces:**
- Consumes: `posicao`, `urgencia`, `urgencia_motivo` em `os_listar`; `os_acao` passo `urgencia`.

- [ ] **Step 1: Casos e2e que falham:** para o master, a aba Pedidos mostra a seção "Fila" com as OS abertas numeradas "1º", "2º"… na ordem de `posicao` e com nome · setor; seções Aguardando/Entregues/Recusados continuam; a Yasmin vê as seções dela como antes; OS com urgência pedida tem selo "Pediu urgência" e conta no número da aba; na OS, quadro "Pediu urgência: …" com "Aceitar urgência" → selo "Urgente" e vai para 1º; "Manter na fila normal" some o quadro.
- [ ] **Step 2: Ver falhar.**
- [ ] **Step 3: Implementar** em `desenharPedidos` (master: seção "Fila" ordenada por `posicao`, número na linha), `linhaOS` (selo), `conteudoOS` (quadro e botões, chama `os_acao` com `passo: 'urgencia'`), `osContagem` (soma `urgencia === 'pedida'`).
- [ ] **Step 4: Ver passar** — todas as suítes: `pedidos`, `api`, `regras`, `previa` (PHP) e `os-e2e`, `cal-pacote`, `cal-e2e`, `cal-cel`, `cal-cel-int` (Playwright); `public/painel-config.php` ausente no fim.
- [ ] **Step 5: Seguir para as Tasks 6 e 7.**

### Task 6: Cards "Para fazer" no painel do mês

**Files:**
- Modify: `public/api/_calendario/app.html` (`lateralDia`, `desenharCalendario`, CSS do painel)
- Test: `os-e2e.mjs`, `cal-cel.mjs`

**Interfaces:**
- Consumes: `S.os.itens` com `posicao` (Task 1), `prioridade`, `prazo_interno`/`prazo`, `responsavel`, `estado`; `os_acao` passo `entregar` (já existe).
- Produces: `paraFazer(): Array` (OS com `estado` em `producao`/`revisao` e `responsavel === "master"`, ordenadas por `posicao`); `cartaoFazer(o): Element`; `produzido(o)`.

- [ ] **Step 1: Casos e2e que falham** (master, OS iniciada com "Eu mesmo" + uma da Yasmin + uma nova): o painel "Agendado" tem a seção "Para fazer" só com a OS do Hiago; uma OS urgente aparece antes de uma com prazo mais próximo; prazo de ontem mostra "Atrasado", de hoje "Hoje"; mudar o dia no painel mantém a seção; "✓ Produzido" → link opcional → card some e toast "OS N entregue · Desfazer"; "Desfazer" dentro de 6 s → card volta e `os_listar` ainda mostra `producao`; sem desfazer → após 6 s a OS fica `entregue`; sem OS → "Nada com você agora"; celular 390 px: seção abaixo da grade e cabe na largura.
- [ ] **Step 2: Ver falhar** — `node os-e2e.mjs`.
- [ ] **Step 3: Implementar** a seção dentro de `lateralDia` (depois da lista do dia, antes das ações) e, no celular, um bloco igual abaixo da grade (o `.lateral` some em telas pequenas). Selo do prazo comparando com `iso(new Date())`. O envio de `entregar` fica num `setTimeout(OS_DESFAZER_MS)` guardado em `S.os.pendentes[id]`; o 25 s de recarga não redesenha enquanto houver pendente.
- [ ] **Step 4: Ver passar** — `node os-e2e.mjs` e `node cal-cel.mjs`.

### Task 7: Limpeza dos anexos

**Files:**
- Modify: `public/api/_calendario.php` (colunas `encerrado_em`, `anexos_apagados_em`)
- Modify: `public/api/_pedidos.php`, `public/api/calendario.php`, `public/api/_calendario/app.html`
- Test: `tests/calendario/pedidos.php`, `tests/calendario/api.php`, `os-e2e.mjs`

**Interfaces:**
- Produces: `osAcao` grava `encerrado_em = time()` ao ir para `entregue`/`recusada` e `0` em `reabrir`.
- Produces: `osApagarAnexos(PDO $db, int $pedidoId): int` (apaga arquivos do disco e linhas de `pedidos_arquivos`, grava `anexos_apagados_em`, evento `anexos_apagados`; devolve quantos).
- Produces: `osLimparAnexos(PDO $db, int $agora): int` (todas as OS encerradas há ≥ `OS_ANEXOS_DIAS` dias com anexos; devolve quantas OS limpou).
- Produces: `osAcao(..., 'apagar_anexos', [])` só `master`, só `entregue`/`recusada` (senão 409).
- Produces: em `calendario.php` `os_listar`, chamar `osLimparAnexos` se o marcador `.limpeza` tiver mais de 24 h (e tocar o marcador).

- [ ] **Step 1: Testes que falham** (`pedidos.php`, com pasta de teste `CALENDARIO_TESTE` e arquivo falso criado à mão em `osArqPasta()`):

```php
$x = osCriar($f, null, pedido(), 'l1'); /* + 1 anexo gravado direto em pedidos_arquivos e no disco */
osAcao($f, 'master', $x['id'], 1, 'aceitar', ['responsavel' => 'master']);
osAcao($f, 'master', $x['id'], 2, 'entregar', ['entrega' => 'https://drive.google.com/x']);
ok(osLimparAnexos($f, time()) === 0, 'antes de 30 dias não apaga');
ok(osLimparAnexos($f, time() + 30 * 86400) === 1 && !is_file($arquivo), 'depois de 30 dias apaga o arquivo');
ok(osPedido($f, $x['id'])['arquivos'] === [] && osPedido($f, $x['id'])['anexos_apagados_em'] > 0, 'OS mostra que os anexos foram apagados');
erro(fn() => osAcao($f, 'master', $aberta['id'], 2, 'apagar_anexos', []), 409, 'OS aberta não apaga anexos');
erro(fn() => osAcao($f, 'equipe', $x['id'], 3, 'apagar_anexos', []), 403, 'só o Hiago apaga');
/* reabrir zera encerrado_em: OS reaberta não é limpa mesmo com o relógio 40 dias depois */
/* anexo cujo arquivo sumiu do disco: limpeza não dá erro e apaga a linha */
```

- [ ] **Step 2: Ver falhar** — `.ferramentas/php82/php.exe tests/calendario/pedidos.php`.
- [ ] **Step 3: Implementar** as funções e a ação. No app: na OS encerrada com anexos, botão "Apagar anexos agora" (confirmação "Apagar os anexos desta OS? Não dá para desfazer."); com `anexos_apagados_em`, linha "Anexos apagados em dd/mm" no lugar das miniaturas.
- [ ] **Step 4: Ver passar** — PHP + HTTP (`os_acao` `apagar_anexos` 200 e download do anexo depois → 404) + `node os-e2e.mjs`.

### Fechamento

- [ ] Rodar todas as suítes de novo (PHP: `pedidos`, `api`, `regras`, `previa`; Playwright: `os-e2e`, `cal-pacote`, `cal-e2e`, `cal-cel`, `cal-cel-int`); `public/painel-config.php` ausente.
- [ ] **Prévias** em `materiais/pedidos-os/` → `G:\Meu Drive\pedidos-os` → enviar ao Hiago. **Commit e publicação só com "Pode publicar".**

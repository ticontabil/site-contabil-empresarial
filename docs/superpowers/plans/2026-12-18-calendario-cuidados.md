# Cuidados do dia e botões das redes no /calendario — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Card "Cuidado do dia" (só Yasmin) e três botões de rede (todos) numa faixa abaixo do topo do calendário.

**Architecture:** Lógica pura (lista, rodízio, quem vê, clique da rede) entre marcadores `/*CUIDADOS-INICIO*/ … /*CUIDADOS-FIM*/` em `app.html`, testada em node extraindo o bloco. A faixa é desenhada por `desenharCuidados()`, chamada de `desenharTopo()`.

**Tech Stack:** JS sem framework em `public/api/_calendario/app.html`; teste `tests/calendario/cuidados.mjs` (node); testes PHP existentes continuam.

**Spec:** `docs/superpowers/specs/2026-12-18-calendario-cuidados-design.md`

## Global Constraints

- Só `app.html` muda no produto; sem servidor, banco ou dado privado.
- Card só para `papel() === "equipe"`; botões das redes para os dois.
- Sem faixa lateral colorida (usar ponto/barra no topo); peso de fonte ≤ 700; sem barra de rolagem (CSS global já esconde).
- "Entendi" guarda a data de hoje em `localStorage` chave `cal-cuidado-ok`.

## Review Focus

1. Virada do mês/ano: o rodízio não pula nem repete em dias seguidos (teste com 31/12 → 01/01).
2. `localStorage` indisponível: o card continua aparecendo, sem erro.
3. Clicar na rede única ligada volta a mostrar todas.
4. Hiago não vê o card, mas vê os botões.
5. Celular estreito: a faixa não passa da largura da tela.

### Task 1: Lógica pura + teste

**Files:** Modify `public/api/_calendario/app.html`; Create `tests/calendario/cuidados.mjs`

**Interfaces — Produces:** `CUIDADOS` (4 itens `{id, icone, titulo, texto}`), `cuidadoDoDia(iso: string): item`, `verCuidados(papel: string): boolean`, `redesAposClique(rede: object, r: string): object`.

- [ ] Escrever `cuidados.mjs`: extrai o bloco, avalia; afirma 4 dicas com texto ≤ 140 caracteres; dias consecutivos (inclusive 2026-12-31 → 2027-01-01) dão dicas diferentes e 4 dias seguidos cobrem as 4; `verCuidados("equipe")` true e `"master"` false; `redesAposClique({instagram:true,tiktok:true,linkedin:true},"tiktok")` → só tiktok; clicar de novo → todas; clicar em outra → só a outra.
- [ ] Rodar (`node tests/calendario/cuidados.mjs`): falha.
- [ ] Implementar o bloco em `app.html`; rodar: passa.

### Task 2: Faixa na tela

**Files:** Modify `public/api/_calendario/app.html` (HTML `<section id="cuidados">` entre `</header>` e `.barra`, CSS, `desenharCuidados()`).

- [ ] Card: ponto/ícone, título, texto, "Entendi", "Ver todas/Ver só a de hoje". Três botões com SVG das logos (`aria-pressed`, `aria-label`, `title`).
- [ ] Chamar `desenharCuidados()` no fim de `desenharTopo()`; botões escondidos quando `semFiltro`.
- [ ] Teste de estrutura em `cuidados.mjs`: marcadores, `id="cuidados"`, sem `border-left` no CSS novo, `font-weight` ≤ 700.
- [ ] Conferir no navegador (Yasmin e Hiago; desktop e celular) com o servidor local de `.ferramentas`.

### Task 3: Verificação e commit

- [ ] `.ferramentas/php82/php.exe tests/calendario/regras.php`, `pedidos.php`, `api.php`, `previa.php`, `node tests/calendario/cuidados.mjs`, `npm run build`: tudo OK.
- [ ] Commit só de `app.html`, `cuidados.mjs`, spec e plano, com a linha final de coautoria.

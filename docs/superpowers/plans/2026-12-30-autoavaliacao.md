# Autoavaliação: plano de construção

**Goal:** questionário por link pessoal e painel da gestora, rodando só no servidor local nesta fase.
**Architecture:** regras e banco em `_autoavaliacao.php`; API JSON em `autoavaliacao.php`; `public/autoavaliacao.php` entrega o painel ou o questionário.
**Tech Stack:** PHP 7.4+, SQLite, HTML/CSS/JS sem dependências.
**Spec:** docs/superpowers/specs/2026-12-30-autoavaliacao-design.md
**Execução:** direta, nesta sessão, com revisão no fim.

## Global Constraints
- PHP 7.4 (sem match, str_contains, union types). Nenhum nome real no git.
- Sem `AUTOAVALIACAO_TESTE` ou fora de 127.0.0.1/::1: tudo responde 403.
- POST exige `X-Requested-With: fetch` e JSON.
- Títulos até peso 700; sem barra de rolagem aparente; sem faixa lateral colorida.

## Review Focus
1. Resposta parcial: a gestora não lê rascunho; a ficha mostra respostas só depois do envio.
2. Dado privado no link do colaborador: a API do link nunca devolve anotações, notas da gestora ou outra pessoa.
3. Perguntas alteradas depois de alguém responder: recusado.
4. Envio duplicado ou depois do prazo: recusado, sem perder o que já foi enviado.
5. Texto com HTML, emoji e quebras de linha: guardado igual e mostrado como texto.

## Tarefas
- [x] 1. Regras e banco: `public/api/_autoavaliacao.php`, teste `tests/autoavaliacao/regras.php`.
      `aaPessoaSalvar(array): array`, `aaPessoas(): array`, `aaRodadaCriar(array): array`, `aaRodadaSalvar(int, array): array`,
      `aaRodada(int): array`, `aaIncluir(int, int): void`, `aaTirar(int): void`, `aaFicha(int): array`, `aaFichaSalvar(int, array): void`,
      `aaCombinadoSalvar(array): array`, `aaCombinadoExcluir(int): void`, `aaReabrir(int): void`,
      `aaAbrir(string): array`, `aaResponder(string, array, bool): array`, `aaLiberado(): bool`.
- [x] 2. API e entrega das páginas: `public/api/autoavaliacao.php`, `public/autoavaliacao.php`, `tests/autoavaliacao/{roteador,api}.php`.
- [x] 3. Questionário: `public/api/_autoavaliacao/responder.html`.
- [x] 4. Painel: `public/api/_autoavaliacao/painel.html`.
- [x] 5. Importar equipe local: `scripts/autoavaliacao-equipe.php` (lê cargos.csv, grava só no banco local).
- [x] 6. Percurso completo no navegador, celular e computador, e revisão.

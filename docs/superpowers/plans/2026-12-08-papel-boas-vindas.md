# Papel de boas-vindas (integração) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Na /integracao, uma central (janela) onde a Tathiana escolhe a mensagem e imprime o papel de boas-vindas em A4 deitado, na arte do Hiago.

**Architecture:** O papel é HTML + SVG montado no navegador. Título e traço viram caminhos SVG gerados uma vez a partir da arte .ai e da Freestyle Script (a fonte não vai para o site). A central é um `<dialog>` fora do `#inicio`, aberto pela abertura e pelo menu da logo. Na impressão, `html.imprimindo-papel` esconde tudo menos o `#papel`.

**Tech Stack:** Astro 7, TypeScript sem framework, CSS, Montserrat Variable. Testes: `node --test` nos textos e Playwright (pasta de scripts do reanimate) para a tela e o PDF.

**Spec:** `docs/superpowers/specs/2026-12-08-papel-boas-vindas-design.md`

## Global Constraints

- A4 deitado, `@page { size: A4 landscape; margin: 0 }` (já existe em `src/styles/apresentacao.css`).
- Medidas da arte em pt, com a folha de 841.89 × 595.28 pt.
  - Título: origem (157.76, 334.43), tamanho 121.01.
  - Frase: Montserrat 700, 9.31pt, entrelinha 11.1pt, centrada em x 421, topo 414pt.
  - Logo: largura 135.5pt, 20pt abaixo da frase.
  - "Com carinho" (400) e "equipe da contábil empresarial" (700): 12.04pt, x 47.5, topo 530pt.
  - Data: 12.04pt, alinhada à direita a 40.8pt da borda, topo 544.2pt.
  - Cor de tudo: #1d1d1b.
- Data no formato "08 de Dezembro": dia com 2 dígitos, mês com inicial maiúscula, sem ano.
- Texto próprio com até 400 caracteres. Nome e textos ficam só no localStorage; nada pessoal no git, porque o repositório é público.
- A arquivo de fonte Freestyle Script não vai para o repositório.
- Peso máximo das letras: 700.

## Review Focus

- **Texto próprio vazio:** usar a frase 1 em vez de imprimir um papel sem mensagem.
- **Texto próprio longo (400 caracteres, umas 6 linhas):** a logo desce e não pode encostar na assinatura nem sair da folha.
- **Teclado com a central aberta, na abertura e durante a apresentação:** digitar, usar as setas ou dar espaço não pode passar tela nem iniciar a apresentação.
- **Frase 4 com "bem-vindo":** "cercada" vira "cercado" e "bem-vinda" vira "bem-vindo".
- **Imprimir pelo menu da logo depois que o `#inicio` foi removido:** a central precisa funcionar do mesmo jeito.

---

### Task 1: Textos do papel (lógica pura)

**Files:**
- Modify: `src/data/integracao.ts` (novo `export const papel`)
- Create: `src/scripts/apresentacao/papel-texto.ts`
- Test: `scripts/papel-texto.test.ts`

**Interfaces:**
- Produces:
  - `papel.frases: ((t: "a" | "o") => string)[]` (4 itens).
  - `dataPapel(d: Date): string`.
  - `mensagemPapel(escolha: number | "minha", propria: string, t: "a" | "o"): string`.
  - `CHAVE_PAPEL = "contabil-integracao-papel"`.
  - `lerEscolha(): { escolha: number | "minha"; propria: string }` e `salvarEscolha(...)`.

- [ ] Teste: `dataPapel(new Date(2026, 11, 8)) === "08 de Dezembro"`.
- [ ] Teste: `dataPapel(new Date(2027, 0, 3)) === "03 de Janeiro"`.
- [ ] Teste: `mensagemPapel(3, "", "o")` contém "cercado" e "bem-vindo".
- [ ] Teste: `mensagemPapel(3, "", "a")` contém "cercada" e "bem-vinda".
- [ ] Teste: `mensagemPapel("minha", "  ", "a")` é igual à frase 1.
- [ ] Teste: `mensagemPapel("minha", "x".repeat(500), "a").length === 400`.
- [ ] Rodar `node --test scripts/papel-texto.test.ts` e ver falhar. Implementar. Rodar de novo e ver passar. Commit.

### Task 2: Traços SVG do título e do pincel

**Files:**
- Create: `src/data/papel-tracos.ts`, com `export const tracoVindo, tracoVinda, tracoPincel: string` (atributo `d` em pt da folha).

- [ ] Gerar com o script do scratchpad (`extrai.py`: PyMuPDF para o traço, fontTools para o título). Conferir que o build passa. Commit.

### Task 3: Papel + central + impressão

**Files:**
- Create: `src/components/integracao/PapelBoasVindas.astro`: `#papel`, uma folha com svg (`[data-papel-titulo="a"|"o"]`), `[data-papel-frase]`, logo, assinatura e `[data-papel-data]`.
- Create: `src/components/integracao/CentralPapel.astro`: `<dialog id="papel-central">` com 4 rádios de frase + "Escrever a minha" (textarea, maxlength 400), uma prévia (clone escalado do papel) e os botões Imprimir e Fechar.
- Create: `src/scripts/apresentacao/papel.ts`: abrir/fechar, preencher o papel, `window.abrirPapel()`, imprimir (põe a classe `imprimindo-papel` e chama `print()`; tira a classe no `afterprint`).
- Modify:
  - `src/pages/integracao.astro`: os dois componentes, o botão "Papel de boas-vindas" no `#inicio` e a opção no `#marca-menu`.
  - `src/scripts/apresentacao/inicio.ts`: o listener de teclado de captura ignora eventos de dentro de `#papel-central`.
  - `src/styles/integracao.css`: estilos e `@media print`.
- A central usa o tratamento salvo (`lerPessoa` e o rádio atual da abertura).
- `keydown` dentro do dialog faz `stopPropagation` (assim o deck não anda).

- [ ] Build. No Playwright: abrir a central, escolher a frase 4 com "bem-vinda", digitar com as setas sem passar tela, gerar o PDF (1 página A4 deitada) e conferir o print contra a prévia aprovada. Commit.

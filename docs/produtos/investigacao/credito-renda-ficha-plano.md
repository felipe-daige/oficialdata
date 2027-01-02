---
title: Plano de Crédito e Renda na ficha
status: em andamento
owner: Felipe
---

# Crédito e Renda Implementation Plan

> **For agentic workers:** duas sessões do Codex em paralelo, uma por trilha, cada uma na própria worktree. Claude revisa, roda os testes e junta.

**Goal:** trocar a aba Crédito e Renda pela tela, pelas gavetas e pelos atalhos aprovados.

**Architecture:** o servidor entrega `leitura.credito` pronto (Trilha A). A tela vira o módulo `estudio-ficha-credito.js`, com estilo próprio (Trilha B). O contrato da especificação é a única ligação entre as trilhas.

**Tech Stack:** Laravel, Pest, JavaScript sem framework, Playwright.

**Spec:** [credito-renda-ficha.md](credito-renda-ficha.md)

## Global Constraints

As seções Regras e Contrato da especificação valem para todas as tarefas. Nenhuma consulta paga, nenhum acesso à produção, nenhuma migration.

## Review Focus

- Credor "BCO MODELO S/A" e processo "Banco Modelo S.A.": batem. "Banco" sozinho ou "Banco Modelo Leasing": não batem.
- Negativação sem data, sem valor ou com mais de cinco anos: a gaveta abre sem conta errada.
- Campo de aluguel vazio, zero, "1.800,50" ou colado com "R$": nunca NaN nem conclusão positiva falsa.
- Base fora do ar: aparece Sem Resposta, não Não Consta, e o teste diz Falta Conferir.
- Nome de credor com aspas ou HTML: aparece como texto.

## Trilha A: servidor

### Task A1: credor igual ao do processo

**Files:** Create `app/Support/MesmoCredor.php`; Test `tests/Unit/MesmoCredorTest.php`

**Produces:** `MesmoCredor::chave(?string $nome): ?string` e `MesmoCredor::igual(?string $a, ?string $b): bool`.

- [ ] Teste: `igual('BCO MODELO S/A', 'Banco Modelo S.A.')` e `igual('Telefônica Brasil LTDA', 'TELEFONICA BRASIL')` verdadeiros; `igual('Banco Modelo', 'Banco Modelo Leasing')`, `igual('Banco', 'BANCO')`, `igual(null, null)` falsos.
- [ ] `chave`: sem acento, maiúscula, sem pontuação; `BCO` vira `BANCO`; remove no fim `SA`, `LTDA`, `ME`, `EPP`, `EIRELI`; `null` quando sobra uma palavra genérica só (`BANCO`, `LOJA`, `LOJAS`, `FINANCEIRA`) ou menos de 4 letras.

### Task A2: contrato de crédito

**Files:** Modify `app/Services/Investigacao/LeituraDaFicha.php` (`credito` e quem a chama); Test `tests/Feature/Investigacao/LeituraDaFichaTest.php`

- [ ] Testes com os valores do contrato: zona em 300, 301, 500 e 501; escala desconhecida dá `zona` null; `sai_em`; base que falhou com `estado` falha; base restrita ausente; item com `processos` 1 só quando a pessoa é ré.
- [ ] Os cortes vêm da mesma configuração de `ParecerLocacao`, sem repetir 300 e 500.

### Task A3: recorte `contra`

**Files:** Modify `app/Services/Investigacao/ProcessosDaPessoa.php` (`pagina`), `app/Http/Controllers/Dashboard/EstudioController.php` (validação das duas rotas); Test `tests/Unit/ProcessosDaPessoaTest.php`

- [ ] `pagina(..., ['contra' => 'BCO MODELO S/A'])` devolve só os processos cujo `contra` é igual por `MesmoCredor`; contagens seguem o recorte; `itens[].processos` e a lista dão o mesmo número com `lado` re.

## Trilha B: tela

### Task B1: módulo e tela

**Files:** Create `public/js/estudio-ficha-credito.js`, `public/css/estudio-ficha-credito.css`; Modify `public/js/estudio-ficha-risco.js` (sai o crédito, exporta os auxiliares), `public/js/estudio-perfil.js`, `public/css/estudio-ficha-risco.css` (sai o estilo morto), `resources/views/autenticado/investigacao/estudio.blade.php`; Test `tests/Browser/estudio-ficha-credito.mjs`

**Produces:** `export const fichaCredito = { credito }`, no mesmo formato `{ html, ligar }` das outras telas.

- [ ] Teste de navegador com o contrato: marcador dentro da zona certa, três cores, teste de aluguel digitado, linhas, atalhos, estado não consultado, PF e PJ, sem sobra lateral nas quatro larguras e nos dois temas.

### Task B2: gavetas

**Files:** os mesmos da B1

- [ ] Negativação com Anterior e Próxima por botão; botão azul conforme `processos`, abrindo `processoGaveta.abrirLista` com `recorte: { lado: "re", contra: credor }`; `voltar` retorna à negativação.
- [ ] Teste, Score por Base e Achar um Fiador conforme a especificação. Nenhum pedido de consulta sai ao abrir ou escolher.

### Task B3: testes que já existem

- [ ] Ajustar `tests/Browser/estudio-ficha-por-dentro.mjs` e `tests/Browser/estudio-credito-completo.mjs` só no que o desenho mudou.

## Junção

- [ ] Trazer a Trilha B para `claude/credito-renda`, rodar os testes das duas, conferir claro e escuro em desktop e celular, atualizar o README do produto e o backlog, abrir um PR.

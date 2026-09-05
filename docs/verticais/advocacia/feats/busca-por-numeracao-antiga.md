---
status: concluido
atualizado: 2026-08-02
owner: Felipe
tags: [verticais, advocacia, feats, busca-por-numeracao-antiga]
---

# Busca por numeração antiga (`outros_numeros`)

> **Status:** F1–F5 entregues (F1–F4 em 2026-08-01, F5 em 2026-08-02) — **fechada**
> **Owner:** Felipe
> **Índice:** [`README.md`](README.md)

## Contexto

A fonte devolve `outros_numeros`: as numerações **alternativas** do mesmo feito — numeração física
antiga, numeração local do foro, e às vezes o número em outro tribunal.

Corpus (10/201 preenchidos):

```
0010693-40.1995.8.26.0286  ->  "286.01.1995.010693, 8880-1995, 0010693-40.1995.8.26.0286"
0041913-62.2006.8.26.0224  ->  "0041913-62.2006.8.26.0224, 224.01.2006.041913"
0024450-71.2025.8.26.0053  ->  "0001539-47.2022.8.16.0183"        ← TJPR (segmento 8.16)
1031317-93.2023.8.26.0001  ->  "0020915-02.2025.8.26.0000"        ← 2º grau
```

É **string única, separada por vírgula** — não é lista. E o próprio número CNJ do processo às vezes
vem repetido dentro dela.

## O problema real

Processo antigo (o corpus tem de 1995) vive na pasta do escritório pela **numeração física**. O
advogado digita `286.01.1995.010693` na busca do acervo e **não acha nada** — o processo está lá,
com outro número. Hoje `listagemFiltrada()` casa apenas `numero_cnj` (por dígitos), `classe` e
`assunto`.

Custo de corrigir: zero. O dado já foi pago e chega na mesma resposta.

## Estado atual

**Correção de 2026-08-01:** a captura **já existe** — `ProcessosDeRelacaoSimples::chavesExtras()` já
lista `outros_numeros`, e **20 dos 50** processos em produção têm a chave em `processos.extras`. O
dado está lá e nada o consome.

- `ProcessosController::listagemFiltrada()` casa `numero_cnj` só por dígitos normalizados.
- Numeração local (`286.01.1995.010693`) normaliza para `286011995010693` — **15 dígitos**, não
  casa com `numero_cnj` (20 dígitos), então nem por acidente funciona hoje.

## Plano de fases

- [x] **F1 — capturar** `outros_numeros` em `processos.extras`. Já feito pela captura genérica.
- [x] **F2 — normalizar** para lista: `explode(',')`, trim, descartar vazio, duplicata e o próprio
      `numero_cnj` (vem repetido). Duas colunas, cada uma com um papel:
      `numeros_alternativos` (jsonb, exibição) e `numeros_busca` (text com os dígitos, para o LIKE).
- [x] **F3 — busca casa numeração alternativa.** `listagemFiltrada()` passa a considerar os números
      alternativos, tanto no formato cru quanto normalizado por dígitos.
- [x] **F4 — exibir no detalhe.** Linha "Também consta como" no cabeçalho — é o que faz o advogado
      reconhecer que o processo da pasta antiga é este.
- [x] **F5 — número de OUTRO tribunal.** `Processo::numerosAlternativosDetalhados()` marca a
      numeração cujo segmento `J.TR` difere do processo e a exibe com a **sigla** do tribunal
      (`TribunalCnj::sigla`), na tela e no PDF. Número **sem os 20 dígitos** do padrão CNJ (a
      numeração local antiga, que é a maioria) fica sem marca: tribunal inobservável não vira
      afirmação. Não persiste coluna nova — é derivação do que já está em `numeros_alternativos`.

## Testes

Em `tests/Feature/Monitoramento/VinculosENumerosTest.php`.

- [x] `outros_numeros` do corpus real vira lista limpa, sem o próprio número e sem entrada vazia.
- [x] Buscar `286.01.1995.010693` acha o processo `0010693-40.1995.8.26.0286`.
- [x] Processo sem `outros_numeros` não quebra e não inventa lista.
- [x] Numeração de outro tribunal é marcada com a sigla; numeração local antiga (sem os 20
      dígitos do CNJ) e numeração do mesmo tribunal **não** são marcadas.
- [x] O detalhe mostra a sigla do outro tribunal ao lado do número.
- [x] Buscar por numeração alternativa **com e sem** máscara devolve o mesmo resultado (3 grafias).
- [x] Busca textual continua não devolvendo o acervo inteiro (regressão do `LIKE '%%'`).
- [x] Processo sem `outros_numeros` não some da busca textual e abre o detalhe sem o bloco.

## Decisões já tomadas

- **É string, não lista.** O parser tem que assumir CSV numa string. Tratar como array porque "devia
  ser" é como se perde dado silenciosamente.
- **O próprio número vem repetido** e precisa ser descartado, senão a lista de "também conhecido
  como" mostra o número que já está no título.

## Decisões em aberto

- Coluna própria com índice GIN versus `extras` + busca em jsonb. Se o acervo crescer, a busca por
  numeração alternativa precisa de índice; medir antes.

## Log de progresso

- 2026-08-01 — doc aberto a partir da auditoria do corpus.
- 2026-08-02 — **F5 entregue.** `Processo::numerosAlternativosDetalhados()` compara o segmento
  `J.TR` com o do processo e nomeia o tribunal por `TribunalCnj::sigla`. Sem coluna nova: é
  derivação do que já está gravado. Número fora do padrão CNJ fica sem marca — tribunal
  inobservável não vira afirmação.
- 2026-08-01 — **F1–F4 entregues.** Colunas `numeros_alternativos` (jsonb, exibição) e
  `numeros_busca` (text, dígitos para o LIKE); busca do acervo passa a casar numeração antiga;
  cabeçalho do processo mostra "Também consta como". Backfill: **20 de 50** processos do acervo
  ganharam numeração alternativa.

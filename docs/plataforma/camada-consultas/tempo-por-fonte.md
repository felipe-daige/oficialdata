---
status: concluido
atualizado: 2026-10-08
owner: Felipe
tags: [plataforma, camada-consultas, admin, observabilidade]
---

# Tempo por fonte

> **Tela:** `/app/admin/fontes/tempos` (Admin → Fontes → Tempo por fonte) · **Trilha:** `/app/admin/consultas`
> **Origem:** pedido do Felipe em 2026-09-25, depois de "quanto demora a visualização de matrícula?"
> só ter resposta reconstruindo datas de lote à mão — com UM caso bom de amostra.

## O que é medido

Duas esperas diferentes, e as duas aparecem na tela:

| Medida | De onde vem | O que responde |
|---|---|---|
| **Chamada à origem** | `fonte_chamadas` (nova), uma linha por chamada externa | quanto a tela de processamento espera |
| **Entrega de duas etapas** | `certidao_pedidos` (`solicitado_em → concluido_em`) e `pesquisa_previa_pedidos` (`enfileirado_em → respondido_em`) | do pedido aceito ao documento na mão |

A chamada é gravada no `ProviderObservado` — o ponto por onde passa TODA chamada a provedor, o
mesmo que alimenta o ledger de custo e o breaker. Entra inclusive a que estoura em exceção
(`status = excecao`), com o tempo que levou até estourar: medir só as que responderam mostraria a
origem mais rápida do que ela é. O contexto (lote, origem, fonte da família) é lido do
`RegistroCustoProvedor`, que o job já marca e limpa — custo e tempo falam do mesmo lote.

A entrega **existe para trás**: as datas dos pedidos sempre foram gravadas. A chamada começa a
valer em **2026-09-25**; não há como reconstruir o passado.

## Regras da tela

- **Mediana antes da média.** Um timeout de 9 min puxa a média de uma fonte de 2 min para o dobro;
  a mediana é o "normalmente leva X". p95 é o caso lento que ainda acontece.
- **Falha fica fora da mediana.** `retry`, `fatal` e `excecao` contam na coluna Falhas, com o tempo
  médio que custaram. `nao_aplicavel` (guarda de teste, não chamou nada) não entra em lugar nenhum.
- **Chamada fora do catálogo** (`matric/lista`, `info-conta`, probe) agrupa pelo slug e aparece
  marcada — também é espera, e a leitura de saldo que levou 5 min no lote #773 era uma delas.
- Períodos fixos: 7, 30, 90 dias (padrão 30).

## Na trilha de consultas

- **Cabeçalho do lote:** "levou X", de `consulta_lotes.created_at` a `processado_em`. Vale para o
  histórico. Lote aberto não mostra (medir até "agora" mudaria a cada recarga). Em fonte de duas
  etapas o lote fecha no protocolo — a entrega do documento está na tela de tempos.
- **Linha da fonte:** soma de `fonte_chamadas` do par (lote, fonte), pela MESMA regra do custo:
  num lote de vários alvos a linha fica sem número em vez de ratear.

## Limites conhecidos

- Hit do dedup intra-lote não passa pelo provider e não gera linha (replay não é medição).
- Fonte de espera curta que só **enfileira** (pesquisa prévia) grava a chamada em milissegundos; a
  espera real dela está na tabela de entrega.

## Histórico de visualização de matrícula — 08/10/2026

Leitura dos cinco pedidos `registradores_matricula` em estado `baixada` na produção:
lotes 355 (378 s), 774 (79 s), 789 (110 s), 810 (123 s) e 901 (127 s).
Mediana 123 s; média 163,4 s; mínimo 79 s; máximo 378 s. O intervalo é
`solicitado_em → concluido_em`: protocolo aceito até entrega pelo sistema, incluindo conferência
e arquivamento; não mede o instante exato de disponibilização pelo cartório nem a chamada inicial.
A referência anterior de 48 minutos para o lote 355 não corresponde aos timestamps atuais:
`2026-08-22 01:19:39 → 01:25:57` UTC, ou 6 min 18 s.

## Log

- **2026-10-08** — Histórico real de visualizações conferido no banco: cinco entregas, mediana
  2 min 3 s; corrigida a referência de 48 minutos do lote 355 pelos timestamps atuais.

- **2026-09-25** — Entregue: `fonte_chamadas` (criada em produção no mesmo dia, dentro da migration
  do ledger), `RegistroTempoChamada`, `TemposFontesService`, tela e tempos na trilha.

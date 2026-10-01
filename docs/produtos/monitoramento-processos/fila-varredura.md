---
status: concluido
atualizado: 2026-10-01
owner: Felipe
tags: [produtos, monitoramento-processos, fila, varredura]
---

# Fila da varredura de processos — redesenho de 2026-10-01

> Decisão do Felipe em 2026-10-01, a partir do [estudo de cobertura e fila](estudo-cobertura-e-fila.md#a-fila).
> Prioridade por PLANO ficou de fora: os dados não mostram disputa, e quem perde com a ordem é
> quem tem prazo correndo.

## Problema (medido)

- `monitoramento:varrer-processos` roda **síncrono e sequencial dentro do scheduler**, teto de 200
  por tick: 4.800/dia, e um TRT lento (18 s por ficha) segura o e-SAJ inteiro atrás dele.
- Toda `proxima_varredura_em` cai às 06:00 UTC (03:00 SP): o dia vence num tick só, e o último da
  fila espera `vencidos / 200` horas.
- A saída vai para `/dev/null`: não há como saber vazão nem atraso.

## Desenho

1. **Despachante.** O comando só seleciona os vencidos (teto 2.000), agrupa por ORIGEM
   (`provider` + tribunal) e despacha `VarrerLoteMonitoradoJob` na fila `monitoramento`, até 20
   grupos de varredura (`Processo::chaveDeVarredura`) por job — o agrupamento por parte segue
   inteiro dentro do job.
2. **Cobrança dentro do job**, imediatamente antes da consulta (a mesma `cobrarProcesso`). A reserva
   de 15 min não sobreviveria à espera na fila; quem impede o despacho duplo é a marca de despacho
   por processo no cache (`monitoramento:despachado:{id}`, 3 h), apagada no fim do job — e no
   `failed()`, para o processo voltar no tick seguinte.
3. **Uma origem por vez** (`WithoutOverlapping` pela chave da origem); origens diferentes em
   paralelo nos 3 workers. A fila `monitoramento` fica DEPOIS de `default` nos workers: consulta
   clicada pelo cliente passa na frente da varredura de fundo.
4. **Vencimento espalhado:** 03:00 SP + deslocamento estável por `id` numa janela de 3 h
   (`Processo::momentoDaVarredura`), em vez de todo mundo no mesmo minuto.
5. **Prioridade por urgência:** processo com prazo aberto (movimentação com `prazo_inicio_em` nos
   últimos 15 dias) sai primeiro; depois, o mais atrasado.
6. **Medidor:** cada rodada grava `vencidos, despachados, jobs, atraso p50/p95/máx` no log
   (`monitoramento.fila`) e em `Cache monitoramento:fila:ultima`; `Log::warning` quando o p95
   passa de 2 h. Cada job registra origem, processos, chamadas e duração.

## Fora desta entrega

- Orçamento de GB do proxy residencial na fila (TRT para antes de estourar a franquia) — backlog.
- Prazo aberto varrido todo dia sem gastar cota — item próprio da fila de construção.

## Estado

- [x] Spec (2026-10-01)
- [x] Vencimento espalhado
- [x] Prioridade por urgência
- [x] Despachante + job por origem
- [x] Medidor
- [x] Workers consumindo `monitoramento` em produção (recriados em 2026-10-01; smoke: job processado em 0,1 s; 28 agendamentos espalhados)

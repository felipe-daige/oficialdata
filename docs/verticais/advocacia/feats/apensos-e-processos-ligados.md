---
status: concluido
atualizado: 2026-08-03
owner: Felipe
tags: [verticais, advocacia, feats, apensos-e-processos-ligados]
---

# Apensos e processos ligados

> **Status:** F1–F6 entregues (F1–F5 em 2026-08-01, F6 em 2026-08-02) — **fechada**
> **Owner:** Felipe
> **Índice:** [`README.md`](README.md)

## Contexto

A resposta paga do e-SAJ traz **dois** campos de vínculo entre processos, e o OficialData descarta os
dois:

| campo | forma | preenchido no corpus |
|---|---|---|
| `apensos` | lista de objetos | 9/201 |
| `apensado` | string com UM número | 4/201 |

Shape real (fixtures pagas de 2026-07-31):

```json
"apensos": [
  {
    "numero": "1016759-92.2023.8.26.0009",
    "classe": "Procedimento Comum Cível",
    "apensamento": "15/03/2024",
    "motivo": "Conforme item 1 da r. decisão de fls. 63."
  }
]
```

```json
"apensado": "1016759-92.2023.8.26.0009"
```

**O vínculo é recíproco e o corpus prova**: `1001136-51.2024.8.26.0009` tem `1016759-92.2023.8.26.0009`
em `apensos`, e `1016759-92.2023.8.26.0009` tem `1001136-51.2024.8.26.0009` em `apensado`. As duas
pontas chegam pela mesma consulta — não há chamada extra para descobrir a relação.

## Por que isso importa (e é o item mais grave da auditoria)

Monitorar o principal e **não** o apenso é **cobertura falsa**. O advogado paga R$ 15/mês achando
que está coberto naquele feito; a decisão sai no apenso e o alerta nunca chega. O produto não erra
por omissão da fonte — a fonte contou, e nós jogamos fora.

Não é hipótese: apenso costuma ser exatamente onde a coisa acontece (cumprimento de sentença,
tutela cautelar antecedente, embargos). As três classes que aparecem no corpus são essas.

## Estado atual

**Correção de 2026-08-01:** a captura **já existe** — `ProcessosDeRelacaoSimples::chavesExtras()` já
lista `apensos` e `apensado`. Em produção: **7 processos com `apensos` e 5 com `apensado`** de 50.
Amostra real do acervo (execução da pena com 4 apensos, embargos apensados à execução fiscal):

```
0008040-08.2024.8.26.0041 → 4 apensos (Execução da Pena, "Soma de penas.")
0013931-30.2000.8.26.0565 → Embargos à Execução Fiscal + Embargos de Terceiro
1000336-85.2020.8.26.0357 → apensado a 1002285-81.2019.8.26.0357
```

- Dado presente em `processos.extras`, **não consumido por nada**.
- `processos` não tem tabela de relação processo↔processo.
- A tela `/app/processos/{id}` não mostra nada sobre vínculo.

## Plano de fases

- [x] **F1 — capturar.** Já feito pela captura genérica (`chavesExtras()`), sem custo externo.
- [x] **F2 — normalizar em tabela própria.** `processo_vinculos` (`processo_id`, `numero_cnj` do
      ligado, `tipo` = `apenso`|`apensado_a`, `classe`, `vinculado_em`, `motivo`,
      `processo_ligado_id` nullable) + model `ProcessoVinculo` + `VinculosProcesso::sincronizar()`.
      A coluna nullable é o que liga as duas pontas **quando o outro processo também está no
      acervo** — e continua servindo quando não está.
- [x] **F3 — bloco "Processos ligados"** (`_vinculos.blade.php`) no detalhe, com classe, data do
      apensamento e motivo. Ligado que está no acervo vira link; ligado de fora mostra o número e
      o estado.
- [x] **F4 — botão `Monitorar também`** no ligado não monitorado. Reusa o `data-monitorar` da
      listagem — um caminho de cobrança só: **R$ 15/mês incremental por apenso**.
- [x] **F5 — aviso de cobertura falsa** (`Processo::apensosDescobertos()`): processo monitorado
      com apenso **não** monitorado exibe faixa âmbar. É o oposto de vender silêncio — declara o
      buraco em vez de deixar o usuário descobrir na perda de prazo.
- [x] **F6 — apenso na linha do tempo.** O apensamento tem data própria (`apensamento`) e é fato
      processual: entra como evento do grupo `alteracao` via `LinhaDoTempoProcesso`. O bloco
      "Processos ligados" mostra o ESTADO; a trilha mostra o FATO, no dia em que os autos passaram
      a correr juntos. Vínculo **sem data não vira evento** — a ponta inversa (`apensado`) chega da
      fonte sem `apensamento`, e datá-la pela captura poria o fato no dia errado.

## Testes

`tests/Feature/Monitoramento/VinculosENumerosTest.php` — 20 testes / 62 asserções.

- [x] `apensos` e `apensado` do shape REAL viram vínculo, com classe, motivo e data.
- [x] Reciprocidade: gravar as duas pontas liga `processo_ligado_id` nos dois sentidos.
- [x] Ligado fora do acervo fica com `processo_ligado_id` nulo e não vira `Processo` fantasma.
- [x] Faixa de cobertura falsa só com o principal monitorado e o ligado não.
- [x] Revarredura não duplica vínculo; vínculo omitido pela fonte **não** é apagado.
- [x] Apensamento vira evento datado da trilha, no grupo `alteracao` e na contagem do chip.
- [x] Ponta inversa muda o título, não o grupo; apensamento **sem data** não entra na trilha.
- [x] Monitorar o apenso cria assinatura PRÓPRIA e entra na conta da carteira pelo unitário da
      faixa — não reusa a assinatura do principal. O teste também crava que o aviso de cobertura
      falsa **some na hora**, que foi onde apareceu o bug abaixo.

## Decisões já tomadas

- **Vínculo é dado, não inferência.** Só entra o que a fonte declarou. Não deduzir apensamento por
  proximidade de número, de partes ou de vara — erraria em silêncio.
- **Apenso é assinatura própria.** Um processo = uma linha = uma assinatura (regra já vigente em
  `processos`). Apenso monitorado "de graça junto" quebraria a unidade de cobrança e faria o
  produto vender vigilância que não precifica.

## Decisões em aberto

- Monitorar o principal deve **oferecer** o apenso no mesmo modal (com o preço somado), ou só
  depois, no detalhe? Oferecer no ato é honesto sobre a cobertura, mas mexe no fluxo de compra.
- Apenso de tribunal **não coberto** (o corpus tem número de TJPR em `outros_numeros`): mostrar como
  ligado e explicar que não dá para monitorar, ou omitir? Preferência atual: mostrar e explicar.

## Log de progresso

- 2026-08-03 — 🔴 **Bug encontrado ao fechar a cobertura de teste: monitorar o apenso não fechava o
  aviso.** `apensosDescobertos()` olha `ligado?->monitorado`, e o `ligado` só existe depois que
  `processo_ligado_id` é preenchido — o que só acontecia na PERSISTÊNCIA, após a varredura, que é
  assíncrona e nem dispara para processo que já tem histórico. Resultado: o usuário clicava
  "Monitorar também", pagava, e a faixa âmbar continuava dizendo "1 apenso está fora do
  monitoramento". `MonitorarProcessoService::ativar()` passou a chamar
  `VinculosProcesso::religarPendentes()` logo após salvar.

- 2026-08-01 — doc aberto a partir da auditoria do corpus.
- 2026-08-02 — **F6 entregue.** `LinhaDoTempoProcesso::apensamentos()` — o vínculo passou a ser
  lido também como fato datado. Achado: a ponta inversa (`apensado`) vem da fonte **sem data**, e
  como a trilha descarta evento sem data ela simplesmente não aparece lá — o bloco de vínculos
  segue mostrando o vínculo. Omitir é melhor que datar pelo dia da captura.
- 2026-08-01 — **F1–F5 entregues.** Tabela `processo_vinculos` (delta aplicado à mão em prod),
  religação das duas pontas, bloco no detalhe com aviso de cobertura falsa e botão de monitorar.
  Backfill do acervo existente: **21 vínculos** (16 `apenso` + 5 `apensado_a`), 4 já ligados a
  processo do acervo. 13 testes em `tests/Feature/Monitoramento/VinculosENumerosTest.php`.

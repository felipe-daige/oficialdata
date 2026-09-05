---
status: concluido
atualizado: 2026-08-01
owner: Felipe
tags: [verticais, advocacia, feats, calculo-judicial-no-processo]
---

# Cálculo judicial a partir do processo

> **Status:** F1–F5 entregues (2026-08-01)
> **Owner:** Felipe
> **Índice:** [`README.md`](README.md)

## Contexto

Dois produtos prontos que não se conhecem:

1. **`/app/atualizacao-judicial`** — atualização de débito judicial, concluída em 2026-07-28 (61
   testes / 154 asserções). SELIC, IPCA, IGP-M, juros, multa, honorários, export PDF e Excel.
   **Sem gate e sem débito de saldo** — IPEADATA e BCB são gratuitos.
   Spec: [`../../../produtos/calculos/atualizacao-judicial.md`](../../../produtos/calculos/atualizacao-judicial.md).
2. **`/app/processos/{id}`** — traz `valor_acao` (preenchido em **201/201** do corpus) e
   `distribuicao_em`.

O advogado que abre o processo e vê "R$ 71.661,45 — distribuído em 12/08/2025" quer saber quanto
**vale hoje**. Hoje ele sai do produto e faz na mão, ou vai a outro site.

`CalculoAtualizacao` já tem `numero_processo` (texto livre) e `cliente_id` — o vínculo com o
processo é possível sem model novo, exatamente como decidido no porte de 2026-07-28.

## Estado atual

**Entregue em 2026-08-01.** As duas telas passaram a se conhecer nos dois sentidos, sem model de
vínculo e sem cobrança nova.

## Plano de fases

- [x] **F1 — botão "Atualizar este valor"** no cabeçalho do processo. Leva a
      `/app/atualizacao-judicial/novo?processo={id}`, que semeia valor, data-base (= distribuição),
      número, cliente, partes e título. **Só o ID viaja na URL** — os valores são lidos do banco com
      escopo por `user_id`; aceitá-los por query deixaria qualquer link montado à mão abrir a
      calculadora com números plantados, que depois saem num PDF com a cara do escritório.
      O valor entra como LANÇAMENTO, não como `valor_causa_base_cents`: é sobre a lista de
      lançamentos que a memória é montada, e valor solto fora dela não apareceria no documento.
- [x] **F2 — prévia no próprio processo** (`PreviaValorDoProcesso`). Correção monetária pura, pelo
      IPCA, da distribuição até hoje — **sem juros, multa ou honorários**, porque o que a fonte
      publica é o valor da causa na distribuição, não o débito apurado. Regime `personalizado` com
      taxa 0 é o único que aceita juros zero; os demais embutem a mora da própria tese. Série fora
      do ar derruba só o card (`report()` + `null`), nunca a tela do processo.
- [x] **F3 — cálculos deste processo.** Casamento por dígitos via
      `regexp_replace(numero_processo, '\D', '', 'g') = numero_cnj`, escopado por `user_id`.
- [x] **F4 — caminho inverso.** O editor do cálculo aponta de volta para o processo do acervo.
      Exige os **20 dígitos** do padrão CNJ: número parcial casaria por prefixo com processo alheio
      ao caso e criaria link errado entre duas peças jurídicas.
- [x] **F5 — custo de processo.** `/app/custo-processo/novo?processo={id}` herda número e título.
      **Nenhum valor é semeado**: essa calculadora responde quanto o escritório GASTA, e o valor da
      causa não é insumo dela — semear item de custo a partir dela seria inventar despesa que
      ninguém declarou.

## Testes

`tests/Feature/Monitoramento/CalculoNoProcessoTest.php` — 11 testes / 40 asserções.

- [x] Botão leva ao formulário com valor, data-base, número, cliente e partes pré-preenchidos.
- [x] Processo de OUTRO usuário não preenche nada (o ID da URL não vaza acervo alheio).
- [x] Processo **sem** `valor_acao` abre o formulário sem lançamento semeado.
- [x] A prévia corrige só monetariamente e não persiste `CalculoAtualizacao` nenhum.
- [x] Sem `valor_acao` ou sem `distribuicao_em` a prévia não aparece.
- [x] "Cálculos deste processo" casa por dígitos, com e sem máscara.
- [x] Cálculo de OUTRO usuário nunca aparece (escopo por `user_id`).
- [x] Número parcial no cálculo não inventa vínculo com processo do acervo.
- [x] O custo de processo herda número e título, mas nunca o valor da causa.
- [x] Polo que a fonte não declarou fica vazio em vez de chutar a parte.

## Decisões já tomadas

- **Sem model de vínculo.** `numero_processo` (texto) + comparação por dígitos, respeitando a
  decisão do porte de 2026-07-28 (`processo_id` virou `cliente_id`; o número vive em coluna própria).
  Cálculo avulso, sem processo no acervo, continua funcionando.
- **Nada de gate nem cobrança.** As séries são públicas e cacheadas; transformar isso em item pago
  seria inventar custo que não existe.

## Decisões em aberto

- O `valor_acao` do e-SAJ é o **valor da causa na distribuição**, não o débito atualizado do
  processo. Precisa de rótulo explícito na prévia ("partindo do valor da causa em <data>"), senão o
  número vira compromisso que a fonte não sustenta.
- ~~Pré-preencher `parte_autora`/`parte_re` a partir dos polos~~ — **resolvido** por
  `App\Services\Monitoramento\PolosProcesso`: corta a cauda de advogados no primeiro `Advogad…` e
  classifica a abreviação (`reqte`/`exectdo`/`autor`…) em polo ativo/passivo. **Abreviação fora do
  vocabulário não vira parte**: preencher "parte ré" com o palpite errado num documento que vai ao
  cliente final é pior que campo vazio — vazio o advogado corrige, errado ele assina.

## Log de progresso

- 2026-08-01 — doc aberto a partir da auditoria do corpus.
- 2026-08-01 — **F1–F5 entregues.** `PreviaValorDoProcesso` (correção pura, IPCA) + `PolosProcesso`
  (parte sem advogado) + prefill do editor por `?processo=` + "Cálculos deste processo" + link
  inverso + gancho do custo de processo. Validado com dado real de produção: processo 120,
  R$ 121.599,00 distribuído em 23/05/2020 → **R$ 175.184,84** pelo IPCA até 06/2026.
  11 testes em `tests/Feature/Monitoramento/CalculoNoProcessoTest.php`.

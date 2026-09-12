---
status: concluido
atualizado: 2026-08-11
owner: OficialData
tags: [plataforma, camada-consultas, estorno-retry-fonte-faturada]
---

# Settlement do retry: re-falha faturada pelo provedor não estorna

**Status:** ✅ Concluído (2026-07-04) · **Branch:** `feat/emails-transacionais` (carona)

## Contexto

Investigação do lote #220 (2026-07-04): oito ciclos de débito e estorno do mesmo valor no mesmo dia.
O usuário reconsultava CND Federal (618, classe `retry`) + CRF FGTS (620, `erro_participante`);
tudo re-falhava → `FecharRetryService` estornava o valor cheio (zero-sucesso = líquido zero).

**Só que a InfoSimples fatura o 620** (`billable: true`, R$ 0,26/chamada — a Caixa RESPONDE,
recusando os dados do CNPJ; pro provedor é consulta entregue). A classe `retry` (605/615/618)
vem `billable: false`. Resultado: ~R$ 2,34 de custo real no dia com receita zero — retry
ilimitado de `erro_participante` era um ralo econômico.

Decisão do produto (Felipe): **"se for cobrado de mim, cobre do usuário"**.

## Decisão

No settlement do retry (`FecharRetryService::fechar`), re-falha `erro_participante` conta como
**entrega** (igual sucesso): o CNPJ recebeu uma resposta da fonte oficial (negativa) e o provedor
faturou. Estorno só quando NENHUMA fonte reconsultada do CNPJ foi entregue — i.e. todas
re-falharam com classe não faturada (`retry`/`fatal`/`interno`).

Isso espelha o fluxo original do lote, onde `ResultadoFonte::ehFalhaEstornavel()` já excluía
`erro_participante` do estorno. O retry era o único caminho que devolvia dinheiro de chamada
faturada.

- Envelope de cobrança é escalar por CNPJ (plano × desconto) → caso misto (retry re-falha +
  erro_participante re-falha) mantém a cobrança integral.
  > **Atualizado em 2026-08-11 (`1cc4a0d3`):** isso vale para o lote de **plano**. No lote **à la
  > carte** o envelope é um mapa `{fontes: {chave: valor}}` e cada fonte é liquidada sozinha — no
  > caso misto, o `retry` que re-falhou é estornado e o `erro_participante` continua cobrado. A
  > regra de QUEM é entregue (esta página) não mudou; mudou a granularidade de quanto se devolve.
  > Ver [`reconsulta-manual-por-fonte.md`](reconsulta-manual-por-fonte.md).
- Elegibilidade não mudou: `erro_participante` segue reconsultável ilimitado (o usuário pode
  ter corrigido o cadastro na fonte). Mudou só o settlement.
- Copy `dados_participante` (`config/consultas.php`) agora avisa: "essa resposta é faturada
  pela fonte, então a reconsulta é cobrada mesmo que a recusa se repita".

## Implementação

- [x] `FecharRetryService::fechar` — `$algumaSucesso` → `$algumaEntregue` (sucesso OU status
  `erro_participante` em `_fontes_erro`).
- [x] Docblocks `FecharRetryService` / `RetryConsultaService` + comentário `config/consultas.php`
  (a promessa "líquido zero" agora é restrita à classe `retry`).
- [x] Orientação do motivo `dados_participante` avisa da cobrança.
- [x] Testes: `RetryFontesFalhaTest` +2 (620 puro não estorna; misto 618+620 não estorna).
  Suíte do arquivo: 40 verdes / 114 assertions (container `oficialdata-app-test-1`).

## Referências

- Design original do retry: `docs/superpowers/specs/2026-06-24-reconsulta-fontes-falha-design.md`
- Auto-retry in-job + dedup: [`auto-retry-e-dedup-intra-lote.md`](auto-retry-e-dedup-intra-lote.md)
- Evidência billable: log `InfoSimples consulta` (`InfoSimplesProvider`) — `caixa/regularidade`
  620 `billable: true, price: 0.26` vs `receita-federal/pgfn` 615/618 `billable: false`.

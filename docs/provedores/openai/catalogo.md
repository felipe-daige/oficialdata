---
status: em-andamento
atualizado: 2026-09-27
owner: OficialData
tags: [provedor, openai, catalogo, preco]
---

# OpenAI — catálogo e preço

Serve para **precificar**. Contrato só em [`README.md`](README.md).

Preços **conferidos em 2026-09-27** em `developers.openai.com/api/docs/pricing` (US$ por 1 M tokens).
A lista de modelos veio de `GET /v1/models` com a nossa chave (138 modelos).

| Modelo | Standard in / out | Batch in / out | Bancada de análise (30 acórdãos STJ) |
|---|---|---|---|
| `gpt-5-nano` | 0,05 / 0,40 | 0,025 / 0,20 | 29/30 resultado · mérito 25/30 · verboso (856 tokens de saída) e teses demais |
| **`gpt-5.6-luna`** | **0,20 / 0,75** | **0,10 / 0,60** | **29/30 · mérito 29/30 · teses no nível do `gpt-5.4`** — escolhido para a indexação |
| `gpt-5.4-nano` | 0,20 / 1,25 | 0,10 / 0,625 | 21/30 — descartado |
| `gpt-5-mini` | 0,25 / 2,00 | 0,125 / 1,00 | 29/30 · mérito 30/30 · teses demais |
| `gpt-5.4-mini` | 0,75 / 4,50 | 0,375 / 2,25 | 30/30 · mérito 30/30 — candidato à etapa de seleção da pesquisa |
| `gpt-5.4` | 2,50 / 15,00 | 1,25 / 7,50 | 30/30 · referência da bancada |
| `gpt-5.5` | 5,00 / 30,00 | 2,50 / 15,00 | não testado |
| `gpt-4o-mini` | 0,15 / 0,60 | 0,075 / 0,30 | 28/30 · mérito 28/30 |
| `text-embedding-3-small` | 0,02 | — | escolhido (ver [medição](../../produtos/jurisprudencia/medicao-2026-09.md#embeddings)) |
| `text-embedding-3-large` | 0,13 | — | não escolhido |

Flex tem o mesmo preço do Batch nos modelos `gpt-5*`.

Comparação com outros provedores (preço oficial conferido na mesma data; **qualidade não medida**, sem
chave): [`../../produtos/jurisprudencia/medicao-2026-09.md#llm`](../../produtos/jurisprudencia/medicao-2026-09.md#llm).

---
status: pendente
atualizado: 2026-09-27
owner: OficialData
tags: [provedor, openai, catalogo, preco]
---

# OpenAI — catálogo e preço

Serve para **precificar**. Contrato só em [`README.md`](README.md).

⚠️ Preços **não conferidos no painel** — vêm da tabela pública conhecida até meados de 2026. Conferir
em `platform.openai.com` antes de rodar carga em massa e colar a página aqui.

| Produto | Uso na spec | Preço de referência | Medido |
|---|---|---|---|
| `text-embedding-3-small` | vetores de ementa e trecho | US$ 0,02 / 1 M tokens (Batch ~50% menos) | 933 132 tokens = US$ 0,019 (2026-09-26) |
| `text-embedding-3-large` | alternativa, não escolhida | US$ 0,13 / 1 M tokens | — |
| GPT (modelo pequeno) | análise da indexação + pesquisa | a conferir | — |

Projeção (ver [medição](../../produtos/jurisprudencia/medicao-2026-09.md)): 5 anos de STJ em
`-small` custam ~US$ 70 (só acórdãos) a ~US$ 180 (tudo), antes do desconto do Batch.

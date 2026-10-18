---
status: em-andamento
atualizado: 2026-10-14
owner: OficialData
tags: [provedor, openai, smoke, ledger]
---

# OpenAI — ledger de smokes (append-only)

Toda chamada paga de descoberta entra aqui. **Nunca reescrever linha** — medição nova entra no fim.

| Data | Produto | Alvo | Resultado | Custo | Conclusão |
|---|---|---|---|---|---|
| 2026-09-26 | `text-embedding-3-small`, 1024 d | 2 000 ementas de acórdãos cíveis do STJ (2025) + 5 casos de consulta | 200 OK, 933 132 tokens, 37 s | US$ 0,019 | Busca semântica funciona em português jurídico; ver qualidade em [medição](../../produtos/jurisprudencia/medicao-2026-09.md#embeddings) |
| 2026-09-27 | 7 modelos de chat (`gpt-5-nano`, `gpt-5.6-luna`, `gpt-5.4-nano`, `gpt-5-mini`, `gpt-5.4-mini`, `gpt-5.4`, `gpt-4o-mini`), saída JSON estrita | 30 acórdãos STJ 2025, 10 por `teor` (Negando, Não Conhecendo, Concedendo), 12 mil caracteres cada | 210 chamadas, 0 erro, ~3 000 tokens de entrada por acórdão | ~US$ 0,52 | `gpt-5.6-luna` iguala o `gpt-5.4` a 1/15 do custo; tabela em [catálogo](catalogo.md) |
| 2026-10-14 | `gpt-4o-mini-transcribe`, áudio OGG, idioma `pt` | 2 áudios do lead José, transcrição expressamente autorizada para envio à OpenAI | 2 × HTTP 200; 129.398 bytes; 775 tokens (593 entrada, sendo 521 áudio e 72 texto; 182 saída) | Valor monetário não apurado; consumo devolvido pela API registrado | Tokens/API e explicação das 100 ordinárias; confirmou foco em matrículas e consultas das partes. Mídia só em memória; texto privado em `assets-privados/comercial/propostas-historicas/jose-vitor/JOSE-VITOR__Jose-Audios-transcritos-2026-10-14.txt` |

---
status: pendente
atualizado: 2026-10-14
owner: OficialData
tags: [provedor, openai, llm, embeddings, jurisprudencia]
---

# OpenAI — contrato

> **Não é fonte de dado:** é o LLM (GPT) e os embeddings da [Jurisprudência com IA](../../produtos/jurisprudencia/README.md).
> Entra neste bucket porque é chamada paga e externa. Preço em [`catalogo.md`](catalogo.md); provas
> pagas em [`smokes.md`](smokes.md).

## Estado (2026-09-27)

- `OPENAI_API_KEY` no `.env` de produção desde 2026-09-26. **Não está ligada a nenhum `config/*.php`** —
  só os scripts da medição a usaram. Ligar em `config/services.php` (`openai.key`) na F2.
- 🔴 A chave foi colada numa conversa com agente. **Rotacionar no painel da OpenAI antes da F2.**

## Embeddings

- `POST https://api.openai.com/v1/embeddings`, `Authorization: Bearer <key>`.
- Corpo: `{"model": "text-embedding-3-small", "input": [<até 100 textos>], "dimensions": 1024}`.
- Resposta: `data[].embedding` (já normalizado — cosseno = produto interno) e `usage.total_tokens`.
- `dimensions` reduz o vetor no servidor; 1024 é o que a spec fixa (`halfvec(1024)`).
- Carga em massa: Batch API (desconto e sem limite de requisição síncrona) — contrato a levantar na F1.

## Chat (GPT)

A levantar na F2: modelo, formato de saída estruturada e Batch para a análise da indexação.

## Transcrição pontual autorizada — 14/10/2026

- Dois áudios da conversa comercial de José foram transcritos, após autorização explícita para envio à OpenAI, com `POST /v1/audio/transcriptions`, multipart (`file`, `model=gpt-4o-mini-transcribe`, `language=pt`, `response_format=json`). Ambas as respostas foram HTTP 200.
- Mídia obtida pela Evolution e enviada em memória, sem persistir o áudio; transcrição privada em `assets-privados/comercial/propostas-historicas/jose-vitor/JOSE-VITOR__Jose-Audios-transcritos-2026-10-14.txt`. Uso pontual, sem integração automática no inbox ou alteração da configuração da aplicação.

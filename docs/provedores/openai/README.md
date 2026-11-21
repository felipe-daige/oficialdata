---
status: em-andamento
atualizado: 2026-11-08
owner: OficialData
tags: [provedor, openai, llm, embeddings, jurisprudencia]
---

# OpenAI — contrato

> **Não é fonte de dado:** é o LLM (GPT) e os embeddings da [Jurisprudência com IA](../../produtos/jurisprudencia/README.md).
> Entra neste bucket porque é chamada paga e externa. Preço em [`catalogo.md`](catalogo.md); provas
> pagas em [`smokes.md`](smokes.md).

## Estado verificado (2026-11-08)

- [x] `config/services.php` liga `OPENAI_API_KEY` a `services.openai.key`, com base URL, timeout e tentativas. Configuração resolvida no container: chave presente e base oficial; nenhum valor secreto foi impresso.
- [x] `App\Services\Cartorio\LeituraMatricula` e `App\Services\Analista\AnalistaParecer` já usam `POST /v1/responses`. A afirmação anterior de ausência de integração estava desatualizada.
- O registro de 27/09 relata exposição da chave em conversa; a verificação de configuração não comprova sua rotação.

## Embeddings

- `POST https://api.openai.com/v1/embeddings`, `Authorization: Bearer <key>`.
- Corpo: `{"model": "text-embedding-3-small", "input": [<até 100 textos>], "dimensions": 1024}`.
- Resposta: `data[].embedding` (já normalizado — cosseno = produto interno) e `usage.total_tokens`.
- `dimensions` reduz o vetor no servidor; 1024 é o que a spec fixa (`halfvec(1024)`).
- Carga em massa: Batch API (desconto e sem limite de requisição síncrona) — contrato a levantar na F1.

## Chat (GPT)

`POST https://api.openai.com/v1/responses`, bearer token por `services.openai.key`. `AnalistaParecer` envia `model`, `instructions`, `input` e `text.format` com `type=json_schema`, `strict=true` e esquema fechado. Extrai `output[].content[]` do tipo `output_text` e contabiliza `usage.input_tokens`/`output_tokens`. Modelo resolvido do analista em 08/11: `gpt-6-luna`; não implica disponibilidade de qualquer outro modelo.

Ferramentas do assistente devem seguir o [contrato oficial de function calling](https://developers.openai.com/api/docs/guides/function-calling): esquema fechado e validação adicional no servidor; a aplicação autoriza e executa cada ação. Batch para indexação continua sem contrato levantado neste documento.

Log 08/11/2026 — Estado corrigido contra configuração em execução e consumidores existentes; revisão do contrato para piloto de assistente, sem chamada paga nesta verificação.

## Transcrição pontual autorizada — 14/10/2026

- Dois áudios da conversa comercial de José foram transcritos, após autorização explícita para envio à OpenAI, com `POST /v1/audio/transcriptions`, multipart (`file`, `model=gpt-4o-mini-transcribe`, `language=pt`, `response_format=json`). Ambas as respostas foram HTTP 200.
- Mídia obtida pela Evolution e enviada em memória, sem persistir o áudio; transcrição privada em `assets-privados/comercial/propostas-historicas/jose-vitor/JOSE-VITOR__Jose-Audios-transcritos-2026-10-14.txt`. Uso pontual, sem integração automática no inbox ou alteração da configuração da aplicação.

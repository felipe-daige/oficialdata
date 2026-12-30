---
status: em-andamento
atualizado: 2026-12-29
owner: Felipe
tags: [provedor, appconsultaai, contrato, veicular, credito]
---

# AppConsultaAi — contrato da API

> Catálogo e preços: [`catalogo.md`](catalogo.md). Ledger de chamadas pagas: [`smokes.md`](smokes.md).
> Código: `App\Services\Consultas\Providers\AppConsultaAiProvider`; config em `consultas.providers.appconsultaai`.

A chave `serasa` usa a [Sollos](../sollos/README.md#serasa-administrativa-29122026) desde 29/12/2026.
A integração AppConsultaAi continua atendendo fontes veiculares. O módulo `credito/serasa-premium-v3`
consta no catálogo histórico do fornecedor.

## Base e autenticação

- Base URL: `https://appconsultaai.com/api/v1` (`APPCONSULTAAI_BASE_URL`).
- Auth: header `Authorization: Bearer <token>`.
- 🔴 O token vive **somente** no `.env` (`APPCONSULTAAI_TOKEN`) — nunca em repo, doc ou log. Sem token o provider devolve `fatal`, `billable=false`, sem chamar a origem.

## Consulta

`POST {base}/{slug}` — o `slug` é o fim do caminho (`veicular/auto-recall`).

Corpo JSON: `{"documento": "...", "include_pdf": false}`.

Resposta: `{query_id, cost_cents, pdf_base64, data}`. Sucesso = HTTP 200 com `data` presente; `cost_cents` é o valor efetivamente cobrado (centavos). Em falha, conferir o extrato antes de concluir se houve débito.

**Buskar Cadastral (18/12/2026)** — O GET de acompanhamento também devolve HTTP 200 com `pending` minúsculo. O provider compara somente com `PENDING` e pode encerrar antes do resultado. Ver [teste real](smokes.md#2026-12-18--buskar-cadastral).
**202 (assíncrono):** o provider faz polling em `GET {base}/queries/{query_id}` até a conclusão (resolvido dentro do `AppConsultaAiProvider`, o chamador não vê o 202). Mapa de status do provider: 200+`data` = `sucesso` (billable); 408/429/5xx (e 202 sem conclusão no prazo) = `retry`; 400/422 = `erro_participante` (não billable); demais (401/403/404) = `fatal`.

## Gratuitos

- `GET /api/v1/modules` — catálogo vivo (snapshot em `assets-privados/appconsultaai/catalogo-modules-2026-11-16.json`) de módulos, sem custo.
- Header `X-Sandbox: true` — sandbox gratuito; usar para validar o formato antes de gastar.

## Config

`consultas.providers.appconsultaai`: `token`, `base_url`, `timeout`, `precos` (slug => centavos, a preencher), `consultas` (chave de fonte => slug, a preencher). Provider listado em `advocacia.provedores_pagos` e `api.provedores_pagos`.

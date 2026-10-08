---
status: em-andamento
atualizado: 2026-10-07
owner: Felipe
tags: [provedor, sollos, contrato, credito, protesto]
---

# Sollos Consultas — contrato da API

> **Catálogo e preços: [`catalogo.md`](catalogo.md).** Ledger de chamadas pagas: [`smokes.md`](smokes.md).
> Levantado em 2026-10-07 da documentação pública (`https://api.reference.sollosit.dev.br/`, Mintlify),
> **sem nenhuma chamada à API**. Tudo marcado "a confirmar" depende do passo 0 (§6).

Empresa do grupo Sollos IT (`sollosit.com.br`). Credenciais recebidas por WhatsApp em 2026-09-14:
**login por e-mail e senha da conta** (não há API key separada). Ficam no `.env`
(`SOLLOS_TOKEN`; `SOLLOS_EMAIL`/`SOLLOS_PASSWORD` só para o login alternativo) — nunca em repo, doc ou log. Conta **pós-paga**.

## 1. Base URL

`https://api.sollosconsultas.vanced.tec.br` — a que a Sollos entregou e a que todas as páginas de
endpoint da documentação usam. ⚠️ A página de introdução cita `https://api.sollosconsultas.com.br`;
não usar até a Sollos dizer que é o mesmo serviço.

## 2. Autenticação

`POST /auth/login` · `Content-Type: application/json`

```json
{ "email": "<conta>", "password": "<senha>" }
```

**Preferir o token fixo do painel (`SOLLOS_TOKEN`, prefixo `sk_`)**, gerado pelo Felipe em
2026-10-07: vai no mesmo header `x-access-token`, no lugar do JWT, e não expira (vale até ser apagado
no painel). Validado com `GET /consultas` → 200. O login abaixo fica como alternativa.

Resposta 200 do login: `{ "twoFactorRequired": false, "token": "<JWT>" }`. O token vai no header
**`x-access-token`** em toda chamada. Segundo a doc, **não expira** (revogação só pelo suporte) e,
para integração por API, `twoFactorRequired` sempre volta `false`. O fluxo de 2FA
(`POST /auth/confirm-2fa` com `userId` = tempToken e `token` = TOTP de 6 dígitos) existe para o
painel e não deve ser necessário aqui.

## 3. Consultas

| Endpoint | O quê | Cobra? |
|---|---|---|
| `GET /consultas` | consultas liberadas para a conta. **Na prática (2026-10-07) devolve mais que a doc:** `id`, `name`, `display_name`, `description`, `price`, `status`, `category_id`, **`parametros`** (nomes exatos do corpo: `cpf`, `cnpj`, `cpfCnpj`, `nome`, `telefone`, `referenceMonth`, `referenceYear`), **`produtos`** (produto de origem), `usado_hoje`, `usado_mes`, `limite_diario`, `limite_mensal`, `expira_em`, `horario_disponivel` | não |
| `POST /consultas/executar/{id}` | executa; corpo varia por consulta (ex.: `{"cpf": "12345678900"}`); campo obrigatório vazio → 400 | sim, se `success` |
| `GET /consultas/resultado/{consultaId}` | resultado de execução assíncrona; guardado por **1 hora** | não |

**Execução híbrida:** a requisição fica aberta até ~30 s. Terminou → **200** com
`{ "status": "completed", "query_execution": <id do log>, "data_execucao": "dd/mm/aaaa hh:mm:ss",
"resultados": { ... } }`. Passou → **202/504** com `{ "consultaId": "<hash>", "message": "..." }`
e o resultado sai em `GET /consultas/resultado/{consultaId}` (202 = pendente, repetir a cada 2 s até
15 vezes; 200 = pronto; 500 = o provedor falhou). Depois de 1 hora, só pelo log (§4).

⚠️ A doc não publica o formato de `resultados` de cada consulta (o exemplo é sempre o `kyc_pf`).
Os **campos de entrada** saem de `parametros` em `GET /consultas`. O formato da resposta do protesto, do SCR etc. **só se descobre
executando** — por isso o smoke de cada consulta vem antes de qualquer normalizer.

## 4. Logs, consumo e faturamento (todos sem custo)

| Endpoint | O quê |
|---|---|
| `GET /consultas/logs?days=15&page_size=25&cursor=` | histórico da conta: `id`, `query_name`, `status` (`success`/`failed`), `response_time_ms`, `executed_at`; paginação por `pagination.nextCursor` |
| `GET /consultas/logs/details/{query_execution}` | uma execução: `document` (entrada), `response` (o mesmo `resultados`), `status`, tempo |
| `GET /consultas/logs/user/{id}` | histórico por usuário da conta |
| `GET /consultas/consumo` | quantidades por dia, semana, mês, bimestre, ano — **sem valor** |
| `GET /consultas/faturamento?start_date=AAAA-MM-DD&end_date=AAAA-MM-DD` | "execuções e seus valores" no período (formato não documentado; até 31 dias) |

`logs/details` é o que permite **reconciliar sem pagar de novo**: execução que caiu no meio volta
pelo `query_execution`.

## 5. Códigos e cobrança

| HTTP | Significado |
|---|---|
| 200 | executada (`completed`) |
| 202 | aceita, pendente |
| 400 | parâmetro faltando ou inválido |
| 401 | token ausente, inválido ou revogado |
| 403 | sem permissão **ou limite diário/mensal da consulta atingido** |
| 404 | recurso inexistente |
| 500 | falha interna ou do provedor de origem |

Erro sempre como `{ "message": "..." }`.

**Cobrança (doc de consumo):** "apenas execuções com `status: success` são contabilizadas;
execuções que falharam no provedor (`failed`) não entram". ✅ **Medido em 2026-10-07:** nada consta
é `success` e **é cobrado**; erro 500 (`success: false`) **não é cobrado** e aparece em
`/faturamento` como `nao_cobradas.com_erro`.

**Envelope real** (difere da doc): `{ "status": "completed", "success": true|false, "id": <consulta>,
"name": "...", "data_execucao": "dd/mm/aaaa, hh:mm:ss", "query_execution": <log>, "resultados": {...} }`.
Erro de provedor volta **HTTP 500 com `status: completed` e `success: false`**, e `resultados =
{ "error": "...", "status": 500 }` — decidir pelo `success`, nunca pelo `status`.
`/consultas/faturamento` devolve `total`, `queries_realizadas`, `detalhes` por consulta e
`nao_cobradas`; o dia é contado em **UTC** (chamada das 21h de Brasília cai no dia seguinte).

## 6. A confirmar (ordem de trabalho)

1. ~~Passo 0~~ ✅ 2026-10-07: login OK (`twoFactorRequired: false`), `#` = `id`, 74 consultas,
   parâmetros e produto de origem por consulta — ver [`catalogo.md`](catalogo.md).
2. ~~Campos de entrada~~ ✅ vêm em `parametros`.
3. Formato de `resultados` por consulta — smoke pago, registrado em [`smokes.md`](smokes.md).
4. ~~"Nada consta" é cobrado?~~ ✅ sim (smoke de protestos, [`smokes.md`](smokes.md)).
5. Com a Sollos (suporte@sollosconsultas.com.br / diretoria@sollosit.com.br): origem real de cada
   item ("Provedor 01/02", "New", "Contingência"), permissão de revenda, finalidade exigida para
   bureau de crédito, DPA, limites por consulta e por segundo, se alguma consulta devolve
   comprovante/PDF, e a diferença entre as duas URLs (§1).

Sem SLA publicado. Atendimento comercial em horário comercial, seg–sex.

## 7. Fontes no ar (2026-10-07)

Gate `CONSULTAS_SOLLOS_ATIVO=true`, provider `App\Services\Consultas\Providers\SollosProvider`,
base `App\Services\Consultas\Fontes\FonteSollosBase`. `sollos` está em
`advocacia.provedores_pagos` — sem isso o custo viraria R$ 0,00 e o plano ao custo venderia abaixo
do que a Sollos cobra.

| Chave | Consulta Sollos | Custo | Preço Gratuito | O que entrega |
|---|---|---:|---:|---|
| `protestos` | #217 (`cpfCnpj`) | R$ 1,80 | R$ 4,90 | **COM a data de cada protesto**, valor, cartório (nome, endereço, telefone) |
| `protestos_resumo` | #39 (`cpf`) / #40 (`cnpj`) | R$ 0,28 | R$ 2,99 | quantidade, valor total e cartórios — **SEM datas** |

A diferença vendida é a data, e está no nome dos cards ("— com a data de cada protesto" ×
"— resumo, sem datas"). Nenhuma das duas informa o credor. `protestos` trocou de provedor mantendo a
chave (era Direct Data, R$ 3,50, marcada "fora" à mão em 06/10 e reaberta na troca). As duas exigem
o 1º depósito (`ExigeDeposito`).

**No relatório R1:** roda `protestos_resumo` sempre e `protestos` (com datas) só quando o resumo dá
positivo — nada consta é cobrado, então a de datas em todo alvo seria R$ 1,52 desperdiçado.

---
status: em-andamento
atualizado: 2026-09-09
owner: OficialData
tags: [api, testes, e2e, handoff, distribuicao]
---

# Handoff — primeiro teste e2e da API pública

> **Liberação em 2026-09-09:** conta 53 (usuário 574) também está liberada, com trial Corporativo até 09/10/2026 e R$ 20 iniciais. Nenhum token ou chamada paga criado nesta concessão; o quadro de 04/09 abaixo permanece histórico.

> **Atualização em 2026-09-09:** documentação e OpenAPI públicos respondem HTTP 200; `/v1/token` sem credencial responde 401. App, workers e RPA ativos; fonte pronta. Conta 1 sem bloqueio, token `Teste` (id 6) com escopo da pesquisa, saldo R$ 182,22 e preço de SP R$ 8,38 no momento da conferência. Ainda não há lotes por API: o próximo teste pago será feito pelo usuário no Postman.
>
> Coleção sem credenciais: `/root/oficialdata-postman/pesquisa-previa-bens.postman_collection.json`. Preencher token e documento, executar 01 → 02 → 03 → 04; só 03 cobra. Novo campo de espera: `intervalo_consulta_segundos`. 72 testes de contrato/autenticação/idempotência/catálogo passaram; renderização revalidada após revisão dos textos.
>
> Os valores abaixo são o registro histórico de 04/09, não o saldo ou preço atual. O orçamento autenticado é a referência para o próximo pedido.

## Estado medido em 2026-09-04

| Fato | Valor | Onde conferir |
|---|---|---|
| Conta liberada | **só a conta 1** (F. DEVECCHI DAIGE), em 2026-09-04 04:20:29 pelo user 562 | `accounts.api_liberada_em` |
| Demais contas | 18, todas `NULL` — tomam `403` sem cobrar | idem |
| Token de teste | id **6**, nome `Teste`, conta 1, os **três** escopos, **sem expiração**, nunca usado | `personal_access_tokens` |
| Token em campo | id **1**, conta **39** (Recupera Big Tech), 2 escopos — **dormente**: a conta não está liberada | idem |
| Chamadas pagas | **0** | `consulta_lotes.origem = 'api'` |
| Plano da conta 1 | Corporativo ativo, `api_tokens: true`, saldo R$ 175,64 | `account_subscriptions` |
| Caixa ONR | marco R$ 81,30 (31/08) — **desatualizado**: o pedido #11 gastou R$ 43,56 em 03/09. Real ≈ R$ 37,74 | `provedor_saldos`, `pesquisa_previa_pedidos` |
| Caixa InfoSimples | R$ 33,10 | `php artisan provedores:verificar-saldo` |

🔴 **O segundo token do roteiro não foi emitido.** O passo 10 (escopo errado → `403`) precisa de um
token com UM escopo só. O token id 1 é de OUTRA conta e não serve.

## O que testar, e por quê só uma

Três endpoints são integráveis (`EspecificacaoApi::integravel()`); as outras 20 specs são card. Os
três já geram rota — `route:list --path=v1` mostra 9 rotas.

| Slug | Provider | Custo | Dá para executar hoje? |
|---|---|---|---|
| `pesquisa-previa-bens` | `rpa_onr` (**nosso RPA**) | R$ 7,62 em SP | ✅ **Sim, é esta.** RPA `healthy`, pedido #11 respondido em 03/09 19:26 |
| `visualizacao-matricula` | `infosimples` | R$ 22,95 | ⚠️ Cabe nos R$ 33,10, mas deixa R$ 10 |
| `certidao-inteiro-teor` | `infosimples` | ~R$ 76,54 | ❌ Não cabe. Recarregar antes — é a única que exercita `EM_EMISSAO` |

O orçamento (`POST /v1/orcamento/{slug}`) **não cobra** e vale para os três: é ele que diz o preço
real da certidão sem gastar nada.

## Roteiro

Coleção do Postman pronta, com asserts por passo: **`/home/claude/oficialdata-api-e2e.postman_collection.json`**
(14 requests). Fora do repositório de propósito — carrega token em variável.

Ordem: `00 → 01 → 02 → 02b → 02c → 03 → 04` (nada disso gasta), depois `05` (o único que cobra),
`06`, `07` (idempotência, na mesma janela de 24 h), `08` (polling ~72 s), `09` (PDF). O `10` precisa
do token que falta; o `11` queima o balde de 60/min e fica por último.

Conferência que importa depois do `05`, e não é o status HTTP:

```bash
# um débito, não dois — e o valor tem que bater com o que o 02 orçou
sudo docker exec postgres psql -U postgres -d oficialdata -c \
 "select id, amount, balance_after, description from credit_transactions where user_id=1 order by id desc limit 5;"

sudo docker exec postgres psql -U postgres -d oficialdata -c \
 "select id, origem, status from consulta_lotes where origem='api' order by id desc limit 5;"

sudo tail -f /var/www/html/storage/logs/laravel.log | grep --line-buffered "API pública"
```

Critérios de parada, antes de gastar: `00` tem que dar `401` (se der `404`, o Host caiu na whitelist
do `RestringeHostApi` — use `https://oficialdata.com.br`, que também serve `/v1`); `02` deve informar disponibilidade e preço atuais de SP. No `08`, `billable: true` descreve a cobrança do pedido original; não é novo débito. Confira no saldo/extrato que o GET não debitou novamente.

⚠️ Mande `imovel_finalidade: 2`. O `3` afirma ao cartório que você é titular de direito real, e
desde 2026-09-03 **o valor atravessa de verdade** até o protocolo.

## Trabalho desta frente que está NO DISCO e NÃO COMMITADO

A árvore tem muita coisa não commitada de outras sessões. Desta frente, cinco arquivos:

- `app/Services/Api/EspecificacaoPesquisaPreviaBens.php` — parâmetro `finalidade` → `imovel_finalidade`
- `app/Services/Consultas/Fontes/Advocacia/PesquisaPreviaBensFonte.php` — `params()` emite `finalidade`, com `finalidadeDe()`
- `app/Services/Consultas/Providers/RpaOnrProvider.php` — passa `finalidade:` ao DTO
- `tests/Feature/Rpa/PesquisaPreviaFonteTest.php` — 3 testes novos
- `docs/plataforma/api/padrao-de-implementacao.md` — Fase 9 + entrada de Log

Já publicado nos workers (`queue:restart`) e conferido em produção: o `openapi.json` público
entrega `imovel_finalidade`.

**Duas falhas de teste são PRÉ-EXISTENTES e de dado do plano, não deste diff:**
`cndt deveria ser grátis no Corporativo` (a chave não está em `capabilities.fontes_inclusas` do
plano `enterprise`) e `Failed asserting that 7.62 is identical to 8.0` (o Corporativo está com
`margem_onr_pct: 0`, e o teste espera 5%). O plano foi editado em 2026-09-02. Decisão comercial:
ou o plano volta a ter margem/fonte, ou os dois testes passam a afirmar o novo desenho.

## Depois que o `05` fechar

1. `latencia_p95_s` começa a existir (mínimo de 20 amostras; abaixo disso volta `null` de propósito).
2. Fase B: liberar 1–2 clientes piloto na mesma tela. A conta 39 já tem token dormente esperando.
3. Fase 9 na ordem escrita: Redis (cache+locks+fila), fila `api` com worker próprio, balde por conta,
   sonda de fila, teto de FPM que caiba na RAM, healthcheck no `app`.

Relacionado: [`padrao-de-implementacao.md`](padrao-de-implementacao.md) §Fase 9 · `README.md`

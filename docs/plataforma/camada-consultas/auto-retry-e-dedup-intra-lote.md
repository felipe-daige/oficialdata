---
status: concluido
atualizado: 2026-08-11
owner: OficialData
tags: [plataforma, camada-consultas, auto-retry-e-dedup-intra-lote]
---

# Auto-retry de fontes transitórias + dedup de chamadas intra-lote

**Status:** ✅ implementado (2026-07-04) · **Origem:** investigação do lote #220 (2026-07-03)

## Contexto

O lote #220 (Compliance, 5 CNPJs) terminou com 6 falhas de fonte. Cruzando `_fontes_erro` com o
log `InfoSimples consulta`:

- 4 falhas classe `retry` (códigos 605/609 — fonte oficial instável): SINTEGRA em 3 CNPJs
  consecutivos, CND Federal em 2. **Evidência de que retry ajudaria:** o mesmo CNPJ de matriz
  (`08070566000100`, PGFN) deu `200` às 22:29 e `605` às 22:33 — instabilidade momentânea.
- 2 falhas `erro_participante` (620, cobradas) — fora do escopo de retry automático.

Gaps identificados no nosso lado:

1. `config('consultas.providers.infosimples.tries')` existia mas era **código morto** — nenhuma
   re-tentativa automática em falha transitória; a fonte ia direto pro `_fontes_erro` com
   `tentativas: 0` e o valor era estornado no fechamento.
2. Duas filiais da mesma matriz no mesmo lote disparavam a **mesma chamada** de CND Federal
   (a fonte normaliza pro CNPJ da matriz) — custo InfoSimples duplicado e, no lote 220, a 2ª
   chamada falhou onde a 1ª tinha sucedido.

## Decisão

### 1. Auto-retry per-alvo, ao fim do job (`ProcessarConsultaJob`)

Fontes que terminam com status `retry` (exceto `cadastro`) entram numa 2ª passada **no fim do
mesmo job**, após um cooldown configurável. Config em `consultas.retry.auto`:

- `max_tentativas` (ENV `CONSULTAS_AUTO_RETRY_TENTATIVAS`, default **1**)
- `cooldown_segundos` (ENV `CONSULTAS_AUTO_RETRY_COOLDOWN`, default **30**) — contado desde a
  falha da fonte; o tempo já gasto nas fontes seguintes abate a espera.

Contabilidade do estorno (in-memory, no próprio job — não mexe no cache `consulta_estorno`):

- Falha `retry` na 1ª passada → `creditosFalhos += custo` (como antes).
- Retry recupera (`sucesso`/`nao_encontrado`/`indeterminado`/`erro_participante`) →
  `creditosFalhos -= custo` (não estorna o que foi entregue).
- Retry falha de novo (`retry`/`fatal`) → mantém o estorno já contado (não conta 2×).
- Cada re-tentativa incrementa `tentativas` no `_fontes_erro` (via
  `PersistenciaCnpj::incrementarTentativaFonte`) — a UI de reconsulta paga já usa isso pro
  "Comunicar com o suporte".

**Por que per-alvo e não fim-de-lote:** fim-de-lote exigiria re-orquestrar o batch (re-dispatch +
re-fechar) e o cache de estorno por alvo seria sobrescrito parcialmente pelos jobs de retry
(perderia o estorno de fontes `fatal` não retentadas). Per-alvo mantém toda a contabilidade
in-memory e não muda contrato nenhum. Custo: pra queda longa da fonte oficial (ex. SINTEGRA fora
por 10+ min) o retry 30s depois ainda falha — aí vale o caminho já existente de **reconsulta
manual com desconto** (`RetryConsultaService`; preço e estorno por fonte no lote à la carte desde
2026-08-11 — ver [`reconsulta-manual-por-fonte.md`](reconsulta-manual-por-fonte.md)).

`erro_participante` (620 etc.) **não** entra no auto-retry: é cobrado pela InfoSimples e re-falha
determinística (a fonte recusou os dados do CNPJ).

### 2. Dedup de chamadas idênticas intra-lote

Antes de chamar o provedor, o job monta a chave
`consulta_dedup:{loteId}:md5(provider|slug|params)` e reutiliza resposta de **sucesso** cacheada
(TTL 6h). Só sucesso é cacheado — falha transitória de um alvo não contamina o outro. Escopo por
lote: lote novo sempre re-consulta (dado fresco).

Caso concreto coberto: N filiais da mesma matriz num lote → 1 chamada PGFN paga, N resultados.
De quebra, o retry da 2ª filial acerta o cache se a chamada idêntica da 1ª tiver sucedido.

## Testes

`tests/Feature/Consultas/ProcessarConsultaJobTest.php`:

- auto-retry recupera fonte transitória (609→200): blob persistido, `_fontes_erro` limpo, estorno 0;
- auto-retry re-falha (609→609): 1 marca, `tentativas: 1`, estorno contado 1×;
- `erro_participante` não é retentado;
- dedup: 2 alvos com params idênticos → 1 chamada HTTP, 2 resultados persistidos;
- teste existente de marca de integração ajustado (`max_tentativas: 0` pra isolar o cenário).

## Operacional

- Editar `ProcessarConsultaJob` exige **restart do worker** (`docker restart oficialdata-worker-1`)
  — o worker é processo longo, não relê código.

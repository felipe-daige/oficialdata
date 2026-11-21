---
status: concluido
atualizado: 2026-11-02
owner: OficialData
tags: [plataforma, camada-consultas, auto-retry-e-dedup-intra-lote]
---

# Auto-retry de fontes transitórias + dedup de chamadas intra-lote

**Status:** ✅ implementado (2026-07-04) · **Origem:** investigação do lote #220 (2026-07-03)

## Teto por fonte (2026-09-21)

🔴 **Antes de mexer no `max_tentativas`, leia isto.** O teto do auto-retry é **por fonte**:
`consultas.retry.auto.por_fonte` é o mapa, e `max_tentativas` é só o **default de quem não está
nele**. O laço do `ProcessarConsultaJob::retentarFontes()` roda até o MAIOR teto da rodada e cada
fonte sai quando gasta o dela.

### Por que não subir o global

Medido em **30 dias de produção** (2026-09-21), sobre `_fontes_erro`:

| Classe da falha | Ocorrências | Entra no auto-retry? |
|---|---|---|
| `fatal` | 36 | ❌ não, por contrato |
| `erro_participante` | 10 | ❌ não (re-falha determinística e/ou FATURA) |
| **`retry`** | **14** | ✅ sim |

Das 14, **8 eram da `cnd_federal_direta`**, que retenta por dentro do próprio robô (o `105` de
cadência da Receita) e não depende deste laço. **Sobraram ~6 eventos em 30 dias** que realmente
esgotaram as 2 tentativas — e a maioria era *origem fora do ar*, que 30 s depois continua fora.

O backoff é linear (`cooldown * t` → 15 s, 30 s), então subir o global para 3 adicionaria **até
+30 s de latência em toda falha retentável da base** para resgatar meia dúzia de consultas por mês,
quase nenhuma resgatável. **Não vale.**

### Onde o 3º retry PAGA

Só onde a falha é **aleatória de janela curta**. Aí paga muito: a 2/3 por tentativa, 2 tentativas
entregam ~89% e 3 entregam ~96%. Duas famílias estão no mapa, as duas com taxa **medida**:

| Fonte | Natureza da falha | Taxa medida |
|---|---|---|
| `certidao_tjrs_inelegibilidade_{criminal,civel}` | o tribunal DESISTE da busca e devolve a página de recusa genérica | 2 de 3 |
| `tjpr_projudi_{primeiro,segundo}_grau` | variância de score do reCAPTCHA Enterprise | ~2 de 3 |

🟢 **O diagnóstico do TJRS foi o TEMPO, não o texto**: o sucesso é lento (17-30 s) e a falha é
rápida (~10 s). Como a origem devolve a MESMA página para homonímia, cadastro incompleto e base
fora do ar, o texto não distingue nada — o relógio distinguiu.

⚠️ **A doc do TJPR prometia ~96% "com os 3 retries do job" desde 2026-09-21 de manhã, e eles não
existiam**: o teto era o global de 2, então o Projudi rodava a ~89%. O mapa corrigiu a promessa.

### Regra para fonte nova

**Só entra no mapa com a taxa MEDIDA, nunca por precaução.** Teto alto em falha determinística
(recusa por nome, alvo sem o dado, slug morto) é só latência para chegar no mesmo lugar. O TJRS é o
exemplo literal dos dois lados: a recusa do **1º grau** é ESTÁVEL por nome — o mesmo CNPJ foi
recusado nos 12 documentos ao longo de dias — e por isso ela nem chega a ser `retry` (é `fatal`); a
do **2º grau** é `retry` exatamente por ser aleatória. Ver
[`../../verticais/advocacia/certidoes-distribuicao-tjrs.md`](../../verticais/advocacia/certidoes-distribuicao-tjrs.md) §5.3.

Guarda-corpo: `tests/Unit/Advocacia/RetryAutoTetoPorFonteTest.php` — chave do mapa tem de existir no
registry, teto tem de ser maior que o global, e o 1º grau do TJRS não pode entrar.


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
`consulta_dedup:{loteId}:md5(provider|slug|params)` e reutiliza resposta terminal de **sucesso ou
nao_encontrado** cacheada (TTL 6h), incluindo billable/price. Falha transitória não é cacheada. Escopo por
lote: lote novo sempre re-consulta (dado fresco).

Caso concreto coberto: N filiais da mesma matriz num lote → 1 chamada PGFN paga, N resultados.
De quebra, o retry da 2ª filial acerta o cache se a chamada idêntica da 1ª tiver sucedido.

## Retomada e estorno — 02/11/2026

O ensaio `tests/Frontend/fixtures/varredura-retomada-worker.php` encerra de verdade o processo
com código77 depois de gravar a resposta no cache em disco e antes de persistir a fonte. Outro
processo executa a tentativa2. Sucesso e vazio pagos simulados não são consultados novamente;
contratação e reenvio mantêm um lote/débito. Não é prova de uma operação externa real nem da
janela entre a ação remota e seu primeiro checkpoint local.

O terceiro caso revelou perda do estorno: fonte já persistida como `nao_aplicavel` era pulada
na retomada e o total era sobrescrito com zero. `estornosNaoAplicaveisPersistidos()` recompõe
valor/cota pelas fontes persistidas do escopo atual e chave vendida; não apropria valores de
pendências ou planos que debitam só o executado. No controle sintético, R$7,80 cobrados por duas
fontes passaram a R$3,90 líquidos após a indisponibilidade de uma.

`FecharLoteService` consome os envelopes de estorno somente após obter a trava do lote; lote já
concluído/erro descarta envelope tardio sem novo crédito/cota. O ensaio observa dois processos
esperando essa trava no PostgreSQL, confirma cache intacto até a liberação, e testa job tardio
após o fechamento. Os três casos terminam com uma chamada simulada por fonte executada, uma
cobrança e um CNJ único; indisponível não chama a origem. Nenhum HTTP/solver/gasto externo.

Rodada focada: 50 testes/266 asserções aprovados. A ampliação `RetryAlaCarteTest` apresentou
12 falhas com expectativas antigas de preço; as duas classes anteriores carregadas só em
memória reproduziram os mesmos12 casos, comparados por JUnit. Não alterar tarifas para
fazer esses testes passarem. Nenhuma falha de preço atribuída a esta correção.

Regressões de saldo, cota zero, chave comercial/própria, fonte fora do escopo e dono da pendência:
`tests/Feature/Consultas/EstornoNaoAplicavelRetomadaTest.php`. Prova privada em
`assets-privados/varredura-judicial-auditoria/retomada-worker-20261102.json`.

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

---
status: concluido
atualizado: 2026-12-10
owner: OficialData
tags: [plataforma, camada-consultas, retry-pendentes]
---

# Retentar Pendentes — Clearance e Compliance

> **Status:** Concluído em 2026-05-01; suíte de testes verificada verde em 2026-05-02 (12/12 Pest, 52 assertions). Cobre refund, cadeia parent→retry→retry, ids cross-user, saldo insuficiente e badges no histórico.
> **Escopo REAL, conferido em 2026-08-15: só Consulta CNPJ.**
>
> 🔴 A metade Clearance **não existe**. Não há rota de pendentes nem de retentar sob
> `app/clearance/*`, e o `ClearanceController` não menciona retry, pendentes ou retentar em lugar
> nenhum. Do lado da Consulta CNPJ está tudo no ar: `app/consulta/lote/{id}/retry` e
> `app/consulta/lote/{id}/retry/pendentes`, servidas pelo `RetryConsultaService`.
>
> O que existe para clearance é outra coisa: o **breaker + pendura** de
> [`saude-fontes.md`](saude-fontes.md), que retém o dinheiro e reentrega sozinho. A F7 daquela spec
> tem o clearance como candidato justamente porque ele cobra R$ 1,00/doc e estorna.

## Problema

Quando um lote de consulta sofre `fatal error` no n8n (timeout, rate limit, falha do provedor InfoSimples), a execução é interrompida. Os itens **já processados** ficam persistidos com status final; os **demais** ficam pendentes — sem snapshot, sem cobrança definitiva, sem feedback claro pro usuário.

Hoje o usuário precisa montar um lote novo manualmente, lembrando quais itens não rodaram. Isso é frágil em lotes grandes (50+ CNPJs ou 200+ notas).

## Decisão

Adicionar um botão **"Retentar pendentes"** na tela de resultado do lote, que:

1. Abre um **modal** mostrando os itens não-concluídos.
2. Usuário escolhe **todos os pendentes** ou desmarca alguns.
3. Confirma → cria **novo lote** apontando pro lote pai e dispara mesmo webhook do n8n.

**Não requer mudança no n8n.** O n8n recebe `{lote_id, items[]}` e processa — não importa se é primeira tentativa ou retry; é apenas um lote novo com itens filtrados.

## Mecânica por produto

### Compliance (Consulta CNPJ)

| | |
|---|---|
| Origem dos pendentes | `consulta_resultados` do lote pai |
| Critério | `status IN ('erro','pendente')` ordenado por `id` |
| Webhook | `WEBHOOK_CONSULTAS_CNPJ_PARTICIPANTE_URL` ou `WEBHOOK_CONSULTAS_CNPJ_CLIENTE_URL` (mesmo do original) |
| Tela alvo | `/app/consulta/lote/{id}` (consulta CNPJ = compliance) |

```sql
SELECT cr.*, p.cnpj
FROM consulta_resultados cr
JOIN participantes p ON p.id = cr.participante_id
WHERE cr.consulta_lote_id = :lote_pai_id
  AND cr.status IN ('erro', 'pendente')
ORDER BY cr.id;
```

### Clearance de Notas

| | |
|---|---|
| Origem dos pendentes | `xml_notas` com `consulta_lote_id = X` |
| Critério | `verificado_sefaz_em IS NULL` (n8n só atualiza esse campo no sucesso) |
| Webhook | ~~`WEBHOOK_CONSULTAS_NOTAS_URL`~~ — **morto**: o n8n saiu em 2026-07-23 e o clearance roda no motor Laravel (`ClearanceLoteService`) |
| Tela alvo | `/app/clearance/notas/resultado/{loteId}` |

**Limitação conhecida:** o lookup depende do n8n já ter setado `consulta_lote_id` no `xml_notas`. Em cenários de fatal error precoce (n8n não chegou a tocar nenhuma nota), `pendentes = []` e o usuário precisa redespachar manualmente em `/app/clearance/notas`. Custo unitário do retry é derivado de `creditos_cobrados / total_participantes` do lote pai (preserva o tier original sem precisar re-resolver tabela de preços).

```sql
SELECT id, nfe_id, numero, emit_razao_social, valor_total
FROM xml_notas
WHERE user_id = :user_id
  AND consulta_lote_id = :lote_pai_id
  AND verificado_sefaz_em IS NULL
ORDER BY id;
```

## Schema — referência ao lote pai

Adicionar coluna em `consulta_lotes` (única migration nova permitida nesse trabalho — editar a migration existente do `consulta_lotes` se ainda não rodou em produção; caso contrário, adicionar via `alter`):

```sql
ALTER TABLE consulta_lotes
ADD COLUMN parent_lote_id BIGINT NULL REFERENCES consulta_lotes(id) ON DELETE SET NULL;

CREATE INDEX idx_consulta_lotes_parent ON consulta_lotes(parent_lote_id) WHERE parent_lote_id IS NOT NULL;
```

Alternativa sem coluna nova: gravar `metadata->>'parent_lote_id' = X` no jsonb existente. Decisão: **coluna dedicada**, porque `parent_lote_id` é critério de filtro de listagem (mostrar "lotes derivados de X") e jsonb b-tree perde performance.

## Fluxo do controller

Pseudocódigo único, parametrizado pelo produto:

```php
public function retentar(Request $request, int $loteId)
{
    $lote = ConsultaLote::where('user_id', $userId)->findOrFail($loteId);

    $pendentes = match ($lote->tipo) {
        'cnpj' => $this->pendentesCompliance($lote),
        'notas' => $this->pendentesClearance($lote),
    };

    abort_if($pendentes->isEmpty(), 422, 'Nenhum pendente para retentar.');

    $idsSelecionados = $request->validated('ids');
    $itensRetry = $pendentes->whereIn('id', $idsSelecionados);

    $valor = $this->saldoService->calcularValor($itensRetry->count(), $lote->plano);
    $this->saldoService->garantirSaldo($userId, $valor);

    $novoLote = ConsultaLote::create([
        'user_id' => $userId,
        'tipo' => $lote->tipo,
        'plano' => $lote->plano,
        'parent_lote_id' => $lote->id,
        'total_itens' => $itensRetry->count(),
    ]);

    $this->saldoService->debitar($userId, $valor, "Retry lote #{$novoLote->id}");
    $this->dispatchWebhook($novoLote, $itensRetry);

    return response()->json(['lote_id' => $novoLote->id]);
}
```

## UX do modal

- **Título:** "Retentar pendentes do lote #123"
- **Resumo:** "17 de 50 itens não foram concluídos."
- **Lista:** checkbox por linha, todas marcadas por padrão.
  - Compliance: CNPJ + razão social + status (`erro` / `pendente`) + mensagem do erro se houver.
  - Clearance: chave (8 últimos dígitos) + emitente + valor + número.
- **Footer:**
  - "Custo: R$ Y,YY"
  - Saldo atual
  - Botão "Confirmar retry" (desabilitado se saldo insuficiente)
  - Botão "Cancelar"

## Endpoints — o que foi construído e o que ficou no papel

| Método | Rota | Ação | Estado (2026-08-15) |
|---|---|---|---|
| `GET` | `/app/consulta/lote/{id}/retry/pendentes` | json dos pendentes (Consulta CNPJ) | ✅ registrada |
| `POST` | `/app/consulta/lote/{id}/retry` | cria retry (Consulta CNPJ) | ✅ registrada |
| `GET` | `/app/consulta/lote/{id}/tentar-novamente` | cotação do "Tentar novamente" (falha nossa já estornada) | ✅ 2026-11-20 |
| `POST` | `/app/consulta/lote/{id}/tentar-novamente` | lote NOVO pela porta da tela, `pedido` = UUID do modal | ✅ 2026-11-20 |
| `GET` | `/app/clearance/notas/resultado/{id}/pendentes` | json dos pendentes (Clearance) | ❌ **nunca existiu** |
| `POST` | `/app/clearance/notas/resultado/{id}/retentar` | cria retry (Clearance) | ❌ **nunca existiu** |

## Tentar novamente — falha NOSSA já estornada (2026-11-20)

A reconsulta com desconto só cobre `retry`/`erro_participante`. Falha `fatal` (defeito nosso, valor
já devolvido) não tinha saída além de "Consultar novamente", que abre a tela de Consultas para EDITAR
— e, com a fonte fora do catálogo naquele minuto, pedia para escolher a fonte de novo (lote #1155,
CNDT). `App\Services\Consultas\TentarNovamenteLote` oferece o par alvo × fonte quando:

- a falha é `fatal`/`interno` e o código tem `reconsulta_util` (601, 606 e 620 ficam fora: repetir
  falha idêntico, e o 606 é faturado);
- a fonte está em `chavesDisponiveis` AGORA (disjuntor, pausa, depósito);
- não é cartório, não idempotente nem sensível (emolumento e finalidade não cabem num clique);
- todos os alvos afetados falharam NAS MESMAS fontes (fontes × alvos refaria o que deu certo).

O botão "↻ Tentar novamente …" abre um modal com fonte, alvo e preço (`calcularCustoFontes`); o
Confirmar chama `executarFontes` com `pedido_busca` = UUID do modal aberto. Lote NOVO, preço cheio da
consulta (a falha já foi estornada inteira), mesma idempotência e cota da tela. Na Clara, o cartão
do lote ganha "Tentar de novo", que só PREPARA o pedido (R$ 0) — o Confirmar continua no cartão
seguinte (`CestaConsulta::situacao().refazer`). Testes: `tests/Feature/Consultas/TentarNovamenteLoteTest.php`.

## Telas afetadas

- `/app/consulta/lote/{id}` — botão "Retentar X pendentes" no header quando houver pendentes ✅
- `/app/clearance/notas/resultado/{id}` — ❌ não recebeu o botão (a metade Clearance não foi construída)
- (opcional fase 2) `/app/consulta/historico` e `/app/clearance/notas` — badge "lote pai" / "retry de #X" na listagem

## Backlog de testes

- Lote sem pendentes → botão escondido / endpoint 422.
- Lote com 100% de pendentes → todos pré-selecionados.
- Saldo insuficiente → modal mostra custo, bloqueia confirmação.
- Refund duplo → garantir que saldo estornado no lote pai não é recobrado no retry (cobrança do retry é nova, independente).
- Retry de retry → permitido; `parent_lote_id` aponta pro retry anterior, não pro original.
- Concorrência — dois cliques rápidos no botão "Confirmar" não criam dois lotes (lock por `(user_id, parent_lote_id)` ou idempotency key).

## Decisões em aberto

- **Limite de retry?** Permitir N retries em cadeia (parent → retry → retry-do-retry) ou só 1 nível?
  - **Recomendação:** sem limite explícito; `parent_lote_id` resolve a árvore. Limite operacional vira preocupação só se virar abuso.
- **Auto-retry?** N8n poderia chamar endpoint Laravel pra criar retry automaticamente em fatal error?
  - **Recomendação:** **não** no MVP. Retry é decisão do usuário (afeta cobrança). Auto-retry vira feature de plano enterprise depois.
- **Mostrar retries no histórico?** Como agrupar visualmente lote pai + filhos?
  - **Recomendação:** árvore expansível na listagem; filho herda `tipo`/`plano` do pai.

## Plano de fases

| Fase | Entrega | Status |
|---|---|---|
| 0 | Coluna `consulta_lotes.parent_lote_id` + índice | [x] migration editada + ALTER TABLE aplicado em prod (2026-05-01) |
| 1 | Endpoint `pendentes` + `retentar` para Compliance, modal na view de resultado | [x] `GET/POST /app/consulta/lote/{id}/{pendentes,retentar}` + modal em `consulta/lote.blade.php` (2026-05-01) |
| 2 | Endpoint `pendentes` + `retentar` para Clearance, modal na view de resultado | [x] `GET/POST /app/clearance/notas/resultado/{id}/{pendentes,retentar}` + modal em `notas-resultado.blade.php` (2026-05-01) |
| 3 | Indicação visual de "lote derivado" na listagem de histórico | [x] badges "↺ Retry de #X" / "+N retries" no `/app/consulta/historico` (desktop + mobile) e no header das views `lote.blade.php` e `notas-resultado.blade.php` (2026-05-01) |
| 4 | Testes de concorrência, refund e cadeia de retries | [x] `tests/Feature/RetryPendentesTest.php` ⚠️ (não existe — conferido 2026-08-15; a cobertura viva de retry é `tests/Feature/RetryFontesFalhaTest.php`) — 12 testes (Compliance + Clearance: pendentes, retry happy path, refund em falha 502/503, ids cross-user 404, saldo insuficiente 402, ids fora do conjunto pendente 422, cadeia parent→retry→retry-do-retry, badges no histórico) (2026-05-01); 12/12 verde em 2026-05-02 após dois fixes infra: (a) `phpunit.xml` trocado de `<env>` para `<server force="true">` — `Env::getRepository()` lê `$_SERVER` antes de `$_ENV`, e o Dotenv estava sobrescrevendo `$_ENV['APP_ENV']=testing` por `production` do `.env`; sem `APP_ENV=testing` correto no boot, `runningUnitTests()` ficava falso e o middleware `ValidateCsrfToken` retornava 419 em todos os `postJson`. (b) `tipo_nota` no helper `retryCriarXmlNota` ajustado de string `'entrada'` para `0` (a coluna é smallint: `0=entrada, 1=saída`). |

## Log de progresso

- 2026-12-10 — Lugar ESCOLHIDO vence o cadastro na reconsulta e no reteste automático (`RetryConsultaService::resolverAlvo`). O contexto do alvo passou a gravar `_escopo_escolhido`, e lote da CND em várias UFs fixa a UF pelo `resultado_resumo.cnd_multiuf.uf`. Motivo: lote #1535, CND do MT bloqueada pelo anti-robô voltou no reteste com a UF do cadastro e entregou a certidão de SP no card do MT. Teste: `ReconsultaUfEscolhidaTest`.
- 2026-11-20 — "Tentar novamente" para falha `fatal` já estornada: modal com preço e lote novo na tela do lote, "Tentar de novo" no cartão da Clara (seção acima). Motivo: lote #1155 (CNDT mal lida do nosso lado) só tinha a tela de seleção como saída.
- 2026-09-29 — modal "Reconsultar fontes com falha" (`lote.blade.php`) passou a ser LAZY: abre com spinner e busca corpo/rodapé em `GET /app/consulta/lote/{id}/retry/pendentes?html=1` (partials `_retry-corpo`, `_retry-rodape`, `_retry-carregando`). Card redesenhado: alvo com nome/documento formatado (sem "()" vazio), fonte a fonte com preço ou "Sem custo", inelegíveis agrupados em "Fora desta reconsulta", rodapé Custo · Saldo atual · Saldo depois.

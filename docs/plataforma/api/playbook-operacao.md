---
status: em-andamento
atualizado: 2026-10-20
owner: OficialData
tags: [api, operacao, playbook, triagem, onr]
---

# Playbook de operação da API pública

Como OPERAR a API em produção: acompanhar o uso, investigar o "deu erro" de um cliente, conferir o
dinheiro e publicar mudança sem derrubar nada. Como CONSTRUIR um endpoint está em
[`padrao-de-implementacao.md`](padrao-de-implementacao.md); este arquivo começa quando ele já vende.

Nasceu do dia 2026-10-16: um relatório de integrador (protocolo 974), uma matrícula paga declarada
"não protocolada" (lote 975) e o primeiro uso de cliente ponta a ponta (lote 977, José). Cada regra
abaixo tem um desses lotes por trás.

## 1. Mapa — onde vive cada coisa

| Peça | Onde |
|---|---|
| Rotas `/v1/*` | `routes/api_publica.php`, na raiz de `api.oficialdata.com.br` (não em `/api`) |
| Doc pública e OpenAPI | `/docs`, `/docs/{slug}`, `/openapi.json` — gerados de `CatalogoApisProprias` + `GeradorOpenApi` |
| Execução | fila `api`, consumida SÓ pelo `worker-api` (`docker compose --profile worker up -d --no-deps worker-api`) |
| Log de cada chamada | `storage/logs/laravel.log`, linha `API pública · chamada` com `request_id`, `conta_id`, `endpoint`, `status_http`, `code`, `billable`, `price` |
| Lote / resultado | `consulta_lotes` (`origem = 'api'`; o `protocolo` É o `id`) · `consulta_resultados.resultado_dados` (`_fontes_erro`, `_fontes_meta`, bloco da fonte) |
| Pedido de cartório | `certidao_pedidos` (`estado`, `correlacao.numero_pedido`, `correlacao.vm_fase`) |
| Dinheiro do cliente | `credit_transactions` (`consulta_lote` = débito, `consulta_refund` = estorno; `source_id` = protocolo) |
| Dinheiro nosso | `provedor_custos` (`ridigital` = emolumento ONR; `infosimples`; captcha fora daqui) |
| Robô do ONR | container `oficialdata-rpa-onr-1`, imagem delta `docker/rpa-onr` — **não** é bind-mount |
| Acesso | `App\Support\AcessoApi`: **só a liberação manual** (`accounts.api_liberada_em`, botão em `/app/admin/usuarios/{id}`), com ou sem plano, desde 2026-10-16. Plano/depósito/piloto não abrem mais nada; o piloto só segura a taxa ONR |
| Token | `/app/apis/tokens`, só o dono da conta; escopo por fonte `consultas:{slug}` |

## 2. Acompanhar o uso

**Resumo no WhatsApp:** `resumo:operacao` (diário às 8h, semanal na segunda) já traz as consultas por
origem — API inclusa —, o dinheiro real, falhas estornadas e o que pede ação
([admin](../../produtos/admin/README.md#resumo-da-operação-no-whatsapp--16102026)). A consulta abaixo é
para o detalhe que o resumo não mostra.

**Sonda automática:** `api:sonda-fila` a cada 5 min avisa se a fila `api` parou. Fila sem worker não dá
erro — o cliente faz polling num protocolo que ninguém processa.

**Resumo da semana** (tinker no `app-1`, `-u www-data -e HOME=/tmp`), por conta e fonte, com estorno:

```php
$dias = 7;
$estornos = DB::table('credit_transactions')->selectRaw('source_id, sum(amount) as estornado')
    ->where('type', 'consulta_refund')->where('source_type', App\Models\ConsultaLote::class)->groupBy('source_id');
DB::table('consulta_lotes as l')->where('l.origem', 'api')->where('l.created_at', '>=', now()->subDays($dias))
    ->leftJoinSub($estornos, 'e', 'e.source_id', '=', 'l.id')
    ->selectRaw("l.user_id, l.fontes_selecionadas::text as fonte, count(*) as lotes, sum(l.creditos_cobrados) as debitado, coalesce(sum(e.estornado), 0) as estornado, count(e.source_id) as com_estorno, round(avg(extract(epoch from (l.processado_em - l.created_at)))) as seg_medio")
    ->groupBy('l.user_id', 'fonte')->orderBy('l.user_id')->get()
    ->each(fn ($r) => print(json_encode($r, JSON_UNESCAPED_UNICODE).PHP_EOL));
```

⚠️ `source_type` vai por binding (`ConsultaLote::class`), nunca escrito no SQL cru: a barra invertida
escapada errado devolve estorno ZERO sem erro nenhum.

O que olhar: `com_estorno / lotes` alto = fonte falhando; `seg_medio` é até o lote FECHAR (na matrícula,
o protocolo); a entrega do documento é `certidao_pedidos.concluido_em`.

**Contas habilitadas em 2026-10-16:** #1 (interna) · #79 NSIGHTS (piloto até 07/11, ainda sem token) ·
#86 José (piloto até 29/10, mas o plano Escritório já dá `api_tokens` — não perde acesso).

**APIs abertas em 2026-10-16:** pesquisa prévia, visualização de matrícula e TJGO. **Inteiro teor e
CNDT só para admin** (teste interno: `somenteAdmin()`; para o cliente "em breve", endpoint 404 —
`CatalogoApisProprias::abertaPara`). Todo token vale para todas as abertas (`consultas:todas`); os 4
tokens de produção foram migrados (trilha `api_token_escopos_alterados`).

**CAR (2026-10-20):** `car-imovel` e `car-demonstrativo` abertas, beta, **R$ 2,99**
(`api.precos_por_fonte`), entrada `cpf_cnpj` + `car`. O imóvel responde em menos de 1 s (WFS do SICAR);
o demonstrativo resolve um reCAPTCHA antes (95 s na medição). As duas **fecham sozinhas** se a fonte
voltar para a InfoSimples por env (`integravel()` lê o provider). Assinante gasta 1 da cota ordinária.
Contrato e triagem: [`../../provedores/sicar/README.md`](../../provedores/sicar/README.md).

## 3. Triagem — "o cliente disse que deu erro"

Peça o **protocolo** (ou o `Request-Id` do cabeçalho). Depois, nesta ordem:

1. **Raio-x do protocolo** (tinker):

   ```php
   $p = 977;
   $lote = DB::table('consulta_lotes')->find($p, ['id', 'user_id', 'origem', 'status', 'creditos_cobrados', 'fontes_selecionadas', 'created_at', 'processado_em']);
   $dados = json_decode((string) DB::table('consulta_resultados')->where('consulta_lote_id', $p)->value('resultado_dados'), true) ?? [];
   $pedido = DB::table('certidao_pedidos')->where('consulta_lote_id', $p)->first(['id', 'estado', 'correlacao', 'erro', 'solicitado_em', 'concluido_em']);
   $saldo = DB::table('credit_transactions')->where('source_type', App\Models\ConsultaLote::class)->where('source_id', $p)->get(['type', 'amount', 'created_at']);
   $custo = DB::table('provedor_custos')->where('consulta_lote_id', $p)->get(['provedor', 'slug', 'custo_reais', 'created_at']);
   print(json_encode(compact('lote', 'pedido', 'saldo', 'custo') + ['erros' => $dados['_fontes_erro'] ?? null, 'meta' => $dados['_fontes_meta'] ?? null], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).PHP_EOL);
   ```

2. **O que o cliente viu:** `grep '"conta_id":<id>' storage/logs/laravel.log` — a sequência de
   `endpoint`/`status_http`/`code` mostra se ele orçou, quanto fez polling e se baixou o documento.
3. **O que o robô fez** (matrícula): `docker logs --since <hora> oficialdata-rpa-onr-1 | grep vm-` —
   `vm-preparar`, `vm-pedido`, `vm-listagem`, `vm-documento`, com `duracaoMs`. Captcha no `laravel.log`:
   `recaptcha v2 resolvido|solver desistiu|corrida estourou`.
4. **Confira o dinheiro antes de responder** (§4). Só depois diga ao cliente o que houve.

| Sintoma | Causa provável | Ação |
|---|---|---|
| "Cobrou e falhou" | Estorno automático já rodou (débito no `202`, `consulta_refund` segundos depois) | Mostrar o estorno; a resposta da API diz "O valor debitado na aceitação já foi devolvido" |
| `code` 615 / 601 | Falha temporária / definitiva, valor devolvido | Ler `_fontes_erro.*.mensagem`; repetir só se a mensagem disser que nada foi protocolado |
| E-mail do ONR confirma pedido, API disse falha | Clique ambíguo (lote 975) | `certidao_pedidos.correlacao.vm_fase = envio` sem `numero_pedido`; o `AcompanharMatriculaOnrJob` recupera e entrega com preço líquido 0. **Nunca** mandar pedir de novo |
| "O desafio do ONR não foi resolvido" | Os dois solvers falharam em 90 s | Nada saiu ao cartório; pode repetir |
| "O cartório recusou: …" | Recusa do ONR provada sem ato (formulário de volta + saldo intacto) | Motivo é real (matrícula inexistente, município etc.) |
| Polling eterno em `202` | Fila `api` parada ou cartório lento | `docker top oficialdata-worker-api-1`; `api:sonda-fila`; matrícula leva ~3 min |
| `402` | Saldo do cliente | Recarga; nada foi cobrado |
| `429` | 60 req/min por token, 120 por conta | Respeitar `Retry-After`; seguir `intervalo_consulta_segundos` do último 202 (ONR: 10 s). Acima de 5 em andamento por conta ou 15 no total não há `429` desde 07/12/2026: a consulta é aceita e espera a vez |

## 4. Dinheiro — as invariantes da conciliação

- **Débito no aceite, estorno automático na falha.** O `202` debita; falha estornável gera
  `consulta_refund` no fechamento. Preço publicado no acompanhamento é o LÍQUIDO do ledger.
- **Cliente pagou = emolumento + taxa da conta** (José ao custo: R$ 25,52 debitados = R$ 25,52 no
  `provedor_custos`). Divergência entre os dois é bug — investigar antes de qualquer outra coisa.
- **Toda chamada paga a operação UMA vez** (2026-10-16): ou gasta 1 da cota — de QUALQUER fonte
  ordinária, pela API também (R$ 0; cartório na cota = emolumento + taxa do degrau 6/8/10, 3/4/5
  ou 2/2/3 desde 2026-10-27 (pesquisa prévia reajustada em 29/10/2026); conta 86 só emolumento) —, ou paga o piso
  `api.preco_consulta` = **R$ 0,30**, inclusive o Gratuito (o piso de R$ 1,00 de quem não assina não vale
  na API; fonte sensível mantém o dele). Cartório fora da cota: emolumento + taxa 29,90/29,90/39,90 no Gratuito, igual à tela (25/11/2026). Ver `PrecoOnr::condicao` e
  `CatalogoFontesAvulsas::comPisoDaApi`.
- **Preço próprio de canal** (`api.precos_por_fonte`, 2026-10-20): sobe o preço de uma fonte acima do
  piso, para todo plano, depois da cota. Primeira: CAR a R$ 2,99. Nunca derruba o piso de R$ 0,30.
- **Pedido de cartório não se repete sozinho** (`FonteNaoIdempotente`): ambíguo nunca vira segundo ato.
- **Órfão = emolumento sem pedido nosso.** Varredura: listagem COMPLETA do ONR (leitura grátis)
  contra `certidao_pedidos.correlacao.numero_pedido`. Em 16/10: 6 VMs, todas com pedido.
- **Pendência conhecida** ([backlog](../../backlog.md)): no ambíguo o cliente é estornado na hora; se o
  pedido aparecer, recebe o documento sem pagar e o emolumento fica conosco.

## 5. Publicar mudança sem quebrar

`app/`, `config/`, `routes/` são bind-mount: **salvar é publicar**. Checklist, na ordem:

1. **Testes da API em banco próprio:** `docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest -c phpunit-api.xml tests/Feature/Api'`.
   Nunca `config:cache` no `app-test`.
2. **Mexeu em `config/*.php`?** `php artisan config:cache` como `www-data` em `app-1`, `worker-1..3`,
   `worker-api-1` e `scheduler-1` — senão a chave nova devolve o default em silêncio (o
   `api.dispensa_cadastro` não valeu no lote 977 por isto).
3. **Mexeu em job, serviço ou config que o worker usa?** `queue:restart` e conferir
   `docker top <worker> -eo pid,etimes,cmd` — PID com `etimes` grande = não reciclou.
4. **Rota nova?** `route:cache` no `app-1`.
5. **Interface PHP?** `grep -rn "implements <Interface>"` antes: nem toda implementadora herda a base
   (`EspecificacaoPesquisaPreviaBens` não herda `EspecificacaoApiBase`). Método opcional fica fora da
   interface. Em 16/10 o `/openapi.json` ficou 500 por ~2 min por isto.
6. **Robô do ONR (`docker/rpa-onr`)?** Imagem DELTA, letra seguinte (`rpa-20261016-onr-za-amd64` foi a
   última), build roda os testes do nó; trocar só a linha `image:` do `rpa-onr` no compose; recriar só
   ele (`docker compose --profile rpa up -d --no-deps rpa-onr`) **sem pedido em voo** (sem job
   reservado, sem Pesquisa Prévia aberta). Provar com leitura grátis (listagem), nunca com pedido pago.
7. **Smoke de saída:** `/openapi.json` 200 · `/v1/token` sem credencial 401 · `/docs/{slug}` 200.

## 6. Visualização de matrícula — o que só ela tem

- **Caminho 100% próprio** (`registradores_matricula_direta`, conta ONR PJ). InfoSimples não entra.
- **Tempos medidos** ([ledger](../../provedores/onr/smokes.md), n=3, 16/10): protocolo em 55–82 s
  (formulário ~8 s, captcha 13–39 s, envio ~30 s); PDF em ~3 min do `202`. p50/p95 só com 20 amostras.
- **Captcha:** 2Captcha e CapSolver correm juntos; vence o primeiro token. Teto de 90 s.
- **Listagem do ONR guarda o último filtro da sessão** — o nó reaplica e confere (`aplicarFiltroVm`).
  Consulta manual filtrada muda o que a próxima leitura mostra.
- **Reconciliação:** `AcompanharMatriculaOnrJob` (2 min × 5, depois 30 min, 24 tentativas) e
  `consulta:reconciliar-cartorio` a cada 30 min. Lista sem o pedido é INCONCLUSIVA, nunca prova.
- **Mesma matrícula no mesmo cartório** é recusada enquanto o pedido anterior estiver vigente.
- **Caixa do ONR é um só** (Pesquisa Prévia + matrícula + certidão): saldo em `/app/admin/provedores`.
  Sem caixa, o pedido é recusado antes do clique.
- **Sem `cadastro`:** API endereçada pelo imóvel não roda a Situação Cadastral (`api.dispensa_cadastro`).

## 7. Novo integrador

1. Liberação manual em `/app/admin/usuarios/{id}` — basta ela (sem plano nem depósito mínimo; o saldo
   é pré-pago). Assinante usa a cota do plano pela API; sem cota, R$ 0,30 por consulta.
2. O DONO emite o token em `/app/apis/tokens` com o escopo da fonte (`consultas:visualizacao-matricula`).
   Sem escolher API: todo token chama todas as abertas (`consultas:todas`), inclusive as que abrirem depois.
3. Orientar: orçar antes (grátis); `Idempotency-Key` UUID por pedido; polling conforme
   `intervalo_consulta_segundos` do último 202 (ONR: 10 s, inclusive em emissão) em
   `GET /v1/consultas/{protocolo}`; HTTP 200 = terminou, `code` diz o desfecho; baixar por
   `documento_url` (não expira) e conferir `Content-Type` antes de salvar.
4. Primeira consulta dele: acompanhar ao vivo com §3.

## Log

- 2026-10-16 — [x] Preço padrão R$ 0,30 (piso que paga a operação uma vez) e CNDT aberta na API.
- 2026-10-16 — [x] Criado a partir dos lotes 974–977: mapa, acompanhamento com consulta testada,
  triagem por protocolo com tabela de sintomas, invariantes de dinheiro, checklist de publicação e
  particularidades da matrícula.

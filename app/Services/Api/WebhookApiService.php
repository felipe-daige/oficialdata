<?php

namespace App\Services\Api;

use App\Jobs\EnviarWebhookApiJob;
use App\Models\Account;
use App\Models\AccountActivityLog;
use App\Models\ConsultaLote;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Avisa o cliente que a consulta feita por API terminou.
 *
 * 🔴 **Existe por causa do tempo, não da elegância.** A certidão de inteiro teor leva ~4 h ÚTEIS: um
 * cliente sem webhook precisa perguntar `GET /v1/consultas/{protocolo}` repetidamente por uma tarde
 * inteira para descobrir algo que nós soubemos no instante em que aconteceu. Com o rate limit em 60
 * req/min, isso é o integrador escolhendo entre martelar a nossa porta e demorar a saber.
 *
 * 🔴 **Não substitui o polling, e por isso é OPCIONAL.** Cliente sem endereço público — atrás de
 * firewall, rodando local, num ERP que não expõe porta — precisa conseguir integrar do mesmo jeito.
 * O polling continua sendo a fonte da verdade; isto é o atalho.
 *
 * 🔴 **Só dispara para lote de ORIGEM `api`.** A mesma fonte é vendida na tela, e disparar por
 * consulta feita lá mandaria o ERP do cliente reagir a um clique que uma pessoa deu no navegador.
 * É o motivo de `consulta_lotes.origem` existir (2026-08-31): antes, `modo` só ia para o log.
 *
 * §4.4 de docs/plataforma/api/padrao-de-implementacao.md.
 */
class WebhookApiService
{
    public function __construct(private readonly CatalogoApisProprias $catalogo) {}

    public static function ativo(): bool
    {
        return (bool) config('api.webhook.ativo', false) && ! app()->runningUnitTests();
    }

    /** Segredo novo do HMAC. Não é senha de ninguém: é com o que NÓS assinamos o que enviamos. */
    public static function gerarSegredo(): string
    {
        return 'whsec_'.Str::random(48);
    }

    /**
     * Segredo do webhook para o dono ver ou copiar de novo, com o ato na trilha da conta
     * (docs/plataforma/api/tela-tokens.md). Quem chama já conferiu dono, acesso e senha. Null
     * quando não há webhook configurado.
     */
    public function revelarSegredo(Account $conta, User $ator, string $modo): ?string
    {
        $segredo = (string) ($conta->webhook_segredo ?? '');

        if ($segredo === '') {
            return null;
        }

        AccountActivityLog::create([
            'account_id' => $conta->id,
            'actor_user_id' => $ator->id,
            'acao' => 'api_webhook_segredo_visualizado',
            'subject_type' => Account::class,
            'subject_id' => $conta->id,
            'detalhes' => ['modo' => $modo],
            'ip' => request()?->ip(),
            'created_at' => now(),
        ]);

        return $segredo;
    }

    /**
     * A consulta terminou — avisa, se houver a quem.
     *
     * Best-effort do começo ao fim: é chamado depois do fechamento (que já commitou dinheiro e
     * resultado), e nada aqui pode derrubar aquilo. O cliente pagou pelo documento; o webhook é
     * cortesia em cima.
     */
    public function notificarConclusao(?ConsultaLote $lote): void
    {
        if (! self::ativo()) {
            return;
        }

        try {
            // Nullable porque quem chama costuma vir de um `find()` — e um lote que sumiu entre o
            // fechamento e esta linha é caso de log, nunca de exceção sobre dinheiro já commitado.
            if ($lote === null || $lote->origem !== ConsultaLote::ORIGEM_API) {
                return;
            }

            $conta = Account::where('owner_user_id', (int) $lote->user_id)->first();
            $url = trim((string) ($conta->webhook_url ?? ''));
            $segredo = (string) ($conta->webhook_segredo ?? '');

            if ($url === '' || $segredo === '') {
                return;
            }

            EnviarWebhookApiJob::dispatch($url, $segredo, $this->payload($lote));
        } catch (\Throwable $e) {
            // Telemetria nunca pode custar dinheiro ao cliente — mesma regra do `FonteSaudeService`.
            Log::warning('Falha ao despachar webhook da API (ignorada)', [
                'consulta_lote_id' => $lote?->id,
                'erro' => $e->getMessage(),
            ]);
        }
    }

    /**
     * O corpo do aviso.
     *
     * 🔴 **Diz o que aconteceu e onde buscar — nunca o resultado.** Carregar o dado aqui obrigaria o
     * cliente a confiar no que chegou pela rede sem poder reconferir, e faria uma entrega falha
     * perder o conteúdo. Aviso perdido se recupera com uma consulta; dado perdido, não.
     *
     * @return array<string, mixed>
     */
    private function payload(ConsultaLote $lote): array
    {
        $slug = $this->slugDoLote($lote);

        return [
            'evento' => 'consulta.concluida',
            'api_version' => (string) config('api.versao', 'v1'),
            'protocolo' => (string) $lote->id,
            'consulta' => $slug,
            // Estado do LOTE, não veredito sobre o alvo. `concluido` significa que o motor fechou —
            // se a origem recusou, o `code` disso está no resultado, que é onde ele pode ser lido
            // inteiro. Prometer veredito aqui seria repetir, mal, o que o `GET` já responde bem.
            'estado' => (string) $lote->status,
            'concluida_em' => $lote->processado_em?->toIso8601String(),
            'preco' => (float) ($lote->creditos_cobrados ?? 0),
            // Os dois endereços que o cliente vai chamar a seguir. Absolutos: o webhook chega num
            // servidor que não tem a nossa base URL em lugar nenhum.
            //
            // 🔴 `Marca::urlApi()`, NÃO `url()`. Isto roda dentro do `EnviarWebhookApiJob` — fila,
            // sem requisição de entrada —, então `url()` não tem host de origem para herdar e cai
            // em `APP_URL`: o webhook mandaria o cliente para `oficialdata.com.br/v1/...` enquanto
            // a doc e o `servers` do OpenAPI dele declaram `api.oficialdata.com.br`. Os dois hosts
            // atendem, mas é o webhook que carrega o link da certidão de inteiro teor — a entrega
            // mais cara que temos —, e entregar um host que a doc não menciona é o tipo de
            // divergência que vira chamado.
            //
            // Contraste com o `documento_url` do acompanhamento: aquele roda DENTRO da requisição
            // do cliente e herda o host por onde ele chamou, então `url()` acerta lá por construção.
            //
            // Fallback em `APP_URL` porque `/v1/*` também atende na raiz e porque ambiente sem
            // `API_URL` (local, teste) precisa de um endereço que responda.
            'consultar_em' => $this->baseApi()."/v1/consultas/{$lote->id}",
            // Busca nacional (multi-fonte) não entrega documento: link que não abre é pior que nenhum.
            'documento_em' => \App\Support\Api\ApiDoLote::multiFonte($lote) !== null
                ? null
                : $this->baseApi()."/v1/consultas/{$lote->id}/documento",
        ];
    }

    /** Base absoluta da API para os links do webhook. Ver a nota em `consultar_em`. */
    private function baseApi(): string
    {
        return \App\Support\Marca::urlApi() ?: rtrim((string) config('app.url'), '/');
    }

    /** Slug da API cuja fonte este lote executou — a mesma regra do acompanhamento. */
    private function slugDoLote(ConsultaLote $lote): ?string
    {
        // Lote com MARCA (busca nacional, 11/11/2026) diz a própria API; a dedução por fonte
        // devolveria o slug de um tribunal do lote.
        if (($marcado = \App\Support\Api\ApiDoLote::slug($lote)) !== null) {
            return $marcado;
        }

        $fontes = (array) ($lote->fontes_selecionadas ?? []);

        // 🔴 A spec CANÔNICA da chave (ver `CatalogoApisProprias::canonicas()`). O lote guarda a
        // chave da fonte, não o slug chamado: com dezessete endpoints por UF sobre `cnd_estadual`
        // (10/11/2026), o laço anterior devolveria ao webhook do cliente a UF que calhasse de ser a
        // primeira do catálogo — um `api` apontando para `cnd-estadual-al` num pedido de MG. A
        // unificada é o slug honesto, porque é o que serve qualquer UF.
        foreach ($this->catalogo->canonicas() as $chave => $spec) {
            if (in_array($chave, $fontes, true)) {
                return $spec->slug();
            }
        }

        return null;
    }
}

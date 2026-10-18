<?php

namespace App\Jobs;

use App\Services\Api\WebhookApiService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Entrega UM aviso de conclusão ao endereço que o cliente configurou.
 *
 * 🔴 **É aviso, não entrega de dado.** O corpo diz o que aconteceu e onde buscar; quem tem a verdade
 * é o `GET /v1/consultas/{protocolo}`. Isso não é economia de bytes: um webhook que carrega o
 * resultado inteiro obriga o cliente a confiar no que chegou pela rede, sem poder reconferir — e
 * quando a entrega falha (destino fora do ar por meia hora, que é normal) o dado se perde. Aviso
 * perdido se recupera com uma consulta; dado perdido, não.
 *
 * 🔴 **Nunca derruba a consulta.** É despachado DEPOIS do fechamento e roda em job próprio: o
 * cliente pagou por um documento, e o servidor DELE estar fora não pode virar falha nossa. Todo
 * desfecho aqui é log.
 *
 * Contrato: §4.4 de docs/plataforma/api/padrao-de-implementacao.md.
 */
class EnviarWebhookApiJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * 🔴 O corpo vai como ARRAY e a assinatura é feita aqui, no momento do envio — não no
     * despachante. A assinatura cobre o JSON exato que sai pela rede, e serializar duas vezes
     * (uma para assinar, outra para enviar) é como a assinatura passa a não bater com o corpo:
     * basta a ordem das chaves mudar entre as duas passadas.
     *
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        private readonly string $url,
        private readonly string $segredo,
        private readonly array $payload,
    ) {}

    public function tries(): int
    {
        return max(1, (int) config('api.webhook.tentativas', 5));
    }

    /**
     * Espera crescente entre tentativas. O destino é servidor de terceiro: ele cai, reinicia e faz
     * deploy como o nosso, e retry imediato só transforma a indisponibilidade dele em rajada nossa.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return array_map('intval', (array) config('api.webhook.backoff_segundos', [10, 60, 300, 600]));
    }

    public function handle(): void
    {
        // Também protege jobs antigos que já estavam na fila quando o gate foi fechado.
        if (! WebhookApiService::ativo()) {
            return;
        }

        $corpo = json_encode($this->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);

        if ($corpo === false) {
            // Payload que não serializa é defeito NOSSO, e retry não conserta: falha em silêncio,
            // com log, em vez de queimar as 5 tentativas.
            Log::error('Webhook da API: payload não serializável', ['evento' => $this->payload['evento'] ?? null]);

            return;
        }

        $timestamp = now()->toIso8601String();

        $resposta = Http::withHeaders([
            'Content-Type' => 'application/json',
            (string) config('api.webhook.header_timestamp', 'X-OficialData-Timestamp') => $timestamp,
            // 🔴 O timestamp entra na assinatura junto do corpo. Assinar só o corpo deixaria um POST
            // válido capturado ser reenviado para sempre — o cliente não teria como distinguir o
            // aviso de agora do de três semanas atrás.
            (string) config('api.webhook.header_assinatura', 'X-OficialData-Assinatura') => hash_hmac('sha256', $timestamp.'.'.$corpo, $this->segredo),
        ])
            ->timeout((int) config('api.webhook.timeout_segundos', 10))
            ->withBody($corpo, 'application/json')
            ->post($this->url);

        if ($resposta->successful()) {
            Log::info('Webhook da API entregue', [
                'evento' => $this->payload['evento'] ?? null,
                'protocolo' => $this->payload['protocolo'] ?? null,
                'status' => $resposta->status(),
                'tentativa' => $this->attempts(),
            ]);

            return;
        }

        Log::warning('Webhook da API recusado pelo destino', [
            'evento' => $this->payload['evento'] ?? null,
            'protocolo' => $this->payload['protocolo'] ?? null,
            'status' => $resposta->status(),
            'tentativa' => $this->attempts(),
        ]);

        // 4xx que não é 408/429 é problema de CONTRATO, não de disponibilidade: URL errada, rota
        // que não existe, autenticação do lado deles. Retentar 5 vezes contra um 404 não conserta
        // nada e só atrasa os avisos que vêm atrás na fila.
        if ($resposta->clientError() && ! in_array($resposta->status(), [408, 429], true)) {
            return;
        }

        // 5xx e timeout: aí sim vale insistir — o destino pode estar reiniciando.
        $this->release($this->backoff()[$this->attempts() - 1] ?? 600);
    }

    /**
     * Desistiu depois de todas as tentativas. Log em nível de erro porque isto é o cliente ficando
     * sem saber que o documento dele ficou pronto — e o suporte precisa achar pelo protocolo.
     */
    public function failed(\Throwable $e): void
    {
        Log::error('Webhook da API não entregue após todas as tentativas', [
            'evento' => $this->payload['evento'] ?? null,
            'protocolo' => $this->payload['protocolo'] ?? null,
            'url' => $this->url,
            'erro' => $e->getMessage(),
        ]);
    }
}

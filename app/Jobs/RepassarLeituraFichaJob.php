<?php

namespace App\Jobs;

use App\Services\Whatsapp\RepasseLeituraFicha;
use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Http;

/**
 * Entrega à Ficha do Imóvel um passo da leitura pelo WhatsApp ({@see RepasseLeituraFicha}). Assinado com HMAC sobre
 * `{hora}.{corpo}`; a Ficha ignora a mensagem repetida, então repetir é seguro. Uma por vez em cada conversa.
 */
class RepassarLeituraFichaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 100;

    /** Esperar a vez na conversa não é falha: quem limita é o prazo e o número de erros. */
    public int $tries = 0;

    public int $maxExceptions = 3;

    /** @param  array<string, mixed>  $corpo */
    public function __construct(public int $conversaId, public array $corpo) {}

    public function retryUntil(): DateTimeInterface
    {
        return now()->addMinutes(30);
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120];
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('ficha-leitura-'.$this->conversaId))->releaseAfter(5)->expireAfter(120)];
    }

    public function handle(): void
    {
        if (! RepasseLeituraFicha::ligado()) {
            return;
        }
        $json = json_encode($this->corpo, JSON_THROW_ON_ERROR);
        $hora = (string) now()->getTimestamp();
        Http::withHeaders([
            'X-Ficha-Hora' => $hora,
            'X-Ficha-Assinatura' => hash_hmac('sha256', $hora.'.'.$json, (string) config('services.ficha_leitura_whatsapp.segredo')),
        ])->withBody($json, 'application/json')->acceptJson()->connectTimeout(5)->timeout(90)
            ->post((string) config('services.ficha_leitura_whatsapp.url'))->throw();
    }
}

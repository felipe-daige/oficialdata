<?php

namespace App\Jobs;

use App\Services\Whatsapp\EvolutionWhatsappService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * WhatsApp administrativo com as fontes que saíram ou voltaram à venda numa rodada do teste de porta
 * ({@see \App\Services\Consultas\Saude\PortaDeVenda}). Mesmo número do resumo da operação.
 */
class AvisarPortaAdminJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 90;

    public function __construct(public string $texto) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(EvolutionWhatsappService $whatsapp): void
    {
        $telefone = (string) config('resumo.whatsapp');
        if ($telefone === '') {
            throw new \RuntimeException('Destino do aviso do teste de porta não configurado (resumo.whatsapp).');
        }

        $whatsapp->enviarTexto($telefone, $this->texto);
    }
}

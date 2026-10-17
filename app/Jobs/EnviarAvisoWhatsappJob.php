<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Whatsapp\AvisoWhatsappService;
use App\Support\Whatsapp\AvisoWhatsapp;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Envio de um aviso ao WhatsApp do cliente — enfileirado pelo {@see \App\Notifications\Channels\WhatsappChannel}.
 *
 * Retry com backoff (1, 5, 15 min) só para falha de transporte (Evolution fora, timeout). Número
 * sem WhatsApp não é falha: o serviço pula e o job termina.
 */
class EnviarAvisoWhatsappJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 90;

    public function __construct(
        public int $userId,
        public string $telefone,
        public AvisoWhatsapp $aviso,
    ) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(AvisoWhatsappService $servico): void
    {
        $user = User::find($this->userId);

        // Desligou entre o enfileiramento e o envio: vale a vontade de agora.
        if ($user === null || ! $user->whatsapp_avisos) {
            return;
        }

        $servico->enviar($user, $this->telefone, $this->aviso);
    }

    public function failed(\Throwable $e): void
    {
        \Illuminate\Support\Facades\Cache::forget(\App\Notifications\Channels\WhatsappChannel::chaveDedup($this->aviso));
        Log::warning('EnviarAvisoWhatsappJob: desistiu depois das tentativas', [
            'user' => $this->userId, 'chave' => $this->aviso->chave, 'erro' => $e->getMessage(),
        ]);
    }
}

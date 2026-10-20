<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;

/**
 * Roda o canário pedido pelo botão "Verificar agora" ({@see \App\Services\Consultas\Saude\VerificacaoManual}).
 *
 * 🔴 Em PROCESSO PRÓPRIO, nunca com `Artisan::call` aqui dentro: o `consulta:canario-tribunal` faz
 * `config()->set` de `max_fichas` e marca o `RegistroCustoProvedor` como `canario` contando que o
 * processo morre no fim. Dentro do worker, as consultas de cliente seguintes herdariam uma ficha só
 * e o custo delas iria para o canário.
 */
class VerificarFonteManualJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    // Um clique, uma corrida: repetir sozinho gastaria o captcha de novo.
    public int $tries = 1;

    public int $timeout = 550;

    /** @param  list<string>  $argumentos */
    public function __construct(public string $comando, public array $argumentos, public ?int $por = null) {}

    public function handle(): void
    {
        $resultado = Process::path(base_path())->timeout(500)
            ->run(['php', 'artisan', $this->comando, ...$this->argumentos]);

        Log::info('Verificação manual de fonte', [
            'comando' => $this->comando,
            'argumentos' => $this->argumentos,
            'por' => $this->por,
            'saida' => $resultado->exitCode(),
        ]);
    }
}

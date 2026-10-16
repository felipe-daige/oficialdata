<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/** Sinal local do tick; a telemetria do HOST detecta silêncio mesmo se o scheduler parar. */
class SaudeBatimentoSchedulerCommand extends Command
{
    protected $signature = 'saude:batimento-scheduler';

    protected $description = 'Registra o tick do scheduler para a telemetria existente no host';

    public function handle(): int
    {
        $arquivo = (string) config('consultas.saude.batimento_scheduler_arquivo', storage_path('logs/saude-scheduler.timestamp'));
        $temporario = $arquivo.'.'.getmypid().'.tmp';

        try {
            if (file_put_contents($temporario, now()->timestamp.PHP_EOL, LOCK_EX) === false
                || ! rename($temporario, $arquivo)) {
                $this->error('Não foi possível gravar o batimento do scheduler.');

                return self::FAILURE;
            }
        } finally {
            if (is_file($temporario)) {
                unlink($temporario);
            }
        }

        return self::SUCCESS;
    }
}

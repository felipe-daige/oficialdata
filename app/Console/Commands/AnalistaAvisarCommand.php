<?php

namespace App\Console\Commands;

use App\Services\Analista\AvisoAnalista;
use App\Services\Whatsapp\EvolutionWhatsappService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Aviso imediato do analista: UMA recomendação da classe quente (desistência no preço nas últimas
 * 6 horas, pagante que acabou de parar), no máximo uma por hora e dentro do teto do dia.
 * Sem `--enviar` só imprime e não marca nada: é a porta para conferir o texto antes de enviar.
 */
class AnalistaAvisarCommand extends Command
{
    protected $signature = 'analista:avisar {--enviar : envia ao WhatsApp do admin (config resumo.whatsapp)}';

    protected $description = 'Aviso imediato de uma recomendação quente do analista de uso';

    public function handle(AvisoAnalista $aviso, EvolutionWhatsappService $whatsapp): int
    {
        $escolhidos = $aviso->paraAvisoImediato();
        if ($escolhidos->isEmpty()) {
            $this->info('Nada a avisar agora.');

            return self::SUCCESS;
        }

        $parecer = $escolhidos->first();
        $texto = $aviso->textoImediato($parecer);
        $this->line($texto);

        if (! $this->option('enviar')) {
            return self::SUCCESS;
        }

        $destino = (string) config('resumo.whatsapp', '');
        if ($destino === '') {
            $this->error('Destino não configurado (resumo.whatsapp).');

            return self::FAILURE;
        }

        try {
            $whatsapp->enviarTexto($destino, $texto);
        } catch (\Throwable $e) {
            Log::warning('Aviso do analista não enviado', ['parecer' => $parecer->id, 'erro' => $e->getMessage()]);
            $this->error('Falha ao enviar: '.$e->getMessage());

            return self::FAILURE;
        }

        $aviso->marcarAvisados([$parecer]);
        $this->info('Enviado.');

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Services\Api\GuiaApisPdf;
use App\Support\HoraBr;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

final class GuiaApisPdfCommand extends Command
{
    protected $signature = 'api:guia-pdf
        {--saida= : Caminho do PDF; padrão em storage/app/propostas-api}';

    protected $description = 'Gera o Guia das APIs OficialData (todas as APIs abertas, com preço), sem executar consultas';

    public function handle(GuiaApisPdf $servico): int
    {
        $saida = trim((string) $this->option('saida'));
        if ($saida === '') {
            $saida = storage_path('app/propostas-api/Guia-APIs-'.HoraBr::agora('Y-m-d').'.pdf');
        } elseif (! str_starts_with($saida, '/')) {
            $saida = base_path($saida);
        }

        if (strtolower(pathinfo($saida, PATHINFO_EXTENSION)) !== 'pdf') {
            $this->error('O caminho de saída deve terminar em .pdf.');

            return self::FAILURE;
        }

        // Renderizar antes de escrever evita truncar um PDF existente se a geração falhar.
        $pdf = $servico->render();
        File::ensureDirectoryExists(dirname($saida));
        File::put($saida, $pdf);

        $this->info('PDF: '.$saida);
        $this->line('Preços de referência do canal API. O orçamento da conta informa o preço final.');

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Services\Api\GuiaCartorioApiPdf;
use App\Support\HoraBr;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

final class GuiaCartorioApiPdfCommand extends Command
{
    protected $signature = 'api:guia-cartorio-pdf
        {--sem-precos : Gera a cópia sem nenhum valor em R$, para quem revende}
        {--saida= : Caminho do PDF; padrão em storage/app/propostas-api}';

    protected $description = 'Gera o guia das APIs de registro de imóveis (serviços, preços, cobertura e integração), sem executar consultas';

    public function handle(GuiaCartorioApiPdf $servico): int
    {
        $comPrecos = ! $this->option('sem-precos');

        $saida = trim((string) $this->option('saida'));
        if ($saida === '') {
            $saida = storage_path('app/propostas-api/Guia-Cartorio-API-'
                .($comPrecos ? '' : 'sem-precos-').HoraBr::agora('Y-m-d').'.pdf');
        } elseif (! str_starts_with($saida, '/')) {
            $saida = base_path($saida);
        }

        if (strtolower(pathinfo($saida, PATHINFO_EXTENSION)) !== 'pdf') {
            $this->error('O caminho de saída deve terminar em .pdf.');

            return self::FAILURE;
        }

        // Renderizar antes de escrever evita truncar um PDF existente se a geração falhar.
        $pdf = $servico->render($comPrecos);
        File::ensureDirectoryExists(dirname($saida));
        File::put($saida, $pdf);

        $this->info('PDF: '.$saida);
        $this->line($comPrecos
            ? 'Preços de referência do canal API. O orçamento da conta informa o preço final.'
            : 'Versão sem preços.');

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Services\Api\GuiaApisPdf;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

final class GuiaApisPdfCommand extends Command
{
    protected $signature = 'api:guia-pdf
        {--sem-precos : Cópia sem valores em R$, para o parceiro que revende}
        {--saida= : Caminho do PDF; padrão em storage/app/propostas-api}';

    protected $description = 'Gera o Guia das APIs OficialData, o PDF canônico da API (todas as APIs abertas), sem executar consultas';

    public function handle(GuiaApisPdf $servico): int
    {
        $comPrecos = ! $this->option('sem-precos');
        $saida = trim((string) $this->option('saida'));
        if ($saida === '') {
            // Sem destino, sai o PAR do dia (08/12/2026): com e sem preço listando as mesmas APIs.
            foreach ([true, false] as $versao) {
                $pdf = $servico->render($versao);
                $destino = storage_path('app/propostas-api/'.GuiaApisPdf::arquivo($versao));
                File::ensureDirectoryExists(dirname($destino));
                File::put($destino, $pdf);
                $this->info('PDF: '.$destino);
            }

            return self::SUCCESS;
        }
        if (! str_starts_with($saida, '/')) {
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
        $this->line($comPrecos ? 'Preços de referência do canal API. O orçamento da conta informa o preço final.' : 'Versão sem preços.');

        return self::SUCCESS;
    }
}

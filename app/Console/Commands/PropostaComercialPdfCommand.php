<?php

namespace App\Console\Commands;

use App\Services\Comercial\PropostaComercialPdf;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

final class PropostaComercialPdfCommand extends Command
{
    protected $signature = 'comercial:proposta-pdf
        {--brasil-salomao : Edição Brasil Salomão, com o resumo da economia e as condições da parceria}
        {--saida= : Caminho do PDF; padrão em storage/app/propostas-api}';

    protected $description = 'Gera a Proposta comercial OficialData (planos e Guia das APIs), o PDF canônico de venda, sem executar consultas';

    public function handle(PropostaComercialPdf $servico): int
    {
        $brasilSalomao = (bool) $this->option('brasil-salomao');
        $saida = trim((string) $this->option('saida'));
        if ($saida === '') {
            $saida = storage_path('app/propostas-api/'.PropostaComercialPdf::arquivo($brasilSalomao));
        } elseif (! str_starts_with($saida, '/')) {
            $saida = base_path($saida);
        }

        if (strtolower(pathinfo($saida, PATHINFO_EXTENSION)) !== 'pdf') {
            $this->error('O caminho de saída deve terminar em .pdf.');

            return self::FAILURE;
        }

        // Renderizar antes de escrever evita truncar um PDF existente se a geração falhar.
        $pdf = $servico->render($brasilSalomao);
        File::ensureDirectoryExists(dirname($saida));
        File::put($saida, $pdf);

        $this->info('PDF: '.$saida);
        $this->line('Valores de hoje. Nenhum acesso, plano ou contrato alterado.');

        return self::SUCCESS;
    }
}

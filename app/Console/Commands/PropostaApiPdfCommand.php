<?php

namespace App\Console\Commands;

use App\Services\Api\PropostaApiPdf;
use App\Support\HoraBr;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

final class PropostaApiPdfCommand extends Command
{
    protected $signature = 'api:proposta-pdf
        {--para= : Destinatário da proposta}
        {--teste-ate= : Data final do piloto já autorizado, no formato AAAA-MM-DD}
        {--saida= : Caminho do PDF; padrão em storage/app/propostas-api}';

    protected $description = 'Gera proposta comercial da API com preços, planos e limites atuais, sem executar consultas';

    public function handle(PropostaApiPdf $servico): int
    {
        $para = trim((string) $this->option('para'));
        $testeAte = trim((string) $this->option('teste-ate'));

        if ($testeAte !== '') {
            $data = \DateTimeImmutable::createFromFormat('!Y-m-d', $testeAte);
            if ($data === false || $data->format('Y-m-d') !== $testeAte) {
                $this->error('Use --teste-ate=AAAA-MM-DD com uma data válida.');

                return self::FAILURE;
            }
        }

        $saida = trim((string) $this->option('saida'));
        if ($saida === '') {
            $saida = storage_path('app/propostas-api/Proposta-API-'
                .(Str::slug($para) ?: 'comercial').'-'.HoraBr::agora('Y-m-d').'.pdf');
        } elseif (! str_starts_with($saida, '/')) {
            $saida = base_path($saida);
        }

        if (strtolower(pathinfo($saida, PATHINFO_EXTENSION)) !== 'pdf') {
            $this->error('O caminho de saída deve terminar em .pdf.');

            return self::FAILURE;
        }

        // Renderizar antes de escrever evita truncar um PDF existente se a geração falhar.
        $pdf = $servico->render($para !== '' ? $para : null, $testeAte !== '' ? $testeAte : null);
        File::ensureDirectoryExists(dirname($saida));
        File::put($saida, $pdf);

        $this->info('PDF: '.$saida);
        $this->line('Preços de referência do canal API. O orçamento da conta informa o preço final.');
        if ($testeAte !== '') {
            $this->line('A data de teste apenas identifica a proposta; não concede acesso nem altera o piloto.');
        }

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Services\Comercial\PortfolioComercialPdf;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

final class PortfolioComercialPdfCommand extends Command
{
    protected $signature = 'comercial:portfolio-pdf
        {--diretorio= : Diretório privado de saída; padrão storage/app/portfolio-comercial}
        {--previa-cards : Gera quatro prévias com cards, cruzando Brasil Salomão e fontes privadas}
        {--snapshot= : Reutiliza um snapshot JSON local em vez de reler o catálogo}';

    protected $description = 'Gera PDFs canônicos geral e Brasil Salomão com o mesmo snapshot, sem consultas externas';

    public function handle(PortfolioComercialPdf $servico): int
    {
        $previa = (bool) $this->option('previa-cards');
        $diretorio = trim((string) $this->option('diretorio')) ?: storage_path('app/portfolio-comercial'.($previa ? '/previa-cards' : ''));
        if (! str_starts_with($diretorio, '/')) {
            $diretorio = base_path($diretorio);
        }
        $snapshot = trim((string) $this->option('snapshot'));
        if ($snapshot !== '' && ! str_starts_with($snapshot, '/')) {
            $snapshot = base_path($snapshot);
        }
        $dados = $snapshot === '' ? $servico->dados() : json_decode(File::get($snapshot), true, 512, JSON_THROW_ON_ERROR);
        $arquivos = [];
        // As versões com cards começam pelo público e pelo tratamento das fontes privadas.
        foreach ([false, true] as $exclusiva) {
            foreach ($previa ? [true, false] : [true] as $privadas) {
                $nome = $previa
                    ? ($exclusiva ? 'BRASIL-SALOMAO' : 'GERAL')
                        .'__'.($privadas ? 'COM' : 'SEM').'-FONTES-PRIVADAS'
                        .'__Portfolio-OficialData__'.implode('-', array_reverse(explode('/', $dados['hoje']))).'.pdf'
                    : 'OficialData-Portfolio-Canonico'.($exclusiva ? '-Brasil-Salomao' : '').'.pdf';
                $arquivos[$nome] = $servico->render($dados, $exclusiva, $privadas, $previa);
            }
        }
        File::ensureDirectoryExists($diretorio);
        foreach ($arquivos as $nome => $bytes) {
            File::put($diretorio.'/'.$nome, $bytes);
            $this->info($diretorio.'/'.$nome);
        }
        File::put($diretorio.'/snapshot.json', json_encode($dados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $this->line($dados['totalFontes'].' fontes, sem preços individuais no inventário. Nenhum acesso ou contrato alterado.');

        return self::SUCCESS;
    }
}

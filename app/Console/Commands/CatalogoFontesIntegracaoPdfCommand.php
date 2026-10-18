<?php

namespace App\Console\Commands;

use App\Services\Comercial\CatalogoFontesPdf;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

final class CatalogoFontesIntegracaoPdfCommand extends Command
{
    protected $signature = 'comercial:fontes-pdf {--destinatario= : Nome do destinatário} {--diretorio= : Diretório privado de saída}';

    protected $description = 'Gera catálogo de fontes sem preços, com canais API e plataforma separados; não envia mensagens';

    public function handle(CatalogoFontesPdf $servico): int
    {
        $destinatario = trim((string) $this->option('destinatario')) ?: 'Apresentação comercial';
        $diretorio = trim((string) $this->option('diretorio')) ?: storage_path('app/comercial/fontes-integracao/'.now()->format('Ymd'));
        if (! str_starts_with($diretorio, '/')) {
            $diretorio = base_path($diretorio);
        }
        $dados = $servico->dados($destinatario);
        $nome = Str::upper(Str::slug($destinatario)).'__Fontes-e-Integracoes-OficialData__'.now()->format('Y-m-d').'.pdf';
        $bytes = $servico->render($dados);
        File::ensureDirectoryExists($diretorio);
        File::put($diretorio.'/'.$nome, $bytes);
        File::put($diretorio.'/snapshot.json', json_encode($dados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $this->info($diretorio.'/'.$nome);
        $this->line($dados['total'].' fontes; '.count($dados['integracoes']).' integrações API. Sem preços, consultas externas ou envio de mensagens.');

        return self::SUCCESS;
    }
}

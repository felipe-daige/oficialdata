<?php

namespace App\Console\Commands;

use App\Services\Rfb\SincronizacaoCnpjIndexavel;
use Illuminate\Console\Command;

class RfbSincronizarCnpjIndexavelCommand extends Command
{
    protected $signature = 'rfb:cnpj-indexavel-sync
        {--competencia= : AAAA-MM (padrão: a última que a RFB publicou)}
        {--forcar : refaz uma competência já publicada}';

    protected $description = 'Monta a lista curada de CNPJs que o sitemap oferece ao buscador (/sitemap-empresas.xml)';

    public function handle(SincronizacaoCnpjIndexavel $sincronizacao): int
    {
        try {
            $resultado = $sincronizacao->executar(
                competencia: $this->option('competencia') ?: null,
                log: fn (string $mensagem) => $this->line('  '.$mensagem),
                forcar: (bool) $this->option('forcar'),
            );
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->newLine();
        $this->info(sprintf(
            'Lista indexável %s publicada: %s CNPJs, %s arquivos, %s MB, %ss.',
            $resultado['competencia'],
            number_format($resultado['linhas'], 0, ',', '.'),
            $resultado['arquivos'],
            number_format($resultado['bytes'] / 1048576, 0, ',', '.'),
            $resultado['segundos'],
        ));

        return self::SUCCESS;
    }
}

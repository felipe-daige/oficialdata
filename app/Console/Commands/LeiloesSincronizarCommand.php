<?php

namespace App\Console\Commands;

use App\Services\Leiloes\NavegadorLeiloes;
use App\Services\Leiloes\SincronizacaoLeiloes;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

class LeiloesSincronizarCommand extends Command
{
    protected $signature = 'leiloes:sync {fonte?* : mega, zuk, biasi, frazao, globo, grupolance, web, judiciais, dlance (padrão: todas)}';

    protected $description = 'Atualiza os leilões de imóveis da capital paulista no banco rfb';

    public function handle(SincronizacaoLeiloes $sync): int
    {
        $fontes = config('leiloes.fontes', []);
        $falhou = false;
        foreach (array_unique($this->argument('fonte') ?: array_keys($fontes)) as $chave) {
            if (! isset($fontes[$chave])) {
                $this->error('Fonte desconhecida. Use '.implode(', ', array_keys($fontes)).'.');
                $falhou = true;

                continue;
            }
            try {
                // A segunda fonte espera a primeira mesmo se a coleta passar da janela da agenda.
                $r = Cache::lock('leiloes:coleta', 10800)->block(3600, function () use ($sync, $fontes, $chave) {
                    return $sync->executar(app($fontes[$chave]['classe']), new NavegadorLeiloes($chave));
                });
                $this->info("{$chave}: {$r['linhas']} anúncios, {$r['erros']} erros, versão {$r['versao']}.");
            } catch (Throwable) {
                $this->error("{$chave}: falha na coleta. Consulte o registro da carga.");
                $falhou = true;
            }
        }

        return $falhou ? self::FAILURE : self::SUCCESS;
    }
}

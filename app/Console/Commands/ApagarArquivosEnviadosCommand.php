<?php

namespace App\Console\Commands;

use App\Support\Onr\PrazoArquivosEnviados;
use Illuminate\Console\Command;

class ApagarArquivosEnviadosCommand extends Command
{
    protected $signature = 'anexos:apagar-vencidos';

    protected $description = 'Apaga os PDFs que o cliente enviou: o original em 30 dias e a matrícula lida, com a explicação, em 6 meses';

    public function handle(PrazoArquivosEnviados $prazo): int
    {
        $this->line(json_encode($prazo->apagarVencidos(), JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}

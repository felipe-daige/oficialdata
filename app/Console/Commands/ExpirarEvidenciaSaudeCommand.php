<?php

namespace App\Console\Commands;

use App\Services\Consultas\Saude\FonteSaudeService;
use Illuminate\Console\Command;

/**
 * Solta as fontes presas em `fora` com evidência vencida.
 *
 * Fino de propósito: a regra inteira — inclusive o que NUNCA expira — mora em
 * {@see FonteSaudeService::expirarEvidencia()}, porque é lá que estão o breaker e os motivos que
 * derrubaram cada linha. Comando com regra própria seria uma segunda autoridade sobre o mesmo
 * estado, e as duas divergiriam.
 */
class ExpirarEvidenciaSaudeCommand extends Command
{
    protected $signature = 'saude:expirar-evidencia';

    protected $description = 'Devolve à venda fontes presas em INDISPONÍVEL com evidência vencida';

    public function handle(FonteSaudeService $saude): int
    {
        $soltas = $saude->expirarEvidencia();
        $saude->revisarAvisos();

        $this->info($soltas === 0
            ? 'Nenhuma fonte com evidência vencida.'
            : "{$soltas} fonte(s) devolvida(s) à venda para o próximo tráfego decidir.");

        return self::SUCCESS;
    }
}

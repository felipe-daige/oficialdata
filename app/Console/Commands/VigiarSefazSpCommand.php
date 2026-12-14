<?php

namespace App\Console\Commands;

use App\Jobs\AvisarFalhaSefazSpAdminJob;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaSpFonte;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Checagem de hora em hora do robô da CND estadual de SP (SIDEB próprio, aberto em 08/12/2026).
 * Só lê `GET /sefaz-sp/estado` no atendente: não emite, não reloga, não gasta. Sessão caída
 * (`AGUARDANDO_HUMANO`) é normal (o teto do IdP é 1 h e o robô reloga quando um pedido chega);
 * o que avisa é atendente fora do ar ou trava de ato a conferir. Saída 1 quando acusa.
 */
class VigiarSefazSpCommand extends Command
{
    protected $signature = 'sefaz-sp:vigiar';

    protected $description = 'Avisa o admin quando o robô da CND estadual de SP está fora do ar ou travado';

    public function handle(): int
    {
        if (! (new CndEstadualDiretaSpFonte)->pronta()) {
            $this->line('SP próprio desligado (gate ou endereço vazio): nada a vigiar.');

            return self::SUCCESS;
        }

        $base = rtrim((string) config('rpa.sefaz_sp.base_url'), '/');
        try {
            $resposta = Http::withToken((string) config('rpa.token'))->timeout(10)->get($base.'/sefaz-sp/estado');
            $estado = $resposta->successful() ? (string) ($resposta->json('estado') ?? '') : null;
        } catch (\Throwable $e) {
            $estado = null;
        }

        if ($estado === null) {
            $this->error('Robô de SP não respondeu.');
            AvisarFalhaSefazSpAdminJob::avisar('INALCANCAVEL');

            return self::FAILURE;
        }
        if ($estado === 'CONFERIR_ATO_ANTERIOR') {
            $this->error('Robô de SP travado com ato a conferir.');
            AvisarFalhaSefazSpAdminJob::avisar('TRAVA');

            return self::FAILURE;
        }

        $this->line("Robô de SP: {$estado}.");

        return self::SUCCESS;
    }
}

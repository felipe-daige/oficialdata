<?php

namespace App\Console\Commands;

use App\Services\Provedores\VigiaCaixaOnr;
use Illuminate\Console\Command;

/** Ver {@see VigiaCaixaOnr}: saldo do portal × ledger, para achar gasto no ONR sem cliente. */
class VigiarCaixaOnrCommand extends Command
{
    protected $signature = 'onr:vigiar-caixa';

    protected $description = 'Confere o saldo real do ONR contra o registrado e acusa gasto sem cliente';

    public function handle(VigiaCaixaOnr $vigia): int
    {
        $r = $vigia->conferir();
        $brl = fn (?float $v) => $v === null ? '-' : 'R$ '.number_format($v, 2, ',', '.');

        $this->line(sprintf('%s · lido %s · esperado %s · diferença %s',
            $r['estado'], $brl($r['lido']), $brl($r['esperado']), $brl($r['diferenca'])));

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Services\Consultas\Providers\RpaRiDigitalVmProvider;
use Illuminate\Console\Command;

/** Diagnóstico gratuito: não entrega nem cria pedido. */
class RiVmConferirCommand extends Command
{
    protected $signature = 'ri:vm-conferir {protocolo}';

    protected $description = 'Confere PDF de visualização existente no ONR, sem entregar ou protocolar (R$ 0)';

    public function handle(RpaRiDigitalVmProvider $provider): int
    {
        $r = $provider->consultar('ri/vm/conferir', ['protocolo' => (string) $this->argument('protocolo')]);
        $this->line('status: '.$r->status);
        if ($r->status !== 'sucesso') {
            $this->line($r->mensagem ?? '');

            return self::FAILURE;
        }
        $doc = $r->raw['data'][0];
        $this->line('escolhido: '.$doc['anexo_id']);
        $this->line('sha256: '.$doc['sha256']);
        $this->line('arquivo: '.$doc['arquivo']);

        return self::SUCCESS;
    }
}

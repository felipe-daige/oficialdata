<?php

namespace App\Jobs;

use App\Models\User;
use App\Notifications\FonteIndisponivelAdmin;
use App\Notifications\FontesAgrupadasAdmin;
use App\Notifications\FonteVoltouAdmin;
use App\Services\Consultas\Saude\AvisosFonteAgrupados;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

/**
 * Descarrega a caixa de avisos de fonte e manda UM aviso por incidente — ver
 * {@see AvisosFonteAgrupados}. Uma fonte só = o e-mail de sempre; várias = a lista num e-mail só.
 */
class EnviarAvisosFonteJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 2;

    public function __construct(public string $tipo) {}

    public function handle(AvisosFonteAgrupados $caixa): void
    {
        $itens = $caixa->descarregar($this->tipo);
        $admins = User::where('is_admin', true)->get();

        if ($itens === [] || $admins->isEmpty()) {
            return;
        }

        if (count($itens) > 1) {
            Notification::send($admins, new FontesAgrupadasAdmin($this->tipo, $itens));

            return;
        }

        $i = $itens[0];
        Notification::send($admins, $this->tipo === AvisosFonteAgrupados::SAIDA
            ? new FonteIndisponivelAdmin(
                chave: $i['chave'], nome: $i['nome'], motivo: $i['motivo'], permanente: (bool) $i['permanente'],
                pendenciasAfetadas: (int) $i['pendencias'], valorRetido: (float) $i['valor_retido'],
            )
            : new FonteVoltouAdmin(chave: $i['chave'], nome: $i['nome'], foraDesde: Carbon::parse($i['fora_desde'])));
    }
}

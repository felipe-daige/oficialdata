<?php

namespace App\Services\Monitoramento;

use App\Models\Processo;
use Illuminate\Support\Facades\DB;

/** Frescor observado, sem inferir cobertura integral da origem. */
class ConfiancaProcessual
{
    public function de(Processo $processo): array
    {
        $base = DB::table('monitoramento_execucoes')->where('tipo', 'processo')
            ->where('alvo_id', $processo->id)->where('user_id', $processo->user_id);
        $ultima = (clone $base)->orderByDesc('created_at')->first(['desfecho', 'created_at']);
        $sucesso = (clone $base)->whereIn('desfecho', [
            RegistroExecucaoMonitoramento::NOVIDADE,
            RegistroExecucaoMonitoramento::SEM_NOVIDADE,
        ])->orderByDesc('created_at')->value('created_at');

        return [
            'ultimo_sucesso' => $sucesso,
            'ultima_tentativa' => $ultima?->created_at,
            'ultimo_desfecho' => $ultima?->desfecho,
            'proxima_prevista' => $processo->proxima_varredura_em,
            'atrasado' => $processo->monitorado && $processo->proxima_varredura_em?->isPast() && ! $processo->monitoramento_pausado_motivo,
            'pausa' => $processo->monitoramento_pausado_motivo,
            'lacuna' => (bool) $processo->possivel_lacuna,
            'cobertura_parcial' => $ultima?->desfecho === RegistroExecucaoMonitoramento::PARCIAL
                || $processo->historicoTruncado(),
        ];
    }
}

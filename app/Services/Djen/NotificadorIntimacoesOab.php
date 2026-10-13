<?php

namespace App\Services\Djen;

use App\Models\DjenComunicacao;
use App\Models\OabMonitorada;
use App\Services\AlertaCentralService;

/** Um alerta por processo com comunicação nova — mesmo canal (sino, e-mail, digest) do monitoramento. */
class NotificadorIntimacoesOab
{
    public function __construct(private AlertaCentralService $alertas) {}

    /** @param list<DjenComunicacao> $novas */
    public function notificar(OabMonitorada $oab, array $novas): int
    {
        $porProcesso = collect($novas)->filter(fn ($c) => $c->processo_id !== null)->groupBy('processo_id');

        foreach ($porProcesso as $processoId => $comunicacoes) {
            $processo = $comunicacoes->first()->processo;
            $intimacao = $comunicacoes->contains(fn ($c) => $c->tipo === 'Intimação');
            $this->alertas->registrarAlertaMonitoramento([
                'user_id' => $oab->user_id,
                'tipo' => 'oab_intimacao',
                'severidade' => $intimacao ? 'alta' : 'baixa',
                'titulo' => ($intimacao ? 'Intimação' : 'Publicação').' no DJEN · '.$processo->numero_formatado,
                'descricao' => sprintf('OAB %s/%s · %s · %s', $oab->numero.($oab->complemento ?? ''), $oab->uf, $comunicacoes->first()->sigla_tribunal,
                    mb_substr((string) $comunicacoes->first()->texto, 0, 200)),
                'processo_id' => $processoId,
                'dedup_extra' => 'djen:'.$comunicacoes->pluck('djen_id')->sort()->implode(','),
            ]);
        }

        return $porProcesso->count();
    }
}

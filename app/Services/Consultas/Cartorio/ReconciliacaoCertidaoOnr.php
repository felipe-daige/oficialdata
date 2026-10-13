<?php

namespace App\Services\Consultas\Cartorio;

use App\Models\CertidaoPedido;
use App\Services\Rpa\RpaClient;

/**
 * Reconciliação do pedido próprio de certidão (F4) — só leitura, R$ 0. A listagem da certidão dá para
 * casar o DIA e a SERVENTIA (CNS no Número Registral), nem matrícula nem município (spec §4.3). Antes
 * do ato o robô provou que não havia pedido do dia naquela serventia; depois, o candidato é o protocolo
 * do dia na serventia que nenhum outro pedido nosso já tem. Um só → adotado; zero ou mais → ninguém.
 */
class ReconciliacaoCertidaoOnr
{
    public function __construct(private RpaClient $rpa) {}

    /**
     * Protocolos candidatos para a intenção, ou `null` quando a listagem não respondeu.
     *
     * @return list<string>|null
     */
    public function candidatos(CertidaoPedido $pedido): ?array
    {
        $correlacao = (array) $pedido->correlacao;
        $cns = (string) ($correlacao['certidao_cns'] ?? '');
        $dia = (string) ($correlacao['certidao_dia'] ?? '');
        if (! preg_match('/^\d{6}$/D', $cns) || ! preg_match('/^\d{8}$/D', $dia)) {
            return null;
        }
        $r = $this->rpa->riCertidaoDoDia($cns, $dia);
        if (($r['estado'] ?? '') !== 'SUCESSO' || ! is_array($r['protocolos'] ?? null)) {
            return null;
        }
        $protocolos = array_values(array_filter(array_map('strval', $r['protocolos']), fn ($p) => preg_match('/^P\d{11}D$/D', $p) === 1));
        if ($protocolos === []) {
            return [];
        }
        $comDono = CertidaoPedido::whereKeyNot($pedido->id)
            ->whereIn('correlacao->numero_pedido', $protocolos)
            ->get()
            ->map(fn (CertidaoPedido $p) => (string) ($p->correlacao['numero_pedido'] ?? ''))
            ->all();

        return array_values(array_diff($protocolos, $comDono));
    }
}

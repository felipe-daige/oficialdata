<?php

namespace App\Services\Consultas\JusticaFederal;

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrf3DiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrf6DiretaFonteBase;
use App\Services\Consultas\Providers\RpaTrf3Provider;
use App\Services\Consultas\Providers\RpaTrf6Provider;
use Illuminate\Support\Facades\Log;

/**
 * Antes do laço de fontes do job: se o alvo vai pedir 2+ certidões do TRF3, ou 2+ do TRF6, pede
 * as de cada tribunal de uma vez. Irmão do {@see \App\Services\Consultas\Cjf\AnteciparCertidoesCjf}.
 *
 * ⚡ O motor roda as fontes de um alvo em SEQUÊNCIA, e o nó de RPA atende uma execução por vez:
 * cível + criminal + eleitoral ocupavam a vez três vezes. Medido em 2026-09-29 (lote 800, CPF):
 * as seis certidões TRF3 + TRF6 de um alvo levaram 246 s. Em lote, o TRF3 abre um Chrome por tipo
 * ao mesmo tempo e o TRF6 faz os três eprocs em paralelo e uma página do PJe só.
 *
 * Nunca derruba nada: sem 2 certidões do mesmo tribunal, ou com qualquer falha aqui, não guarda
 * nada daquele tribunal e o laço pede uma a uma, como sempre fez.
 */
class AnteciparCertidoesTrf
{
    public function __construct(
        private CaminhoDiretoResolver $caminhoDireto,
        private RpaTrf3Provider $trf3,
        private RpaTrf6Provider $trf6,
    ) {}

    /**
     * @param  iterable<Fonte>  $fontes  as fontes do alvo, como o laço do job as recebe (vendidas)
     * @param  list<string>  $jaPersistidas  chaves que o laço vai pular (dedup de retry)
     * @return int quantas certidões ficaram antecipadas
     */
    public function executar(iterable $fontes, array $alvo, array $jaPersistidas = [], ?callable $notificar = null): int
    {
        $tipos = ['trf3' => [], 'trf6' => []];
        $documento = null;
        $chaves = ['trf3' => [], 'trf6' => []];

        try {
            foreach ($fontes as $fonte) {
                $efetiva = $this->caminhoDireto->efetiva($fonte, $alvo);
                $tribunal = match (true) {
                    $efetiva instanceof CertidaoTrf3DiretaFonte => 'trf3',
                    $efetiva instanceof CertidaoTrf6DiretaFonteBase => 'trf6',
                    default => null,
                };

                if ($tribunal === null
                    || in_array($efetiva->chave(), $jaPersistidas, true)
                    || ! $efetiva->pronta()
                    || ! $efetiva->aplicavelPara($alvo)) {
                    continue;
                }

                $chaves[$tribunal][] = $efetiva->chave();
                $params = $efetiva->params($alvo);
                $documento ??= $params['documento'];
                $tipos[$tribunal][$params['tipo']] = $params['tipo'];
            }
        } catch (\Throwable $e) {
            report($e);

            return 0;
        }

        $guardadas = 0;

        foreach (['trf3' => $this->trf3, 'trf6' => $this->trf6] as $tribunal => $provider) {
            if (count($tipos[$tribunal]) < 2 || $documento === null) {
                continue;
            }

            // Um tribunal por vez, e cada um no seu `try`: o TRF3 fora do ar não pode tirar do
            // TRF6 o pedido conjunto.
            try {
                $t = microtime(true);
                if ($notificar) {
                    $notificar($chaves[$tribunal]);
                }
                try {
                    $n = $provider->antecipar($documento, array_values($tipos[$tribunal]));
                } finally {
                    if ($notificar) {
                        $notificar([]);
                    }
                }
                $guardadas += $n;

                Log::info("{$tribunal}: certidões antecipadas em paralelo", [
                    'tipos' => array_values($tipos[$tribunal]), 'guardadas' => $n, 'ms' => (int) ((microtime(true) - $t) * 1000),
                ]);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $guardadas;
    }
}

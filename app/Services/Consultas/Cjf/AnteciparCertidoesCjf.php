<?php

namespace App\Services\Consultas\Cjf;

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrfDiretaFonteBase;
use App\Services\Consultas\Providers\RpaCjfProvider;
use Illuminate\Support\Facades\Log;

/**
 * Antes do laço de fontes do job: se o alvo vai pedir 2+ certidões do CJF, pede todas de uma vez.
 *
 * ⚡ O motor roda as fontes de um alvo em SEQUÊNCIA, e cada certidão do CJF leva ~12 s — cível +
 * criminal + eleitoral davam ~35 s. O CJF atende pedidos simultâneos sem ficar mais lento (medido em
 * 2026-09-28: 3 tipos em 9,7–10,5 s na página, 13,8 s pelo robô). Este serviço faz o pedido
 * conjunto; o laço segue IGUAL, e cada fonte recebe do provider a resposta já pronta.
 *
 * Nunca derruba nada: sem 2 certidões, ou com qualquer falha aqui, não guarda nada e o laço pede
 * uma a uma, como sempre fez.
 */
class AnteciparCertidoesCjf
{
    public function __construct(
        private CaminhoDiretoResolver $caminhoDireto,
        private RpaCjfProvider $provider,
    ) {}

    /**
     * @param  iterable<Fonte>  $fontes  as fontes do alvo, como o laço do job as recebe (vendidas)
     * @param  list<string>  $jaPersistidas  chaves que o laço vai pular (dedup de retry)
     * @return int quantas certidões ficaram antecipadas
     */
    public function executar(iterable $fontes, array $alvo, array $jaPersistidas = [], ?callable $notificar = null): int
    {
        try {
            $pedidos = [];
            $chaves = [];
            $documento = null;

            foreach ($fontes as $fonte) {
                $efetiva = $this->caminhoDireto->efetiva($fonte, $alvo);

                if (! $efetiva instanceof CertidaoTrfDiretaFonteBase
                    || in_array($efetiva->chave(), $jaPersistidas, true)
                    || ! $efetiva->pronta()
                    || ! $efetiva->aplicavelPara($alvo)) {
                    continue;
                }

                $chaves[] = $efetiva->chave();
                $params = $efetiva->params($alvo);
                $documento ??= $params['documento'];
                $pedidos[$params['tipo']] ??= ['tipo' => $params['tipo'], 'email' => $params['email']];
            }

            if (count($pedidos) < 2 || $documento === null) {
                return 0;
            }

            $t = microtime(true);
            if ($notificar) {
                $notificar($chaves);
            }
            try {
                $guardados = $this->provider->antecipar($documento, array_values($pedidos));
            } finally {
                if ($notificar) {
                    $notificar([]);
                }
            }

            Log::info('cjf: certidões antecipadas em paralelo', [
                'tipos' => array_keys($pedidos), 'guardadas' => $guardados, 'ms' => (int) ((microtime(true) - $t) * 1000),
            ]);

            return $guardados;
        } catch (\Throwable $e) {
            report($e);

            return 0;
        }
    }
}

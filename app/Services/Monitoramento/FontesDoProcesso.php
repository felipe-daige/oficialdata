<?php

namespace App\Services\Monitoramento;

use App\Models\Processo;
use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\FonteRegistry;
use App\Support\Monitoramento\SistemaProcessual;

/**
 * Sistemas do tribunal que a verificação deste processo consulta, para a ficha.
 *
 * Espelha o que a `VarreduraProcessos` faz, sem chamar origem nenhuma:
 * - **principal**: o sistema onde o processo está, nos graus já lidos;
 * - **outro_grau**: o mesmo sistema tem o outro grau, lido quando o processo sobe ou desce
 *   (`TribunalRouter::outroGrau`);
 * - **alternativos**: os outros sistemas do tribunal, consultados só quando o principal responde
 *   "não localizado" (`TribunalRouter::outrosSistemas`).
 *
 * Spec: docs/produtos/monitoramento-processos/README.md (Sistemas dos tribunais, 25/10/2026)
 */
class FontesDoProcesso
{
    public function __construct(
        private TribunalRouter $router,
        private FonteRegistry $registry,
    ) {}

    /**
     * @return array{principal: array{codigo: string, graus: list<int>, outro_grau: bool}|null, alternativos: list<string>}
     */
    public function para(Processo $processo): array
    {
        $codigo = SistemaProcessual::doProcesso($processo);
        if ($codigo === null) {
            return ['principal' => null, 'alternativos' => []];
        }

        $numero = (string) $processo->numero_cnj;
        $fonte = $this->registry->get((string) $processo->fonte_chave);
        $fonte = $fonte instanceof FonteProcessual ? $fonte : $this->router->resolver($numero, $processo->grau);
        $grau = $processo->grau ?? ($fonte?->grausAtendidos()[0] ?? null);

        $graus = array_map('intval', (array) (((array) $processo->extras)['graus_lidos'] ?? ($grau ? [$grau] : [])));
        $graus = array_values(array_unique($graus));
        sort($graus);

        $outroGrau = $fonte !== null && in_array($grau, [1, 2], true)
            && count($graus) < 2
            && $this->router->outroGrau($fonte, $numero, (int) $grau) !== null;

        $alternativos = [];
        if ($fonte !== null) {
            foreach ($this->router->outrosSistemas($fonte, $numero, $grau) as $outra) {
                $sistema = $outra instanceof \App\Services\Consultas\Contracts\Fonte ? SistemaProcessual::daFonte($outra) : null;
                if ($sistema !== null && $sistema !== $codigo && ! in_array($sistema, $alternativos, true)) {
                    $alternativos[] = $sistema;
                }
            }
        }

        return [
            'principal' => ['codigo' => $codigo, 'graus' => $graus, 'outro_grau' => $outroGrau],
            'alternativos' => $alternativos,
        ];
    }
}

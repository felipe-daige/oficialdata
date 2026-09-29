<?php

use App\Services\Consultas\CaminhoDiretoResolver;

/**
 * O card do resultado leva a chave do caminho que RODOU (`*_direta`), não a vendida. Sem a marca
 * mapeada para a direta, a certidão entregue pelo nosso robô aparecia sem o logo do órgão — foi o
 * lote 801 (2026-09-29), com as 3 certidões do eproc do TJSP.
 */
it('🔴 todo caminho direto leva a mesma marca de órgão da fonte vendida', function () {
    $semMarca = [];

    foreach (CaminhoDiretoResolver::CAMINHOS_DIRETOS as $vendida => $direta) {
        $marca = config("orgaos.por_fonte.{$vendida}");

        if (is_string($marca) && config("orgaos.por_fonte.{$direta}") !== $marca) {
            $semMarca[] = "{$direta} (esperado {$marca})";
        }
    }

    expect($semMarca)->toBe([]);
});

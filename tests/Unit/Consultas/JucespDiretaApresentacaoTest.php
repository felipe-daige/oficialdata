<?php

use App\Models\ConsultaResultado;
use App\Services\Consultas\ResultadoDetalhePresenter;

/**
 * 🔴 A JUCESP pelo caminho direto é fonte de DADO, como a vendida.
 *
 * O resultado do robô é gravado sob `jucesp_nire_socio_direta`, e só a chave vendida estava na
 * lista das fontes de dado do presenter. A direta caía no ramo de certidão: a tela e o PDF do
 * lote 755 (2026-09-24) mostravam "Resultado da fonte —" e escondiam as empresas que o cliente
 * pagou para achar — 8 empresas em 4 alvos, nenhuma visível.
 */
function resultadoJucespDireta(): ConsultaResultado
{
    $r = new ConsultaResultado;
    $r->status = ConsultaResultado::STATUS_SUCESSO;
    $r->resultado_dados = [
        'jucesp_nire_socio_direta' => [
            'dados' => ['total_empresas' => 1, 'inclui_inativas' => true],
            'empresas' => [['nire' => '35269381995', 'empresa' => 'AMAX INDUSTRIA E COMERCIO DE UTILIDADES LTDA', 'municipio' => 'AMPARO']],
            'mensagem' => 'Consta em 1 empresa(s) registrada(s) na JUCESP.',
            'status_consulta' => 'SUCESSO',
        ],
        'consultas_realizadas' => ['jucesp_nire_socio_direta'],
    ];

    return $r;
}

it('a JUCESP direta mostra a lista de empresas, como a vendida', function () {
    $blocos = (new ResultadoDetalhePresenter)->blocos(resultadoJucespDireta());

    $listas = collect($blocos)->flatMap(fn ($b) => (array) ($b['listas'] ?? []));
    $empresas = $listas->firstWhere('titulo', 'Empresas em que consta como sócio');

    expect($empresas)->not->toBeNull()
        ->and(json_encode($empresas, JSON_UNESCAPED_UNICODE))->toContain('AMAX INDUSTRIA');
});

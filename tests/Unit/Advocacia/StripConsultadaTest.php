<?php

use App\Models\ConsultaResultado;
use App\Services\Consultas\ResultadoDetalhePresenter;

/**
 * 🔴 Consulta que CONCLUIU não pode usar a cor do "não sei".
 *
 * `NAO_ENCONTRADO` é resposta definitiva da origem ("não existe imóvel cadastrado para este
 * responsável"), e vinha pintado com o cinza `#9ca3af` — o mesmo do `default`. Na tela o cartão do
 * SPU ficava apagado ao lado de BCB/INPI/SIGEF verdes, como se a consulta não tivesse rodado.
 * Quem de fato não concluiu já tem âmbar próprio.
 */
it('NAO_ENCONTRADO usa a mesma cor de SUCESSO — a consulta terminou', function () {
    $presenter = app(ResultadoDetalhePresenter::class);
    $resultado = new ConsultaResultado(['resultado_dados' => [
        'spu_dados_imoveis' => ['status_consulta' => 'NAO_ENCONTRADO', 'mensagem' => 'Não existe imóvel cadastrado.'],
        'jucesp_ficha' => ['status_consulta' => 'SUCESSO'],
        'receita_situacao_fiscal' => ['status_consulta' => 'INDETERMINADO'],
    ]]);

    $strip = collect($presenter->certidoes($resultado))->keyBy('chave');

    expect($strip['spu_dados_imoveis']['hex'])->toBe($strip['jucesp_ficha']['hex'])
        ->and($strip['spu_dados_imoveis']['label'])->toBe('Sem cadastro')
        // A distinção continua no RÓTULO. E quem não concluiu segue em âmbar.
        ->and($strip['jucesp_ficha']['label'])->toBe('Consultada')
        ->and($strip['receita_situacao_fiscal']['hex'])->toBe('#b45309');
});

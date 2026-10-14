<?php

use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaDiretaFonte;
use Illuminate\Support\Facades\Http;

/**
 * 🔴 Lote 944 (2026-10-14, primeira matrícula pela API): `params()` da fonte PRÓPRIA chamava
 * `finalidadeDe()`, privado na classe-mãe — `Error` em toda execução desde 2026-10-09. Os testes do
 * pedido montavam os parâmetros à mão e chamavam o serviço direto, então ninguém exercitava o elo
 * fonte → parâmetros que o `ProcessarConsultaJob` usa. A prova paga de 09/10 passou por processo
 * isolado e também não o tocou.
 */
it('a fonte própria de matrícula monta os parâmetros do pedido a partir do alvo do motor', function () {
    Http::fake(['*' => Http::response('', 500)]); // cotação fora: o pedido segue sem a quebra do preço

    $params = app(RegistradoresMatriculaDiretaFonte::class)->params([
        'imovel_matricula' => '85890',
        'imovel_cartorio' => '3',
        'imovel_municipio' => 'Juiz de Fora',
        'imovel_uf' => 'mg',
        'imovel_finalidade' => 2,
        'user_id' => 1,
        'referencia_tipo' => 'participante',
        'referencia_id' => 10,
        'documento' => '63112970000107',
    ]);

    expect($params)
        ->toMatchArray([
            'cartorio' => '3',
            'municipio' => 'Juiz de Fora',
            'uf' => 'MG',
            'finalidade' => '2',
            'documento' => '63112970000107',
        ])
        ->and($params['matricula'])->toBe('85890');
});

it('sem finalidade informada, a fonte própria usa a finalidade padrão', function () {
    Http::fake(['*' => Http::response('', 500)]);

    $params = app(RegistradoresMatriculaDiretaFonte::class)->params([
        'imovel_matricula' => '4593', 'imovel_cartorio' => '1', 'imovel_municipio' => 'Aiuruoca', 'imovel_uf' => 'MG',
    ]);

    expect($params['finalidade'])->toBe((string) config('consultas.registradores.finalidade_padrao', 2));
});

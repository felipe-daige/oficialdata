<?php

use App\Services\Relatorios\LeitorResultados;
use App\Services\Relatorios\LeituraRelatorio;
use App\Services\Relatorios\MontarRelatorioImovel;
use App\Services\Relatorios\Semaforo;
use App\Services\Relatorios\SemaforoImovel;

function montarComRegistros(array $registros): MontarRelatorioImovel
{
    $leitor = Mockery::mock(LeitorResultados::class);
    $leitor->shouldReceive('registros')->andReturn($registros);

    return new MontarRelatorioImovel(
        $leitor,
        Mockery::mock(Semaforo::class),
        Mockery::mock(SemaforoImovel::class),
        Mockery::mock(LeituraRelatorio::class),
    );
}

function processosDoCartao(array $registros): array
{
    $linhas = [['chave' => 'tj', 'rotulo' => 'TJSP', 'uf' => 'SP', 'grupo' => 'processos', 'situacao' => 'positiva', 'status_texto' => null]];
    $processos = montarComRegistros($registros)->processos($linhas, [], null);

    return MontarRelatorioImovel::cartao(['papel' => 'vendedor', 'processos' => $processos], 'matricula', null)['processos'];
}

test('processos do cartao trazem local e polo', function () {
    $itens = processosDoCartao([
        ['numero' => '1', 'foro' => 'Foro de Campinas', 'vara' => '2ª Vara Cível', 'parte_consultada' => 'Executado'],
        ['numero' => '2', 'foro' => 'Foro X', 'orgao_julgador' => 'Vara Y', 'polo' => 'Autor'],
        ['numero' => '3'],
    ]);

    expect($itens[0]['local'])->toBe('Foro de Campinas · 2ª Vara Cível')
        ->and($itens[0]['polo'])->toBe('Executado')
        ->and($itens[1]['local'])->toBe('Foro X · Vara Y')
        ->and($itens[1]['polo'])->toBe('Autor')
        ->and($itens[2]['local'])->toBeNull()
        ->and($itens[2]['polo'])->toBeNull()
        ->and($itens[2]['numero'])->toBe('3');
});

<?php

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjalEsajPrimeiroGrauFonte;
use App\Services\Monitoramento\TribunalRouter;
use App\Services\Relatorios\ProcessoDoOnus;

uses(Tests\TestCase::class);

/*
 * Processo da penhora (ou de outro ônus judicial) lido pelo número, pelo mesmo caminho da varredura
 * do monitoramento: sem criar processo no acervo, sem monitorar e sem cobrar a conta.
 */

if (! function_exists('onusProvider')) {
    function onusProvider(?array $raw, ?object &$espiao = null): void
    {
        $espiao = (object) ['chamadas' => []];
        $provider = Mockery::mock(ConsultaProvider::class);
        $provider->shouldReceive('nome')->andReturn('fake');
        $provider->shouldReceive('consultar')->andReturnUsing(function (string $slug, array $params) use ($raw, $espiao) {
            $espiao->chamadas[] = [$slug, $params];

            return $raw === null ? new RespostaProvider('nao_encontrado', 200, []) : new RespostaProvider('sucesso', 200, $raw);
        });
        app()->instance(ConsultaProvider::class, $provider);
    }
}

beforeEach(function () {
    config()->set('consultas.fontes_pausadas', []);
    config()->set('advocacia.fontes_publicas_liberadas', ['tjal_esaj_primeiro_grau']);
    app()->instance(TribunalRouter::class, new TribunalRouter(new FonteRegistry([new TjalEsajPrimeiroGrauFonte])));
});

it('processo achado devolve classe, valor, partes, última movimentação e situação', function () {
    onusProvider(['data' => [['processos' => [[
        'processo' => '0700001-00.2025.8.02.0001', 'classe' => 'Execução de Título Extrajudicial', 'valor_acao' => 15000.5,
        'exeqte' => 'BANCO X S.A.', 'exectdo' => ['MARIA DA SILVA', 'JOAO PRADO'],
        'ultimas_movimentacoes' => [
            ['data' => '02/11/2026', 'movimento' => 'Penhora de imóvel averbada'],
            ['data' => '10/03/2026', 'movimento' => 'Distribuído por sorteio'],
        ],
    ]]]]], $espiao);

    $r = app(ProcessoDoOnus::class)->consultar('07000010020258020001');

    expect($r)->toMatchArray([
        'numero' => '07000010020258020001', 'tribunal' => '8.02', 'consultado' => true, 'motivo' => null,
        'classe' => 'Execução de Título Extrajudicial', 'valor' => 15000.5, 'situacao' => 'em_andamento',
    ])
        ->and($r['partes'])->toBe(['BANCO X S.A.', 'MARIA DA SILVA', 'JOAO PRADO'])
        ->and($r['ultima_movimentacao'])->toBe(['data' => '2026-11-02', 'texto' => 'Penhora de imóvel averbada'])
        ->and($espiao->chamadas)->toHaveCount(1)
        ->and($espiao->chamadas[0][1])->not->toHaveKey('cpf');
});

it('tribunal sem fonte ou sem consulta por número não chama a origem e volta tribunal_nao_atendido', function () {
    onusProvider(['data' => []], $espiao);

    // TJSP (8.26) não está no registro deste teste.
    $r = app(ProcessoDoOnus::class)->consultar('00012345620198260100');

    expect($r)->toMatchArray(['numero' => '00012345620198260100', 'tribunal' => '8.26', 'consultado' => false,
        'motivo' => 'tribunal_nao_atendido', 'classe' => null, 'situacao' => null, 'valor' => null, 'partes' => [], 'ultima_movimentacao' => null])
        ->and($espiao->chamadas)->toBe([]);
});

it('origem sem resposta volta sem_resposta, consultado false', function () {
    onusProvider(null, $espiao);

    $r = app(ProcessoDoOnus::class)->consultar('07000010020258020001');

    expect($r)->toMatchArray(['consultado' => false, 'motivo' => 'sem_resposta', 'tribunal' => '8.02', 'situacao' => null])
        ->and($espiao->chamadas)->toHaveCount(1);
});

it('situação pela movimentação mais nova: arquivamento, suspensão, andamento e vazio', function () {
    expect(ProcessoDoOnus::situacao([['data' => '2026-11-02', 'texto' => 'Arquivado Definitivamente']]))->toBe('arquivado')
        ->and(ProcessoDoOnus::situacao([['data' => '2026-11-02', 'texto' => 'Processo Suspenso por Execução Frustrada']]))->toBe('suspenso')
        ->and(ProcessoDoOnus::situacao([['data' => '2026-11-02', 'texto' => 'Juntada de Petição']]))->toBe('em_andamento')
        ->and(ProcessoDoOnus::situacao([['data' => '2026-11-02', 'texto' => 'Extinção da execução']]))->toBe('arquivado')
        ->and(ProcessoDoOnus::situacao([['data' => '2026-11-02', 'texto' => 'Sobrestamento']]))->toBe('suspenso')
        ->and(ProcessoDoOnus::situacao([]))->toBeNull();
});

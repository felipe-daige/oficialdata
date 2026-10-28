<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MonitoramentoConsulta;
use App\Models\Participante;
use App\Models\User;
use App\Services\Monitoramento\DiffPorFonte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * Diff por CONTAGEM, só onde não há bucket de regularidade.
 *
 * Mesmo fixture de `DiffPorFonteTest` (lote + resultado + MonitoramentoConsulta), em helper
 * próprio porque o de lá exige user/participante já criados e o nome é global entre arquivos.
 */
function cicloComDados(array $dados): MonitoramentoConsulta
{
    static $user = null, $p = null;
    if (! $user || ! User::whereKey($user->id)->exists()) {
        $user = User::factory()->create();
        $p = Participante::create([
            'cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
            'documento' => '11222333000181', 'razao_social' => 'ACME',
        ]);
    }

    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1, 'creditos_cobrados' => 1, 'tab_id' => (string) Str::uuid(),
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $p->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => $dados,
    ]);

    return MonitoramentoConsulta::create([
        'user_id' => $user->id, 'participante_id' => $p->id,
        'tipo' => 'assinatura', 'status' => 'sucesso', 'situacao_geral' => 'regular',
        'consulta_lote_id' => $lote->id, 'creditos_cobrados' => 1,
    ]);
}

it('avisa quando a contagem sobe, sem carregar cor nem piorou', function () {
    $antes = cicloComDados(['participacao_societaria' => ['total_registros' => 3]]);
    $agora = cicloComDados(['participacao_societaria' => ['total_registros' => 5]]);

    expect(app(DiffPorFonte::class)->contagens($antes, $agora))->toBe([[
        'chave' => 'participacao_societaria',
        'titulo' => 'Participação societária (Receita Federal, base nacional)',
        'de' => 3,
        'para' => 5,
    ]]);
});

it('avisa quando a contagem desce', function () {
    $d = app(DiffPorFonte::class)->contagens(
        cicloComDados(['inpi_marcas_titular' => ['total_registros' => 2]]),
        cicloComDados(['inpi_marcas_titular' => ['total_registros' => 1]]),
    );

    expect($d)->toHaveCount(1)->and($d[0]['de'])->toBe(2)->and($d[0]['para'])->toBe(1);
});

it('le o campo que o mapa declara para a fonte (total_processos no SIAM)', function () {
    $d = app(DiffPorFonte::class)->contagens(
        cicloComDados(['siam_processos' => ['total_processos' => 4, 'status_consulta' => 'SUCESSO']]),
        cicloComDados(['siam_processos' => ['total_processos' => 6, 'status_consulta' => 'SUCESSO']]),
    );

    expect($d)->toHaveCount(1)->and($d[0]['de'])->toBe(4)->and($d[0]['para'])->toBe(6);
});

it('nao avisa quando a contagem nao muda', function () {
    expect(app(DiffPorFonte::class)->contagens(
        cicloComDados(['siam_processos' => ['total_processos' => 4]]),
        cicloComDados(['siam_processos' => ['total_processos' => 4]]),
    ))->toBe([]);
});

it('nao avisa na estreia, sem ciclo anterior', function () {
    expect(app(DiffPorFonte::class)->contagens(null, cicloComDados(['participacao_societaria' => ['total_registros' => 3]])))
        ->toBe([]);
});

it('nao avisa quando a fonte falta em um dos lados', function () {
    expect(app(DiffPorFonte::class)->contagens(
        cicloComDados(['cndt' => ['status' => 'Negativa']]),
        cicloComDados(['participacao_societaria' => ['total_registros' => 3]]),
    ))->toBe([]);
});

it('nao trata contagem ausente ou nao numerica como zero', function (mixed $ruim) {
    expect(app(DiffPorFonte::class)->contagens(
        cicloComDados(['participacao_societaria' => ['total_registros' => 3]]),
        cicloComDados(['participacao_societaria' => ['total_registros' => $ruim]]),
    ))->toBe([]);
})->with([[null], [''], ['tres'], [[]]]);

it('fonte de bucket (cndt) muda de bucket e nao gera mudanca de contagem', function () {
    // cndt tem badge de regularidade: muda de bucket, nao de contagem.
    $antes = cicloComDados(['cndt' => ['status' => 'Negativa']]);
    $agora = cicloComDados(['cndt' => ['status' => 'Positiva']]);

    expect(app(DiffPorFonte::class)->contagens($antes, $agora))->toBe([])
        ->and(app(DiffPorFonte::class)->entre($antes, $agora))->toHaveCount(1);
});

it('ciclo em que a fonte falhou nao produz mudanca de contagem', function () {
    expect(app(DiffPorFonte::class)->contagens(
        cicloComDados(['participacao_societaria' => ['total_registros' => 3]]),
        cicloComDados(['participacao_societaria' => ['status_consulta' => 'falha']]),
    ))->toBe([]);
});

it('origem indisponivel com total zero nao vira "4 -> 0"', function () {
    expect(app(DiffPorFonte::class)->contagens(
        cicloComDados(['siam_processos' => ['status_consulta' => 'SUCESSO', 'total_processos' => 4]]),
        cicloComDados(['siam_processos' => ['status_consulta' => 'INDISPONIVEL', 'total_processos' => 0]]),
    ))->toBe([]);
});

it('NAO_ENCONTRADO com total zero e fato: 4 -> 0', function () {
    $d = app(DiffPorFonte::class)->contagens(
        cicloComDados(['siam_processos' => ['status_consulta' => 'SUCESSO', 'total_processos' => 4]]),
        cicloComDados(['siam_processos' => ['status_consulta' => 'NAO_ENCONTRADO', 'total_processos' => 0]]),
    );

    expect($d)->toHaveCount(1)->and($d[0]['para'])->toBe(0);
});

it('entre() segue devolvendo so mudanca de bucket, nunca de contagem', function () {
    expect(app(DiffPorFonte::class)->entre(
        cicloComDados(['participacao_societaria' => ['total_registros' => 3]]),
        cicloComDados(['participacao_societaria' => ['total_registros' => 5]]),
    ))->toBe([]);
});

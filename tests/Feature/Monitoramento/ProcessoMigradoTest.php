<?php

use App\Models\Processo;
use App\Models\User;
use App\Services\Consultas\Fontes\Advocacia\TjceEsajPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspEsajPrimeiroGrauFonte;
use App\Services\Consultas\Persistencia\PersistenciaProcessos;
use App\Services\Consultas\Providers\EsajProvider;
use App\Services\Monitoramento\VarreduraProcessos;
use App\Support\Monitoramento\MigracaoDeSistema;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Processo que MIGROU de sistema — a trilha do e-SAJ congela com o mesmo número (2026-10-01).
 *
 * Medido: o TJSP move processos do e-SAJ para o eproc com o MESMO número ("passará a tramitar
 * eletronicamente no Sistema Eproc … sob o número 10034807520248260115"), e o TJCE para o PJe
 * ("Migrado para o PJe"). O e-SAJ continua achando o processo, então nada falha: a trilha só para,
 * e o monitoramento cobrava por "nada de novo". Regra:
 *   - TJSP → eproc: o processo passa a ser lido pela porta eproc do próprio TJSP, por número;
 *   - destino que não lemos: monitoramento pausa como `migrado`, sem cobrar.
 * Estudo: docs/produtos/monitoramento-processos/estudo-cobertura-e-fila.md §achado 2.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau', 'tjce_esaj_primeiro_grau']);
    config()->set('consultas.providers.esaj.portais.tjsp', 'https://esaj.test');
    config()->set('consultas.providers.esaj.pausa_ms', 0);
});

function migradoFixture(string $nome): string
{
    return file_get_contents(base_path("tests/Fixtures/Esaj/{$nome}.html"));
}

function migradoPortalTjsp(): void
{
    Http::fake(function (Request $request) {
        $url = urldecode($request->url());

        if (str_contains($url, 'carregarMovimentacoesAjax.do')) {
            return Http::response(migradoFixture(
                str_contains($url, 'cursor=') ? 'tjsp_cpopg_movimentacoes_ultima_pagina' : 'tjsp_cpopg_movimentacoes_pagina1'
            ));
        }

        return Http::response(migradoFixture('tjsp_cpopg_ficha_movimentacoes_sob_demanda'));
    });
}

function migradoMonitorado(User $user, string $numero): Processo
{
    return Processo::create([
        'user_id' => $user->id,
        'numero_cnj' => $numero,
        'grau' => 1,
        'monitorado' => true,
        'monitorado_desde' => now()->subDays(10),
        'participante_id' => null,
    ]);
}

test('reconhece as frases de migração medidas', function (string $texto, ?string $sistema) {
    expect(MigracaoDeSistema::detectar([$texto])['sistema'] ?? null)->toBe($sistema);
})->with([
    ['Remetidos os autos em razão de migração para outro sistema Ficam as partes cientificadas de que o presente processo passará a tramitar eletronicamente no Sistema Eproc do Tribunal', 'eproc'],
    ['Remetido ao DJE Relação: 0663/2026 Teor do ato: … passará a tramitar eletronicamente no Sistema Eproc do Tribunal de Justiça', 'eproc'],
    ['Migração SAJ PJe Migrado para o PJe', 'pje'],
    ['Juntada de Petição de Contestação', null],
    // Prazo do eproc não é migração: a palavra aparece em atos comuns de processo nativo.
    ['Intimação eletrônica - Expedida/Certificada - Eproc', null],
]);

test('TJSP migrado para o eproc fica marcado e segue monitorado', function () {
    migradoPortalTjsp();
    $user = User::factory()->create();
    $processo = migradoMonitorado($user, '10034807520248260115');

    $raw = (new EsajProvider)->consultar('esaj/tjsp/primeiro-grau', ['processo' => '10034807520248260115'])->raw;
    app(PersistenciaProcessos::class)->gravar(new TjspEsajPrimeiroGrauFonte, $raw, $user->id, null, null, '10034807520248260115');

    $processo->refresh();

    expect($processo->extras['migrado_para'] ?? null)->toBe('eproc')
        ->and($processo->extras['migrado_em'] ?? null)->toBe('2026-04-13')
        ->and($processo->monitoramento_pausado_motivo)->toBeNull()
        // Sai do grupo por documento: a relação do e-SAJ devolveria a trilha congelada.
        ->and($processo->chaveDeVarredura())->toContain('migrado');
});

test('migrado para sistema que não lemos pausa sem cobrar', function () {
    $user = User::factory()->create();
    $processo = migradoMonitorado($user, '00103433120208060028');

    $raw = ['data' => [['processos' => [[
        'processo' => '0010343-31.2020.8.06.0028',
        'classe' => 'Procedimento Comum Cível',
        'ultimas_movimentacoes' => [
            ['data' => '30/07/2025', 'movimento' => 'Migração SAJ PJe Migrado para o PJe'],
            ['data' => '29/07/2025', 'movimento' => 'Conclusos para despacho'],
        ],
    ]]]]];

    app(PersistenciaProcessos::class)->gravar(new TjceEsajPrimeiroGrauFonte, $raw, $user->id, null, null, '00103433120208060028');

    $processo->refresh();

    expect($processo->extras['migrado_para'] ?? null)->toBe('pje')
        ->and($processo->monitoramento_pausado_motivo)->toBe('migrado');
});

test('a fonte repassa o sistema ao provider', function () {
    expect((new TjspEsajPrimeiroGrauFonte)->params(['processo' => '10034807520248260115', 'sistema' => 'eproc']))
        ->toHaveKey('sistema', 'eproc');
});

test('processo migrado para o eproc nunca volta a ler a trilha congelada do e-SAJ', function () {
    Http::fake();

    // Sem saída configurada para a porta eproc: o desfecho é `retry`, nunca o e-SAJ.
    $resposta = (new EsajProvider)->consultar('esaj/tjsp/primeiro-grau', [
        'processo' => '10034807520248260115',
        'sistema' => 'eproc',
    ]);

    expect($resposta->status)->toBe('retry');
    Http::assertNothingSent();
});

test('a varredura lê o migrado pelo número, com o sistema', function () {
    Http::fake();
    $user = User::factory()->create();
    $processo = migradoMonitorado($user, '10034807520248260115');
    $processo->forceFill(['tribunal' => '8.26', 'extras' => ['migrado_para' => 'eproc', 'migrado_em' => '2026-04-13']])->save();

    app(VarreduraProcessos::class)->executar(collect([$processo->fresh()]));

    // Foi à porta eproc (sem saída no teste = nenhuma requisição), e não ao e-SAJ.
    Http::assertNothingSent();
});

test('reativado à mão, o migrado sem destino volta a pausar na leitura seguinte', function () {
    $user = User::factory()->create();
    $processo = migradoMonitorado($user, '00103433120208060028');
    $processo->forceFill(['extras' => ['migrado_para' => 'pje']])->save();

    $raw = ['data' => [['processos' => [[
        'processo' => '0010343-31.2020.8.06.0028',
        'ultimas_movimentacoes' => [['data' => '29/07/2025', 'movimento' => 'Conclusos para despacho']],
    ]]]]];

    app(PersistenciaProcessos::class)->gravar(new TjceEsajPrimeiroGrauFonte, $raw, $user->id, null, null, '00103433120208060028');

    expect($processo->fresh()->monitoramento_pausado_motivo)->toBe('migrado');
});

<?php

use App\Models\Processo;
use App\Models\User;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Monitoramento\TribunalRouter;
use App\Services\Monitoramento\VarreduraProcessos;
use App\Support\Monitoramento\MigracaoDeSistema;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * TJCE: e-SAJ e PJe ao mesmo tempo (2026-10-23).
 *
 * Censo no DJEN (20–21/10/2026): o PJe publica `3…` (141 no 1º grau, 3 no 2º) e `0…` (108, migrados do
 * e-SAJ com o mesmo número); o e-SAJ publica `0…` (47). Então o `3…` é do PJe e o `0…` continua no
 * e-SAJ, que declara a migração ("Migrado para o PJe") e devolve o processo ao PJe.
 */
const TJCE_PJE = '30363764920248060001';     // PJe 1º grau, com apelação no 2º (mesmo número)
const TJCE_PJE_2G = '30326621620268060000';  // originário do 2º grau
const TJCE_ESAJ = '00378936920138060117';    // e-SAJ

beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', [
        'tjce_esaj_primeiro_grau', 'tjce_esaj_segundo_grau', 'tjce_pje_primeiro_grau', 'tjce_pje_segundo_grau',
    ]);
    config()->set('advocacia.fontes_em_manutencao', []);
    config()->set('consultas.providers.tjce_pje.habilitado', true);
    config()->set('consultas.providers.esaj.pausa_ms', 0);
});

function tjcePjeDesligar(): void
{
    config()->set('advocacia.fontes_publicas_liberadas', ['tjce_esaj_primeiro_grau', 'tjce_esaj_segundo_grau']);
}

/** Fake que responde POR SLUG e anota quem foi chamado. */
function tjcePjeProviderFake(array $porSlug): object
{
    $fake = new class($porSlug) implements ConsultaProvider
    {
        public array $chamadas = [];

        public function __construct(private array $porSlug) {}

        public function nome(): string
        {
            return 'fake';
        }

        public function consultar(string $slug, array $params): RespostaProvider
        {
            $this->chamadas[] = ['slug' => $slug] + $params;

            return ($this->porSlug[$slug] ?? fn () => new RespostaProvider('retry', 0, [], 'sem resposta'))($params);
        }
    };

    app()->instance(ConsultaProvider::class, $fake);

    return $fake;
}

/** @param  list<array{0: string, 1: string}>  $atos */
function tjcePjeAchado(string $numero, array $atos, int $grau = 1, string $sistema = 'PJe'): Closure
{
    return fn () => new RespostaProvider('sucesso', 200, ['data' => [['processos' => [[
        'processo' => Processo::formatarNumero($numero),
        'classe' => $grau === 2 ? 'APELAÇÃO CÍVEL (198)' : 'PROCEDIMENTO COMUM CÍVEL (7)',
        'grau' => $grau,
        'sistema_origem' => $sistema,
        'ultimas_movimentacoes' => array_map(fn ($m) => ['data' => $m[0], 'movimento' => $m[1]], $atos),
        'movimentacoes_nao_servidas' => false,
    ]], 'pagina_atual' => 1, 'paginas' => 1]]]);
}

function tjcePjeVazio(): Closure
{
    return fn () => new RespostaProvider('nao_encontrado', 200, ['data' => [['processos' => [], 'pagina_atual' => 1, 'paginas' => 1]]], 'Processo não localizado.');
}

function tjcePjeMonitorado(User $user, string $numero, array $extras = []): Processo
{
    return Processo::create([
        'user_id' => $user->id, 'numero_cnj' => $numero, 'tribunal' => '8.06',
        'monitorado' => true, 'monitorado_desde' => now()->subDays(10), 'extras' => $extras ?: null,
    ]);
}

// ------------------------------------------------------------------ roteador

test('o número decide: 3… vai ao PJe (1º e 2º grau) e 0… fica no e-SAJ', function () {
    $router = app(TribunalRouter::class);

    expect($router->resolver(TJCE_PJE)?->chave())->toBe('tjce_pje_primeiro_grau')
        ->and($router->resolver(TJCE_PJE_2G)?->chave())->toBe('tjce_pje_segundo_grau')
        ->and($router->resolver(TJCE_ESAJ)?->chave())->toBe('tjce_esaj_primeiro_grau');
});

test('o 0… que migrou do e-SAJ é lido no PJe', function () {
    expect(app(TribunalRouter::class)->resolver(TJCE_ESAJ, 1, 'pje')?->chave())->toBe('tjce_pje_primeiro_grau')
        ->and(MigracaoDeSistema::temPortaDeDestino('8.06', 'pje'))->toBeTrue();
});

test('com o PJe desligado tudo volta ao e-SAJ, como antes', function () {
    tjcePjeDesligar();

    expect(app(TribunalRouter::class)->resolver(TJCE_PJE)?->chave())->toBe('tjce_esaj_primeiro_grau')
        ->and(MigracaoDeSistema::temPortaDeDestino('8.06', 'pje'))->toBeFalse();
});

test('sem número, preço e cobertura do TJCE seguem com o e-SAJ', function () {
    $router = app(TribunalRouter::class);

    expect($router->fonteDoDestino('8.06', 1)?->chave())->toBe('tjce_esaj_primeiro_grau')
        ->and($router->fonteDoDestino('8.06', 2)?->chave())->toBe('tjce_esaj_segundo_grau');
});

test('o PJe do TJCE busca por documento só no 1º grau, e só com a chave ligada (13/11/2026)', function () {
    config(['consultas.providers.tjce_pje.busca_documento' => true]);
    $porDocumento = array_map(fn ($f) => $f->chave(), app(TribunalRouter::class)->fontesPorDocumento());

    expect((array) config('advocacia.grupos.processual.fontes'))->toContain('tjce_pje_primeiro_grau')
        ->and((array) config('advocacia.grupos.processual.fontes'))->not->toContain('tjce_pje_segundo_grau')
        ->and($porDocumento)->toContain('tjce_pje_primeiro_grau')
        ->and($porDocumento)->not->toContain('tjce_pje_segundo_grau');

    config(['consultas.providers.tjce_pje.busca_documento' => false]);
    $porDocumento = array_map(fn ($f) => $f->chave(), app(TribunalRouter::class)->fontesPorDocumento());
    expect($porDocumento)->not->toContain('tjce_pje_primeiro_grau');
});

// ------------------------------------------------------------------ varredura

test('o 3… é lido no PJe e acompanha a apelação no 2º grau, de graça, na mesma passada', function () {
    $fake = tjcePjeProviderFake([
        'tjce-pje/primeiro-grau' => tjcePjeAchado(TJCE_PJE, [
            ['29/09/2026 07:56:23', 'Remetidos os Autos (em grau de recurso) para Instância Superior'],
            ['13/11/2024 10:00:00', 'Distribuído por sorteio'],
        ]),
        'tjce-pje/segundo-grau' => tjcePjeAchado(TJCE_PJE, [
            ['13/10/2026 16:16:42', 'Conclusos para decisão'],
            ['29/09/2026 15:13:03', 'Recebidos os autos'],
        ], 2),
    ]);
    $user = User::factory()->create();
    $processo = tjcePjeMonitorado($user, TJCE_PJE);

    app(VarreduraProcessos::class)->executar(collect([$processo]));

    $depois = $processo->fresh();
    expect(array_column($fake->chamadas, 'slug'))->toBe(['tjce-pje/primeiro-grau', 'tjce-pje/segundo-grau'])
        ->and($depois->movimentacoes()->count())->toBe(4)
        ->and($depois->grau)->toBe(2);
});

test('o e-SAJ que declara "Migrado para o PJe" marca o processo, segue monitorado e a varredura seguinte vai ao PJe', function () {
    $fake = tjcePjeProviderFake([
        'esaj/tjce/primeiro-grau' => tjcePjeAchado(TJCE_ESAJ, [
            ['10/06/2026', 'Migração SAJ PJe Migrado para o PJe'],
            ['01/02/2013', 'Distribuído por sorteio'],
        ], 1, 'e-SAJ'),
        'tjce-pje/primeiro-grau' => tjcePjeAchado(TJCE_ESAJ, [['15/10/2026 10:00:00', 'Juntada de Petição']]),
    ]);
    $user = User::factory()->create();
    $processo = tjcePjeMonitorado($user, TJCE_ESAJ);

    app(VarreduraProcessos::class)->executar(collect([$processo]));
    $marcado = $processo->fresh();

    expect($marcado->extras['migrado_para'] ?? null)->toBe('pje')
        ->and($marcado->monitoramento_pausado_motivo)->toBeNull();

    app(VarreduraProcessos::class)->executar(collect([$marcado]));

    expect(array_column($fake->chamadas, 'slug'))->toContain('tjce-pje/primeiro-grau');
});

test('o e-SAJ que não tem o 0… pergunta ao PJe antes de desistir', function () {
    $fake = tjcePjeProviderFake([
        'esaj/tjce/primeiro-grau' => tjcePjeVazio(),
        'tjce-pje/primeiro-grau' => tjcePjeAchado(TJCE_ESAJ, [['15/10/2026 10:00:00', 'Juntada de Petição']]),
    ]);
    $user = User::factory()->create();
    $processo = tjcePjeMonitorado($user, TJCE_ESAJ);

    app(VarreduraProcessos::class)->executar(collect([$processo]));

    expect(array_slice(array_column($fake->chamadas, 'slug'), 0, 2))->toBe(['esaj/tjce/primeiro-grau', 'tjce-pje/primeiro-grau'])
        ->and($processo->fresh()->movimentacoes()->count())->toBe(1);
});

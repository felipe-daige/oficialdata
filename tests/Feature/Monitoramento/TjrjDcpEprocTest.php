<?php

use App\Models\Processo;
use App\Models\User;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Monitoramento\TribunalRouter;
use App\Services\Monitoramento\VarreduraProcessos;
use Illuminate\Support\Facades\DB;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * TJRJ: sistema antigo (DCP) e eproc no 1º grau (2026-10-23).
 *
 * O acervo anterior ao eproc tem numeração `0…` e segue no DCP; o eproc numera `3…`. Sem o DCP,
 * os `0…` monitorados voltavam "o tribunal não respondeu" para sempre (o eproc responde `retry`
 * por número que não é dele). Medido: `0041110-05.2022` e `0066629-11.2024` na Consulta Processual.
 */
const TJRJ_LEGADO = '00411100520228190001';  // DCP
const TJRJ_EPROC = '30694749120268190001';   // nasce no eproc

beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjrj_eproc_primeiro_grau', 'tjrj_eproc_segundo_grau', 'tjrj_dcp_processos']);
    config()->set('advocacia.fontes_em_manutencao', []);
    config()->set('consultas.providers.tjrj_dcp.habilitado', true);
    config()->set('consultas.providers.eproc.pausa_ms', 0);
});

function tjrjDcpDesligar(): void
{
    config()->set('advocacia.fontes_publicas_liberadas', ['tjrj_eproc_primeiro_grau', 'tjrj_eproc_segundo_grau']);
}

/** Fake que responde POR SLUG e anota quem foi chamado. */
function tjrjDcpProviderFake(array $porSlug): object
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

/** @param  list<array<string, mixed>>  $atos */
function tjrjDcpAchado(string $numero, array $atos, string $sistema = 'DCP'): Closure
{
    return fn () => new RespostaProvider('sucesso', 200, ['data' => [['processos' => [[
        'processo' => Processo::formatarNumero($numero),
        'classe' => 'Execução Fiscal',
        'vara' => '17ª Vara de Fazenda Pública',
        'grau' => 1,
        'sistema_origem' => $sistema,
        'ultimas_movimentacoes' => $atos,
        'movimentacoes_nao_servidas' => false,
    ]], 'pagina_atual' => 1, 'paginas' => 1]]]);
}

function tjrjDcpVazio(): Closure
{
    return fn () => new RespostaProvider('nao_encontrado', 200, ['data' => [['processos' => [], 'pagina_atual' => 1, 'paginas' => 1]]], 'Processo não localizado.');
}

function tjrjDcpMonitorado(User $user, string $numero): Processo
{
    return Processo::create([
        'user_id' => $user->id, 'numero_cnj' => $numero, 'tribunal' => '8.19',
        'monitorado' => true, 'monitorado_desde' => now()->subDays(10),
    ]);
}

// ------------------------------------------------------------------ roteador

test('o número decide o sistema: 0… vai ao sistema antigo, 3… fica no eproc', function () {
    $router = app(TribunalRouter::class);

    expect($router->resolver(TJRJ_LEGADO)?->chave())->toBe('tjrj_dcp_processos')
        ->and($router->resolver(TJRJ_EPROC)?->chave())->toBe('tjrj_eproc_primeiro_grau');
});

test('com o DCP desligado tudo volta ao eproc, como antes', function () {
    tjrjDcpDesligar();

    expect(app(TribunalRouter::class)->resolver(TJRJ_LEGADO)?->chave())->toBe('tjrj_eproc_primeiro_grau');
});

test('sem número, preço e cobertura do TJRJ seguem com o eproc', function () {
    expect(app(TribunalRouter::class)->fonteDoDestino('8.19', 1)?->chave())->toBe('tjrj_eproc_primeiro_grau');
});

test('o DCP não vira card nem vigilância por documento', function () {
    $fonte = app(TribunalRouter::class)->resolver(TJRJ_LEGADO);

    expect($fonte->aceitaBuscaPorDocumento())->toBeFalse()
        ->and((array) config('advocacia.grupos.processual.fontes'))->not->toContain('tjrj_dcp_processos')
        ->and(array_map(fn ($f) => $f->chave(), app(TribunalRouter::class)->fontesPorDocumento()))->not->toContain('tjrj_dcp_processos');
});

// ------------------------------------------------------------------ varredura

test('o 0… passa a ser lido no sistema antigo, sem chamar o eproc', function () {
    $fake = tjrjDcpProviderFake(['tjrj-dcp/primeiro-grau' => tjrjDcpAchado(TJRJ_LEGADO, [
        ['data' => '13/08/2026', 'movimento' => 'Juntada - Petição - Descrição da Juntada: Petição', 'evento' => 43],
        ['data' => '28/06/2024', 'movimento' => 'Distribuição Sorteio'],
    ])]);
    $user = User::factory()->create();
    $processo = tjrjDcpMonitorado($user, TJRJ_LEGADO);

    app(VarreduraProcessos::class)->executar(collect([$processo]));

    $execucao = DB::table('monitoramento_execucoes')->where('tipo', 'processo')->where('alvo_id', $processo->id)->first();
    expect(array_column($fake->chamadas, 'slug'))->toBe(['tjrj-dcp/primeiro-grau'])
        ->and($fake->chamadas[0]['processo'])->toBe(TJRJ_LEGADO)
        ->and($processo->fresh()->movimentacoes()->count())->toBe(2)
        ->and($execucao->fonte_chave)->toBe('tjrj_dcp_processos')
        ->and($execucao->desfecho)->toBe('sem_novidade');
});

test('dois atos iguais no mesmo dia continuam dois: a ordem do DCP é o número do evento', function () {
    tjrjDcpProviderFake(['tjrj-dcp/primeiro-grau' => tjrjDcpAchado(TJRJ_LEGADO, [
        ['data' => '14/07/2026', 'movimento' => 'Envio de Documento Eletrônico', 'evento' => 61],
        ['data' => '14/07/2026', 'movimento' => 'Envio de Documento Eletrônico', 'evento' => 60],
    ])]);
    $user = User::factory()->create();
    $processo = tjrjDcpMonitorado($user, TJRJ_LEGADO);

    app(VarreduraProcessos::class)->executar(collect([$processo]));

    expect($processo->fresh()->movimentacoes()->count())->toBe(2);
});

test('o DCP que não tem o 0… pergunta ao eproc antes de desistir', function () {
    $fake = tjrjDcpProviderFake([
        'tjrj-dcp/primeiro-grau' => tjrjDcpVazio(),
        'eproc/tjrj/primeiro-grau' => tjrjDcpAchado(TJRJ_LEGADO, [['data' => '15/10/2026', 'movimento' => 'Juntada de petição', 'evento' => 9]], 'eproc'),
    ]);
    $user = User::factory()->create();
    $processo = tjrjDcpMonitorado($user, TJRJ_LEGADO);

    app(VarreduraProcessos::class)->executar(collect([$processo]));

    expect(array_column($fake->chamadas, 'slug'))->toBe(['tjrj-dcp/primeiro-grau', 'eproc/tjrj/primeiro-grau'])
        ->and($processo->fresh()->movimentacoes()->count())->toBe(1);
});

test('o 3… nativo do eproc não passa pelo DCP quando o eproc acha', function () {
    $fake = tjrjDcpProviderFake(['eproc/tjrj/primeiro-grau' => tjrjDcpAchado(TJRJ_EPROC, [['data' => '15/10/2026', 'movimento' => 'Juntada de petição', 'evento' => 9]], 'eproc')]);
    $user = User::factory()->create();

    app(VarreduraProcessos::class)->executar(collect([tjrjDcpMonitorado($user, TJRJ_EPROC)]));

    expect(array_column($fake->chamadas, 'slug'))->toBe(['eproc/tjrj/primeiro-grau']);
});

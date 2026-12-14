<?php

use App\Models\OabMonitorada;
use App\Models\User;
use App\Services\Djen\CarteiraTribunalOab;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('monitoramento_oab.tjba_militancia', false);
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau']);
    config()->set('consultas.providers.esaj.portais.tjsp', ['url' => 'https://esaj.test', 'cadernos' => ['segundo-grau' => 'cposg']]);
    config()->set('consultas.providers.esaj.pausa_ms', 0);
});

it('vincula Militância sem inventar grau nem sobrescrever a ficha existente e é idempotente', function () {
    config(['monitoramento_oab.tjba_militancia' => true]);
    $oab = OabMonitorada::create(['user_id' => User::factory()->create()->id, 'numero' => '60205', 'uf' => 'BA', 'estados' => ['BA']]);
    $existente = App\Models\Processo::withoutGlobalScopes()->create(['user_id' => $oab->user_id,
        'numero_cnj' => '00112610720248050001', 'grau' => 2, 'fonte_chave' => 'tjba_pje_segundo_grau',
        'monitorado' => true, 'extras' => ['ficha' => 'preservada']]);
    $oab->vincular($existente->id, 'djen');
    $this->mock(App\Services\Djen\TjbaMilitanciaCarteira::class)->shouldReceive('consultar')->twice()
        ->with('BA60205', '01/01/1900', now('America/Sao_Paulo')->format('d/m/Y'))
        ->andReturn(['inicio' => '01/01/1900', 'fim' => '04/10/2026', 'processos' => [
            ['processo' => '00112610720248050001', 'atuacoes' => [['dtArquivamento' => '2025-01-01']]],
            ['processo' => '00338777320248050001', 'atuacoes' => []],
        ]]);
    $carteira = app(CarteiraTribunalOab::class);
    expect($carteira->buscar($oab)['processos'])->toBe(1)
        ->and($carteira->buscar($oab)['processos'])->toBe(0)
        ->and($carteira->cobertura(['BA']))->toBe(['BA' => 'parcial']);
    $existente->refresh();
    $novo = App\Models\Processo::withoutGlobalScopes()->where('numero_cnj', '00338777320248050001')->firstOrFail();
    expect($existente->grau)->toBe(2)->and($existente->fonte_chave)->toBe('tjba_pje_segundo_grau')
        ->and($existente->monitorado)->toBeTrue()->and($existente->extras['ficha'])->toBe('preservada')
        ->and($existente->arquivado_em)->toBeNull()->and($novo->grau)->toBeNull()
        ->and($novo->fonte_chave)->toBeNull()->and($novo->monitorado)->toBeFalse()
        ->and($oab->processos()->wherePivot('origem', 'ambos')->count())->toBe(1);
});

it('falha na Militância não grava relação nem marca a carteira como concluída', function () {
    config(['monitoramento_oab.tjba_militancia' => true]);
    $oab = OabMonitorada::create(['user_id' => User::factory()->create()->id, 'numero' => '60205', 'uf' => 'BA', 'estados' => ['BA']]);
    $this->mock(App\Services\Djen\TjbaMilitanciaCarteira::class)->shouldReceive('consultar')->once()->andThrow(new RuntimeException('Página incompleta'));
    expect(fn () => app(CarteiraTribunalOab::class)->buscar($oab))->toThrow(RuntimeException::class)
        ->and($oab->fresh()->carteira_buscada_em)->toBeNull()->and($oab->processos()->count())->toBe(0);
});

it('busca a OAB nos tribunais dos estados marcados e põe na carteira com origem tribunal', function () {
    Http::fake(['esaj.test/*' => Http::response(file_get_contents(base_path('tests/Fixtures/Esaj/tjsp_cpopg_relacao.html')))]);
    $oab = OabMonitorada::create(['user_id' => User::factory()->create()->id, 'numero' => '117177', 'uf' => 'SP', 'estados' => ['SP']]);

    $r = app(CarteiraTribunalOab::class)->buscar($oab);

    expect($r['processos'])->toBeGreaterThan(0)
        ->and($oab->processos()->wherePivot('origem', 'tribunal')->count())->toBe($r['processos'])
        ->and($oab->fresh()->carteira_buscada_em)->not->toBeNull();
    Http::assertSent(fn ($req) => ($req->data()['cbPesquisa'] ?? null) === 'NUMOAB');
});

it('estado sem busca por OAB não consulta nada e aparece como "só intimações"', function () {
    Http::fake();
    $oab = OabMonitorada::create(['user_id' => User::factory()->create()->id, 'numero' => '1', 'uf' => 'BA', 'estados' => ['BA']]);

    expect(app(CarteiraTribunalOab::class)->buscar($oab)['fontes'])->toBe(0)
        ->and(app(CarteiraTribunalOab::class)->cobertura(['SP', 'BA']))->toBe(['SP' => 'completa', 'BA' => 'intimacoes']);
    Http::assertNothingSent();
});

it('não repete a consulta quando o provider já coletou todas as páginas da carteira', function () {
    config(['advocacia.fontes_publicas_liberadas' => ['tjba_projudi_primeiro_grau'],
        'consultas.providers.tjba_projudi.habilitado' => true, 'services.twocaptcha.key' => 'teste',
        // Projudi da BA sai pela residencial; o phpunit a trava desligada (05/12/2026). Provider dublado.
        'rpa.proxy_residencial.ativo' => true]);
    $fonte = new App\Services\Consultas\Fontes\Advocacia\TjbaProjudiPrimeiroGrauFonte;
    app()->instance(App\Services\Consultas\FonteRegistry::class, new App\Services\Consultas\FonteRegistry([$fonte]));
    $provider = Mockery::mock(App\Services\Consultas\Contracts\ConsultaProvider::class);
    $provider->shouldReceive('consultar')->once()->andReturn(new App\Services\Consultas\Dto\RespostaProvider(
        status: 'sucesso', httpCode: 200, raw: ['data' => [['processos' => [
            ['processo' => '0011261-07.2024.8.05.0001'], ['processo' => '0033877-73.2024.8.05.0001'],
        ], 'paginas' => 2, 'total_encontrado' => 2, 'relacao_truncada' => false]]],
    ));
    $this->mock(App\Services\Consultas\ProviderResolver::class)->shouldReceive('resolver')->with('tjba_projudi')->andReturn($provider);
    $oab = OabMonitorada::create(['user_id' => User::factory()->create()->id, 'numero' => '60205', 'uf' => 'BA', 'estados' => ['BA']]);
    expect(app(CarteiraTribunalOab::class)->buscar($oab)['processos'])->toBe(2);
});

it('não conclui a carteira quando o Projudi retorna retry', function () {
    config(['advocacia.fontes_publicas_liberadas' => ['tjba_projudi_primeiro_grau'],
        'consultas.providers.tjba_projudi.habilitado' => true, 'services.twocaptcha.key' => 'teste',
        // Projudi da BA sai pela residencial; o phpunit a trava desligada (05/12/2026). Provider dublado.
        'rpa.proxy_residencial.ativo' => true]);
    $fonte = new App\Services\Consultas\Fontes\Advocacia\TjbaProjudiPrimeiroGrauFonte;
    app()->instance(App\Services\Consultas\FonteRegistry::class, new App\Services\Consultas\FonteRegistry([$fonte]));
    $provider = Mockery::mock(App\Services\Consultas\Contracts\ConsultaProvider::class);
    $provider->shouldReceive('consultar')->once()->andReturn(new App\Services\Consultas\Dto\RespostaProvider(
        status: 'retry', httpCode: 503, raw: [],
    ));
    $this->mock(App\Services\Consultas\ProviderResolver::class)->shouldReceive('resolver')->with('tjba_projudi')->andReturn($provider);
    $oab = OabMonitorada::create(['user_id' => User::factory()->create()->id, 'numero' => '60205', 'uf' => 'BA', 'estados' => ['BA']]);

    expect(fn () => app(CarteiraTribunalOab::class)->buscar($oab))->toThrow(RuntimeException::class)
        ->and($oab->fresh()->carteira_buscada_em)->toBeNull();
});

it('rejeita carteira Projudi inconsistente antes de gravar vínculos', function (array $dados) {
    config(['advocacia.fontes_publicas_liberadas' => ['tjba_projudi_primeiro_grau'],
        'consultas.providers.tjba_projudi.habilitado' => true, 'services.twocaptcha.key' => 'teste',
        // Projudi da BA sai pela residencial; o phpunit a trava desligada (05/12/2026). Provider dublado.
        'rpa.proxy_residencial.ativo' => true]);
    $fonte = new App\Services\Consultas\Fontes\Advocacia\TjbaProjudiPrimeiroGrauFonte;
    app()->instance(App\Services\Consultas\FonteRegistry::class, new App\Services\Consultas\FonteRegistry([$fonte]));
    $provider = Mockery::mock(App\Services\Consultas\Contracts\ConsultaProvider::class);
    $provider->shouldReceive('consultar')->once()->andReturn(new App\Services\Consultas\Dto\RespostaProvider(
        status: 'sucesso', httpCode: 200, raw: ['data' => [$dados]],
    ));
    $this->mock(App\Services\Consultas\ProviderResolver::class)->shouldReceive('resolver')->with('tjba_projudi')->andReturn($provider);
    $oab = OabMonitorada::create(['user_id' => User::factory()->create()->id, 'numero' => '60205', 'uf' => 'BA', 'estados' => ['BA']]);

    expect(fn () => app(CarteiraTribunalOab::class)->buscar($oab))->toThrow(RuntimeException::class)
        ->and($oab->fresh()->carteira_buscada_em)->toBeNull()->and($oab->processos()->count())->toBe(0);
})->with([
    'truncada' => [['processos' => [['processo' => '00112610720248050001']], 'total_encontrado' => 1, 'relacao_truncada' => true]],
    'faltando processo' => [['processos' => [['processo' => '00112610720248050001']], 'total_encontrado' => 2, 'relacao_truncada' => false]],
    'duplicado' => [['processos' => [['processo' => '00112610720248050001'], ['processo' => '00112610720248050001']], 'total_encontrado' => 2, 'relacao_truncada' => false]],
    'outro tribunal' => [['processos' => [['processo' => '10007440420268260022']], 'total_encontrado' => 1, 'relacao_truncada' => false]],
]);

it('não consulta carteira TJGO sem complemento explícito', function () {
    config(['consultas.providers.projudi_tjgo.habilitado' => true,
        'rpa.proxy_residencial.ativo' => true,
        'advocacia.fontes_publicas_liberadas' => ['tjgo_projudi_processos']]);
    Http::fake();
    $oab = OabMonitorada::create(['user_id' => User::factory()->create()->id,
        'numero' => '47081', 'uf' => 'GO', 'estados' => ['GO']]);
    $carteira = app(CarteiraTribunalOab::class);
    expect($carteira->cobertura(['GO']))->toBe(['GO' => 'parcial'])
        ->and($carteira->buscar($oab)['fontes'])->toBe(0);
    Http::assertNothingSent();
});

it('processo novo da carteira herda a pasta do principal e, sem principal, não cai na empresa própria', function () {
    config(['monitoramento_oab.tjba_militancia' => true]);
    $user = User::factory()->create();
    $oab = OabMonitorada::create(['user_id' => $user->id, 'numero' => '60205', 'uf' => 'BA', 'estados' => ['BA']]);
    App\Models\Cliente::create(['user_id' => $user->id, 'tipo_pessoa' => 'PJ', 'nome' => 'ESCRITORIO', 'razao_social' => 'ESCRITORIO',
        'documento' => '11444777000161', 'is_empresa_propria' => true]);
    $cliente = App\Models\Cliente::create(['user_id' => $user->id, 'tipo_pessoa' => 'PJ', 'nome' => 'ACME', 'razao_social' => 'ACME', 'documento' => '11222333000181']);
    $principal = App\Models\Processo::withoutGlobalScopes()->create(['user_id' => $user->id, 'numero_cnj' => '00000010120248050001', 'cliente_id' => $cliente->id]);
    App\Models\ProcessoVinculo::create(['processo_id' => $principal->id, 'numero_cnj' => '00112610720248050001', 'tipo' => App\Models\ProcessoVinculo::TIPO_APENSO]);
    $this->mock(App\Services\Djen\TjbaMilitanciaCarteira::class)->shouldReceive('consultar')->once()
        ->andReturn(['inicio' => '01/01/1900', 'fim' => '04/10/2026', 'processos' => [
            ['processo' => '00112610720248050001', 'atuacoes' => []],
            ['processo' => '00338777320248050001', 'atuacoes' => []],
        ]]);

    app(CarteiraTribunalOab::class)->buscar($oab);

    $apenso = App\Models\Processo::withoutGlobalScopes()->where('numero_cnj', '00112610720248050001')->firstOrFail();
    $solto = App\Models\Processo::withoutGlobalScopes()->where('numero_cnj', '00338777320248050001')->firstOrFail();
    expect($apenso->cliente_id)->toBe($cliente->id)
        ->and($solto->cliente_id)->toBeNull()->and($solto->participante_id)->toBeNull();
});

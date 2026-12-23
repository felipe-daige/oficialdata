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
        ->with('BA60205', '01/01/1900', now('America/Sao_Paulo')->format('d/m/Y'), null, Mockery::type('string'), Mockery::type('float'))
        ->andReturn(['relacao_integral' => true, 'inicio' => '01/01/1900', 'fim' => '04/10/2026', 'processos' => [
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
        ->andReturn(['relacao_integral' => true, 'inicio' => '01/01/1900', 'fim' => '04/10/2026', 'processos' => [
            ['processo' => '00112610720248050001', 'atuacoes' => []],
            ['processo' => '00338777320248050001', 'atuacoes' => []],
        ]]);

    app(CarteiraTribunalOab::class)->buscar($oab);

    $apenso = App\Models\Processo::withoutGlobalScopes()->where('numero_cnj', '00112610720248050001')->firstOrFail();
    $solto = App\Models\Processo::withoutGlobalScopes()->where('numero_cnj', '00338777320248050001')->firstOrFail();
    expect($apenso->cliente_id)->toBe($cliente->id)
        ->and($solto->cliente_id)->toBeNull()->and($solto->participante_id)->toBeNull();
});

function carteiraComPjeTjba(): OabMonitorada
{
    config([
        'monitoramento_oab.tjba_militancia' => true,
        'consultas.providers.tjba_pje.habilitado' => true,
        'services.twocaptcha.key' => 'teste',
        'advocacia.fontes_publicas_liberadas' => ['tjba_pje_primeiro_grau', 'tjba_pje_segundo_grau'],
    ]);
    Http::preventStrayRequests();

    return OabMonitorada::create(['user_id' => User::factory()->create()->id, 'numero' => '25510', 'uf' => 'BA',
        'estados' => ['BA'], 'titular_nome' => 'NOME DO CADASTRO']);
}

it('soma os dois graus do PJe à Militância por CNJ e mostra o progresso de cada fonte', function () {
    $oab = carteiraComPjeTjba();
    $this->mock(App\Services\Djen\TjbaMilitanciaCarteira::class)->shouldReceive('consultar')->twice()->andReturn([
        'relacao_integral' => true, 'nome' => 'ADVOGADA EXEMPLO ANTIGA', 'nome_pje' => 'ADVOGADA EXEMPLO', 'inicio' => '01/01/1900', 'fim' => '20/12/2026',
        'processos' => [['processo' => '80000010020268050001', 'atuacoes' => [['dtHabInicio' => '2026-01-01']]]],
    ]);
    $chamadas = [];
    $provider = Mockery::mock(App\Services\Consultas\Contracts\ConsultaProvider::class);
    $provider->shouldReceive('consultar')->times(4)->andReturnUsing(function ($slug, $params) use ($oab, &$chamadas) {
        $progresso = Illuminate\Support\Facades\Cache::get("oab:{$oab->id}:progresso:carteira");
        $chamadas[] = [$slug, $params, $progresso];
        $primeiro = str_ends_with($slug, 'primeiro-grau');
        $itens = array_map(fn ($i) => ['processo' => '800000'.$i.'-00.2026.8.05.0001',
            'identidade_confirmada' => true, 'oab_na_ficha' => true], $primeiro ? [1, 2] : [2, 3]);
        $itens[] = ['processo' => '8000004-00.2026.8.05.0001', 'identidade_confirmada' => false, 'oab_na_ficha' => false];

        return new App\Services\Consultas\Dto\RespostaProvider('sucesso', 200, ['data' => [[
            'processos' => $itens, 'relacao_truncada' => false, 'fichas_truncadas' => 0,
        ]]]);
    });
    $this->mock(App\Services\Consultas\ProviderResolver::class)->shouldReceive('resolver')
        ->with('pje_consulta_publica')->andReturn($provider);
    $carteira = app(CarteiraTribunalOab::class);
    expect($carteira->buscar($oab))->toMatchArray(['fontes' => 3, 'processos' => 3])
        ->and($carteira->buscar($oab))->toMatchArray(['fontes' => 3, 'processos' => 0])
        ->and($carteira->cobertura(['BA'], $oab))->toBe(['BA' => 'parcial']);
    foreach (['primeiro-grau', 'segundo-grau'] as $i => $caderno) {
        [$slug, $params, $progresso] = $chamadas[$i];
        expect($slug)->toBe('pje-consulta-publica/tjba/'.$caderno)
            ->and($params)->toMatchArray(['oab' => 'BA25510', 'nome_advogado' => 'ADVOGADA EXEMPLO', 'carteira_oab' => true])
            ->and($params['max_buscas'])->toBe(7)
            ->and($params['tempo_max_s'])->toBeLessThan(270)
            ->and($progresso)->toMatchArray(['total' => 3, 'feitos' => $i + 1])
            ->and($progresso['unidades'][$i + 1]['chave'])->toBe('tjba_pje_'.str_replace('-', '_', $caderno))
            ->and($progresso['atual'])->toContain('PJe', ($i + 1).'º grau');
    }
    $processos = $oab->processos()->orderBy('numero_cnj')->get();
    expect($processos->pluck('numero_cnj')->all())->toBe(['80000010020268050001', '80000020020268050001', '80000030020268050001'])
        ->and($processos[0]->extras['tjba_militancia']['BA25510']['atuacoes'])->toBe([['dtHabInicio' => '2026-01-01']])
        ->and($processos[1]->fonte_chave)->toBe('tjba_pje_primeiro_grau')
        ->and($processos[2]->fonte_chave)->toBe('tjba_pje_segundo_grau')
        ->and($processos[2]->monitorado)->toBeFalse();
});

it('sem nome completo da Militância não usa o nome cadastrado nem gasta captcha no PJe', function () {
    $oab = carteiraComPjeTjba();
    $this->mock(App\Services\Djen\TjbaMilitanciaCarteira::class)->shouldReceive('consultar')->once()->andReturn([
        'relacao_integral' => true, 'nome' => 'ADVOGADA', 'inicio' => '01/01/1900', 'fim' => '20/12/2026', 'processos' => [],
    ]);
    $this->mock(App\Services\Consultas\ProviderResolver::class)->shouldNotReceive('resolver');
    expect(app(CarteiraTribunalOab::class)->buscar($oab))->toBe(['fontes' => 1, 'processos' => 0]);
    Http::assertNothingSent();
});

it('preserva a Militância e o grau disponível quando o outro grau falha sem carimbar conclusão', function () {
    $oab = carteiraComPjeTjba();
    $this->mock(App\Services\Djen\TjbaMilitanciaCarteira::class)->shouldReceive('consultar')->once()->andReturn([
        'relacao_integral' => true, 'nome' => 'ADVOGADA EXEMPLO', 'inicio' => '01/01/1900', 'fim' => '20/12/2026',
        'processos' => [['processo' => '80000010020268050001', 'atuacoes' => []]],
    ]);
    $provider = Mockery::mock(App\Services\Consultas\Contracts\ConsultaProvider::class);
    $provider->shouldReceive('consultar')->twice()->andReturn(
        new App\Services\Consultas\Dto\RespostaProvider('retry', 503, []),
        new App\Services\Consultas\Dto\RespostaProvider('sucesso', 200, ['data' => [[
            'processos' => [['processo' => '8000002-00.2026.8.05.0001', 'oab_na_ficha' => true, 'identidade_confirmada' => true]],
            'relacao_truncada' => false, 'fichas_truncadas' => 0,
        ]]]),
    );
    $this->mock(App\Services\Consultas\ProviderResolver::class)->shouldReceive('resolver')
        ->with('pje_consulta_publica')->andReturn($provider);
    // A fila faria nova tentativa de todos os graus se recebesse uma exceção.
    expect(app(CarteiraTribunalOab::class)->buscar($oab))->toMatchArray(['parcial' => true, 'processos' => 2])
        ->and($oab->fresh()->carteira_buscada_em)->toBeNull()
        ->and($oab->processos()->count())->toBe(2);
});

it('preserva o aviso parcial do TJBA sem repetir o grau já pago ao retomar outra fonte', function (array $limite) {
    $oab = carteiraComPjeTjba();
    $oab->update(['backfill_concluido_em' => now()]);
    $this->mock(App\Services\Entitlements\EntitlementService::class)->shouldReceive('oabSomenteAlertas')->andReturn(false);
    $this->mock(App\Services\Djen\TjbaMilitanciaCarteira::class)->shouldReceive('consultar')->once()->andReturn([
        'relacao_integral' => true, 'nome' => 'ADVOGADA EXEMPLO', 'inicio' => '01/01/1900', 'fim' => '20/12/2026', 'processos' => [],
    ]);
    $provider = Mockery::mock(App\Services\Consultas\Contracts\ConsultaProvider::class);
    $provider->shouldReceive('consultar')->twice()->andReturn(
        new App\Services\Consultas\Dto\RespostaProvider('nao_encontrado', 200, []),
        new App\Services\Consultas\Dto\RespostaProvider('sucesso', 200, ['data' => [$limite + [
            'processos' => [['processo' => '8000002-00.2026.8.05.0001', 'oab_na_ficha' => true, 'identidade_confirmada' => true]],
        ]]]),
    );
    $this->mock(App\Services\Consultas\ProviderResolver::class)->shouldReceive('resolver')
        ->with('pje_consulta_publica')->andReturn($provider);
    $carteira = app(CarteiraTribunalOab::class);
    $r = $carteira->buscar($oab);
    expect($r)->toMatchArray(['parcial' => true, 'processos' => 1])->not->toHaveKey('continuar')
        ->and($carteira->buscar($oab, ['tjmt_processos']))->toMatchArray(['parcial' => true])
        ->and($oab->fresh()->carteira_buscada_em)->toBeNull()->and($oab->processos()->count())->toBe(1);
    $estado = app(App\Services\Djen\ProgressoOab::class)->estado($oab->fresh());
    expect($estado)->toMatchArray(['concluido' => false, 'parcial' => true, 'fase' => 'limite'])
        ->and($estado['cartao']['frase'])->toContain('TJBA', '2º grau')->not->toContain('1º grau')
        ->and($estado['cartao']['estado'])->toBe('Parcial');
})->with([
    'corte' => [['relacao_truncada' => true]],
    'faixa pendente' => [['periodos_pendentes' => [['motivo' => 'nao_pesquisado']]]],
    'ficha ilegível' => [['fichas_truncadas' => 1]],
]);

it('respeita pausa por chave antes de gastar no PJe da carteira', function () {
    $oab = carteiraComPjeTjba();
    config(['consultas.fontes_pausadas' => ['tjba_pje_primeiro_grau', 'tjba_pje_segundo_grau']]);
    $this->mock(App\Services\Djen\TjbaMilitanciaCarteira::class)->shouldReceive('consultar')->once()->andReturn([
        'relacao_integral' => true, 'nome' => 'ADVOGADA EXEMPLO', 'inicio' => '01/01/1900', 'fim' => '20/12/2026', 'processos' => [],
    ]);
    $this->mock(App\Services\Consultas\ProviderResolver::class)->shouldNotReceive('resolver');
    expect(app(CarteiraTribunalOab::class)->buscar($oab))->toMatchArray(['parcial' => true]);
    Http::assertNothingSent();
});

it('retoma a Militância por geração e só pesquisa os dois graus depois de importar todos os blocos', function () {
    $this->travelTo(Illuminate\Support\Carbon::parse('2026-12-20 23:59:30', 'America/Sao_Paulo'));
    $oab = carteiraComPjeTjba();
    $leitor = $this->mock(App\Services\Djen\TjbaMilitanciaCarteira::class);
    $geracao = null;
    $leitor->shouldReceive('consultar')->twice()->andReturnUsing(function ($inscricao, $inicio, $fim, $progresso, $id, $prazo) use (&$geracao) {
        expect($fim)->toBe('20/12/2026')->and($inscricao)->toBe('BA25510')
            ->and($prazo - microtime(true))->toBeLessThanOrEqual(300);
        if ($geracao === null) {
            $geracao = $id;

            return ['relacao_integral' => false, 'paginas' => 151, 'paginas_lidas' => 20];
        }
        expect($id)->toBe($geracao);

        return ['relacao_integral' => true, 'blocos' => 3, 'inicio' => $inicio, 'fim' => $fim, 'nome' => 'ADVOGADA EXEMPLO'];
    });
    $blocos = [];
    $leitor->shouldReceive('lerBloco')->times(3)->andReturnUsing(function ($id, $bloco) use (&$geracao, &$blocos) {
        expect($id)->toBe($geracao);
        $blocos[] = $bloco;

        return [['processo' => '800000'.($bloco + 1).'0020268050001', 'atuacoes' => []]];
    });
    $leitor->shouldReceive('limpar')->once();
    $provider = Mockery::mock(App\Services\Consultas\Contracts\ConsultaProvider::class);
    $provider->shouldReceive('consultar')->twice()->andReturnUsing(function () use ($oab) {
        expect($oab->processos()->count())->toBe(3);

        return new App\Services\Consultas\Dto\RespostaProvider('nao_encontrado', 200, []);
    });
    $this->mock(App\Services\Consultas\ProviderResolver::class)->shouldReceive('resolver')
        ->with('pje_consulta_publica')->andReturn($provider);
    $carteira = app(CarteiraTribunalOab::class);
    $coleta = $carteira->buscar($oab);
    expect($coleta['continuar'])->toBeTrue()->and($oab->processos()->count())->toBe(0)
        ->and($oab->fresh()->carteira_buscada_em)->toBeNull();
    $this->travel(1)->minute();
    $importacao = $carteira->buscar($oab->fresh(), $coleta['fontes_pendentes']);
    expect($importacao['continuar'])->toBeTrue()->and($oab->processos()->count())->toBe(2)
        ->and($oab->fresh()->carteira_buscada_em)->toBeNull();
    $fim = $carteira->buscar($oab->fresh(), $importacao['fontes_pendentes']);
    expect($fim)->toMatchArray(['fontes' => 3, 'processos' => 1])
        ->and($blocos)->toBe([0, 1, 2])->and($oab->fresh()->carteira_buscada_em)->not->toBeNull();
    // Reentrega de uma continuação antiga não deve disparar cobranças.
    expect($carteira->buscar($oab->fresh(), $importacao['fontes_pendentes'])['processos'])->toBe(0);
});

it('invalida a continuação da carteira quando os estados ou o status da OAB mudam', function (array $mudanca) {
    $oab = carteiraComPjeTjba();
    $this->mock(App\Services\Djen\TjbaMilitanciaCarteira::class)->shouldReceive('consultar')->once()->andReturn([
        'relacao_integral' => false, 'paginas' => 151, 'paginas_lidas' => 20,
    ]);
    $this->mock(App\Services\Consultas\ProviderResolver::class)->shouldNotReceive('resolver');
    $carteira = app(CarteiraTribunalOab::class);
    $r = $carteira->buscar($oab);
    $oab->update($mudanca);
    expect($carteira->buscar($oab->fresh(), $r['fontes_pendentes'])['processos'])->toBe(0)
        ->and($oab->fresh()->carteira_buscada_em)->toBeNull();
})->with([
    'sem BA' => [['estados' => ['SP']]],
    'nova seleção' => [['estados' => ['BA', 'SP']]],
    'inativa' => [['status' => 'pausada']],
]);

it('retoma apenas o Projudi em outro job e conserva o grau parcial mesmo se o Projudi falhar', function () {
    $oab = carteiraComPjeTjba();
    config(['advocacia.fontes_publicas_liberadas' => ['tjba_projudi_primeiro_grau', 'tjba_pje_primeiro_grau', 'tjba_pje_segundo_grau'],
        'consultas.providers.tjba_projudi.habilitado' => true, 'rpa.proxy_residencial.ativo' => true]);
    $this->mock(App\Services\Djen\TjbaMilitanciaCarteira::class)->shouldReceive('consultar')->once()->andReturn([
        'nome' => 'ADVOGADA EXEMPLO', 'processos' => [], 'relacao_integral' => true,
    ]);
    $pje = Mockery::mock(App\Services\Consultas\Contracts\ConsultaProvider::class);
    $pje->shouldReceive('consultar')->twice()->andReturn(
        new App\Services\Consultas\Dto\RespostaProvider('nao_encontrado', 200, []),
        new App\Services\Consultas\Dto\RespostaProvider('retry', 503, []),
    );
    $projudi = Mockery::mock(App\Services\Consultas\Contracts\ConsultaProvider::class);
    $projudi->shouldReceive('consultar')->twice()->andReturn(
        new App\Services\Consultas\Dto\RespostaProvider('retry', 503, []),
        new App\Services\Consultas\Dto\RespostaProvider('nao_encontrado', 200, []),
    );
    $resolver = $this->mock(App\Services\Consultas\ProviderResolver::class);
    $resolver->shouldReceive('resolver')->with('pje_consulta_publica')->twice()->andReturn($pje);
    $resolver->shouldReceive('resolver')->with('tjba_projudi')->twice()->andReturn($projudi);
    $carteira = app(CarteiraTribunalOab::class);
    $resposta = $carteira->buscar($oab);
    expect($resposta)->toMatchArray(['continuar' => true, 'fontes_pendentes' => ['tjba_projudi_primeiro_grau']])
        ->and(fn () => $carteira->buscar($oab, $resposta['fontes_pendentes']))->toThrow(RuntimeException::class)
        ->and($carteira->buscar($oab, $resposta['fontes_pendentes']))->toMatchArray(['parcial' => true])
        ->and(app(App\Services\Djen\ProgressoOab::class)->grausParciaisTjba($oab))->toBe([2])
        ->and($oab->fresh()->carteira_buscada_em)->toBeNull();
});

it('não recompra o grau concluído nem o interrompido durante a tentativa anterior do job', function () {
    $oab = carteiraComPjeTjba();
    $this->mock(App\Services\Djen\TjbaMilitanciaCarteira::class)->shouldReceive('consultar')->once()->andReturn([
        'nome' => 'ADVOGADA EXEMPLO', 'processos' => [], 'relacao_integral' => true,
    ]);
    $carga = app(App\Services\Djen\ImportarMilitanciaTjba::class);
    $geracao = $carga->executar($oab, null, microtime(true))['geracao'];
    $carga->consultarGrau($oab, $geracao, 1, fn () => [0, false]);
    expect(fn () => $carga->consultarGrau($oab, $geracao, 2, fn () => throw new RuntimeException('Timeout simulado')))
        ->toThrow(RuntimeException::class);
    $this->mock(App\Services\Consultas\ProviderResolver::class)->shouldNotReceive('resolver');
    expect(app(CarteiraTribunalOab::class)->buscar($oab))->toMatchArray(['parcial' => true])
        ->and(app(App\Services\Djen\ProgressoOab::class)->grausParciaisTjba($oab))->toBe([2])
        ->and($oab->fresh()->carteira_buscada_em)->toBeNull();
});

it('descarta a ficha e interrompe o segundo grau se a inscrição for pausada enquanto o PJe responde', function () {
    $oab = carteiraComPjeTjba();
    $this->mock(App\Services\Djen\TjbaMilitanciaCarteira::class)->shouldReceive('consultar')->once()->andReturn([
        'nome' => 'ADVOGADA EXEMPLO', 'processos' => [], 'relacao_integral' => true,
    ]);
    $provider = Mockery::mock(App\Services\Consultas\Contracts\ConsultaProvider::class);
    $provider->shouldReceive('consultar')->once()->andReturnUsing(function () use ($oab) {
        $oab->fresh()->update(['status' => 'pausada']);

        return new App\Services\Consultas\Dto\RespostaProvider('sucesso', 200, ['data' => [[
            'processos' => [['processo' => '8000002-00.2026.8.05.0001', 'oab_na_ficha' => true, 'identidade_confirmada' => true]],
        ]]]);
    });
    $this->mock(App\Services\Consultas\ProviderResolver::class)->shouldReceive('resolver')
        ->with('pje_consulta_publica')->once()->andReturn($provider);
    expect(app(CarteiraTribunalOab::class)->buscar($oab)['processos'])->toBe(0)
        ->and($oab->fresh()->carteira_buscada_em)->toBeNull()
        ->and($oab->processos()->count())->toBe(0);
});

it('não aceita uma lista da Militância sem confirmação integral nem abre o PJe', function () {
    $oab = carteiraComPjeTjba();
    $this->mock(App\Services\Djen\TjbaMilitanciaCarteira::class)->shouldReceive('consultar')->once()->andReturn([
        'nome' => 'ADVOGADA EXEMPLO', 'processos' => [['processo' => '80000010020268050001', 'atuacoes' => []]],
    ]);
    $this->mock(App\Services\Consultas\ProviderResolver::class)->shouldNotReceive('resolver');
    expect(fn () => app(CarteiraTribunalOab::class)->buscar($oab))->toThrow(RuntimeException::class, 'coleção completa')
        ->and($oab->processos()->count())->toBe(0)
        ->and($oab->fresh()->carteira_buscada_em)->toBeNull();
});

it('distingue as sete etapas do TJBA mesmo com siglas iguais na paginação do cartão', function () {
    $oab = carteiraComPjeTjba();
    $nomes = [
        'tjba_pje_primeiro_grau' => 'TJBA PJe 1º grau',
        'tjba_pje_segundo_grau' => 'TJBA PJe 2º grau',
        'tjba_eproc_primeiro_grau' => 'TJBA eproc 1º grau',
        'tjba_saj_primeiro_grau' => 'TJBA SAJ 1º grau',
        'tjba_saj_segundo_grau' => 'TJBA SAJ 2º grau',
        'tjba_projudi_primeiro_grau' => 'TJBA Projudi 1º grau',
    ];
    config(['advocacia.fontes_publicas_liberadas' => array_keys($nomes),
        'consultas.providers.tjba_projudi.habilitado' => true, 'rpa.proxy_residencial.ativo' => true,
        'consultas.providers.tjba_saj.habilitado' => true, 'consultas.providers.eproc.portais.tjba.primeiro-grau.habilitado' => true]);
    $this->mock(App\Services\Djen\TjbaMilitanciaCarteira::class)->shouldReceive('consultar')->once()->andReturn([
        'relacao_integral' => true, 'nome' => 'ADVOGADA EXEMPLO', 'processos' => [],
    ]);
    $provider = Mockery::mock(App\Services\Consultas\Contracts\ConsultaProvider::class);
    $provider->shouldReceive('consultar')->twice()->andReturn(new App\Services\Consultas\Dto\RespostaProvider('nao_encontrado', 200, []));
    $this->mock(App\Services\Consultas\ProviderResolver::class)->shouldReceive('resolver')
        ->with('pje_consulta_publica')->twice()->andReturn($provider);
    $r = app(CarteiraTribunalOab::class)->buscar($oab);
    $unidades = Illuminate\Support\Facades\Cache::get("oab:{$oab->id}:progresso:carteira")['unidades'];
    expect($r['fontes_pendentes'])->toHaveCount(4)
        ->and($unidades)->toHaveCount(7)
        ->and(array_unique(array_map(fn ($u) => $u['chave'] ?? $u['sigla'], $unidades)))->toHaveCount(7)
        ->and(array_column($unidades, 'chave'))->toBe(array_keys($nomes))
        ->and(array_column($unidades, 'nome', 'chave'))->toMatchArray($nomes);
});

it('uma continuação única da Bahia atende os estados novos salvos enquanto aguardava na fila', function (string $pendente) {
    Illuminate\Support\Facades\Bus::fake();
    $oab = carteiraComPjeTjba();
    $this->mock(App\Services\Entitlements\EntitlementService::class)->shouldReceive('oabSomenteAlertas')->andReturn(false);
    $servico = Mockery::mock(CarteiraTribunalOab::class);
    $servico->shouldReceive('buscar')->once()->with(Mockery::on(fn ($atual) => $atual->estados === ['BA']))
        ->andReturn(['continuar' => true, 'fontes_pendentes' => [$pendente]]);
    $servico->shouldReceive('buscar')->once()->with(Mockery::on(fn ($atual) => $atual->estados === ['SP']))
        ->andReturn(['fontes' => 2, 'processos' => 0]);
    (new App\Jobs\BuscarCarteiraOabJob($oab->id))->handle($servico);
    $proxima = Illuminate\Support\Facades\Bus::dispatched(App\Jobs\BuscarCarteiraOabJob::class)->first();
    expect($proxima->fontesPendentes)->toBe([$pendente]);
    $oab->update(['estados' => ['SP']]);
    // O disparo do novo pedido seria suprimido pelo uniqueId da continuação ainda na fila.
    $proxima->handle($servico);
})->with(['tjba_militancia:geracao-antiga', 'tjba_projudi_primeiro_grau']);

it('uma reentrega após o PJe não recompra os dois graus e uma busca nova pode atualizá-los', function () {
    Illuminate\Support\Facades\Bus::fake();
    $oab = carteiraComPjeTjba();
    config(['advocacia.fontes_publicas_liberadas' => [...config('advocacia.fontes_publicas_liberadas'), 'tjba_saj_primeiro_grau'],
        'consultas.providers.tjba_saj.habilitado' => true]);
    $this->mock(App\Services\Entitlements\EntitlementService::class)->shouldReceive('oabSomenteAlertas')->andReturn(false);
    $this->mock(App\Services\Djen\TjbaMilitanciaCarteira::class)->shouldReceive('consultar')->twice()->andReturn([
        'relacao_integral' => true, 'nome' => 'ADVOGADA EXEMPLO', 'processos' => [],
    ]);
    $provider = Mockery::mock(App\Services\Consultas\Contracts\ConsultaProvider::class);
    $provider->shouldReceive('consultar')->times(4)->andReturn(new App\Services\Consultas\Dto\RespostaProvider('nao_encontrado', 200, []));
    $this->mock(App\Services\Consultas\ProviderResolver::class)->shouldReceive('resolver')
        ->with('pje_consulta_publica')->times(4)->andReturn($provider);
    $carteira = app(CarteiraTribunalOab::class);
    foreach (['pedido-1', 'pedido-1', 'pedido-2'] as $id) {
        $entrega = Mockery::mock(Illuminate\Queue\Jobs\DatabaseJob::class);
        $entrega->shouldReceive('uuid')->andReturn($id);
        $job = new App\Jobs\BuscarCarteiraOabJob($oab->id);
        $job->setJob($entrega);
        $job->handle($carteira);
    }
    Illuminate\Support\Facades\Bus::assertDispatched(App\Jobs\BuscarCarteiraOabJob::class,
        fn ($job) => $job->fontesPendentes === ['tjba_saj_primeiro_grau']);
});

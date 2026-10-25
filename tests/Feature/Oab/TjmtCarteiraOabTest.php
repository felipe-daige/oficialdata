<?php

use App\Models\OabMonitorada;
use App\Models\Processo;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjmtProcessosFonte;
use App\Services\Consultas\ProviderResolver;
use App\Services\Djen\CarteiraTribunalOab;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    Illuminate\Support\Facades\Notification::fake();
    Illuminate\Support\Facades\Bus::fake();
    config(['monitoramento_oab.tjba_militancia' => false,
        'consultas.providers.tjmt_consulta.habilitado' => true,
        'consultas.providers.tjmt_consulta.busca_por_oab' => true,
        'advocacia.fontes_publicas_liberadas' => ['tjmt_processos']]);
    app()->instance(FonteRegistry::class, new FonteRegistry([new TjmtProcessosFonte]));
    // Plano pago (no Gratuito a OAB é só de alertas) e admin, como no teste da carteira do TJGO.
    $this->oab = OabMonitorada::create(['user_id' => tap(usuarioNoPlano('essencial'), fn ($u) => $u->forceFill(['is_admin' => true])->save())->id,
        'numero' => '20607', 'uf' => 'MT', 'estados' => ['MT']]);
});

it('carteira MT grava o grau de cada processo e declara os limites da consulta pública', function () {
    $provider = Mockery::mock(ConsultaProvider::class);
    $provider->shouldReceive('consultar')
        ->with('tjmt/consulta-processual', Mockery::on(fn ($p) => $p['oab'] === 'MT20607' && $p['pagina'] === 1 && $p['somente_relacao'] === true))
        ->once()
        ->andReturn(new RespostaProvider('sucesso', 200, ['data' => [['processos' => [
            ['processo' => '1034124-04.2026.8.11.0000', 'grau' => 2, 'sistema_origem' => 'PJe', 'classe' => 'AGRAVO DE INSTRUMENTO'],
            ['processo' => '0001592-26.2019.8.11.0004', 'grau' => 1, 'sistema_origem' => 'Apolo', 'situacao' => 'Arquivado'],
        ], 'pagina_atual' => 1, 'paginas' => 1, 'total_encontrado' => 2, 'fichas_truncadas' => 2]]]));
    $this->mock(ProviderResolver::class)->shouldReceive('resolver')->with('tjmt_consulta')->andReturn($provider);

    $carteira = app(CarteiraTribunalOab::class);

    expect($carteira->buscar($this->oab)['processos'])->toBe(2)
        ->and($carteira->cobertura(['MT']))->toBe(['MT' => 'parcial'])
        ->and(Processo::withoutGlobalScopes()->where('numero_cnj', '10341240420268110000')->value('grau'))->toBe(2)
        ->and(Processo::withoutGlobalScopes()->where('numero_cnj', '00015922620198110004')->value('grau'))->toBe(1)
        ->and($this->oab->fresh()->carteira_buscada_em)->not->toBeNull();
});

it('falha da origem do TJMT na carteira não passa calada como carteira vazia', function () {
    $provider = Mockery::mock(ConsultaProvider::class);
    $provider->shouldReceive('consultar')->once()->andReturn(new RespostaProvider('retry', 0, [], 'O TJMT não respondeu à consulta.'));
    $this->mock(ProviderResolver::class)->shouldReceive('resolver')->andReturn($provider);

    expect(fn () => app(CarteiraTribunalOab::class)->buscar($this->oab))->toThrow(RuntimeException::class);
    expect($this->oab->fresh()->carteira_buscada_em)->toBeNull();
});

it('sem a busca por OAB ligada, MT fica só com intimações', function () {
    config(['consultas.providers.tjmt_consulta.busca_por_oab' => false]);

    expect(app(CarteiraTribunalOab::class)->cobertura(['MT']))->toBe(['MT' => 'intimacoes']);
});

function paginaCarteiraTjmt(int $pagina, int $paginas = 42): RespostaProvider
{
    return new RespostaProvider('sucesso', 200, ['data' => [['processos' => [
        ['processo' => sprintf('%07d1120268110001', $pagina), 'grau' => 1, 'codigo_processo' => (string) $pagina],
    ], 'pagina_atual' => $pagina, 'paginas' => $paginas, 'total_encontrado' => $paginas,
        'fichas_truncadas' => 1, 'resultados_restritos' => 0]]]);
}

it('retoma a carteira além da página 40 e termina na última página sem repetir os vínculos', function () {
    $paginas = [];
    $provider = Mockery::mock(ConsultaProvider::class);
    $provider->shouldReceive('consultar')->andReturnUsing(function ($slug, $params) use (&$paginas) {
        $paginas[] = $params['pagina'];

        return paginaCarteiraTjmt($params['pagina']);
    });
    $this->mock(ProviderResolver::class)->shouldReceive('resolver')->andReturn($provider);
    $carteira = app(CarteiraTribunalOab::class);
    for ($i = 0; $i < 11; $i++) {
        $r = $carteira->buscar($this->oab->fresh());
        if ($i < 10) {
            expect($r['continuar'])->toBeTrue()->and($r['fontes_pendentes'])->toBe(['tjmt_processos'])
                ->and($this->oab->fresh()->carteira_buscada_em)->toBeNull();
        }
    }
    expect($paginas)->toBe(range(1, 42))->and($r)->not->toHaveKey('continuar')
        ->and($this->oab->fresh()->carteira_tjmt['concluida'])->toBeTrue()
        ->and($this->oab->processos()->count())->toBe(42);
});

it('interrupção preserva a próxima página e falha não se apresenta como coleta terminada', function () {
    $falhar = true;
    $provider = Mockery::mock(ConsultaProvider::class);
    $provider->shouldReceive('consultar')->andReturnUsing(function ($slug, $params) use (&$falhar) {
        return $falhar && $params['pagina'] === 3
            ? new RespostaProvider('retry', 500, []) : paginaCarteiraTjmt($params['pagina'], 5);
    });
    $this->mock(ProviderResolver::class)->shouldReceive('resolver')->andReturn($provider);
    expect(fn () => app(CarteiraTribunalOab::class)->buscar($this->oab))->toThrow(RuntimeException::class);
    expect($this->oab->fresh()->carteira_tjmt['proxima_pagina'])->toBe(3)
        ->and($this->oab->fresh()->carteira_buscada_em)->toBeNull();
    $falhar = false;
    app(CarteiraTribunalOab::class)->buscar($this->oab->fresh());
    expect($this->oab->processos()->count())->toBe(5)->and($this->oab->fresh()->carteira_tjmt['concluida'])->toBeTrue();
});

it('atingir o teto da origem encerra com limite explícito e nunca pede página 167', function () {
    $estado = App\Services\Consultas\Tjmt\ColetaPaginada::iniciar('MT20607');
    $estado['proxima_pagina'] = 165;
    $this->oab->update(['carteira_tjmt' => $estado]);
    $provider = Mockery::mock(ConsultaProvider::class);
    $provider->shouldReceive('consultar')->twice()->andReturnUsing(fn ($s, $p) => paginaCarteiraTjmt($p['pagina'], 200));
    $this->mock(ProviderResolver::class)->shouldReceive('resolver')->andReturn($provider);
    app(CarteiraTribunalOab::class)->buscar($this->oab);
    expect($this->oab->fresh()->carteira_tjmt)->toMatchArray(['concluida' => true, 'limitada' => true, 'proxima_pagina' => 167]);
});

it('job de continuação carrega somente a fonte pendente', function () {
    $this->mock(CarteiraTribunalOab::class)->shouldReceive('buscar')->once()
        ->with(Mockery::type(OabMonitorada::class), ['tjmt_processos'])
        ->andReturn(['continuar' => true, 'fontes_pendentes' => ['tjmt_processos']]);
    $job = new App\Jobs\BuscarCarteiraOabJob($this->oab->id);
    $job->fontesPendentes = ['tjmt_processos'];
    $job->handle(app(CarteiraTribunalOab::class));
    Illuminate\Support\Facades\Bus::assertDispatched(App\Jobs\BuscarCarteiraOabJob::class,
        fn ($j) => $j->fontesPendentes === ['tjmt_processos']);
});

it('mudança da inscrição durante o HTTP descarta a resposta antiga sem criar vínculo', function () {
    $provider = Mockery::mock(ConsultaProvider::class);
    $provider->shouldReceive('consultar')->once()->andReturnUsing(function () {
        $this->oab->fresh()->update(['estados' => ['SP'], 'carteira_tjmt' => null]);

        return paginaCarteiraTjmt(1);
    });
    $this->mock(ProviderResolver::class)->shouldReceive('resolver')->andReturn($provider);
    expect(fn () => app(CarteiraTribunalOab::class)->buscar($this->oab))->toThrow(RuntimeException::class);
    expect($this->oab->processos()->count())->toBe(0)->and($this->oab->fresh()->carteira_tjmt)->toBeNull();
});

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
    config(['monitoramento_oab.tjba_militancia' => false,
        'consultas.providers.tjmt_consulta.habilitado' => true,
        'consultas.providers.tjmt_consulta.busca_por_oab' => true,
        'advocacia.fontes_publicas_liberadas' => ['tjmt_processos']]);
    app()->instance(FonteRegistry::class, new FonteRegistry([new TjmtProcessosFonte]));
    // Plano pago (no Gratuito a OAB é só de alertas) e admin, como no teste da carteira do TJGO.
    $this->oab = OabMonitorada::create(['user_id' => tap(usuarioNoPlano('essencial'), fn ($u) => $u->forceFill(['is_admin' => true])->save())->id,
        'numero' => '20607', 'uf' => 'MT', 'estados' => ['MT']]);
});

it('carteira MT: grava o grau de cada processo (2º grau não vira 1º) e cobre MT por completo', function () {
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
        ->and($carteira->cobertura(['MT']))->toBe(['MT' => 'completa'])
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

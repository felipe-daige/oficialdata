<?php

use App\Models\OabMonitorada;
use App\Models\Processo;
use App\Models\User;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjgoProjudiProcessosFonte;
use App\Services\Consultas\ProviderResolver;
use App\Services\Djen\CarteiraTribunalOab;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['monitoramento_oab.tjba_militancia' => false,
        'consultas.providers.projudi_tjgo.habilitado' => true,
        'rpa.proxy_residencial.ativo' => true,
        'advocacia.fontes_publicas_liberadas' => ['tjgo_projudi_processos']]);
    app()->instance(FonteRegistry::class, new FonteRegistry([new TjgoProjudiProcessosFonte]));
    // Plano pago: no Gratuito a OAB é só de alertas e não busca carteira (2026-10-08).
    $this->oab = OabMonitorada::create(['user_id' => tap(usuarioNoPlano('essencial'), fn ($u) => $u->forceFill(['is_admin' => true])->save())->id,
        'numero' => '47081', 'uf' => 'GO', 'complemento' => 'A', 'estados' => ['GO']]);
});

function paginaCarteiraTjgo(int $pagina = 1, int $total = 1): array
{
    return ['processos' => [['processo' => sprintf('%07d-07.2022.8.09.0051', 5286075 + $pagina),
        'grau' => 2, 'classe' => 'Apelação Cível', 'situacao' => 'Arquivado', 'vara' => '3ª Câmara Cível']],
        'pagina_atual' => $pagina, 'paginas' => $total, 'fichas_truncadas' => 0, 'resultados_restritos' => 1];
}

it('cadastra duas letras do mesmo número sem misturar identidades nem duplicar a mesma inscrição', function () {
    Bus::fake();
    $u = assinarPlanoTeste(User::findOrFail($this->oab->user_id), 'profissional');
    $this->actingAs($u)->postJson('/app/oab', ['oab' => '47081A/GO'])->assertOk();
    $this->actingAs($u)->postJson('/app/oab', ['oab' => 'GO47081S'])->assertOk();
    expect(OabMonitorada::count())->toBe(2)
        ->and(OabMonitorada::where('complemento', 'S')->first()->oab()->paraDjen())->toBe('GO47081S');
});

it('percorre páginas públicas com inscrição completa e preserva graus, ficha e monitoramento existentes', function () {
    $existente = Processo::withoutGlobalScopes()->create(['user_id' => $this->oab->user_id,
        'numero_cnj' => '52860760720228090051', 'grau' => 1, 'monitorado' => true,
        'fonte_chave' => 'outra', 'extras' => ['anotacao' => 'preservar']]);
    $provider = Mockery::mock(ConsultaProvider::class);
    $provider->shouldReceive('consultar')->with('projudi_tjgo/tjgo', Mockery::on(fn ($p) => $p['oab'] === 'GO47081A' && $p['pagina'] === 1))->once()
        ->andReturn(new RespostaProvider('sucesso', 200, ['data' => [paginaCarteiraTjgo(1, 2)]]));
    $provider->shouldReceive('consultar')->with('projudi_tjgo/tjgo', Mockery::on(fn ($p) => $p['oab'] === 'GO47081A' && $p['pagina'] === 2))->once()
        ->andReturn(new RespostaProvider('sucesso', 200, ['data' => [paginaCarteiraTjgo(2, 2)]]));
    $this->mock(ProviderResolver::class)->shouldReceive('resolver')->with('projudi_tjgo')->andReturn($provider);
    $carteira = app(CarteiraTribunalOab::class);
    expect($carteira->buscar($this->oab)['processos'])->toBe(2)
        ->and($carteira->cobertura(['GO']))->toBe(['GO' => 'parcial']);
    expect($existente->fresh()->grau)->toBe(1)->and($existente->fresh()->monitorado)->toBeTrue()
        ->and($existente->fresh()->fonte_chave)->toBe('outra')->and($existente->fresh()->extras['anotacao'])->toBe('preservar');
    $novo = Processo::withoutGlobalScopes()->where('numero_cnj', '52860770720228090051')->firstOrFail();
    expect($novo->grau)->toBe(2)->and($novo->monitorado)->toBeFalse()
        ->and($novo->extras['situacao'])->toBe('Arquivado')
        ->and($this->oab->fresh()->carteira_buscada_em)->not->toBeNull();
});

it('não inventa grau para Turma Recursal ou ficha sem grau declarado', function () {
    $dados = paginaCarteiraTjgo();
    unset($dados['processos'][0]['grau']);
    $provider = Mockery::mock(ConsultaProvider::class);
    $provider->shouldReceive('consultar')->once()->andReturn(new RespostaProvider('sucesso', 200, ['data' => [$dados]]));
    $this->mock(ProviderResolver::class)->shouldReceive('resolver')->andReturn($provider);
    app(CarteiraTribunalOab::class)->buscar($this->oab);
    expect(Processo::withoutGlobalScopes()->first()->grau)->toBeNull();
});

it('rejeita página TJGO incompleta antes de vincular ou concluir', function (string $defeito) {
    $dados = paginaCarteiraTjgo();
    match ($defeito) {
        'truncada' => $dados['fichas_truncadas'] = 1,
        'pagina errada' => $dados['pagina_atual'] = 2,
        'outro tribunal' => $dados['processos'][0]['processo'] = '1000744-04.2026.8.26.0022',
        'cnj curto' => $dados['processos'][0]['processo'] = '5286076-07',
        'leitura rasa' => $dados['processos'][0]['leitura_rasa'] = true,
        'restrita' => $dados['processos'][0]['ficha_restrita'] = true,
        'duplicada' => $dados['processos'][] = $dados['processos'][0],
    };
    $provider = Mockery::mock(ConsultaProvider::class);
    $provider->shouldReceive('consultar')->once()->andReturn(new RespostaProvider('sucesso', 200, ['data' => [$dados]]));
    $this->mock(ProviderResolver::class)->shouldReceive('resolver')->andReturn($provider);
    expect(fn () => app(CarteiraTribunalOab::class)->buscar($this->oab))->toThrow(RuntimeException::class)
        ->and($this->oab->fresh()->carteira_buscada_em)->toBeNull()->and($this->oab->processos()->count())->toBe(0);
})->with(['truncada', 'pagina errada', 'outro tribunal', 'cnj curto', 'leitura rasa', 'restrita', 'duplicada']);

it('retry preserva vínculos das páginas anteriores e não conclui a carteira', function () {
    $provider = Mockery::mock(ConsultaProvider::class);
    $provider->shouldReceive('consultar')->twice()->andReturn(
        new RespostaProvider('sucesso', 200, ['data' => [paginaCarteiraTjgo(1, 2)]]),
        new RespostaProvider('retry', 503, []),
    );
    $this->mock(ProviderResolver::class)->shouldReceive('resolver')->andReturn($provider);
    expect(fn () => app(CarteiraTribunalOab::class)->buscar($this->oab))->toThrow(RuntimeException::class)
        ->and($this->oab->fresh()->carteira_buscada_em)->toBeNull()->and($this->oab->processos()->count())->toBe(1);
});

it('teto de quarenta páginas preserva achados sem carimbar carteira concluída', function () {
    $provider = Mockery::mock(ConsultaProvider::class);
    $provider->shouldReceive('consultar')->times(40)->andReturnUsing(fn ($slug, $params) => new RespostaProvider('sucesso', 200, ['data' => [paginaCarteiraTjgo($params['pagina'], 41)]]));
    $this->mock(ProviderResolver::class)->shouldReceive('resolver')->andReturn($provider);
    $carteira = app(CarteiraTribunalOab::class);
    for ($etapa = 0; $etapa < 9; $etapa++) {
        expect($carteira->buscar($this->oab)['continuar'])->toBeTrue();
    }
    expect(fn () => $carteira->buscar($this->oab))->toThrow(RuntimeException::class)
        ->and($this->oab->fresh()->carteira_buscada_em)->toBeNull()->and($this->oab->processos()->count())->toBe(40)
        ->and($this->oab->fresh()->carteira_tjgo['limitada'])->toBeTrue();
    // Uma retry no limite não consulta nem repete as quarenta páginas.
    expect(fn () => $carteira->buscar($this->oab))->toThrow(RuntimeException::class);
});

it('retoma da quinta página e só conclui a coleta depois da última página pública', function () {
    $provider = Mockery::mock(ConsultaProvider::class);
    $provider->shouldReceive('consultar')->times(6)->andReturnUsing(fn ($slug, $params) => new RespostaProvider('sucesso', 200, ['data' => [paginaCarteiraTjgo($params['pagina'], 6)]]));
    $this->mock(ProviderResolver::class)->shouldReceive('resolver')->andReturn($provider);
    $carteira = app(CarteiraTribunalOab::class);
    expect($carteira->buscar($this->oab)['continuar'])->toBeTrue()
        ->and($this->oab->fresh()->carteira_tjgo['proxima_pagina'])->toBe(5)
        ->and($this->oab->fresh()->carteira_buscada_em)->toBeNull();
    $r = $carteira->buscar($this->oab);
    expect($r['continuar'] ?? false)->toBeFalse()
        ->and($this->oab->fresh()->carteira_tjgo['pagina_atual'])->toBe(6)
        ->and($this->oab->fresh()->carteira_tjgo['concluida'])->toBeTrue()
        ->and($this->oab->fresh()->carteira_buscada_em)->not->toBeNull()
        ->and($this->oab->processos()->count())->toBe(6);
});

it('job de carteira agenda a próxima etapa sem executar consulta adicional no mesmo job', function () {
    Bus::fake();
    $svc = Mockery::mock(CarteiraTribunalOab::class);
    $svc->shouldReceive('buscar')->once()->with(Mockery::on(fn ($o) => $o->id === $this->oab->id))
        ->andReturn(['fontes' => 1, 'processos' => 4, 'continuar' => true]);
    (new App\Jobs\BuscarCarteiraOabJob($this->oab->id))->handle($svc);
    Bus::assertDispatched(App\Jobs\BuscarCarteiraOabJob::class, fn ($job) => $job->oabId === $this->oab->id && $job->delay !== null);
});

it('progresso mostra limite como parcial, sem concluir a carteira ou manter spinner eterno', function () {
    $this->oab->update(['backfill_concluido_em' => now(), 'carteira_tjgo' => ['limitada' => true, 'paginas' => 41]]);
    $p = app(App\Services\Djen\ProgressoOab::class)->estado($this->oab);
    expect($p['concluido'])->toBeFalse()->and($p['parcial'])->toBeTrue()
        ->and($p['cartao']['estado'])->toBe('Parcial')->and($p['cartao']['detalhe'])->toContain('41 páginas')
        ->and($this->oab->fresh()->carteira_buscada_em)->toBeNull();
});

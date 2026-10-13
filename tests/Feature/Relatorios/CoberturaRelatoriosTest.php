<?php

use App\Models\FontePreco;
use App\Models\IntegracaoStatus;
use App\Models\User;
use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\FonteRegistry;
use App\Services\Relatorios\ComposicaoBens;
use App\Services\Relatorios\ComposicaoEssencial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function prepararCatalogoCoberturaRelatorios(): void
{
    config([
        'relatorios.liberado_para' => 'admin',
        'consultas.saude.ativo' => true,
        'advocacia.grupos' => ['judicial' => ['label' => 'Judicial', 'fontes' => ['certidao_tjsp_civel', 'certidao_tjsp_criminal', 'tjsp_esaj_primeiro_grau']]],
        'advocacia.fontes_em_janela' => [],
        'advocacia.fontes_liberacao_por_conta' => [],
        'advocacia.fontes_em_manutencao' => [],
    ]);
    $fontes = [];
    foreach (['certidao_tjsp_civel', 'certidao_tjsp_criminal', 'tjsp_esaj_primeiro_grau'] as $chave) {
        $fonte = Mockery::mock($chave === 'tjsp_esaj_primeiro_grau' ? Fonte::class.', '.FonteProcessual::class : Fonte::class);
        $fonte->shouldReceive('chave')->andReturn($chave);
        $fonte->shouldReceive('fornece')->andReturn([$chave]);
        $fonte->shouldReceive('pronta')->andReturnTrue();
        $fonte->shouldReceive('aceitaPessoa')->andReturn(['PF', 'PJ']);
        $fonte->shouldReceive('provider')->andReturn('infosimples');
        $fonte->shouldReceive('slug')->andReturn($chave);
        $fonte->shouldReceive('custoCreditos')->andReturn(0.2);
        if ($chave === 'tjsp_esaj_primeiro_grau') {
            $fonte->shouldReceive('aceitaBuscaPorDocumento')->andReturnTrue();
        }
        $fontes[] = $fonte;
    }
    app()->instance(FonteRegistry::class, new FonteRegistry($fontes));
    $bens = Mockery::mock(ComposicaoBens::class);
    $bens->shouldReceive('precosPorUf')->andReturn([]);
    app()->instance(ComposicaoBens::class, $bens);
    Http::preventStrayRequests();
}

it('renova os 27 estados com pausa, queda automática, retorno e publicação do catálogo sem chamadas externas', function () {
    prepararCatalogoCoberturaRelatorios();
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    $ler = function () {
        app('router')->getRoutes()->getByName('app.relatorios.cobertura')->flushController();
        $r = $this->getJson('/app/relatorios/cobertura')->assertOk();
        expect($r->headers->get('Cache-Control'))->toContain('no-store', 'private');

        return $r->json('cobertura');
    };
    $mapa = $ler();
    expect(array_keys($mapa))->toBe(ComposicaoEssencial::UFS)
        ->and($mapa['SP']['PJ'])->toBe(['certidoes' => true, 'processos' => true])
        ->and($mapa['MS']['PJ'])->toBe(['certidoes' => false, 'processos' => false]);
    config(['consultas.fontes_pausadas' => ['tjsp_esaj_primeiro_grau']]);
    expect($ler()['SP']['PJ']['processos'])->toBeFalse();
    config(['consultas.fontes_pausadas' => []]);
    expect($ler()['SP']['PJ']['processos'])->toBeTrue();
    $saude = IntegracaoStatus::create(['chave' => 'tjsp_esaj_primeiro_grau', 'nome' => 'TJSP', 'grupo' => 'consultas', 'status' => 'fora', 'origem' => 'auto']);
    expect($ler()['SP']['PJ']['processos'])->toBeFalse();
    $saude->update(['status' => 'operacional']);
    expect($ler()['SP']['PJ']['processos'])->toBeTrue();
    $publicacao = FontePreco::create(['chave' => 'tjsp_esaj_primeiro_grau', 'preco' => 0.4, 'ativo' => false]);
    expect($ler()['SP']['PJ']['processos'])->toBeFalse();
    $publicacao->update(['ativo' => true]);
    expect($ler()['SP']['PJ']['processos'])->toBeTrue();
    Http::assertNothingSent();
});

it('Inquilino não anuncia criminal como certidão de locação e respeita a queda das fontes cíveis', function () {
    prepararCatalogoCoberturaRelatorios();
    config(['consultas.fontes_pausadas' => ['certidao_tjsp_civel', 'tjsp_esaj_primeiro_grau']]);
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    $this->getJson('/app/relatorios/cobertura?tipo=essencial')->assertOk()->assertJsonPath('cobertura.SP.PF.certidoes', true);
    $this->getJson('/app/relatorios/cobertura?tipo=inquilino')->assertOk()
        ->assertJsonPath('cobertura.SP.PF.certidoes', false)->assertJsonPath('cobertura.SP.PF.processos', false);
    Http::assertNothingSent();
});

it('MS mantém os dois sistemas e graus enquanto estão disponíveis e perde cobertura quando todos caem', function () {
    $chaves = ['tjms_esaj_primeiro_grau', 'tjms_esaj_segundo_grau', 'tjms_eproc_primeiro_grau', 'tjms_eproc_segundo_grau'];
    $c = app(ComposicaoEssencial::class)->comDisponiveis($chaves);
    expect($c->processosDaUf('MS', 'PJ'))->toBe($chaves)
        ->and($c->cobertura('MS', 'PF'))->toBe(['certidoes' => false, 'processos' => true]);
    expect(app(ComposicaoEssencial::class)->comDisponiveis([])->cobertura('MS', 'PJ'))->toBe(['certidoes' => false, 'processos' => false]);
});

it('consulta só por número não promete descoberta por documento', function () {
    $catalogo = Mockery::mock(App\Services\Advocacia\CatalogoFontesAvulsas::class);
    $catalogo->shouldReceive('chavesDisponiveis')->andReturn(['tjba_pje_primeiro_grau']);
    $catalogo->shouldReceive('aceitaTipo')->andReturnTrue();
    $catalogo->shouldReceive('fonteDe')->andReturnNull()->byDefault();
    $processual = Mockery::mock(Fonte::class.', '.FonteProcessual::class);
    $processual->shouldReceive('aceitaBuscaPorDocumento')->andReturnFalse();
    $catalogo->shouldReceive('fonteDe')->with('tjba_pje_primeiro_grau')->andReturn($processual);
    $c = new ComposicaoEssencial($catalogo);
    expect($c->cobertura('MS', 'PJ'))->toBe(['certidoes' => false, 'processos' => false])
        ->and($c->processosDaUf('BA', 'PJ'))->toBe([]);
});

it('cartórios indisponíveis saem dos preços por UF sem perder o relatório base', function () {
    $owner = User::factory()->create();
    $catalogo = Mockery::mock(App\Services\Advocacia\CatalogoFontesAvulsas::class);
    $catalogo->shouldReceive('chavesDisponiveis')->with(null, $owner->id)->andReturn([]);
    $pesquisa = Mockery::mock(App\Services\Consultas\Fontes\Advocacia\PesquisaPreviaBensFonte::class);
    $pesquisa->shouldNotReceive('precosPorUf');
    expect((new ComposicaoBens($catalogo, $pesquisa))->precosPorUf($owner))->toBe([]);
});

it('cobertura exige acesso ao produto e valida o tipo solicitado', function () {
    config(['relatorios.liberado_para' => 'admin']);
    $this->getJson('/app/relatorios/cobertura')->assertUnauthorized();
    $this->actingAs(User::factory()->create(['is_admin' => false]))->getJson('/app/relatorios/cobertura')->assertForbidden();
    $this->actingAs(User::factory()->create(['is_admin' => true]))->getJson('/app/relatorios/cobertura?tipo=invalido')->assertUnprocessable();
});

it('MS inclui cível e criminal por CPF somente após liberação e distingue o recorte do Inquilino', function () {
    config([
        'consultas.saude.ativo' => false,
        'advocacia.fontes_pf_liberadas' => [],
        'advocacia.fontes_publicas_liberadas' => ['certidao_tjms', 'certidao_tjms_direta', 'certidao_tjms_criminal'],
        'consultas.providers.saj_certidoes.protocolo_direto' => true,
        'consultas.providers.saj_certidoes.portais.tjms' => 'https://esaj.tjms.jus.br',
        'advocacia.email_solicitante' => 'teste@example.com',
        'services.capsolver.key' => 'teste',
    ]);
    $chaves = ['certidao_tjms', 'certidao_tjms_criminal'];
    $c = app(ComposicaoEssencial::class)->comDisponiveis($chaves);
    expect($c->certidoesTj('MS', 'PF'))->toBe(['civel' => [], 'criminal' => []]);
    config(['advocacia.fontes_pf_liberadas' => ['certidao_tjms_direta', 'certidao_tjms_criminal']]);
    expect($c->certidoesTj('MS', 'PF'))->toBe(['civel' => ['certidao_tjms'], 'criminal' => ['certidao_tjms_criminal']])
        ->and($c->principal('PF', 'MS', ['MS'])['MS'])->toBe($chaves)
        ->and($c->cobertura('MS', 'PF'))->toBe(['certidoes' => true, 'processos' => false]);
    app()->instance(ComposicaoEssencial::class, $c);
    $inquilino = app(App\Services\Relatorios\ComposicaoInquilino::class);
    expect($inquilino->principal('PF', ['MS'])['MS'])->toBe(['certidao_tjms']);
    config(['advocacia.fontes_pf_liberadas' => []]);
    expect($c->cobertura('MS', 'PF'))->toBe(['certidoes' => false, 'processos' => false]);
});

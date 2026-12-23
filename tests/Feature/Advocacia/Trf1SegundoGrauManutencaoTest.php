<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Pdpj\PdpjTransporte;
use App\Services\Monitoramento\ComposicaoVarreduraJudicial;
use App\Services\Monitoramento\TribunalRouter;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * TRF1 2º grau fora da venda (Felipe, 03/12/2026): o host do tribunal responde 403 ao nosso servidor e a
 * consulta não entrega. O 1º grau segue à venda. Volta tirando a linha de `fontes_em_manutencao`.
 */
beforeEach(function () {
    config(['consultas.providers.trf1_pje.habilitado' => true, 'consultas.providers.pdpj.habilitado' => true]);
    app()->instance(PdpjTransporte::class, Mockery::mock(PdpjTransporte::class, ['sessaoValida' => true, 'disponivel' => true]));
});

it('o 2º grau do TRF1 não se compra; o 1º continua', function () {
    expect(CatalogoFontesAvulsas::emManutencao('trf1_pje_segundo_grau'))->toBeTrue()
        ->and(app(CatalogoFontesAvulsas::class)->chavesDisponiveis('PJ'))
        ->toContain('trf1_pje_primeiro_grau')->not->toContain('trf1_pje_segundo_grau')
        ->and(array_map(fn ($f) => $f->chave(), app(TribunalRouter::class)->fontesVendaveis()))
        ->toContain('trf1_pje_primeiro_grau')->not->toContain('trf1_pje_segundo_grau');
});

it('na busca nacional o PDPJ cobre o grau que saiu', function () {
    expect(app(ComposicaoVarreduraJudicial::class)->paraPessoa('PJ', 0)['fontes'])
        ->toContain('trf1_pje_primeiro_grau', 'pdpj_processos_trf1_g2')
        ->not->toContain('trf1_pje_segundo_grau');
});

it('na API o 2º grau do TRF1 é recusado sem abrir consulta nem cobrar', function () {
    Illuminate\Support\Facades\Bus::fake();
    Illuminate\Support\Facades\Http::preventStrayRequests();
    $owner = App\Models\User::factory()->create(['empresa' => 'Conta API']);
    assinarPlanoTeste($owner);
    $conta = app(App\Services\Accounts\AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    App\Models\Cliente::create(['user_id' => $owner->id, 'documento' => '63112970000107', 'razao_social' => 'Conta API',
        'is_empresa_propria' => true, 'ativo' => true]);
    app(App\Services\SaldoService::class)->add($owner, 50.0, type: 'purchase', description: 'Teste');
    $token = app(App\Services\Api\TokenApiService::class)->emitir($conta->refresh(), $owner, 'TRF1')['texto'];
    $saldo = app(App\Services\SaldoService::class)->getBalance($owner);

    $r = $this->withToken($token)->postJson('/v1/consultas/processos-trf1-segundo-grau', ['cpf_cnpj' => '00000000000191']);

    expect($r->json('code'))->toBe(602)
        ->and($r->json('code_message'))->toContain('indisponível no momento')
        ->and(App\Models\ConsultaLote::count())->toBe(0)
        ->and(app(App\Services\SaldoService::class)->getBalance($owner->fresh()))->toBe($saldo);
});

it('o orçamento da Ficha escolhe uma vez o primeiro grau próprio e uma vez o segundo pelo PDPJ', function (string $tipo) {
    Illuminate\Support\Facades\Http::preventStrayRequests();
    $fontes = app(App\Services\Api\DocumentosPessoaApi::class)->chaves('processos', $tipo, '');

    expect(array_values(preg_grep('/trf1/', $fontes)))->toEqualCanonicalizing(['trf1_pje_primeiro_grau', 'pdpj_processos_trf1_g2']);
})->with(['PF', 'PJ']);

it('não compõe a reserva do TRF1 no orçamento da Ficha sem a sessão do PDPJ', function () {
    Illuminate\Support\Facades\Http::preventStrayRequests();
    app()->instance(PdpjTransporte::class, Mockery::mock(PdpjTransporte::class, ['sessaoValida' => false, 'disponivel' => false]));
    $fontes = app(App\Services\Api\DocumentosPessoaApi::class)->chaves('processos', 'PJ', '');

    expect(array_values(preg_grep('/trf1/', $fontes)))->toBe(['trf1_pje_primeiro_grau']);
});

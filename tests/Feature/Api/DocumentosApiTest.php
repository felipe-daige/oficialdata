<?php

use App\Models\Account;
use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Api\TokenApiService;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\PesquisaPreviaBensFonte;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoFonte;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/* API de documentos do ONR para parceiro isento (docs/plataforma/api/relatorios.md, "Documentos").
 * Nenhuma chamada paga: cartório, fontes e catálogo falsos. */

/** @return array{0: Account, 1: User, 2: string} */
function contaDocumentos(bool $isenta = true, bool $listada = true): array
{
    $owner = User::factory()->create(['credits' => 0]);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $conta->refresh();
    $texto = app(TokenApiService::class)->emitir($conta, $owner, 'Ficha', ['consultas:todas'])['texto'];
    if ($listada) {
        config(['api.relatorios.contas' => [...config('api.relatorios.contas'), $conta->id]]);
    }
    if ($isenta) {
        config(['api.relatorios.isentas' => [...config('api.relatorios.isentas'), $conta->id]]);
    }

    return [$conta, $owner, $texto];
}

function hDocumentos(string $t): array
{
    return ['Authorization' => 'Bearer '.$t, 'Accept' => 'application/json'];
}

function corpoMatriculaDoc(array $s = []): array
{
    return array_replace_recursive(['imovel' => ['matricula' => '555', 'cartorio' => '1', 'municipio' => 'Campo Grande', 'uf' => 'MS'],
        'solicitante' => ['documento' => '11144477735', 'nome' => 'MARIA DA SILVA']], $s);
}

function corpoPreviaDoc(array $s = []): array
{
    return array_replace(['documento' => '11144477735', 'nome' => 'MARIA DA SILVA', 'uf' => 'SP', 'finalidade' => 'Inventário do pai dela'], $s);
}

/** Fontes falsas: emolumento por fonte e o motivo de venda travada (null = vende). */
function fontesDocFalsas(float $matricula = 44.10, float $certidao = 77.00, ?string $bloqueio = null): void
{
    $m = Mockery::mock(RegistradoresMatriculaFonte::class);
    $m->shouldReceive('contextoPedido')->andReturn(['preco' => ['emolumento' => $matricula]]);
    $m->shouldReceive('motivoVendaBloqueada')->andReturn($bloqueio);
    $c = Mockery::mock(RegistradoresCertidaoFonte::class);
    $c->shouldReceive('contextoPedido')->andReturn(['preco' => ['emolumento' => $certidao]]);
    $c->shouldReceive('motivoVendaBloqueada')->andReturn($bloqueio);
    $p = Mockery::mock(PesquisaPreviaBensFonte::class);
    $p->shouldReceive('motivoVendaBloqueada')->andReturn($bloqueio);
    $mapa = ['registradores_matricula' => $m, 'registradores_certidao' => $c, 'pesquisa_previa_bens' => $p];
    $registry = Mockery::mock(FonteRegistry::class)->makePartial();
    $registry->shouldReceive('get')->andReturnUsing(fn (string $chave) => $mapa[$chave] ?? null);
    app()->instance(FonteRegistry::class, $registry);
}

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('local');
    config(['rpa.onr.cobertura_por_uf.SP.valor' => 7.62, 'api.relatorios.contas' => [], 'api.relatorios.isentas' => [],
        'api.relatorios.isentas_teto_dia' => 500]);
    $cat = Mockery::mock(CatalogoFontesAvulsas::class)->makePartial();
    $cat->shouldReceive('chavesDisponiveis')->andReturn(['pesquisa_previa_bens', 'registradores_matricula', 'registradores_certidao']);
    app()->instance(CatalogoFontesAvulsas::class, $cat);
    fontesDocFalsas();
});

it('orça a matrícula pelo preço do Gratuito, com o cartório separado', function () {
    [, $owner, $t] = contaDocumentos();
    $this->postJson('/v1/orcamento/documento/matricula', corpoMatriculaDoc(), hDocumentos($t))->assertOk()
        ->assertJsonPath('data.0.taxa', 29.9)->assertJsonPath('data.0.execucao', 0.48)->assertJsonPath('data.0.nosso', 30.38)
        ->assertJsonPath('data.0.emolumento', 44.1)->assertJsonPath('data.0.total', 74.48)
        ->assertJsonPath('data.0.desconto_sobre', 29.9)->assertJsonPath('data.0.piso', 14.9)->assertJsonPath('data.0.liberado', true);
    expect(ConsultaLote::count())->toBe(0)->and(app(SaldoService::class)->getBalance($owner->fresh()))->toEqual(0.0);
});

it('orça o inteiro teor com a taxa de certidão', function () {
    [, , $t] = contaDocumentos();
    $this->postJson('/v1/orcamento/documento/inteiro-teor', corpoMatriculaDoc(), hDocumentos($t))->assertOk()
        ->assertJsonPath('data.0.taxa', 39.9)->assertJsonPath('data.0.emolumento', 77.0)->assertJsonPath('data.0.total', 117.38)
        ->assertJsonPath('data.0.piso', 19.9);
});

it('orça a pesquisa prévia pelo valor do estado', function () {
    [, , $t] = contaDocumentos();
    $this->postJson('/v1/orcamento/documento/pesquisa-previa', corpoPreviaDoc(), hDocumentos($t))->assertOk()
        ->assertJsonPath('data.0.taxa', 29.9)->assertJsonPath('data.0.execucao', 0.0)->assertJsonPath('data.0.emolumento', 7.62)
        ->assertJsonPath('data.0.total', 37.52)->assertJsonPath('data.0.piso', 9.9);
});

it('não muda o preço se a conta parceira tiver plano', function () {
    [, $owner, $t] = contaDocumentos();
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    $plano = App\Models\SubscriptionPlan::where('codigo', 'escritorio')->firstOrFail();
    App\Models\AccountSubscription::create(['user_id' => $owner->id, 'subscription_plan_id' => $plano->id, 'status' => App\Models\AccountSubscription::STATUS_ATIVA,
        'ciclo' => 'mensal', 'creditos_inclusos_saldo' => 0, 'saldo_mensal_contratado' => 0, 'asaas_subscription_id' => 'sub_doc', 'iniciada_em' => now(), 'renova_em' => now()->addMonth()]);
    // Pela conta dela, o Escritório pagaria a taxa do degrau (3,90): a API de documentos ignora o plano.
    expect(App\Support\Consultas\PrecoOnr::condicao('registradores_matricula', ['user_id' => $owner->id])['taxa'])->toBe(3.9);

    $this->postJson('/v1/orcamento/documento/matricula', corpoMatriculaDoc(), hDocumentos($t))->assertOk()->assertJsonPath('data.0.total', 74.48);
});

it('conta listada mas não isenta recebe 403', function () {
    [, , $t] = contaDocumentos(isenta: false);
    $this->postJson('/v1/orcamento/documento/matricula', corpoMatriculaDoc(), hDocumentos($t))->assertForbidden();
});

it('trava de venda da fonte vira liberado false com o motivo', function () {
    fontesDocFalsas(bloqueio: 'Caixa do cartório baixo.');
    [, , $t] = contaDocumentos();
    $this->postJson('/v1/orcamento/documento/matricula', corpoMatriculaDoc(), hDocumentos($t))->assertOk()
        ->assertJsonPath('data.0.liberado', false)->assertJsonPath('data.0.motivo', 'Caixa do cartório baixo.');
});

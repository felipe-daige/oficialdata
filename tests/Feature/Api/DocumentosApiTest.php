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
use Illuminate\Support\Facades\Bus;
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
    // O catálogo fica com o registro de verdade (a matriz e o job leem as fontes reais); só a disponibilidade é forçada.
    // O preço e a trava de venda saem das fontes falsas, que a `DocumentosApi` pede ao registro do container.
    $cat = Mockery::mock(CatalogoFontesAvulsas::class, [app(FonteRegistry::class)])->makePartial();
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

it('abre um lote a R$ 0, sem débito, com a referência', function () {
    Bus::fake();
    [, $owner, $t] = contaDocumentos();
    $protocolo = $this->postJson('/v1/documentos/matricula', corpoMatriculaDoc(['referencia' => 'ficha-1', 'emolumento_max' => 44.10]), hDocumentos($t))
        ->assertStatus(202)->assertJsonPath('header.price', 0.0)->assertJsonPath('header.billable', false)
        ->assertJsonPath('data.0.referencia', 'ficha-1')->assertJsonPath('data.0.status', 'processando')->json('data.0.protocolo');

    $lote = ConsultaLote::findOrFail((int) $protocolo);
    expect(ConsultaLote::count())->toBe(1)->and($lote->origem)->toBe(ConsultaLote::ORIGEM_PARCEIRO)->and((float) $lote->creditos_cobrados)->toBe(0.0)
        ->and($lote->user_id)->toBe($owner->id)->and($lote->fontes_selecionadas)->toBe(['registradores_matricula'])
        ->and(data_get($lote->resultado_resumo, 'documento_parceiro.referencia'))->toBe('ficha-1')
        ->and((float) data_get($lote->resultado_resumo, 'documento_parceiro.preco.total'))->toBe(74.48)
        ->and((float) data_get($lote->resultado_resumo, 'documento_parceiro.preco.emolumento'))->toBe(44.1)
        ->and(app(SaldoService::class)->getBalance($owner->fresh()))->toEqual(0.0);
    Bus::assertBatched(fn ($batch) => $batch->jobs->count() === 1);
});

it('mesma referência devolve o mesmo protocolo', function () {
    Bus::fake();
    [, , $t] = contaDocumentos();
    $corpo = corpoMatriculaDoc(['referencia' => 'ficha-7', 'emolumento_max' => 77.00]);
    $a = $this->postJson('/v1/documentos/inteiro-teor', $corpo, hDocumentos($t))->assertStatus(202)->json('data.0.protocolo');
    $b = $this->postJson('/v1/documentos/inteiro-teor', $corpo, hDocumentos($t))->assertStatus(202)->json('data.0.protocolo');

    expect($b)->toBe($a)->and(ConsultaLote::count())->toBe(1);
});

it('pesquisa prévia abre o lote da pessoa no estado, ligado à prévia', function () {
    Bus::fake();
    [, , $t] = contaDocumentos();
    $protocolo = $this->postJson('/v1/documentos/pesquisa-previa', corpoPreviaDoc(['referencia' => 'ficha-3', 'emolumento_max' => 7.62]), hDocumentos($t))
        ->assertStatus(202)->json('data.0.protocolo');

    expect(ConsultaLote::findOrFail((int) $protocolo)->fontes_selecionadas)->toBe(['pesquisa_previa_bens']);
    Bus::assertBatched(fn ($batch) => data_get($batch->jobs->first(), 'alvo.referencia_id') === (int) $protocolo
        && data_get($batch->jobs->first(), 'alvo.uf') === 'SP');
});

it('recusa se o cartório subiu depois do Pix', function () {
    Bus::fake();
    [, , $t] = contaDocumentos();
    $this->postJson('/v1/documentos/matricula', corpoMatriculaDoc(['referencia' => 'ficha-1', 'emolumento_max' => 40]), hDocumentos($t))
        ->assertStatus(422)->assertJsonPath('errors.0', fn ($m) => str_contains($m, 'subiu'));
    expect(ConsultaLote::count())->toBe(0);
});

it('o teto do dia soma relatórios e documentos', function () {
    Bus::fake();
    [, $owner, $t] = contaDocumentos();
    config(['api.relatorios.isentas_teto_dia' => 100]);
    ConsultaLote::create(['user_id' => $owner->id, 'status' => ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1, 'creditos_cobrados' => 0,
        'origem' => ConsultaLote::ORIGEM_PARCEIRO, 'tab_id' => 'doc-ficha-0', 'resultado_resumo' => ['documento_parceiro' => ['preco' => ['emolumento' => 60.0]]]]);

    $this->postJson('/v1/documentos/matricula', corpoMatriculaDoc(['referencia' => 'ficha-1', 'emolumento_max' => 44.10]), hDocumentos($t))
        ->assertStatus(422)->assertJsonPath('errors.0', 'O limite diário de cartório desta conta foi atingido.');
    expect(app(App\Services\Api\CartorioIsentoHoje::class)->valor(App\Models\Account::where('owner_user_id', $owner->id)->firstOrFail()))->toBe(60.0);
});

it('o fechamento preserva documento_parceiro', function () {
    [, $owner] = contaDocumentos();
    $lote = ConsultaLote::create(['user_id' => $owner->id, 'status' => ConsultaLote::STATUS_PROCESSANDO, 'total_participantes' => 1, 'creditos_cobrados' => 0,
        'origem' => ConsultaLote::ORIGEM_PARCEIRO, 'fontes_selecionadas' => ['registradores_matricula'],
        'resultado_resumo' => ['documento_parceiro' => ['referencia' => 'ficha-1', 'preco' => ['total' => 74.48]]]]);

    app(App\Services\Consultas\FecharLoteService::class)->fechar($lote->id, ['engine' => 'laravel', 'modo' => 'documento']);

    expect(data_get($lote->fresh()->resultado_resumo, 'documento_parceiro.referencia'))->toBe('ficha-1');
});

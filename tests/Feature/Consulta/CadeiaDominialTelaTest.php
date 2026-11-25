<?php

use App\Models\CertidaoPedido;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Cartorio\OrcamentoCadeiaDominial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    config(['consultas.registradores.cadeia_dominial.habilitado' => true]);
});

function telaDono(): User
{
    $u = User::factory()->create(['credits' => 500, 'cnpj' => '19131243000197', 'cpf' => null]);
    SaldoTransacao::create(['user_id' => $u->id, 'type' => 'purchase', 'amount' => 500, 'balance_after' => 500]);

    return $u;
}

it('o card traz Beta, Sob consulta e o CTA Solicitar orçamento para a tela própria', function () {
    $u = telaDono();
    $card = collect(app(CatalogoFontesAvulsas::class)->grupos(null, $u->id))->pluck('fontes')->flatten(1)->keyBy('chave')['registradores_cadeia_dominial'];
    expect($card['beta'])->toBeTrue()->and($card['preco_sob_consulta'])->toBeTrue()
        ->and($card['orcamento_disponivel'])->toBeTrue()->and($card['selecionavel'])->toBeFalse()
        ->and($card['orcamento_url'])->toBe(route('app.consulta.cadeia-dominial'))
        ->and(app(CatalogoFontesAvulsas::class)->chavesDisponiveis())->not->toContain('registradores_cadeia_dominial');

    $this->actingAs($u)->get(route('app.consulta.nova'))->assertOk()
        ->assertSee('fonte-opt-beta', false)->assertSee(route('app.consulta.cadeia-dominial'), false)->assertSee('Solicitar orçamento');
});

it('portão fechado: o card não oferece orçamento e a tela some', function () {
    config(['consultas.registradores.cadeia_dominial.habilitado' => false]);
    $u = telaDono();
    $card = collect(app(CatalogoFontesAvulsas::class)->grupos(null, $u->id))->pluck('fontes')->flatten(1)->keyBy('chave')['registradores_cadeia_dominial'] ?? null;
    expect($card)->toBeNull()
        ->and(app(\App\Services\Api\CatalogoApisProprias::class)->porSlug('certidao-cadeia-dominial')->estado())->toBe('em-construcao');
    $this->actingAs($u)->get(route('app.consulta.cadeia-dominial'))->assertNotFound();
});

it('a tela mostra valor, taxa, total e prazo; aprovar debita uma vez', function () {
    $u = telaDono();
    $this->actingAs($u)->post(route('app.consulta.cadeia-dominial.solicitar'), [
        'imovel_uf' => 'SP', 'imovel_municipio' => 'Taquaritinga', 'imovel_cartorio' => 1, 'imovel_matricula' => '1000', 'imovel_finalidade' => 2,
    ])->assertRedirect(route('app.consulta.cadeia-dominial'));
    $p = CertidaoPedido::where('tipo', 'registradores_cadeia_dominial')->firstOrFail();
    $s = app(OrcamentoCadeiaDominial::class);
    $s->registrarProtocolo($p, 'P26110644881D');
    $s->registrarOrcamento($p, 153.96, now());
    $o = $p->fresh()->correlacao['orcamento'];

    // Só o fragmento da tela (AJAX): o layout tem texto de outras telas.
    $this->actingAs($u)->get(route('app.consulta.cadeia-dominial'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
        ->assertSee(\App\Support\Dinheiro::brl(153.96))->assertSee(\App\Support\Dinheiro::brl((float) $o['total']))
        ->assertSee('Taxa de serviço')->assertSee('Aprove até')->assertSee('5 dias úteis')->assertDontSee('—');

    $this->actingAs($u)->post(route('app.consulta.cadeia-dominial.aprovar', $p), ['versao' => $o['versao']])->assertSessionHasErrors('aceite');
    $this->actingAs($u)->post(route('app.consulta.cadeia-dominial.aprovar', $p), ['versao' => $o['versao'], 'aceite' => '1'])->assertRedirect();
    $this->actingAs($u)->post(route('app.consulta.cadeia-dominial.aprovar', $p), ['versao' => $o['versao'], 'aceite' => '1'])->assertRedirect();
    expect(SaldoTransacao::where('user_id', $u->id)->where('type', 'consulta_lote')->count())->toBe(1);
});

it('pedido de outra conta responde 404 e não debita', function () {
    $u = telaDono();
    $p = app(OrcamentoCadeiaDominial::class)->solicitar($u, ['imovel_uf' => 'SP', 'imovel_municipio' => 'Taquaritinga', 'imovel_cartorio' => 1, 'imovel_matricula' => '1000']);
    app(OrcamentoCadeiaDominial::class)->registrarProtocolo($p, 'P26110644881D');
    app(OrcamentoCadeiaDominial::class)->registrarOrcamento($p, 153.96, now());
    $outro = telaDono();
    $this->actingAs($outro)->post(route('app.consulta.cadeia-dominial.aprovar', $p), ['versao' => $p->fresh()->correlacao['orcamento']['versao'], 'aceite' => '1'])->assertNotFound();
    expect(SaldoTransacao::where('type', 'consulta_lote')->count())->toBe(0);
});

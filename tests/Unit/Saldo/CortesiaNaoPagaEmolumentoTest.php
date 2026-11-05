<?php

use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Analista\ParcelaSemCortesia;
use App\Services\SaldoService;

uses(Tests\TestCase::class, Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->servico = app(SaldoService::class);
});

/** Conta com R$ 20 de campanha (que entra em `credits`) e `$proprio` de dinheiro próprio. */
function contaComCampanha(float $proprio, float $campanha = 20.00): User
{
    $user = User::factory()->create(['credits' => $proprio]);
    app(SaldoService::class)->concederCreditoCampanha($user, $campanha, 'Campanha');

    return $user->fresh();
}

it('lote misto: a campanha cobre so a parte ordinaria', function () {
    $user = contaComCampanha(50.00);

    $tx = $this->servico->debitar($user, 30.40, 'consulta_lote', 'misto', null, parcelaSemCortesia: 30.00);

    $fresh = $user->fresh();
    expect($tx)->toBeInstanceOf(SaldoTransacao::class)
        ->and((float) $fresh->credito_campanha_restante)->toBe(19.60)
        ->and((float) $fresh->credits)->toBe(39.60)
        ->and((float) $tx->valor_campanha)->toBe(0.40);
});

it('lote so de emolumento nao encosta na campanha', function () {
    $user = contaComCampanha(50.00);

    $this->servico->debitar($user, 30.00, 'consulta_lote', 'cartorio', null, parcelaSemCortesia: 30.00);

    $fresh = $user->fresh();
    expect((float) $fresh->credito_campanha_restante)->toBe(20.0)
        ->and((float) $fresh->credits)->toBe(40.0);
});

it('recusa quando falta saldo proprio para o emolumento, mesmo com a campanha cobrindo o total', function () {
    $user = contaComCampanha(0.00); // credits = 20, tudo campanha

    $r = $this->servico->debitar($user, 15.00, 'consulta_lote', 'cartorio', null, parcelaSemCortesia: 15.00);

    $fresh = $user->fresh();
    expect($r)->toBeFalse()
        ->and((float) $fresh->credito_campanha_restante)->toBe(20.0)
        ->and((float) $fresh->credits)->toBe(20.0);
});

it('recusa o lote misto quando o proprio nao cobre a parcela, mas o total caberia no saldo', function () {
    $user = contaComCampanha(25.00); // credits 45 >= 30,40, mas proprio 25 < 30

    $r = $this->servico->debitar($user, 30.40, 'consulta_lote', 'misto', null, parcelaSemCortesia: 30.00);

    $fresh = $user->fresh();
    expect($r)->toBeFalse()
        ->and((float) $fresh->credits)->toBe(45.0)
        ->and((float) $fresh->credito_campanha_restante)->toBe(20.0);
    expect(SaldoTransacao::where('user_id', $user->id)->where('type', 'consulta_lote')->count())->toBe(0);
});

it('diz que a fonte exige saldo proprio', function () {
    $user = contaComCampanha(0.00);

    expect($this->servico->saldoProprioSuficiente($user, 15.00, 15.00))->toBeFalse()
        ->and($this->servico->saldoProprioSuficiente($user, 15.00, 0.0))->toBeTrue()
        ->and($this->servico->motivoSaldoProprio())->toContain('saldo próprio');
});

it('nao bloqueia a operacao de quem tem saldo proprio', function () {
    $user = contaComCampanha(300.00);

    $tx = $this->servico->debitar($user, 150.00, 'consulta_lote', 'inteiro teor', null, parcelaSemCortesia: 150.00);

    $fresh = $user->fresh();
    expect($tx)->toBeInstanceOf(SaldoTransacao::class)
        ->and((float) $fresh->credito_campanha_restante)->toBe(20.0)
        ->and((float) $fresh->credits)->toBe(170.0);
});

it('parcela zero mantem o comportamento antigo (campanha consome o total)', function () {
    $user = contaComCampanha(50.00);

    $this->servico->debitar($user, 30.40, 'consulta_lote', 'ordinario'); // sem o parametro
    $this->servico->debitar($user, 5.00, 'consulta_lote', 'ordinario', null, 0.0); // explicito

    $fresh = $user->fresh();
    expect((float) $fresh->credito_campanha_restante)->toBe(0.0)
        ->and((float) $fresh->credits)->toBe(34.60);
});

it('parcela maior que o debito nunca da fatia negativa', function () {
    $user = contaComCampanha(50.00);

    $this->servico->debitar($user, 10.00, 'consulta_lote', 'x', null, parcelaSemCortesia: 99.00);

    $fresh = $user->fresh();
    expect((float) $fresh->credito_campanha_restante)->toBe(20.0)
        ->and((float) $fresh->credits)->toBe(60.0);
});

it('ParcelaSemCortesia soma so as fontes de repasse, descobertas pela interface', function () {
    $custos = ['cnd_federal' => 0.40, 'pesquisa_previa_bens' => 30.00, 'matricula_imovel' => 12.50];

    $so_repasse = ParcelaSemCortesia::de(['cnd_federal', 'pesquisa_previa_bens'], $custos);
    $ordinaria = ParcelaSemCortesia::de(['cnd_federal'], $custos);
    $ausente = ParcelaSemCortesia::de(['pesquisa_previa_bens'], ['cnd_federal' => 0.40]);

    expect($so_repasse)->toBe(30.00)
        ->and($ordinaria)->toBe(0.0)
        ->and($ausente)->toBe(0.0);
});

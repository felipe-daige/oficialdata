<?php

use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

it('vende depósito livre, não pacote de recarga', function () {
    $user = User::factory()->create();
    actingAs($user);

    $html = get('/app/saldo')->assertOk()->getContent();

    // Os pacotes fixos morreram em 2026-08-19: todo degrau cai no mesmo checkout de valor livre.
    expect($html)->not->toContain('/app/checkout/business');
    expect($html)->not->toContain('/app/checkout/enterprise');
    expect($html)->toContain('/app/checkout/custom?amount=100');
    expect($html)->toContain('Outro valor');

    // Recarga automática e auto top-up pedem VALOR, não pacote.
    expect($html)->not->toContain('recarga-pacote');
    expect($html)->toContain('recarga-saldo-valor');
});

it('usa a validade do trial do config (não hardcoda 30 dias)', function () {
    config(['trial.validade_dias' => 60]);

    $user = User::factory()->create();
    actingAs($user);

    $html = get('/app/saldo')->assertOk()->getContent();

    expect($html)->toContain('expira em 60 dias');
    expect($html)->not->toContain('expira em 30 dias');
});

/**
 * Recarga em três etapas na mesma tela (2026-10-16). Com o Asaas, "Avançar para o pagamento" não sai
 * de /app/saldo: abre a escolha entre Pix e cartão, e o comprovante aparece aqui. Com o Mercado Pago o
 * avanço continua indo ao Brick em /app/checkout/custom.
 */
it('com o Asaas, a forma de pagamento é escolhida na própria tela de saldo', function () {
    app(\App\Services\Admin\ComercialParametroService::class)->definir('gateway_recebimento', 'asaas', null);
    $user = User::factory()->create(['cpf' => '24971563792']);

    $html = actingAs($user)->get('/app/saldo')->assertOk()->getContent();

    expect($html)->toContain('data-gateway="asaas"')
        ->toContain('<div data-etapa-painel="2"')
        ->toContain('Como você quer pagar?')
        ->toContain('name="saldo_forma" value="pix"')
        ->toContain('name="saldo_forma" value="cartao"')
        ->toContain('name="saldo_forma" value="boleto"')
        ->toContain('<button type="button" id="saldo-avancar"')
        ->not->toContain('<a id="saldo-avancar"')
        // Nada pré-marcado: a escolha é do cliente.
        ->not->toMatch('/name="saldo_forma" value="[a-z]+"[^>]*checked/')
        // Documento já no cadastro: não pede de novo.
        ->not->toContain('id="saldo-documento"');
});

it('pede o CPF ou CNPJ na etapa de pagamento quando o cadastro não tem', function () {
    app(\App\Services\Admin\ComercialParametroService::class)->definir('gateway_recebimento', 'asaas', null);
    $user = User::factory()->create(['cpf' => null, 'cnpj' => null]);

    actingAs($user)->get('/app/saldo')->assertOk()->assertSee('id="saldo-documento"', false);
});

it('sem o parâmetro de gateway a tela de saldo já é do Asaas, sem nada do Mercado Pago', function () {
    // Mercado Pago removido em 2026-10-20.
    app(\App\Services\Admin\ComercialParametroService::class)->resetar('gateway_recebimento');
    $user = User::factory()->create(['cpf' => '24971563792']);

    $html = actingAs($user)->get('/app/saldo')->assertOk()->getContent();

    expect($html)->toContain('<div data-etapa-painel="2"')
        ->toContain('Pagamento processado pelo Asaas')
        ->not->toContain('<a id="saldo-avancar"')
        ->not->toContain('Mercado Pago')
        ->not->toContain('sdk.mercadopago.com');
});

it('abre direto na escolha do valor, sem o título da família e acima dos avisos', function () {
    $user = User::factory()->create(['email_verified_at' => null, 'trial_used' => false]);

    $html = actingAs($user)->get('/app/saldo')->assertOk()->getContent();

    expect($html)->not->toContain('<h1 class="text-xl sm:text-2xl font-bold text-gray-900">Assinatura e saldo</h1>')
        ->not->toContain('Escolha o valor, pague por cartão ou Pix e o saldo entra na conta');

    $valor = strpos($html, 'Escolha o valor da recarga');
    $resumo = strpos($html, 'Recarga de saldo');
    $aviso = strpos($html, 'Confirme seu e-mail para solicitar o trial');
    expect($valor)->not->toBeFalse()
        ->and($resumo)->not->toBeFalse()
        ->and($aviso)->not->toBeFalse()
        ->and($valor)->toBeLessThan($aviso)
        ->and($resumo)->toBeLessThan($aviso)
        ->and($valor)->toBeLessThan(strpos($html, 'Histórico de transações'));
});

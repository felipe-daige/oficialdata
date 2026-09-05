<?php

use App\Support\EmailPedidoCertidao;

beforeEach(function () {
    config()->set('advocacia.email_solicitante', 'certidoes@oficialdata.com.br');
    config()->set('advocacia.catchall_pedidos', true);
});

test('gera endereco unico por pedido, derivado da caixa configurada', function () {
    $a = EmailPedidoCertidao::gerar();
    $b = EmailPedidoCertidao::gerar();

    expect($a)->not->toBe($b)
        ->and($a)->toStartWith('certidoes-')
        ->and($a)->toEndWith('@oficialdata.com.br')
        // `+` NÃO chega nesta hospedagem — o separador é `-`, e trocar exige re-medir.
        ->and($a)->not->toContain('+');
});

test('deriva do dominio configurado, nunca de literal', function () {
    config()->set('advocacia.email_solicitante', 'cartorio@outro.example');

    expect(EmailPedidoCertidao::gerar())->toStartWith('cartorio-')
        ->and(EmailPedidoCertidao::gerar())->toEndWith('@outro.example');
});

test('catch-all desligado devolve a caixa fixa', function () {
    config()->set('advocacia.catchall_pedidos', false);

    expect(EmailPedidoCertidao::gerar())->toBe('certidoes@oficialdata.com.br');
});

test('sub-endereco reconhece so o que e do catch-all da casa', function () {
    expect(EmailPedidoCertidao::ehSubEndereco(EmailPedidoCertidao::gerar()))->toBeTrue()
        ->and(EmailPedidoCertidao::ehSubEndereco('CERTIDOES-AB12CD34@oficialdata.com.br'))->toBeTrue()
        // A caixa fixa não é sub-endereço: ela segue servindo a trilha antiga (CJF).
        ->and(EmailPedidoCertidao::ehSubEndereco('certidoes@oficialdata.com.br'))->toBeFalse()
        ->and(EmailPedidoCertidao::ehSubEndereco('contato@oficialdata.com.br'))->toBeFalse()
        ->and(EmailPedidoCertidao::ehSubEndereco('certidoes-abc@evil.com'))->toBeFalse()
        ->and(EmailPedidoCertidao::ehSubEndereco(''))->toBeFalse();
});

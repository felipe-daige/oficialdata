<?php

use App\Services\Consultas\Fontes\Advocacia\PesquisaPreviaBensFonte;
use Illuminate\Support\Facades\Http;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * 2026-10-08, lotes 904/905 (API): o ONR recusa o pedido sem `nome_pesquisado` (`422`, "nome_pesquisado
 * é obrigatório"). Pela API o `nome` é opcional, e um CNPJ que a conta ainda não tinha cadastrado saía
 * sem nome — o cliente era cobrado e estornado, e o pedido ficava parado. Para CNPJ, a razão social
 * da Receita é grátis e é o que a origem precisa.
 */
beforeEach(function () {
    config()->set('consultas.providers.minhareceita.base_url', 'https://minhareceita.teste');
    config()->set('consultas.providers.cnpjws.reserva_do_cadastro', false);
});

function alvoPrevia(array $extra = []): array
{
    return ['tipo_pessoa' => 'PJ', 'documento' => '18236120000158', 'uf' => 'SP', ...$extra];
}

it('CNPJ sem nome: o pedido sai com a razão social da Receita', function () {
    Http::fake(['minhareceita.teste/*' => Http::response(['cnpj' => '18236120000158', 'razao_social' => 'NU PAGAMENTOS S.A.'], 200)]);

    $params = (new PesquisaPreviaBensFonte)->params(alvoPrevia());

    expect($params['nome'])->toBe('NU PAGAMENTOS S.A.');
});

it('nome informado não consulta a Receita', function () {
    Http::fake();

    $params = (new PesquisaPreviaBensFonte)->params(alvoPrevia(['nome' => 'NUBANK']));

    expect($params['nome'])->toBe('NUBANK');
    Http::assertNothingSent();
});

it('CPF sem nome: não inventa nome nem consulta nada', function () {
    Http::fake();

    $params = (new PesquisaPreviaBensFonte)->params(['tipo_pessoa' => 'PF', 'documento' => '44227304873', 'uf' => 'SP']);

    expect($params['nome'])->toBeNull();
    Http::assertNothingSent();
});

it('Receita fora do ar: segue sem nome, sem derrubar a consulta', function () {
    Http::fake(['minhareceita.teste/*' => Http::response(null, 503)]);

    $params = (new PesquisaPreviaBensFonte)->params(alvoPrevia());

    expect($params['nome'])->toBeNull();
});

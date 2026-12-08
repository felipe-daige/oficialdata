<?php

use App\Models\AdminActionLog;
use App\Models\MercadoPagoPayment;
use App\Models\User;
use App\Services\Nfse\ConferenciaTomador;
use App\Services\Nfse\EmissaoRecusada;
use App\Services\Nfse\EmissorNfse;
use Illuminate\Support\Facades\Http;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Notas fiscais de serviço emitidas pelo console, SOB PEDIDO (docs/produtos/admin/notas-fiscais.md).
 *
 * A primeira nota da empresa saiu à mão em 08/12/2026 (Jaime, Prognum): o CNPJ do pagamento era de
 * uma filial baixada e a nota foi para a matriz, num cliente Asaas novo, sem tocar no do pagador.
 * Estes testes prendem esse caminho e as travas contra nota em dobro.
 */
beforeEach(function () {
    Http::preventStrayRequests();
    config([
        'services.asaas.recebimento_ambiente' => 'producao',
        'services.asaas.api_key' => 'chave-prod',
        'consultas.providers.minhareceita.base_url' => 'https://minhareceita.org',
    ]);
});

it('monta o taxes da nota a partir do config', function () {
    expect(config('nfse.tributos'))->toMatchArray([
        'retainIss' => false,
        'iss' => 5,
        'pis' => 0,
        'cofins' => 0,
        'csll' => 0,
        'inss' => 0,
        'ir' => 0,
        'pisCofinsTaxStatus' => 'STANDARD_TAXABLE_OPERATION',
        'operationPis' => 0.65,
        'operationCofins' => 3,
        'nbsCode' => '1.1506.21.00',
        'federalServiceTaxCode' => '010501',
        'taxSituationCode' => '000',
        'taxClassificationCode' => '000001',
        'operationIndicatorCode' => '100301',
    ])
        ->and(config('nfse.servico.codigo'))->toBe('01.05.01')
        ->and(config('nfse.servico.codigo_federal'))->toBe('010501');
});

it('avisa filial baixada e sugere a matriz', function () {
    Http::fake(['minhareceita.org/36153963000253' => Http::response([
        'razao_social' => 'PROGNUM INFORMATICA LTDA',
        'descricao_situacao_cadastral' => 'BAIXADA',
        'logradouro' => 'VICTOR CIVITA',
        'numero' => '66',
        'bairro' => 'BARRA DA TIJUCA',
        'cep' => '22775040',
        'municipio' => 'RIO DE JANEIRO',
        'uf' => 'RJ',
    ])]);

    $r = app(ConferenciaTomador::class)->conferir('36.153.963/0002-53');

    expect($r['tipo'])->toBe('cnpj')
        ->and($r['valido'])->toBeTrue()
        ->and($r['ativa'])->toBeFalse()
        ->and($r['razao_social'])->toBe('PROGNUM INFORMATICA LTDA')
        ->and($r['matriz_sugerida'])->toBe('36153963000172')
        ->and($r['aviso'])->toContain('baixad');
});

it('aceita CPF sem consultar a Receita', function () {
    Http::fake();

    $r = app(ConferenciaTomador::class)->conferir('52998224725');

    expect($r['tipo'])->toBe('cpf')->and($r['valido'])->toBeTrue();
    Http::assertNothingSent();
});

it('recusa documento inválido', function () {
    Http::fake();

    expect(app(ConferenciaTomador::class)->conferir('11111111111111')['valido'])->toBeFalse();
    Http::assertNothingSent();
});

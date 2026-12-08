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

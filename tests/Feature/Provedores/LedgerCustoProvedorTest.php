<?php

use App\Models\ProvedorCusto;
use App\Models\ProvedorSaldo;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Provedores\RegistroCustoProvedor;
use App\Services\Provedores\SaldoProvedorService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function resposta(array $over = []): RespostaProvider
{
    return new RespostaProvider(
        status: $over['status'] ?? 'sucesso',
        httpCode: $over['httpCode'] ?? 200,
        raw: [],
        mensagem: null,
        billable: $over['billable'] ?? true,
        // `array_key_exists`, não `??`: o teste do preço AUSENTE passa `null` de propósito, e
        // `null ?? 0.24` devolveria o default — o caso nunca seria exercitado.
        price: array_key_exists('price', $over) ? $over['price'] : 0.24,
    );
}

// ---------------------------------------------------------------------------------------------
// O ledger só registra o que o provedor DECLAROU ter cobrado
// ---------------------------------------------------------------------------------------------

it('grava o custo de uma chamada faturada', function () {
    app(RegistroCustoProvedor::class)->registrar('infosimples', 'receita-federal/cnpj', 'cadastro', resposta());

    $linha = ProvedorCusto::firstOrFail();

    expect((float) $linha->custo_reais)->toBe(0.24)
        ->and($linha->provedor)->toBe('infosimples')
        ->and($linha->slug)->toBe('receita-federal/cnpj')
        ->and($linha->fonte_chave)->toBe('cadastro');
});

it('ignora chamada não faturada', function () {
    app(RegistroCustoProvedor::class)->registrar('infosimples', 'x/y', 'x', resposta(['billable' => false]));

    expect(ProvedorCusto::count())->toBe(0);
});

it('registra erro que o provedor cobrou — é o gasto que mais dói', function () {
    // 606/607/619/620 são billable: pagamos por resposta que não serviu ao cliente. Some do ledger
    // e o saldo derivado passa a mentir para mais.
    app(RegistroCustoProvedor::class)->registrar(
        'infosimples', 'x/y', 'certidao_x',
        resposta(['status' => 'fatal', 'httpCode' => 607, 'price' => 0.5]),
    );

    $linha = ProvedorCusto::firstOrFail();

    expect((float) $linha->custo_reais)->toBe(0.5)
        ->and($linha->code)->toBe(607);
});

it('não inventa custo quando o provedor diz faturado mas não manda preço', function () {
    app(RegistroCustoProvedor::class)->registrar('infosimples', 'x/y', 'x', resposta(['price' => null]));

    // Zero apagaria o gasto da soma. Melhor a linha ausente e a divergência visível na conferência.
    expect(ProvedorCusto::count())->toBe(0);
});

it('nunca deixa erro de contabilidade derrubar a consulta já paga', function () {
    // Simula falha de escrita: a tabela some no meio do caminho.
    Illuminate\Support\Facades\Schema::drop('provedor_custos');

    app(RegistroCustoProvedor::class)->registrar('infosimples', 'x/y', 'x', resposta());
})->throwsNoExceptions();

// ---------------------------------------------------------------------------------------------
// Saldo derivado
// ---------------------------------------------------------------------------------------------

it('deriva o saldo da InfoSimples: marco menos o gasto desde ele', function () {
    app(SaldoProvedorService::class)->registrarMarco(
        SaldoProvedorService::INFOSIMPLES, 122.52, ProvedorSaldo::TIPO_CONFERENCIA,
    );

    foreach ([0.24, 0.50, 1.00] as $preco) {
        app(RegistroCustoProvedor::class)->registrar('infosimples', 'x/y', 'x', resposta(['price' => $preco]));
    }

    $s = app(SaldoProvedorService::class)->situacao(SaldoProvedorService::INFOSIMPLES);

    expect($s['saldo'])->toBe(120.78)          // 122,52 − 1,74
        ->and($s['origem'])->toBe(SaldoProvedorService::ORIGEM_DERIVADO)
        ->and($s['gasto_desde_marco'])->toBe(1.74);
});

it('não conta gasto anterior ao marco', function () {
    // Recarga de hoje não pode ser reduzida pelo consumo da semana passada.
    ProvedorCusto::create([
        'provedor' => 'infosimples', 'slug' => 'x/y', 'custo_reais' => 50,
        'billable' => true, 'created_at' => now()->subDays(3),
    ]);

    app(SaldoProvedorService::class)->registrarMarco(
        SaldoProvedorService::INFOSIMPLES, 100.00, ProvedorSaldo::TIPO_RECARGA,
    );

    expect(app(SaldoProvedorService::class)->situacao(SaldoProvedorService::INFOSIMPLES)['saldo'])->toBe(100.0);
});

it('sem marco, o saldo é desconhecido — e desconhecido não é saldo baixo', function () {
    $s = app(SaldoProvedorService::class)->situacao(SaldoProvedorService::INFOSIMPLES);

    expect($s['saldo'])->toBeNull()
        ->and($s['origem'])->toBe(SaldoProvedorService::ORIGEM_DESCONHECIDO)
        // Alarmar sem número faria o alerta tocar sempre — e alerta que toca sempre não é lido.
        ->and($s['baixo'])->toBeFalse();
});

it('acusa saldo baixo abaixo do limiar', function () {
    config()->set('provedores.limiar_alerta.infosimples', 30);

    app(SaldoProvedorService::class)->registrarMarco(
        SaldoProvedorService::INFOSIMPLES, 31.00, ProvedorSaldo::TIPO_CONFERENCIA,
    );
    app(RegistroCustoProvedor::class)->registrar('infosimples', 'x/y', 'x', resposta(['price' => 2.0]));

    expect(app(SaldoProvedorService::class)->situacao(SaldoProvedorService::INFOSIMPLES)['baixo'])->toBeTrue();
});

it('mede a divergência entre o estimado e o conferido', function () {
    $svc = app(SaldoProvedorService::class);

    $svc->registrarMarco(SaldoProvedorService::INFOSIMPLES, 100.00, ProvedorSaldo::TIPO_CONFERENCIA);
    app(RegistroCustoProvedor::class)->registrar('infosimples', 'x/y', 'x', resposta(['price' => 10.0]));

    // Estimávamos 90; o painel do provedor mostra 85 — há R$ 5 de gasto que não passou pelo ledger.
    $marco = $svc->registrarMarco(SaldoProvedorService::INFOSIMPLES, 85.00, ProvedorSaldo::TIPO_CONFERENCIA);

    expect((float) $marco->divergencia_reais)->toBe(-5.0);
});

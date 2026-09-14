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

it('ignora chamada não faturada que não custou nada', function () {
    app(RegistroCustoProvedor::class)->registrar('infosimples', 'x/y', 'x', resposta(['billable' => false, 'price' => 0.0]));

    expect(ProvedorCusto::count())->toBe(0);
});

/**
 * 🔴 O gasto NOSSO de solve entra no ledger, e foi o que faltava até 2026-09-13.
 *
 * Origem pública lida por robô nosso declara `billable: false` — o provedor não faturou, e é isso
 * que o breaker precisa ouvir para saber que a origem não respondeu. Mas o captcha resolvido para
 * chegar lá **é dinheiro que saiu do nosso caixa** (CapSolver), e ele sumia do ledger inteiro: o
 * 1º grau do TJMS gasta ~R$ 0,01 por consulta de cliente e aparecia com custo ZERO na margem por
 * fonte. Medido no e-2-e do canário de tribunal (zero linhas com `provedor = 'esaj'`).
 *
 * O sinal continua sendo o `billable` — ele é gravado como veio, para o ledger distinguir "fatura
 * do provedor" de "solve nosso". O que mudou é o GATE: preço > 0 basta.
 */
it('🔴 grava o solve que o provedor não faturou — o dinheiro saiu do nosso caixa', function () {
    app(RegistroCustoProvedor::class)->registrar('esaj', 'esaj/tjms/primeiro-grau', 'tjms_esaj_primeiro_grau', resposta([
        'billable' => false,
        'price' => 0.01,
    ]));

    $linha = ProvedorCusto::firstOrFail();

    expect((float) $linha->custo_reais)->toBe(0.01)
        ->and($linha->provedor)->toBe('esaj')
        ->and($linha->fonte_chave)->toBe('tjms_esaj_primeiro_grau')
        // Distinguível de uma fatura de provedor: quem lê margem soma os dois, quem audita fatura filtra.
        ->and((bool) $linha->billable)->toBeFalse();
});

it('chamada não faturada e sem preço declarado não vira linha', function () {
    app(RegistroCustoProvedor::class)->registrar('esaj', 'esaj/tjsp/segundo-grau', 'tjsp_esaj_segundo_grau', resposta([
        'billable' => false,
        'price' => null,
    ]));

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

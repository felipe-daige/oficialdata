<?php

use App\Services\Admin\ComercialParametroService;
use App\Services\Consultas\Cartorio\CotacaoRiDigital;
use App\Services\Consultas\Cartorio\PrecoDocumentoCartorio;
use App\Support\Consultas\MargemOnrResolver;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
});

function preco(): PrecoDocumentoCartorio
{
    return app(PrecoDocumentoCartorio::class);
}

/**
 * A regra desde 2026-08-21 (arredondamento removido 2026-08-21): `(emolumento + custo de API) ×
 * (1 + margem%)`, só arredondada ao centavo. Sem `$margemPct` explícito, usa o piso conservador
 * (`MargemOnrResolver::PADRAO_PCT`, 25%).
 */
it('soma custo de API à base e aplica a margem%', function () {
    // (23,08 + 0,48) × 1,25 = 29,45.
    expect(preco()->aplicarMargem(23.08))->toBe(29.45);
    // (22,52 + 0,48) × 1,25 = 28,75.
    expect(preco()->aplicarMargem(22.52))->toBe(28.75);
    // Certidão de inteiro teor: (76,54 + 0,48) × 1,25 = 96,275 → 96,28.
    expect(preco()->aplicarMargem(76.54))->toBe(96.28);
});

it('na API aplica o percentual somente ao emolumento e repassa o custo sem margem', function () {
    expect(preco()->aplicarMargem(100, 20, true))->toBe(120.48)
        ->and(preco()->aplicarMargem(100, 15, true))->toBe(115.48)
        ->and(preco()->aplicarMargem(100, 10, true))->toBe(110.48);

    $this->mock(CotacaoRiDigital::class)->shouldReceive('emolumento')->andReturn(100.0);
    $detalhe = preco()->detalharPreco('SP', 'Taquaritinga', 1, margemPct: 20, somenteEmolumento: true);
    expect($detalhe['margem'])->toBe(20.0)->and($detalhe['total'])->toBe(120.48);
});

/** A margem por tier é o eixo novo — quanto maior o plano, menor a margem cobrada. */
it('a margem% varia por tier — plano caro paga menos em cima do mesmo repasse', function () {
    // base = 23,08 + 0,48 = 23,56
    expect(preco()->aplicarMargem(23.08, 5.0))->toBe(24.74)   // 23,56 × 1,05
        ->and(preco()->aplicarMargem(23.08, 10.0))->toBe(25.92) // 23,56 × 1,10
        ->and(preco()->aplicarMargem(23.08, 15.0))->toBe(27.09) // 23,56 × 1,15
        ->and(preco()->aplicarMargem(23.08, 25.0))->toBe(29.45); // piso "demais"
});

it('zerar o custo de API reduz a base sobre a qual a margem% incide', function () {
    app(ComercialParametroService::class)->definir('custo_api_repasse_cartorio', 0.0, null);

    // 23,08 × 1,25 = 28,85 (contra 29,45 com os R$ 0,48 de API embutidos).
    expect(preco()->aplicarMargem(23.08))->toBe(28.85);
});

it('separa emolumento, custo de API e margem — o repasse não pode virar receita na nota', function () {
    Http::preventStrayRequests();
    $this->mock(CotacaoRiDigital::class)
        ->shouldReceive('emolumento')->andReturn(23.08);

    $detalhe = preco()->detalharPreco('SP', 'Taquaritinga', 1);

    expect($detalhe['emolumento'])->toBe(23.08)
        ->and($detalhe['custo_api'])->toBe(0.48)
        ->and($detalhe['margem_pct'])->toBe(MargemOnrResolver::PADRAO_PCT)
        ->and($detalhe['margem'])->toBe(5.89) // (23,08+0,48) × 25% = 5,89
        ->and($detalhe['total'])->toBe(29.45)
        // As 3 linhas têm que fechar o total, senão a nota não bate.
        ->and(round($detalhe['emolumento'] + $detalhe['custo_api'] + $detalhe['margem'], 2))
        ->toBe($detalhe['total']);
});

/**
 * Só o emolumento é repasse ao cartório. O custo de API é serviço nosso contratado de terceiro —
 * somá-lo ao repasse inflaria na nota um valor que o cartório não cobrou, e é justamente a
 * separação que a pendência fiscal do handoff precisa.
 */
it('mantém o custo de API fora do repasse ao cartório', function () {
    $this->mock(CotacaoRiDigital::class)
        ->shouldReceive('emolumento')->andReturn(23.08);

    $detalhe = preco()->detalharPreco('SP', 'Taquaritinga', 1);

    // O repasse é exatamente o que o cartório debitou no pedido real VM030132758.
    expect($detalhe['emolumento'])->toBe(23.08)
        ->and(round($detalhe['total'] - $detalhe['emolumento'], 2))->toBe(6.37);
});

it('detalharPreco aceita a margem% do tier, igual ao precoDe', function () {
    $this->mock(CotacaoRiDigital::class)
        ->shouldReceive('emolumento')->andReturn(23.08);

    // Corporativo (R$3.000/mês): 5%. base 23,56 × 1,05 = 24,74.
    $detalhe = preco()->detalharPreco('SP', 'Taquaritinga', 1, CotacaoRiDigital::SERVICO_VISUALIZACAO, null, 5.0);

    expect($detalhe['margem_pct'])->toBe(5.0)
        ->and($detalhe['total'])->toBe(24.74);
});

it('devolve null quando não conseguiu cotar — nunca chuta um preço', function () {
    $this->mock(CotacaoRiDigital::class)
        ->shouldReceive('emolumento')->andReturn(null);

    expect(preco()->precoDe('SP', 'Taquaritinga', 1))->toBeNull()
        ->and(preco()->detalharPreco('SP', 'Taquaritinga', 1))->toBeNull();
});

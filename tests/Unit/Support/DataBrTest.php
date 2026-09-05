<?php

use App\Support\DataBr;

it('vira pt-BR a data ISO que as origens publicam', function () {
    // A RFB, o dump societário e a Minha Receita publicam ISO. O canvas mostrava "desde
    // 2022-03-16" na aresta e na ficha do sócio.
    expect(DataBr::formatar('2022-03-16'))->toBe('16/03/2022')
        ->and(DataBr::formatar('2011-03-14T00:00:00'))->toBe('14/03/2011')
        ->and(DataBr::formatar('2011-03-14 09:30:00'))->toBe('14/03/2011')
        // Competência do dump é mensal.
        ->and(DataBr::formatar('2026-07'))->toBe('07/2026');
});

it('devolve intacto o que já veio em pt-BR', function () {
    expect(DataBr::formatar('16/03/2022'))->toBe('16/03/2022')
        ->and(DataBr::formatar('07/2026'))->toBe('07/2026');
});

it('não inventa data para o que não tem forma de data', function () {
    // O valor chega de campo de texto livre da origem: `Carbon::parse` solto transformaria
    // qualquer número parecido numa data e o produto exibiria ficção.
    expect(DataBr::formatar('Demais'))->toBe('Demais')
        ->and(DataBr::formatar('206-2 - Sociedade Empresária Limitada'))->toBe('206-2 - Sociedade Empresária Limitada')
        ->and(DataBr::formatar('2026'))->toBe('2026')
        // Dia e mês impossíveis voltam como vieram em vez de virar outro dia.
        ->and(DataBr::formatar('2022-02-30'))->toBe('2022-02-30')
        ->and(DataBr::formatar('2026-13'))->toBe('2026-13')
        ->and(DataBr::formatar(''))->toBeNull()
        ->and(DataBr::formatar(null))->toBeNull();
});

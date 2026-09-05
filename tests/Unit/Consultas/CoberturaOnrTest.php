<?php

use App\Services\Consultas\Cartorio\CoberturaOnr;
use App\Services\Consultas\Cartorio\CotacaoRiDigital;

/**
 * Snapshot da cobertura do ONR exibido na vitrine e no /app/status. Estes testes guardam o que a
 * MEDIÇÃO de 2026-08-14 descobriu e o que a tela promete em cima disso — não a doc do provedor.
 */
it('o snapshot cobre as 27 UFs nos dois serviços e diz quando foi medido', function () {
    $resumo = CoberturaOnr::resumo();

    expect($resumo['medido_em'])->not->toBe('')
        ->and($resumo['matricula']['ufs'])->toBe(27)
        ->and($resumo['certidao']['ufs'])->toBe(27)
        // Cobertura que despenca é medição quebrada, não notícia: o portal não perde metade do
        // país de um dia para o outro, mas um parser quebrado devolve lista vazia calado.
        ->and($resumo['matricula']['municipios'])->toBeGreaterThan(2500)
        ->and($resumo['certidao']['municipios'])->toBeGreaterThan(2500);
});

it('a cobertura da certidão contém a da visualização — nunca o contrário', function () {
    // É a assimetria que justifica o painel ter duas abas e o endpoint receber a fonte. Se um dia
    // aparecer município que só faz visualização, este teste cai e a UI precisa dizer isso também.
    $matricula = CoberturaOnr::municipiosPorUf('matricula');
    $certidao = CoberturaOnr::municipiosPorUf('certidao');

    foreach ($matricula as $uf => $municipios) {
        expect(array_diff($municipios, $certidao[$uf] ?? []))->toBe([], "UF {$uf} tem município só na visualização");
    }

    expect(CoberturaOnr::resumo()['so_certidao'])->toBeGreaterThan(0);
});

it('o Amapá é o caso extremo: a visualização quase não existe e a certidão sim', function () {
    // Medido: 1 município na visualização (Laranjal do Jari) contra 15 na certidão. É o que a
    // mensagem de indisponível negava, dizendo que Macapá não existia no cadastro do ONR.
    expect(CoberturaOnr::municipiosPorUf('matricula')['AP'])->toHaveCount(1)
        ->and(CoberturaOnr::apenasCertidao('AP'))->toContain('MACAPÁ');
});

it('reduz a circunscrição a município — o Rio tem 92, não 108', function () {
    // O dropdown desce a nível de serventia em 5 UFs ("NITERÓI - 14º REGISTRO DE IMÓVEIS DA 5ª
    // CIRCUNSCRIÇÃO", 8 linhas só em Niterói). Contar linha como município inflaria a promessa.
    $rj = CoberturaOnr::municipiosPorUf('certidao')['RJ'];

    expect(array_count_values($rj)['NITERÓI'] ?? 0)->toBe(1)
        ->and(collect($rj)->filter(fn ($nome) => str_contains($nome, ' - ')))->toBeEmpty()
        ->and(count($rj))->toBeLessThan(count(CoberturaOnr::dados()['servicos']['certidao']['RJ']));
});

it('a chave de cache separa os serviços — uma lista nunca serve pela outra', function () {
    expect(CotacaoRiDigital::chaveCacheMunicipios('sp', CotacaoRiDigital::SERVICO_CERTIDAO))
        ->not->toBe(CotacaoRiDigital::chaveCacheMunicipios('sp', CotacaoRiDigital::SERVICO_VISUALIZACAO))
        // Caixa da UF não pode gerar duas entradas para o mesmo estado.
        ->and(CotacaoRiDigital::chaveCacheMunicipios('sp'))->toBe(CotacaoRiDigital::chaveCacheMunicipios('SP'));
});

it('as duas fontes de cartório declaram a cobertura e abrem o painel na aba certa', function () {
    foreach (CoberturaOnr::FONTE_SERVICO as $chave => $servico) {
        $painel = collect((array) config("advocacia.catalogo_fontes.{$chave}.especificidades"))
            ->firstWhere('modal', 'onr_'.$servico);

        expect($painel)->not->toBeNull("{$chave} não declara o painel de cobertura")
            ->and(mb_strlen($painel['rotulo']))->toBeLessThanOrEqual(20)
            // O texto é reaproveitado no resultado pós-compra, onde não há painel: precisa dizer
            // que o município é o do CARTÓRIO, que é o erro que custa emolumento sem estorno.
            ->and($painel['texto'])->toContain('CARTÓRIO');
    }
});

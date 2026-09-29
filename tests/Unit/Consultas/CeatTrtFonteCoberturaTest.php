<?php

use App\Services\Consultas\Fontes\Advocacia\CeatTrtFonte;

/**
 * Cobertura da CEAT exibida na vitrine (`/app/consultas`) e no `/app/status`. O que estes testes
 * protegem é a coerência entre o que o painel PROMETE e o que `trtPara()` de fato roteia — painel
 * e roteamento leem a mesma config, e é isso que não pode se soltar.
 */
it('lista de exibição dos municípios do TRT2 não se solta da canônica', function () {
    // As duas listas existem porque a canônica (slug) não reconstrói "São Bernardo do Campo".
    // Se alguém acrescentar município em uma e esquecer a outra, é aqui que estoura.
    $reflexo = new ReflectionClass(CeatTrtFonte::class);
    $nomes = $reflexo->getConstant('SP_TRT2_NOMES');

    expect(array_map(fn ($nome) => CeatTrtFonte::normalizarCidade($nome), $nomes))
        ->toBe(CeatTrtFonte::SP_TRT2_MUNICIPIOS);
});

it('cobre todas as UFs do roteamento, sem UF órfã e sem TRT inventado', function () {
    $cobertura = CeatTrtFonte::coberturaPorTrt();

    $ufsNoPainel = collect($cobertura)->flatMap(fn ($d) => array_column($d['ufs'], 'sigla'))->unique()->sort()->values();
    $ufsNoRoteamento = collect(array_keys(CeatTrtFonte::UF_TRT))->push('SP')->sort()->values();

    expect($ufsNoPainel->all())->toBe($ufsNoRoteamento->all())
        ->and($ufsNoPainel)->toHaveCount(27);

    // Todo TRT do painel ou está no mapa de UF, ou é um dos dois de São Paulo.
    $trtsNoPainel = array_keys($cobertura);
    $trtsEsperados = array_values(array_unique(array_merge(array_values(CeatTrtFonte::UF_TRT), [2, 15])));
    sort($trtsEsperados);

    expect($trtsNoPainel)->toBe($trtsEsperados);
});

it('São Paulo aparece nos dois TRTs e só o TRT2 carrega a lista de municípios', function () {
    $cobertura = CeatTrtFonte::coberturaPorTrt();

    expect(array_column($cobertura[2]['ufs'], 'sigla'))->toBe(['SP'])
        ->and(array_column($cobertura[15]['ufs'], 'sigla'))->toBe(['SP'])
        ->and($cobertura[2]['municipios'])->toHaveCount(46)
        ->and($cobertura[2]['municipios'])->toContain('São Bernardo do Campo')
        // O interior não vira lista (são 599 municípios): vira regra, escrita na nota do TRT15.
        ->and($cobertura[15]['municipios'])->toBe([])
        ->and($cobertura[15]['nota'])->toContain('Campinas');

    // Municípios que a jurisdição do TRT2 exclui de propósito continuam fora da lista.
    foreach (['Mongaguá', 'Itanhaém', 'Peruíbe', 'Campinas'] as $fora) {
        expect($cobertura[2]['municipios'])->not->toContain($fora);
    }
});

it('marca o TRT22 como ausência permanente, não como queda temporária', function () {
    config()->set('consultas.ceat.trts_indisponiveis', []);

    $cobertura = CeatTrtFonte::coberturaPorTrt();

    expect($cobertura[22]['estado'])->toBe('sem_ceat')
        ->and($cobertura[22]['coberta'])->toBeFalse()
        ->and($cobertura[22]['aviso'])->toContain('CNDT')
        ->and(array_column($cobertura[22]['ufs'], 'sigla'))->toBe(['PI']);

    // Sem nenhum TRT fora do ar, sobra só a ausência permanente.
    expect(CeatTrtFonte::resumoCobertura())
        ->toMatchArray(['ufs' => 27, 'disponiveis' => 26, 'fora_do_ar' => 0, 'sem_ceat' => 1, 'trts_fora_do_ar' => []]);
});

it('o que está fora do ar no config sai fora do ar no painel — e some do roteamento junto', function () {
    config()->set('consultas.ceat.trts_indisponiveis', [5, 24]);
    semCaminhoDiretoCeat();

    $cobertura = CeatTrtFonte::coberturaPorTrt();

    expect($cobertura[5]['estado'])->toBe('fora_do_ar')
        ->and($cobertura[24]['estado'])->toBe('fora_do_ar')
        ->and($cobertura[3]['estado'])->toBe('disponivel');

    // Prometer no painel o que `trtPara()` recusa é o defeito que este teste existe para pegar:
    // a BA sai da lista de atendidas E deixa de rotear; MG continua nos dois.
    $fonte = new CeatTrtFonte;
    expect($fonte->trtPara(['uf' => 'BA']))->toBeNull()
        ->and($fonte->trtPara(['uf' => 'MG']))->toBe(3);

    expect(CeatTrtFonte::resumoCobertura())
        ->toMatchArray(['disponiveis' => 24, 'fora_do_ar' => 2, 'sem_ceat' => 1, 'trts_fora_do_ar' => [5, 24]]);
});

it('SP continua contando como atendida quando só um dos seus TRTs cai', function () {
    // O estado não some do mapa: some o pedaço dele. Quem diz qual pedaço é o painel, não o resumo.
    config()->set('consultas.ceat.trts_indisponiveis', [2]);
    semCaminhoDiretoCeat();

    $resumo = CeatTrtFonte::resumoCobertura();

    expect($resumo['fora_do_ar'])->toBe(0)
        ->and($resumo['disponiveis'])->toBe(26)
        ->and(CeatTrtFonte::coberturaPorTrt()[2]['estado'])->toBe('fora_do_ar');

    $fonte = new CeatTrtFonte;
    expect($fonte->trtPara(['uf' => 'SP', 'municipio' => 'CAMPINAS']))->toBe(15);
});

/** Os testes da PAUSA da revenda isolam o caminho direto, que desde 2026-09-28 atende por cima dela. */
function semCaminhoDiretoCeat(): void
{
    config()->set('advocacia.fontes_publicas_liberadas', array_values(array_diff(
        (array) config('advocacia.fontes_publicas_liberadas', []),
        ['ceat_trt_direta'],
    )));
}

it('🔴 TRT pausado na revenda mas com caminho direto pronto aparece DISPONÍVEL — a consulta roda', function () {
    config()->set('consultas.ceat.trts_indisponiveis', [16, 20]);
    config()->set('advocacia.fontes_publicas_liberadas', ['ceat_trt', 'ceat_trt_direta']);
    config()->set('services.twocaptcha.key', 'k');
    config()->set('consultas.providers.pje_certidoes.trts', range(1, 24));
    config()->set('consultas.providers.pje_certidoes.trts_residencial', []);
    config()->set('consultas.providers.pje_certidoes.trts_ceat_oficial', [16]);

    $cobertura = CeatTrtFonte::coberturaPorTrt();

    expect($cobertura[16]['estado'])->toBe('disponivel')
        ->and($cobertura[20]['estado'])->toBe('fora_do_ar');
});

it('o chip da vitrine declara a ausência permanente e abre o painel', function () {
    $esp = collect((array) config('advocacia.catalogo_fontes.ceat_trt.especificidades'))->first();

    expect($esp['rotulo'])->toBe('26 de 27 UFs')
        ->and(mb_strlen($esp['rotulo']))->toBeLessThanOrEqual(20)
        ->and($esp['modal'])->toBe('ceat')
        // O texto é reaproveitado no resultado pós-compra, onde não há painel: tem de se sustentar.
        ->and($esp['texto'])->toContain('TRT22')
        ->and($esp['texto'])->toContain('TRT15');
});

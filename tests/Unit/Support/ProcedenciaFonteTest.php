<?php

use App\Support\Consultas\MargemOnrResolver;
use App\Support\Marca;
use App\Support\ProcedenciaFonte;

it('marca como fornecedor externo quem executa a consulta por nós', function () {
    foreach (['infosimples', 'directdata', 'sollos', 'skynet', 'ridigital'] as $provider) {
        $p = ProcedenciaFonte::deProvider($provider);
        expect($p['externo'])->toBeTrue()
            ->and($p['label'])->toBe(ProcedenciaFonte::LABEL_PARCEIRO)
            ->and($p['selo'])->toBe(ProcedenciaFonte::SELO)
            ->and($p['aviso'])->toContain(Marca::nome());
    }

    // Base aberta: a chamada não nos custa nada, mas quem responde é terceiro — o selo vale, o
    // rótulo não é de parceiro comercial.
    $minha = ProcedenciaFonte::deProvider('minhareceita');
    expect($minha['externo'])->toBeTrue()
        ->and($minha['label'])->toBe(ProcedenciaFonte::LABEL_BASE_PUBLICA);
});

it('não marca caminho nosso, nem quando ele paga ato na origem', function () {
    // `rpa_onr` paga emolumento da nossa conta PJ e ainda assim é execução nossa: é o caso que a
    // faixa de preço classifica como "pago" e que o selo NÃO pode marcar.
    foreach (['rpa_onr', 'sefaz_mg_cdt', 'eproc', 'rpa_tjmg', 'openai'] as $provider) {
        $p = ProcedenciaFonte::deProvider($provider);
        expect($p['externo'])->toBeFalse()
            ->and($p['label'])->toBe(ProcedenciaFonte::LABEL_PROPRIA)
            ->and($p['selo'])->toBeNull()
            ->and($p['aviso'])->toBeNull();
    }
});

it('não deixa provider pago novo passar como integração própria', function () {
    // 🔴 O buraco que esta asserção fecha: provider desconhecido cai em "integração própria" para
    // não estourar numa página pública. Revenda nova herdaria esse rótulo em silêncio — numa
    // página indexada, afirmação falsa. Quem fatura por chamada tem de estar classificado.
    $naoClassificados = array_values(array_filter(
        (array) config('api.provedores_pagos', []),
        fn (string $provider) => ! ProcedenciaFonte::deProvider($provider)['externo']
            && ! in_array($provider, ProcedenciaFonte::PROPRIOS_PAGOS, true),
    ));

    expect($naoClassificados)->toBe([]);
    expect(config('api.provedores_pagos'))->not->toBeEmpty();
});

it('resolve a procedência pela chave da fonte e devolve null fora do registro', function () {
    expect(ProcedenciaFonte::deFonte('fonte_que_nao_existe'))->toBeNull()
        ->and(ProcedenciaFonte::deFonte(null))->toBeNull()
        ->and(ProcedenciaFonte::deFonte('cnd_federal'))->toMatchArray(['externo' => true]);
});

it('lê o caminho que de fato roda, não o provider declarado pela fonte', function () {
    // 🔴 Os três casos medidos em 10/11/2026, com o selo errado antes do `CaminhoDiretoResolver`:
    // as duas do RI Digital declaram `infosimples` e rodam em robô NOSSO desde 19/10/2026, e a
    // `cnd_estadual` é uma chave só que, pelo canal API, sai por SEFAZ nossa em MG e por revenda
    // no Pará.
    //
    // Produção liga o protocolo direto dos dois e o robô; o phpunit trava ambos desligados (05/12/2026).
    config(['consultas.registradores.direta.protocolo' => ['matricula' => true, 'certidao' => true]]);
    ligarRpaTeste();
    expect(ProcedenciaFonte::deFonte('registradores_certidao')['externo'])->toBeFalse()
        ->and(ProcedenciaFonte::deFonte('registradores_matricula')['externo'])->toBeFalse();

    $api = ['canal' => MargemOnrResolver::CANAL_API];
    expect(ProcedenciaFonte::deFonte('cnd_estadual', ['uf' => 'MG'] + $api)['externo'])->toBeFalse()
        ->and(ProcedenciaFonte::deFonte('cnd_estadual', ['uf' => 'PA'] + $api)['externo'])->toBeTrue()
        // Sem UF vale o pior caminho, como no preço: revenda.
        ->and(ProcedenciaFonte::deFonte('cnd_estadual', $api)['externo'])->toBeTrue();
});

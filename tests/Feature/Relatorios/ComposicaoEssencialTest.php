<?php

use App\Services\Relatorios\ComposicaoEssencial;

/**
 * A composição do Essencial (§4 da spec): o que cada etapa roda, por tipo de pessoa e por UF, e o
 * que cai por indisponibilidade — que o PDF lista como "não consultada" sem acender o semáforo.
 */
function relComposicaoCom(array $disponiveis): ComposicaoEssencial
{
    // O tipo aceito por fonte depende do provider ligado no ambiente (CND Federal de CPF só com o
    // robô, p.ex.); a composição já separa PF de PJ na config, então o teste fixa "aceita tudo".
    $catalogo = Mockery::mock(\App\Services\Advocacia\CatalogoFontesAvulsas::class);
    $catalogo->shouldReceive('aceitaTipo')->andReturnTrue();
    $catalogo->shouldReceive('fonteDe')->andReturnNull();

    return (new ComposicaoEssencial($catalogo))->comDisponiveis($disponiveis);
}

if (! function_exists('todasAsChavesDoR1')) {
    function todasAsChavesDoR1(): array
    {
        $c = config('relatorios.composicao');
        $chaves = array_merge(
            $c['identificacao']['PJ'], $c['identificacao']['PF'], $c['confirmacao_pf'],
            $c['federais']['PJ'], $c['federais']['PF'], $c['estaduais']['PJ'], $c['dividas']['PJ'],
            $c['sancoes']['PJ'], $c['sancoes']['PF'], ['protestos_resumo', 'protestos', 'cenprot_sp_protestos'],
        );
        foreach (config('relatorios.tj') as $uf) {
            foreach ((array) ($uf['certidoes'] ?? []) as $lista) {
                $chaves = array_merge($chaves, $lista);
            }
            $chaves = array_merge($chaves, $uf['processos']);
        }

        return array_values(array_unique($chaves));
    }
}

it('CNPJ leva certidões fiscais da sede, falência do TJ e trabalho escravo', function () {
    $lotes = relComposicaoCom(todasAsChavesDoR1())->principal('PJ', 'SP', ['SP']);

    expect(array_keys($lotes))->toBe(['SP'])
        ->and($lotes['SP'])->toContain('cnd_federal', 'crf_fgts', 'cnd_estadual', 'cnd_municipal', 'sit_trabalho_escravo', 'ceat_trt')
        ->and($lotes['SP'])->toContain('certidao_tjsp_civel', 'certidao_tjsp_falencias')
        ->and($lotes['SP'])->not->toContain('certidao_tjsp_criminal');
});

it('CPF não leva FGTS, estaduais nem falência, e leva a criminal do TJ', function () {
    $lotes = relComposicaoCom(todasAsChavesDoR1())->principal('PF', 'SP', ['SP']);

    expect($lotes['SP'])->not->toContain('crf_fgts', 'cnd_estadual', 'cnd_municipal', 'sit_trabalho_escravo', 'certidao_tjsp_falencias')
        ->and($lotes['SP'])->toContain('cnd_federal', 'certidao_tjsp_criminal', 'certidao_tjsp_civel');
});

it('abre um lote por UF extra só com o TJ dela', function () {
    $lotes = relComposicaoCom(todasAsChavesDoR1())->principal('PJ', 'SP', ['SP', 'RJ', 'AP']);

    expect(array_keys($lotes))->toBe(['SP', 'RJ'])
        ->and($lotes['RJ'])->toBe(['certidao_tjrj_civel', 'certidao_tjrj_falencia']);
});

it('a UF da sede fora das marcadas não leva o TJ dela, mas leva as estaduais', function () {
    $lotes = relComposicaoCom(todasAsChavesDoR1())->principal('PJ', 'SP', ['RJ']);

    expect($lotes['SP'])->toContain('cnd_estadual')
        ->and($lotes['SP'])->not->toContain('certidao_tjsp_civel')
        ->and($lotes['RJ'])->toContain('certidao_tjrj_civel');
});

it('marca UF sem cobertura online', function () {
    $c = relComposicaoCom(todasAsChavesDoR1());

    expect($c->ufsSemCobertura(['SP', 'AP', 'RR', 'CE'], 'PJ'))->toBe(['AP', 'RR'])
        ->and($c->cobertura('CE', 'PJ'))->toBe(['certidoes' => false, 'processos' => true]);
});

it('fonte indisponível sai do pedido e é listada', function () {
    $sem = array_values(array_diff(todasAsChavesDoR1(), ['cndt', 'certidao_tjsp_civel']));
    $c = relComposicaoCom($sem);
    $lotes = $c->principal('PJ', 'SP', ['SP']);

    expect($lotes['SP'])->not->toContain('cndt', 'certidao_tjsp_civel')
        ->and($c->indisponiveis())->toContain('cndt', 'certidao_tjsp_civel');
});

it('protesto roda o resumo sem datas; a consulta com datas fica para depois', function () {
    $c = relComposicaoCom(todasAsChavesDoR1());

    expect($c->principal('PF', 'SP', ['SP'])['SP'])->toContain('protestos_resumo')->not->toContain('protestos')
        ->and($c->protestosComDatas('PF'))->toBe('protestos');
});

it('protesto usa a primeira fonte disponível da lista', function () {
    $sem = array_values(array_diff(todasAsChavesDoR1(), ['protestos_resumo']));
    $lotes = relComposicaoCom($sem)->principal('PF', 'SP', ['SP']);

    expect($lotes['SP'])->toContain('cenprot_sp_protestos')->not->toContain('protestos');
});

it('processos da UF e federais por região', function () {
    $c = relComposicaoCom(array_merge(todasAsChavesDoR1(), ['trf4_processos_primeiro_grau', 'trf4_processos_segundo_grau']));

    expect($c->processosDaUf('SP', 'PJ'))->toBe(['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau'])
        ->and($c->processosFederais('PR', 'PJ'))->toBe(['trf4_processos_primeiro_grau', 'trf4_processos_segundo_grau'])
        ->and($c->processosFederais('SP', 'PJ'))->toBe([]);
});

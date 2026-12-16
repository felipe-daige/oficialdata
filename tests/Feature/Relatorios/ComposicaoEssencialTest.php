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

/*
 * 🔴 Invertido em 2026-11-11 (decisão do Felipe): a consulta COM datas entra DIRETO, em CPF e CNPJ.
 *
 * A economia de rodar o resumo primeiro (R$ 0,28, e só aprofundar no positivo) deixou de existir
 * quando a Sollos tirou as consultas de resumo (#39 PF e #40 PJ) do nosso contrato — `400 "Esta
 * consulta está desativada."`, medido no lote #1110. Com o resumo fora, a cascata não acionava
 * nada e o laudo deixava de verificar protesto SEM cobrar e sem dizer: pior desfecho possível para
 * um relatório que se vende como panorama. O custo sobe R$ 1,52 por alvo e o laudo ganha a data de
 * cada título.
 */
it('protesto roda a consulta COM datas direto, em CPF e CNPJ', function () {
    $c = relComposicaoCom(todasAsChavesDoR1());

    expect($c->principal('PF', 'SP', ['SP'])['SP'])->toContain('protestos')->not->toContain('protestos_resumo')
        ->and($c->principal('PJ', 'SP', ['SP'])['SP'])->toContain('protestos')->not->toContain('protestos_resumo')
        // A cascata continua apontada para a mesma chave: ela só dispara quando o lote principal
        // levou o RESUMO (`GerarRelatorioJob::algumLoteTem('protestos_resumo')`), que agora não é o
        // caso — por isso ninguém paga a de datas duas vezes.
        ->and($c->protestosComDatas('PF'))->toBe('protestos');
});

it('dívidas levam a lista da PGFN e o CADIN Nacional, em CPF e CNPJ', function () {
    $c = relComposicaoCom(todasAsChavesDoR1());

    expect($c->principal('PJ', 'AL', ['AL'])['AL'])->toContain('pgfn_devedores', 'cadin_nacional')
        ->and($c->principal('PF', 'AL', ['AL'])['AL'])->toContain('pgfn_devedores', 'cadin_nacional');
});

/*
 * A reserva é uma CADEIA, não um par: datas → resumo nacional → SP. O resumo fica na lista mesmo
 * desligado hoje porque, se a Sollos o religar e a de datas cair no breaker, perder a cobertura
 * NACIONAL para cair numa fonte só de São Paulo seria rebaixamento silencioso.
 */
it('protesto usa a primeira fonte disponível da cadeia de reserva', function () {
    $semDatas = array_values(array_diff(todasAsChavesDoR1(), ['protestos']));
    $semNacional = array_values(array_diff(todasAsChavesDoR1(), ['protestos', 'protestos_resumo']));

    expect(relComposicaoCom($semDatas)->principal('PF', 'SP', ['SP'])['SP'])
        ->toContain('protestos_resumo')->not->toContain('cenprot_sp_protestos')
        ->and(relComposicaoCom($semNacional)->principal('PF', 'SP', ['SP'])['SP'])
        ->toContain('cenprot_sp_protestos');
});

/*
 * 🔴 Nenhuma de pé: o PDF tem de DIZER que protesto não foi consultado. Era o buraco de 11/11 —
 * com o resumo em manutenção e a lista começando nele, `indisponiveis()` acusava o resumo e o tema
 * saía do laudo; agora quem é acusada é a fonte que a gente de fato tentaria usar.
 */
it('sem nenhuma fonte de protesto, a cortada declarada é a primeira da cadeia', function () {
    $sem = array_values(array_diff(todasAsChavesDoR1(), ['protestos', 'protestos_resumo', 'cenprot_sp_protestos']));
    $c = relComposicaoCom($sem);
    $lotes = $c->principal('PF', 'SP', ['SP']);

    expect($lotes['SP'])->not->toContain('protestos', 'protestos_resumo', 'cenprot_sp_protestos')
        ->and($c->indisponiveis())->toContain('protestos');
});

it('processos da UF e federais por região', function () {
    $c = relComposicaoCom(array_merge(todasAsChavesDoR1(), ['trf4_processos_primeiro_grau', 'trf4_processos_segundo_grau']));

    expect($c->processosDaUf('SP', 'PJ'))->toBe(['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau'])
        ->and($c->processosFederais('PR', 'PJ'))->toBe(['trf4_processos_primeiro_grau', 'trf4_processos_segundo_grau'])
        ->and($c->processosFederais('SP', 'PJ'))->toBe([]);
});

it('PR consulta PDPJ e eproc por grau, e o Projudi fica fora de venda', function () {
    // O Projudi do TJPR recusa todo captcha de robô desde 12/11/2026 e seguia à venda, sempre falhando.
    // O PDPJ cobre o mesmo acervo, por grau, para CPF e CNPJ.
    $c = relComposicaoCom(todasAsChavesDoR1());

    foreach (['PF', 'PJ'] as $tipo) {
        expect($c->processosDaUf('PR', $tipo))->toBe([
            'pdpj_processos_tjpr_g1', 'pdpj_processos_tjpr_g2', 'tjpr_eproc_primeiro_grau', 'tjpr_eproc_segundo_grau',
        ]);
    }
    foreach (['tjpr_projudi_primeiro_grau', 'tjpr_projudi_segundo_grau'] as $chave) {
        expect(App\Services\Advocacia\CatalogoFontesAvulsas::emManutencao($chave))->toBeTrue()
            ->and(config("advocacia.catalogo_fontes.{$chave}.motivo_manutencao"))->toContain('verificação anti-robô');
    }
});

it('GO compõe negativas homologadas por pessoa e não anuncia falência PJ', function () {
    $c = app(ComposicaoEssencial::class)->comDisponiveis(todasAsChavesDoR1());

    expect($c->certidoesTj('GO', 'PF'))->toBe([
        'civel' => ['certidao_tjgo_civel_1g_pf', 'certidao_tjgo_civel_2g_pf'],
        'criminal' => ['certidao_tjgo_criminal_1g_pf', 'certidao_tjgo_criminal_2g_pf'],
    ])->and($c->certidoesTj('GO', 'PJ'))->toBe([
        'civel' => ['certidao_tjgo_civel_2g_pj'],
        'falencia' => [],
    ])->and($c->cobertura('GO', 'PF'))->toBe(['certidoes' => true, 'processos' => true])
        ->and($c->cobertura('GO', 'PJ'))->toBe(['certidoes' => true, 'processos' => true])
        ->and($c->processosDaUf('GO', 'PJ'))->toBe(['tjgo_projudi_processos']);

    $semCertidoes = array_values(array_filter(todasAsChavesDoR1(), fn ($chave) => ! str_starts_with($chave, 'certidao_tjgo_')));
    $pausado = app(ComposicaoEssencial::class)->comDisponiveis($semCertidoes);
    expect($pausado->cobertura('GO', 'PF'))->toBe(['certidoes' => false, 'processos' => true])
        ->and($pausado->indisponiveis())->toContain('certidao_tjgo_civel_1g_pf', 'certidao_tjgo_criminal_2g_pf');
});

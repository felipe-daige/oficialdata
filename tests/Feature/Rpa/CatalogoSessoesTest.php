<?php

use App\Services\Rpa\JuntasSessaoVigia;
use App\Support\Rpa\CatalogoSessoes;

/**
 * O catálogo de sessões é a fonte única que o painel, os alertas e o runbook leem
 * (docs/plataforma/rpa/sessoes-logadas.md). Estes testes travam a coerência com o vigia: sinal que o
 * vigia não conhece seria uma linha eternamente "sem sinal"; sinal que tira fonte da venda sem
 * sessão no catálogo seria uma queda sem passo de recuperação.
 */
it('todo sinal do catalogo existe no vigia', function () {
    $sinais = collect(CatalogoSessoes::sessoes())->pluck('sinais')->flatten();

    expect($sinais->diff(array_keys(JuntasSessaoVigia::catalogo()))->values()->all())->toBe([]);
});

it('todo sinal que tira fonte da venda pertence a uma sessao', function () {
    config([
        'advocacia.fontes_publicas_liberadas' => ['mte_certidao_debitos_direta', 'tjto_eproc_primeiro_grau', 'tjto_eproc_segundo_grau', 'trf6_eproc_segundo_grau'],
        'consultas.providers.eproc.portais.trf6.segundo-grau.habilitado' => true,
        'sigef.provider' => 'rpa_sigef_parcelas', 'sigef.habilitado' => true,
        'sigef.detalhes.provider' => 'rpa_sigef_detalhes', 'sigef.detalhes.habilitado' => true,
    ]);

    foreach (app(JuntasSessaoVigia::class)->mapaVenda() as $fonte => $sinais) {
        foreach ($sinais as $sinal) {
            expect(CatalogoSessoes::sessaoDoSinal($sinal))->not->toBeNull("{$fonte} depende de {$sinal}");
        }
    }
});

it('o painel vigia só o que o keep-alive mantém: JUCEMG nas juntas e o atendente no CCC (06/12/2026)', function () {
    $sessoes = CatalogoSessoes::sessoes();

    expect($sessoes['juntas']['sinais'])->toBe(['jucemg'])
        ->and($sessoes['ccc']['sinais'])->toBe(['ccc_atendente'])
        ->and(collect($sessoes)->pluck('sinais')->flatten()->intersect(JuntasSessaoVigia::FORA_DA_VIGILANCIA)->values()->all())->toBe([]);
});

it('toda sessao tem passo padrao e aponta para Chrome conhecido', function () {
    foreach (CatalogoSessoes::sessoes() as $chave => $sessao) {
        expect($sessao['recuperar'])->toHaveKey('*');
        if ($sessao['chrome'] !== null) {
            expect(CatalogoSessoes::chromes())->toHaveKey($sessao['chrome']);
        }
    }
});

/**
 * 🔴 O painel indexa os Chromes catalogados POR PERFIL
 * (`PainelSessoes`: `collect(CatalogoSessoes::chromes())->keyBy('perfil')`). Duas entradas com o
 * mesmo caminho de perfil se atropelam no `keyBy` e a linha do painel passa a rotular o Chrome
 * errado — e esse caminho se repete de verdade entre contêineres: `rpa-humano-ccc` e
 * `rpa-humano-jucees` usam, os dois, `/estado/sessao/perfil`, cada um no seu volume.
 */
it('nao existem dois Chromes catalogados com o mesmo perfil', function () {
    $perfis = array_column(CatalogoSessoes::chromes(), 'perfil');

    expect($perfis)->toHaveCount(count(array_unique($perfis)));
});

it('passo especifico vence o padrao', function () {
    expect(CatalogoSessoes::passo('mte', 'sem_chrome'))->toContain('Permitir')
        ->and(CatalogoSessoes::passo('mte', 'motivo_inexistente'))->toBe(CatalogoSessoes::sessoes()['mte']['recuperar']['*'])
        ->and(CatalogoSessoes::passo('tjto', 'processo_parado'))->toContain('tjto-atendente.sh');
});

it('sinal fora do catalogo nao tem sessao', function () {
    expect(CatalogoSessoes::sessaoDoSinal('tjto_1g'))->toBe('tjto')
        ->and(CatalogoSessoes::sessaoDoSinal('http_siam'))->toBeNull();
});

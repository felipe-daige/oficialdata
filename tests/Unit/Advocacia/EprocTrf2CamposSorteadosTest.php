<?php

use App\Services\Captcha\CapSolver;
use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Eproc\CamposSorteados;
use App\Services\Consultas\Providers\EprocProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/*
 * TRF2 pelo eproc (JFRJ, JFES e 2º grau): os nomes dos campos de busca são SORTEADOS a cada carga do
 * formulário (`txtNum41698c…` → `txtNum92dd76…`). Só os rótulos e os campos de infraestrutura são
 * fixos. As fixtures são o formulário real das três instalações, baixado em 16/11/2026 (GET, sem
 * captcha). Spec: docs/produtos/monitoramento-processos/eproc-trf2.md.
 */

if (! function_exists('trf2Formulario')) {
    function trf2Formulario(string $instalacao): string
    {
        return file_get_contents(base_path("tests/Fixtures/EprocTrf2/formulario-{$instalacao}.html"));
    }

    function trf2Utf8(string $instalacao): string
    {
        return mb_convert_encoding(trf2Formulario($instalacao), 'UTF-8', 'ISO-8859-1');
    }
}

it('casa cada campo de busca pelo rótulo, nas três instalações', function (string $instalacao) {
    $html = trf2Utf8($instalacao);
    $mapa = CamposSorteados::mapear($html);

    expect($mapa)->not->toBeNull()
        ->and(array_keys($mapa))->toEqualCanonicalizing([
            'txtNumProcesso', 'txtNumChave', 'txtNumChaveDocumento', 'txtStrParte',
            'chkFonetica', 'txtStrOAB', 'rdoTipo', 'txtCpfCnpj',
        ]);

    // Cada nome real existe no formulário e pertence à família certa.
    foreach ($mapa as $canonico => $real) {
        expect($html)->toContain('name="'.$real.'"');
    }
    expect($mapa['txtNumProcesso'])->toStartWith('txtNum')
        ->and($mapa['txtStrParte'])->toStartWith('txtStr')
        ->and($mapa['txtStrOAB'])->toStartWith('txtStr')
        ->and($mapa['rdoTipo'])->toStartWith('rdo')
        ->and($mapa['chkFonetica'])->toStartWith('chk')
        ->and($mapa['txtCpfCnpj'])->toMatch('/^txt[0-9a-f]+$/')
        ->and(count(array_unique($mapa)))->toBe(8);
})->with(['jfrj', 'jfes', 'trf2']);

it('na carga real do JFRJ o número do processo é o campo da máscara CNJ', function () {
    $mapa = CamposSorteados::mapear(trf2Utf8('jfrj'));

    expect($mapa['txtNumProcesso'])->toBe('txtNum41698c7b7b6f3ac98292fb7b4152dd')
        ->and($mapa['txtCpfCnpj'])->toBe('txt8f7b825dcf45f62de3fb8fff5d4c44')
        ->and($mapa['rdoTipo'])->toBe('rdoe161c4c8698ffbd21683c8259d5d0c');
});

it('rótulo ausente devolve nulo — nunca um POST com campo adivinhado', function () {
    $html = str_replace('ome da Parte:', 'ome:', trf2Utf8('jfrj'));

    expect(CamposSorteados::mapear($html))->toBeNull()
        ->and(CamposSorteados::mapear('<form></form>'))->toBeNull();
});

it('com campos_sorteados o POST sai com os nomes da MESMA carga, e o documento no campo real', function () {
    config()->set('consultas.providers.eproc.portais.trf2', [
        'primeiro-grau-rj' => [
            'url' => 'https://trf2rj.test', 'app' => 'eproc', 'captcha' => 'turnstile',
            'custo_captcha' => 0.01, 'campos_sorteados' => true, 'teto_relacao' => 1000,
        ],
    ]);
    config()->set('consultas.providers.eproc.pausa_ms', 0);
    config()->set('rpa.proxy.ativo', false);
    $capsolver = Mockery::mock(CapSolver::class);
    $capsolver->shouldReceive('resolverTurnstileSemProxy')->once()->andReturn('token-turnstile');
    $solver = Mockery::mock(TwoCaptcha::class);
    $solver->shouldNotReceive('resolverImagem');
    Http::fakeSequence()
        ->push(trf2Formulario('jfrj'), 200, ['Content-Type' => 'text/html; charset=ISO-8859-1'])
        ->push('<html><body>sem resultado</body></html>', 200, ['Content-Type' => 'text/html; charset=ISO-8859-1']);

    (new EprocProvider(solver: $solver, capsolver: $capsolver, dns: fn () => []))
        ->consultar('eproc/trf2/primeiro-grau-rj', ['documento' => '00360305000104']);

    $post = collect(Http::recorded())->map(fn ($par) => $par[0])->first(fn (Request $r) => $r->method() === 'POST');
    expect($post)->not->toBeNull()
        ->and($post['txt8f7b825dcf45f62de3fb8fff5d4c44'])->toBe('00360305000104')
        ->and($post['rdoe161c4c8698ffbd21683c8259d5d0c'])->toBe('CNPJ')
        ->and($post['cf-turnstile-response'])->toBe('token-turnstile')
        ->and($post->data())->not->toHaveKey('txtCpfCnpj')
        ->and($post->data())->not->toHaveKey('rdoTipo')
        ->and($post->data())->not->toHaveKey('txtNumProcesso');
});

it('formulário cujo rótulo não casa não compra captcha nem posta', function () {
    config()->set('consultas.providers.eproc.portais.trf2', [
        'primeiro-grau-rj' => ['url' => 'https://trf2rj.test', 'app' => 'eproc', 'captcha' => 'turnstile', 'campos_sorteados' => true],
    ]);
    $capsolver = Mockery::mock(CapSolver::class);
    $capsolver->shouldNotReceive('resolverTurnstileSemProxy');
    Http::fakeSequence()->push(str_replace('ome da Parte:', 'ome:', trf2Formulario('jfrj')), 200);

    $r = (new EprocProvider(solver: Mockery::mock(TwoCaptcha::class), capsolver: $capsolver, dns: fn () => []))
        ->consultar('eproc/trf2/primeiro-grau-rj', ['documento' => '00360305000104']);

    expect($r->status)->toBe('retry')
        ->and(collect(Http::recorded())->filter(fn ($par) => $par[0]->method() === 'POST'))->toBeEmpty();
});

it('as três fontes do TRF2 repartem o 1º grau pelo código de origem do número', function () {
    $rj = new \App\Services\Consultas\Fontes\Advocacia\Trf2EprocRjPrimeiroGrauFonte;
    $es = new \App\Services\Consultas\Fontes\Advocacia\Trf2EprocEsPrimeiroGrauFonte;
    $g2 = new \App\Services\Consultas\Fontes\Advocacia\Trf2EprocSegundoGrauFonte;

    expect([$rj->chave(), $es->chave(), $g2->chave()])->toBe(['trf2_eproc_rj_primeiro_grau', 'trf2_eproc_es_primeiro_grau', 'trf2_eproc_segundo_grau'])
        ->and([$rj->slug(), $es->slug(), $g2->slug()])->toBe(['eproc/trf2/primeiro-grau-rj', 'eproc/trf2/primeiro-grau-es', 'eproc/trf2/segundo-grau'])
        ->and($rj->tribunaisAtendidos())->toBe(['4.02'])
        ->and([$rj->grausAtendidos(), $es->grausAtendidos(), $g2->grausAtendidos()])->toBe([[1], [1], [2]])
        // Origem 51xx = JFRJ, 50xx = JFES (DJEN, 753 comunicações: 504/504 e 223/223).
        ->and($rj->reconheceNumero('5087667-95.2022.4.02.5101'))->toBeTrue()
        ->and($es->reconheceNumero('5087667-95.2022.4.02.5101'))->toBeFalse()
        ->and($es->reconheceNumero('5001234-11.2024.4.02.5001'))->toBeTrue()
        ->and($rj->reconheceNumero('5001234-11.2024.4.02.5001'))->toBeFalse()
        ->and($rj->reconheceNumero('5087667-95.2022.4.02.5101', 'esaj'))->toBeFalse()
        ->and($rj->origemPorExtenso())->toContain('2ª Região')
        ->and(config('consultas.providers.eproc.portais.trf2.primeiro-grau-rj.campos_sorteados'))->toBeTrue()
        ->and(config('consultas.providers.eproc.portais.trf2.primeiro-grau-rj.url'))->toBe('https://eproc-consulta.jfrj.jus.br')
        ->and(config('consultas.providers.eproc.portais.trf2.primeiro-grau-es.url'))->toBe('https://eproc-consulta.jfes.jus.br')
        ->and(config('consultas.providers.eproc.portais.trf2.segundo-grau.url'))->toBe('https://eproc-consulta.trf2.jus.br')
        ->and(config('consultas.providers.eproc.portais.trf2.primeiro-grau-rj.habilitado'))->toBeTrue();
});

// Fase 1 paga, 16/11/2026 (~R$ 0,10): número nas três; CNPJ positivo nas três — Caixa na JFRJ (14), Vale na
// JFES (401) e no 2º grau (579). Caixa/INSS/Petrobras deram zero na JFES: ente como entidade, não falha.
it('as três buscam por número e por CNPJ, vão à vitrine e à varredura só para PJ', function () {
    $regra = new \App\Services\Monitoramento\ElegibilidadeVarreduraJudicial;
    $liberadas = (array) config('advocacia.fontes_publicas_liberadas');
    $vitrine = (array) config('advocacia.grupos.processual.fontes');
    $fontes = [
        'trf2_eproc_rj_primeiro_grau' => new \App\Services\Consultas\Fontes\Advocacia\Trf2EprocRjPrimeiroGrauFonte,
        'trf2_eproc_es_primeiro_grau' => new \App\Services\Consultas\Fontes\Advocacia\Trf2EprocEsPrimeiroGrauFonte,
        'trf2_eproc_segundo_grau' => new \App\Services\Consultas\Fontes\Advocacia\Trf2EprocSegundoGrauFonte,
    ];

    foreach ($fontes as $chave => $fonte) {
        expect($liberadas)->toContain($chave)
            ->and($vitrine)->toContain($chave)
            ->and($fonte->aceitaBuscaPorDocumento())->toBeTrue()
            ->and($regra->evidencia($fonte, 'PJ'))->not->toBeNull()
            ->and($regra->evidencia($fonte, 'PF'))->toBeNull()
            ->and(config("advocacia.catalogo_fontes.{$chave}.tipos_pessoa"))->toBe(['PJ']);
    }
    expect(config('advocacia.catalogo_fontes.trf2_eproc_es_primeiro_grau.uf_escopo'))->toBe(['ES'])
        ->and(config('advocacia.catalogo_fontes.trf2_eproc_segundo_grau.uf_escopo'))->toBe(['RJ', 'ES']);
});

<?php

use App\Models\Processo;
use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\FonteRegistry;
use App\Services\Monitoramento\FontesDoProcesso;
use App\Services\Monitoramento\TribunalRouter;
use App\Support\Monitoramento\SistemaProcessual;

// Em arquivo, não por teste: `->uses()` numa chamada de teste não liga o trait no Pest 3, e o
// processo/usuário criados aqui ficavam GRAVADOS no banco de teste. Os testes seguintes da mesma
// rodada achavam esse processo a mais (`Processo::first()`, contagens) e falhavam só no CI.
uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

// O eproc do TJMS abre por flag (`EPROC_TJMS_1G/2G_HABILITADO`), ligada no `.env` de produção: o
// app-test a herdava e o CI não. Os testes de cobertura abaixo contam com os dois graus abertos.
beforeEach(function () {
    config()->set('consultas.providers.eproc.portais.tjms.primeiro-grau.habilitado', true);
    config()->set('consultas.providers.eproc.portais.tjms.segundo-grau.habilitado', true);
    // Os dois graus saem só pela saída residencial, também do `.env` de produção.
    config()->set('rpa.proxy_residencial.ativo', true);
});

/**
 * Sistema do tribunal (PJe, eproc, e-SAJ, Projudi...) por fonte e por processo: a "fonte" que o
 * cliente vê na ficha e no modal de cobertura. Nunca o fornecedor por trás — a gêmea paga do TJSP
 * é e-SAJ para o cliente, como a direta.
 * Spec: docs/produtos/monitoramento-processos/README.md (Sistemas dos tribunais, 25/10/2026)
 */
test('normaliza os rótulos que as origens gravam no processo', function (?string $bruto, ?string $codigo) {
    expect(SistemaProcessual::normalizar($bruto))->toBe($codigo);
})->with([
    ['PJE1G', 'pje'],
    ['PJe', 'pje'],
    ['Processo Eletrônico - E-Proc V2 - SC', 'eproc'],
    ['eproc', 'eproc'],
    ['e-SAJ', 'esaj'],
    ['SAJ', 'esaj'],
    ['projudi', 'projudi'],
    ['DCP', 'dcp'],
    ['Apolo', 'apolo'],
    ['certidao_civel', null],
    ['', null],
    [null, null],
]);

test('fonte vira o sistema do tribunal, inclusive a revendida', function (string $chave, ?string $codigo) {
    $fonte = app(FonteRegistry::class)->get($chave);

    expect($fonte)->not->toBeNull()
        ->and(SistemaProcessual::daFonte($fonte))->toBe($codigo);
})->with([
    ['tjsp_esaj_primeiro_grau', 'esaj'],
    ['tjsp_primeiro_grau', 'esaj'],
    ['trt_processos', 'pje'],
    ['trt2_pje_consulta_api_primeiro_grau', 'pje'],
    ['tjdft_pje_primeiro_grau', 'pje'],
    ['trf1_pje_primeiro_grau', 'pje'],
    ['trf1_pje_segundo_grau', 'pje'],
    ['trf4_processos_primeiro_grau', 'eproc'],
    ['tjsp_eproc_distribuicao', 'eproc'],
    ['tjms_eproc_primeiro_grau', 'eproc'],
    ['tjgo_projudi_processos', 'projudi'],
    ['tjba_projudi_primeiro_grau', 'projudi'],
    ['tjrj_dcp_processos', 'dcp'],
    ['tjmt_processos', 'pje'],
    ['tjba_carteira_cnpj', null],
]);

test('TJMT declara os três sistemas que a consulta unificada lê', function () {
    expect(SistemaProcessual::sistemasDaFonte(app(FonteRegistry::class)->get('tjmt_processos')))
        ->toBe(['pje', 'apolo', 'projudi']);
});

test('toda fonte processual com movimentações nasce com sistema conhecido', function () {
    $sem = [];
    foreach (app(FonteRegistry::class)->todas() as $fonte) {
        if (! $fonte instanceof FonteProcessual
            || $fonte instanceof \App\Services\Consultas\Contracts\FonteSemMovimentacoes
            // A consulta unificada do TJPA não é um sistema processual: junta PJe e Libra numa API só.
            || in_array($fonte->chave(), ['tjrj_processos', 'tjpr_scmpp_primeiro_grau', 'tjpr_scmpp_segundo_grau', 'tjpa_processos_primeiro_grau'], true)) {
            continue;
        }
        if (SistemaProcessual::daFonte($fonte) === null) {
            $sem[] = $fonte->chave();
        }
    }

    expect($sem)->toBe([]);
});

test('ficha do sistema traz rótulo e logo local; sem logo, só o rótulo', function () {
    expect(SistemaProcessual::info('pje'))->toMatchArray(['codigo' => 'pje', 'rotulo' => 'PJe', 'logo' => 'images/orgaos/sistemas/pje.png'])
        ->and(SistemaProcessual::info('esaj')['rotulo'])->toBe('e-SAJ')
        ->and(SistemaProcessual::info('dcp'))->toMatchArray(['rotulo' => 'DCP', 'logo' => null])
        ->and(SistemaProcessual::info('xyz'))->toBeNull()
        ->and(SistemaProcessual::info(null))->toBeNull();

    foreach (['pje', 'eproc', 'esaj', 'projudi'] as $codigo) {
        expect(file_exists(public_path(SistemaProcessual::info($codigo)['logo'])))->toBeTrue("logo de {$codigo}");
    }
});

test('processo: migração vence, depois o que a origem gravou, depois a fonte', function () {
    $base = ['numero_cnj' => '00000011120248110001', 'fonte_chave' => 'tjmt_processos'];

    expect(SistemaProcessual::doProcesso(new Processo($base)))->toBe('pje')
        ->and(SistemaProcessual::doProcesso(new Processo($base + ['extras' => ['sistema_origem' => 'Projudi']])))->toBe('projudi')
        ->and(SistemaProcessual::doProcesso(new Processo($base + ['extras' => ['sistema_origem' => 'Projudi', 'migrado_para' => 'eproc']])))->toBe('eproc')
        ->and(SistemaProcessual::doProcesso(new Processo(['numero_cnj' => '1', 'fonte_chave' => 'inexistente'])))->toBeNull();
});

test('cobertura por tribunal agrupa os sistemas e seus graus', function () {
    config()->set('advocacia.fontes_publicas_liberadas', [
        'tjms_esaj_primeiro_grau', 'tjms_esaj_segundo_grau', 'tjms_eproc_primeiro_grau',
    ]);

    $tjms = collect(app(TribunalRouter::class)->coberturaDetalhada())->firstWhere('segmento', '8.12');

    expect($tjms['graus'])->toBe([1, 2])
        ->and($tjms['sistemas'])->toBe([
            ['codigo' => 'esaj', 'graus' => [1, 2]],
            ['codigo' => 'eproc', 'graus' => [1]],
        ]);
});

test('fontes do processo: principal, outro grau e o outro sistema do tribunal', function () {
    config()->set('advocacia.fontes_publicas_liberadas', [
        'tjms_esaj_primeiro_grau', 'tjms_esaj_segundo_grau', 'tjms_eproc_primeiro_grau', 'tjms_eproc_segundo_grau',
    ]);
    $p = new Processo(['numero_cnj' => '08000011120248120001', 'grau' => 1, 'fonte_chave' => 'tjms_esaj_primeiro_grau']);
    $p->monitorado = true;

    $fontes = app(FontesDoProcesso::class)->para($p);

    expect($fontes['principal'])->toBe(['codigo' => 'esaj', 'graus' => [1], 'outro_grau' => true])
        ->and($fontes['alternativos'])->toBe(['eproc']);
});

test('processo sem fonte conhecida não inventa sistema', function () {
    $fontes = app(FontesDoProcesso::class)->para(new Processo(['numero_cnj' => '123', 'fonte_chave' => null]));

    expect($fontes)->toBe(['principal' => null, 'alternativos' => []]);
});

test('modal de cobertura agrupa por justiça e mostra o sistema de cada tribunal', function () {
    \Illuminate\Support\Facades\Http::preventStrayRequests();
    config()->set('advocacia.fontes_publicas_liberadas', [
        'tjms_esaj_primeiro_grau', 'tjms_esaj_segundo_grau', 'tjms_eproc_primeiro_grau', 'tjms_eproc_segundo_grau',
    ]);

    $html = $this->actingAs(\App\Models\User::factory()->create())->get('/app/processos')->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
    $xpath = new DOMXPath($dom);
    $modal = $xpath->query('//*[@id="modal-cobertura-processos"]')->item(0);
    $tjms = $xpath->query('.//li[@data-sistemas]', $modal)->item(0);

    expect($modal->textContent)->toContain('Justiça Estadual', 'Sistema e instâncias')
        ->and($tjms->getAttribute('data-sistemas'))->toBe('eproc esaj')
        ->and($tjms->textContent)->toContain('TJMS', 'eproc', 'e-SAJ', '1ª e 2ª instância')
        // Filtro por sistema só aparece com mais de um sistema na lista.
        ->and($xpath->query('.//button[@data-filtro-sistema="esaj"]', $modal)->length)->toBe(1)
        // Fornecedor nunca aparece como fonte.
        ->and(strtolower($modal->textContent))->not->toContain('infosimples');
    \Illuminate\Support\Facades\Http::assertNothingSent();
});

test('ficha do processo monitorado diz o sistema consultado e o alternativo', function () {
    \Illuminate\Support\Facades\Http::preventStrayRequests();
    config()->set('advocacia.fontes_publicas_liberadas', [
        'tjms_esaj_primeiro_grau', 'tjms_esaj_segundo_grau', 'tjms_eproc_primeiro_grau', 'tjms_eproc_segundo_grau',
    ]);
    $user = \App\Models\User::factory()->create();
    $numero = '08000011120248120001';
    $processo = Processo::create([
        'user_id' => $user->id, 'numero_cnj' => $numero, 'numero_formatado' => Processo::formatarNumero($numero),
        'tribunal' => '8.12', 'grau' => 1, 'fonte_chave' => 'tjms_esaj_primeiro_grau',
    ]);
    $processo->forceFill(['monitorado' => true, 'frequencia_dias' => 1])->saveQuietly();

    $html = $this->actingAs($user)->get('/app/processos/'.$processo->id)->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
    $bloco = (new DOMXPath($dom))->query('//*[@data-processo-fontes]')->item(0);

    expect($bloco)->not->toBeNull()
        ->and($bloco->textContent)->toContain('Fonte oficial consultada', 'e-SAJ', '1º grau', '2º grau no e-SAJ', 'procuramos também em', 'eproc');
    \Illuminate\Support\Facades\Http::assertNothingSent();
});

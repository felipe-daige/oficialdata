<?php

use App\Support\Landing\VerticaisSolucoes;
use App\Support\Marca;

use function Pest\Laravel\get;

it('redireciona o antigo hub para a página inicial', function () {
    get('/solucoes')->assertStatus(301)->assertRedirect('/inicio');
});

it('responde 404 em vertical fora do catálogo', function () {
    get('/solucoes/dentistas')->assertNotFound();
});

it('publica canonical e breadcrumb próprios em cada vertical', function () {
    foreach (VerticaisSolucoes::all() as $vertical) {
        get('/solucoes/'.$vertical['slug'])
            ->assertOk()
            ->assertSee(Marca::url().'/solucoes/'.$vertical['slug'], false)
            ->assertSee($vertical['seo_title'], false);
    }
});

it('mantém os capítulos fiscais na página de contadores', function () {
    get('/solucoes/contadores')
        ->assertOk()
        ->assertSee('Do arquivo bruto à', false)
        ->assertSee('EFD ICMS/IPI e PIS/COFINS')
        ->assertSee('XML de NF-e em massa')
        ->assertSee('Resumo Fiscal por competência')
        ->assertSee('Quatro camadas para decidir')
        ->assertSee('Score de Risco')
        ->assertSee('Clearance de documentos')
        ->assertSee('Preparado para migrar sem perder o fio do crédito.', false)
        ->assertSee('crédito potencial, crédito aproveitável e valor estimado em risco', false)
        ->assertSee('não reduzem o valor estimado em R$ sem evidência oficial de recolhimento', false)
        ->assertSee('não apuração oficial nem garantia de aproveitamento', false);
});

it('liga o CTA de cada vertical à persona correspondente do cadastro', function () {
    foreach (VerticaisSolucoes::all() as $vertical) {
        get('/solucoes/'.$vertical['slug'])
            ->assertOk()
            ->assertSee('persona='.$vertical['persona'], false);
    }
});

/**
 * Prime o cache de `ResumoFontesPublicas` e devolve o MESMO snapshot que a página vai renderizar.
 *
 * Sem isso o teste comparava a página (que lê o array cacheado) com uma leitura nova do
 * `CatalogoFontesAvulsas` — e as duas podem discordar dentro da mesma execução, porque a
 * disponibilidade depende do breaker, que vive fora do processo. O teste ficava vermelho por
 * corrida, não por regressão.
 */
function snapshotFontes(): array
{
    cache()->forget('landing_resumo_fontes_v3');

    return App\Support\Landing\ResumoFontesPublicas::porGrupo();
}

it('publica o catálogo de fontes inteiro na página de contadores', function () {
    $grupos = snapshotFontes();
    $vendaveis = collect($grupos)->flatMap(fn (array $g) => $g['nomes']);

    expect($vendaveis)->not->toBeEmpty();

    // Advocacia e imobiliárias viraram páginas por público em 09/12/2026 (LandingPaginasPublicoTest);
    // a vertical que sobrou segue com o catálogo inteiro.
    foreach (['/solucoes/contadores'] as $url) {
        $response = get($url)->assertOk();

        // Filtrar por vertical esconderia o tamanho do catálogo, que é justamente o argumento.
        foreach ($vendaveis as $nome) {
            $response->assertSee($nome, false);
        }
    }
});

it('só entrega para a landing as fontes vendáveis agora', function () {
    // Invariante da FONTE de dados, não da página: o partial itera exatamente o que este método
    // devolve. Testar via HTML só reintroduziria a corrida com o cache — a página lê o array
    // cacheado e uma releitura fresca do catálogo pode discordar dentro da mesma execução.
    $grupos = snapshotFontes();

    $publicados = collect($grupos)->flatMap(fn (array $g) => $g['nomes']);
    $estados = collect(app(App\Services\Advocacia\CatalogoFontesAvulsas::class)->grupos())
        ->flatMap(fn (array $g) => $g['fontes'])
        ->mapWithKeys(fn (array $f) => [$f['nome'] => $f['estado']]);

    expect($publicados)->not->toBeEmpty();

    foreach ($publicados as $nome) {
        expect($estados[$nome] ?? 'disponivel')->toBe('disponivel', "fonte publicada sem estar vendável: $nome");
    }

    foreach ($grupos as $chave => $grupo) {
        expect($grupo['disponiveis'])->toBeLessThanOrEqual($grupo['total'], "contagem incoerente no grupo $chave");
    }
});

it('declara na página quantas fontes ainda estão em integração', function () {
    $grupos = snapshotFontes();
    $totalCatalogo = array_sum(array_column($grupos, 'total'));
    $totalDisponivel = array_sum(array_column($grupos, 'disponiveis'));
    $emIntegracao = array_sum(array_column($grupos, 'total')) - array_sum(array_column($grupos, 'disponiveis'));

    expect(App\Support\Landing\ResumoFontesPublicas::totalCatalogo())->toBe($totalCatalogo);

    $response = get('/solucoes/contadores')
        ->assertOk()
        ->assertSee($totalCatalogo.' fontes mapeadas no catálogo', false)
        ->assertSee((string) $totalDisponivel, false);

    // O total do catálogo continua sendo dito — o que some da lista é a promessa, não o número.
    if ($emIntegracao > 0) {
        $response->assertSee('fontes já estão mapeadas e entram conforme a origem oficial libera', false);
    }
});

it('marca as fontes que exigem finalidade declarada', function () {
    $sensiveis = collect(snapshotFontes())
        ->flatMap(fn (array $g) => $g['fontes'])
        ->where('sensivel', true);

    $response = get('/solucoes/contadores')
        ->assertOk()
        // A nota de rodapé explica o selo e não depende de haver fonte sensível vendável agora.
        ->assertSee('trata dado pessoal e exige declaração de propósito antes da consulta', false);

    if ($sensiveis->isNotEmpty()) {
        $response->assertSee('Exige finalidade declarada (LGPD)', false)
            ->assertSee($sensiveis->first()['nome'], false);
    }
});

it('abre o catálogo pelos grupos em destaque, sem quebrar a ordem', function () {
    // Não dá para fixar o RÓTULO do primeiro grupo: quais fontes estão vendáveis muda por
    // ambiente (env de fontes liberadas, breaker, `fonte_precos`), e um grupo sem nenhuma
    // disponível não é renderizado. O invariante que interessa é a ORDEM: nenhum grupo comum
    // pode aparecer antes de um grupo em destaque.
    foreach (['/solucoes/contadores'] as $url) {
        preg_match_all('/<div class="sol-fontes-row ([^"]*)"/', get($url)->assertOk()->getContent(), $m);

        expect($m[1])->not->toBeEmpty("nenhum grupo de fontes renderizado em $url");

        $emDestaque = array_map(fn (string $classes) => str_contains($classes, 'sol-fontes-row--destaque'), $m[1]);
        $primeiroComum = array_search(false, $emDestaque, true);

        if ($primeiroComum !== false) {
            expect(array_slice($emDestaque, $primeiroComum))->each->toBeFalse();
        }
    }
});

it('anuncia as páginas por vertical no sitemap', function () {
    cache()->forget('sitemap_xml_conteudos_v4');

    $response = get('/sitemap.xml')->assertOk();

    foreach (VerticaisSolucoes::SLUGS as $slug) {
        $response->assertSee(Marca::url().'/solucoes/'.$slug, false);
    }
});

it('leva a persona escolhida na landing para o formulário de cadastro', function () {
    get('/cadastro?persona=imobiliaria')
        ->assertOk()
        ->assertSee('value="imobiliaria" checked', false);

    // O cadastro atual pede uma escolha explícita; uma query inválida não pré-seleciona perfil.
    $response = get('/cadastro?persona=hacker')->assertOk();
    foreach (app(\App\Services\Cadastro\CadastroOpcoesService::class)->slugsDePersona() as $persona) {
        $response->assertDontSee('value="'.$persona.'" checked', false);
    }
});

<?php

use App\Services\Api\CatalogoApisProprias;
use App\Support\Api\CategoriaApi;
use App\Support\IconeCategoria;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Documentação da API por categoria (23/11/2026): as categorias são as MESMAS da tela de
 * consultas (`advocacia.grupos`). Uma taxonomia própria da API faria a mesma fonte aparecer com
 * dois nomes em duas telas.
 */
it('toda API pública cai num grupo de consultas', function () {
    $grupos = array_keys((array) config('advocacia.grupos'));

    foreach (app(CatalogoApisProprias::class)->publicas() as $slug => $spec) {
        expect(CategoriaApi::chaveGrupoDe($spec))->toBeIn($grupos, $slug);
    }
});

it('caminho direto e busca nacional caem no grupo da fonte base', function () {
    $publicas = app(CatalogoApisProprias::class)->publicas();

    expect(CategoriaApi::chaveGrupoDe($publicas['certidao-trf3-civel']))->toBe('judicial')
        ->and(CategoriaApi::chaveGrupoDe($publicas['cnd-municipal-direta']))->toBe('fiscal')
        ->and(CategoriaApi::chaveGrupoDe($publicas['certidao-tjsp-falencias']))->toBe('judicial')
        ->and(CategoriaApi::chaveGrupoDe($publicas['busca-processual-nacional']))->toBe('processual');
});

it('registro de imóveis abre, na ordem de uso', function () {
    $secoes = CategoriaApi::secoes(app(CatalogoApisProprias::class)->publicas());
    $primeira = $secoes[array_key_first($secoes)];

    expect(array_key_first($secoes))->toBe('imoveis_registro')
        ->and($primeira['destaque'])->toBeTrue()
        ->and($primeira['label'])->toBe('Registro de imóveis')
        // A seção ABRE pela cadeia do cartório; depois vêm as outras perguntas sobre o imóvel
        // (cadeia dominial, certidão de IPTU por cidade).
        ->and(array_slice(array_keys($primeira['specs']), 0, 3))->toBe(['pesquisa-previa-bens', 'visualizacao-matricula', 'certidao-inteiro-teor']);
});

it('dentro da seção, abertas antes das fechadas, cada bloco de A a Z', function () {
    foreach (CategoriaApi::secoes(app(CatalogoApisProprias::class)->publicas()) as $chave => $secao) {
        if ($chave === 'imoveis_registro') {
            continue;
        }
        $abertas = array_values(array_filter($secao['specs'], fn ($s) => $s->integravel()));
        $fechadas = array_values(array_filter($secao['specs'], fn ($s) => ! $s->integravel()));

        expect(array_values($secao['specs']))->toBe([...$abertas, ...$fechadas], $chave);
        foreach ([$abertas, $fechadas] as $bloco) {
            $nomes = array_map(fn ($s) => $s->nome(), $bloco);
            $ordenados = $nomes;
            usort($ordenados, 'strcasecmp');
            expect($nomes)->toBe($ordenados, $chave);
        }
    }
});

it('chave sem grupo vai para Outras, no fim', function () {
    config(['advocacia.grupos.judicial.fontes' => []]);

    $secoes = CategoriaApi::secoes(app(CatalogoApisProprias::class)->publicas());

    expect(array_key_last($secoes))->toBe('outras')
        ->and($secoes['outras']['label'])->toBe('Outras')
        ->and($secoes['outras']['specs'])->not->toBeEmpty();
});

it('o ícone de consultas não mudou com a extração', function () {
    expect(IconeCategoria::de('judicial'))->toBe('M12 4v16M6 7h12M6 7 3 13h6L6 7Zm12 0-3 6h6l-3-6ZM8.5 20h7')
        ->and(IconeCategoria::de(''))->toStartWith('M3.5 4.5h7v7h-7v-7Z')
        ->and(IconeCategoria::de('xyz'))->toStartWith('M20.5 12.5');
});

it('a doc pública abre por registro de imóveis e lista uma seção por categoria', function () {
    $html = $this->get('https://api.oficialdata.com.br/docs')->assertOk()->getContent();
    preg_match_all('/data-api-secao="([^"]+)"/', $html, $m);

    expect($m[1][0] ?? null)->toBe('imoveis_registro')
        ->and($m[1])->toContain('judicial')->toContain('processual')
        ->and($html)->toContain('data-api-categoria="judicial"')
        ->toContain('data-api-categoria="processual"')
        ->toContain('Registro de imóveis de ponta a ponta')
        ->toContain('Encontre os imóveis de uma pessoa')->toContain('data-api-subgrupo')
        ->not->toContain('Contrato publicado, porta fechada')
        ->not->toContain('>Destaques');
});

it('API fechada leva o selo de em desenvolvimento', function () {
    $fechada = collect(app(CatalogoApisProprias::class)->publicas())->first(fn ($s) => ! $s->integravel());
    if ($fechada === null) {
        $this->markTestSkipped('nenhuma API pública fechada hoje');
    }

    $html = $this->get('https://api.oficialdata.com.br/docs')->assertOk()->getContent();

    expect($html)->toContain('api-ref-selo-dev')->toContain('Em desenvolvimento');
});

it('o portal logado mostra as mesmas seções', function () {
    $dono = \App\Models\User::factory()->create(['terms_version' => config('legal.terms_version'),
        'privacy_version' => config('legal.privacy_version')]);
    app(\App\Services\Accounts\AccountService::class)->ensureForOwner($dono);
    liberarApiTeste($dono);

    $this->actingAs($dono->fresh())
        ->get('https://api.oficialdata.com.br/documentacao')->assertOk()
        ->assertSee('data-api-secao="imoveis_registro"', false)
        ->assertSee('data-api-categoria="judicial"', false);
});

it('o destaque da documentação tem só RI Digital, um card de IPTU e a busca nacional, no caminho de uso', function () {
    $secoes = CategoriaApi::secoes(app(CatalogoApisProprias::class)->publicas(), vitrine: true);
    $destaque = $secoes['imoveis_registro'];
    $slugs = array_keys($destaque['specs']);
    $sub = $destaque['subgrupos'];

    // Subgrupos (Felipe, 09/12/2026): encontrar, ler e certificar, acompanhar e registrar, depois IPTU e processos e as demais
    // certidões. Até 08/12 IPTU e busca nacional abriam o destaque (decisão de 02/12/2026).
    expect($destaque['label'])->toBe('Em destaque')
        ->and(array_keys($sub))->toBe(['Encontre os imóveis de uma pessoa', 'Leia e certifique a matrícula', 'Acompanhe e registre',
            'IPTU e processos', CategoriaApi::SUBGRUPO_RESTO])
        ->and(array_keys($sub['Encontre os imóveis de uma pessoa']))->toBe(['pesquisa-previa-bens', 'pesquisa-previa-nacional', 'pesquisa-qualificada'])
        ->and(array_keys($sub['Leia e certifique a matrícula']))->toBe(['visualizacao-matricula', 'certidao-inteiro-teor', 'certidao-cadeia-dominial'])
        ->and(array_keys($sub['Acompanhe e registre']))->toBe(['monitor-registral', 'protocolo-eletronico'])
        ->and(array_keys($sub['IPTU e processos']))->toBe(['certidao-iptu', 'busca-processual-nacional'])
        // A lista plana é a soma dos subgrupos, na mesma ordem.
        ->and($slugs)->toBe(array_merge(...array_map('array_keys', array_values($sub))))
        ->and(array_values(array_filter($slugs, fn ($s) => str_starts_with($s, 'certidao-iptu'))))->toBe(['certidao-iptu']);
    // As demais certidões: abertas antes das fechadas, a CNIB (em breve) por último.
    $resto = $sub[CategoriaApi::SUBGRUPO_RESTO];
    expect(array_keys($resto))->toContain('certidao-onus-reais')
        ->and(array_key_last($resto))->toBe('indisponibilidade-de-bens');

    foreach ($destaque['specs'] as $slug => $spec) {
        if (in_array($slug, ['certidao-iptu', 'busca-processual-nacional'], true)) {
            continue;
        }
        expect(config('orgaos.por_fonte.'.$spec->chaveFonte()))->toBe('onr', $slug);
    }

    // O AVCB do imóvel está no grupo de imóveis da tela, mas o destaque é curadoria (RI Digital,
    // IPTU e busca): na documentação ele fica em licenças, ao lado do AVCB por CNPJ (07/12/2026).
    expect($slugs)->not->toContain('avcb-imovel-sp')
        ->and(array_keys($secoes['societaria_licencas']['specs'] ?? []))->toContain('avcb-imovel-sp');

    // Saíram do destaque, não da documentação: as cidades estão em outra seção, e a busca não se repete.
    expect(array_keys($secoes['fiscal']['specs']))->toContain('certidao-iptu-belo-horizonte')
        ->and(array_keys($secoes['processual']['specs']))->not->toContain('busca-processual-nacional');
});

it('fora da página de documentação a classificação não muda', function () {
    $secoes = CategoriaApi::secoes(app(CatalogoApisProprias::class)->publicas());

    expect($secoes['imoveis_registro']['label'])->toBe('Registro de imóveis')
        ->and(array_keys($secoes['imoveis_registro']['specs']))->toContain('certidao-iptu')->toContain('certidao-iptu-belo-horizonte')
        ->and(array_keys($secoes['processual']['specs']))->toContain('busca-processual-nacional');
});

it('busca processual nacional leva o selo Beta no card, sem abrir a porta (Felipe, 02/12/2026)', function () {
    $spec = app(CatalogoApisProprias::class)->porSlug('busca-processual-nacional');
    $html = $this->get('https://api.oficialdata.com.br/docs')->assertOk()->getContent();
    preg_match('~<a href="[^"]*/busca-processual-nacional"[^>]*data-api-card.*?</a>~s', $html, $card);

    expect($card)->not->toBeEmpty()
        ->and($card[0])->toContain('api-ref-beta')->not->toContain('api-ref-selo-dev')
        // Só o desenho: a spec segue fechada e o filtro segue contando como em desenvolvimento.
        ->and($card[0])->toContain('data-api-estado="'.($spec->integravel() ? 'disponivel' : 'prevista').'"')
        // Com o preço dela, sem o rótulo "previsto" (o card se apresenta como Beta).
        // Preço fixo desde 07/12/2026 (fora das faixas de volume): sai o segundo degrau de assinante.
        ->and(str_replace("\u{00A0}", ' ', $card[0]))->toContain('R$ 3,90')->not->toContain('R$ 2,90')
        ->not->toContain('Preço a definir')->not->toContain('Preço previsto');
});

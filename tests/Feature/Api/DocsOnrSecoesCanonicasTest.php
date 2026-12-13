<?php

use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\EspecificacaoCertidaoRiTipo;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * As três APIs do registro de imóveis publicam a MESMA documentação em estrutura (Felipe,
 * 13/11/2026). Desde 21/11/2026 a estrutura é a canônica de toda API (`DocsSecoesCanonicasTest`);
 * aqui fica o que é próprio das três: a lista de preço Por UF e os exemplos no próprio endpoint.
 */
$slugsOnr = ['pesquisa-previa-bens', 'visualizacao-matricula', 'certidao-inteiro-teor'];

it('as três APIs do registro de imóveis têm as mesmas seções e a lista de preço por UF', function () use ($slugsOnr) {
    $secoes = [];
    foreach ($slugsOnr as $slug) {
        $html = $this->get('https://api.oficialdata.com.br/docs/'.$slug)->assertOk()->getContent();
        preg_match_all('/<h[23][^>]*>([^<]+)/', $html, $m);
        $secoes[$slug] = array_map('trim', $m[1]);

        expect($html)->toContain('id="por-uf"')->toContain('data-preco-uf="SP"');
    }

    expect($secoes['visualizacao-matricula'])->toBe($secoes['pesquisa-previa-bens']);
    expect($secoes['certidao-inteiro-teor'])->toBe($secoes['pesquisa-previa-bens']);
});

it('a referência por UF da matrícula e do inteiro teor parte do mesmo piso que o card anuncia', function () {
    foreach (['visualizacao-matricula', 'certidao-inteiro-teor'] as $slug) {
        $spec = app(CatalogoApisProprias::class)->porSlug($slug);
        $porUf = array_filter($spec->precosReferenciaPorUf(), fn ($p) => $p !== null);

        expect(count($porUf))->toBeGreaterThan(1);
        expect(min($porUf))->toEqualWithDelta($spec->precos()['BR'], 0.005);
    }
});

it('os exemplos de cada API orçam e pedem no próprio endpoint', function () use ($slugsOnr) {
    foreach ($slugsOnr as $slug) {
        $html = $this->get('https://api.oficialdata.com.br/docs/'.$slug)->assertOk()->getContent();

        expect($html)
            ->toContain('curl -X POST https://api.oficialdata.com.br/v1/orcamento/'.$slug)
            ->toContain('curl -X POST https://api.oficialdata.com.br/v1/consultas/'.$slug);
    }
});

it('o aviso "Antes de integrar" usa as linhas de Detalhes: título numa coluna, parágrafos na outra', function () use ($slugsOnr) {
    foreach ($slugsOnr as $slug) {
        $html = $this->get('https://api.oficialdata.com.br/docs/'.$slug)->assertOk()->getContent();

        expect(preg_match('#<div class="epd-aviso".*?</ul>\s*</div>#s', $html, $m))->toBe(1);
        $aviso = $m[0];

        // Em parágrafo corrido, com o título em <strong> na frente, o aviso terminava no meio de
        // uma coluna da página (26/11/2026). Agora cada nota é uma linha da mesma grade.
        expect($aviso)->toContain('<ul class="epd-linhas">')->not->toMatch('#<p><strong>#');
        expect(substr_count($aviso, 'class="epd-linha"'))
            ->toBeGreaterThan(0)
            ->toBe(substr_count($aviso, 'class="epd-titulo"'));
    }
});

it('publica o regime de prazo nas páginas do ONR e nas operações do OpenAPI', function () {
    foreach (['previa_nacional', 'qualificada', 'certidoes_tipo', 'monitor', 'eprotocolo'] as $produto) {
        config([
            "consultas.registradores.{$produto}.habilitado" => true,
            "consultas.registradores.{$produto}.somente_admin" => false,
        ]);
    }
    config(['consultas.registradores.certidoes_tipo.fechadas' => [], 'consultas.registradores.cadeia_dominial.habilitado' => true]);

    $prazos = [
        'pesquisa-previa-bens' => 'pode responder no fim de semana',
        'pesquisa-previa-nacional' => 'Cada estado pode concluir em um momento diferente',
        'visualizacao-matricula' => 'A imagem pode ser entregue no fim de semana',
        'certidao-inteiro-teor' => 'dias ou horas úteis da serventia',
        'pesquisa-qualificada' => 'Fins de semana e feriados sem expediente ficam fora da contagem',
        'certidao-cadeia-dominial' => 'dias úteis a partir do pagamento ao cartório',
        'monitor-registral' => '30 dias corridos',
        'protocolo-eletronico' => 'prazos úteis da serventia',
    ] + array_fill_keys(array_keys(EspecificacaoCertidaoRiTipo::TIPOS), 'dias ou horas úteis da serventia');

    $paths = $this->getJson('https://api.oficialdata.com.br/openapi.json')->assertOk()->json('paths');

    foreach ($prazos as $slug => $prazo) {
        $this->get('https://api.oficialdata.com.br/docs/'.$slug)->assertOk()->assertSeeText($prazo);
        expect($paths['/v1/consultas/'.$slug]['post']['description'])->toContain($prazo);
    }
});

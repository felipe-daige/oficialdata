<?php

use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Support\Landing\FerramentasPublicas;
use App\Support\Landing\ImoveisPublicos;
use App\Support\Landing\ResumoFontesPublicas;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\get;

uses(RefreshDatabase::class);

/**
 * Vitrine pública do registro de imóveis (04/12/2026): a página /solucoes/imoveis mostra tudo o que se vende do
 * cartório, e o catálogo público diz "Em breve" só do que ainda não se compra. Produto da TELA PRÓPRIA aberto a
 * todos aparece aberto também para o visitante sem conta.
 */
beforeEach(function () {
    config([
        'consultas.registradores.monitor.habilitado' => true,
        'consultas.registradores.monitor.somente_admin' => false,
        'consultas.registradores.eprotocolo.habilitado' => false,
        'consultas.registradores.previa_nacional.habilitado' => true,
        'consultas.registradores.previa_nacional.somente_admin' => true,
    ]);
});

function imvCard(string $chave, ?int $userId = null): ?array
{
    return collect(app(CatalogoFontesAvulsas::class)->grupos(null, $userId))
        ->flatMap(fn ($g) => $g['fontes'])->keyBy('chave')[$chave] ?? null;
}

function imvPublico(string $chave): ?array
{
    return collect(ResumoFontesPublicas::catalogoPublico())->keyBy('chave')[$chave] ?? null;
}

it('monitor, e-Protocolo e pesquisa nacional abertos levam o card à tela própria; fechados ficam em breve', function () {
    $u = User::factory()->create();

    $monitor = imvCard('registradores_monitor_registral', $u->id);
    expect($monitor['estado'])->toBe('orcamento')
        ->and($monitor['orcamento_url'])->toBe(route('app.consulta.monitor-registral'))
        ->and($monitor['selecionavel'])->toBeFalse();

    expect(imvCard('registradores_eprotocolo', $u->id)['estado'])->toBe('em_breve')
        ->and(imvCard('registradores_eprotocolo', $u->id)['orcamento_url'])->toBeNull();

    // Só de admin: o cliente comum vê em breve, o admin vê a tela.
    expect(imvCard('pesquisa_previa_nacional', $u->id)['estado'])->toBe('em_breve');
    $admin = User::factory()->create(['is_admin' => true]);
    expect(imvCard('pesquisa_previa_nacional', $admin->id)['orcamento_url'])->toBe(route('app.consulta.pesquisa-nacional'));

    config(['consultas.registradores.eprotocolo.habilitado' => true, 'consultas.registradores.eprotocolo.somente_admin' => false]);
    expect(imvCard('registradores_eprotocolo', $u->id)['orcamento_url'])->toBe(route('app.consulta.eprotocolo'));
});

it('na vitrine sem conta, o produto aberto a todos não aparece como em breve', function () {
    config([
        'consultas.registradores.certidoes_tipo.habilitado' => true,
        'consultas.registradores.certidoes_tipo.somente_admin' => false,
        'consultas.registradores.qualificada.habilitado' => true,
        'consultas.registradores.qualificada.somente_admin' => false,
    ]);

    expect(imvPublico('registradores_monitor_registral')['em_breve'])->toBeFalse()
        ->and(imvPublico('registradores_certidao_onus')['em_breve'])->toBeFalse()
        ->and(imvPublico('registradores_pesquisa_qualificada')['em_breve'])->toBeFalse()
        // Fechado, ou aberto só ao admin, segue em breve para o público.
        ->and(imvPublico('registradores_eprotocolo')['em_breve'])->toBeTrue()
        ->and(imvPublico('pesquisa_previa_nacional')['em_breve'])->toBeTrue()
        // Sem integração escrita: em breve.
        ->and(imvPublico('cnib_indisponibilidade')['em_breve'])->toBeTrue();
});

it('o cartão do catálogo público mostra o selo em breve só no que ainda não se compra', function () {
    $html = view('landing_page.partials.catalogo-card', ['fonte' => imvPublico('registradores_eprotocolo')])->render();
    expect($html)->toContain('Em breve');

    $html = view('landing_page.partials.catalogo-card', ['fonte' => imvPublico('registradores_monitor_registral')])->render();
    expect($html)->not->toContain('Em breve');
});

it('a página pública de imóveis e cartório lista o que vendemos, por necessidade, com o preço', function () {
    expect(FerramentasPublicas::SLUGS)->toContain('imoveis');

    $res = get('/solucoes/imoveis')->assertOk()
        ->assertSee('Imóveis e cartório')
        ->assertSee('Descobrir os imóveis')
        ->assertSee('Ler a matrícula')
        ->assertSee('Certidões do cartório')
        ->assertSee('Vigiar a matrícula')
        ->assertSee('Registrar um título')
        ->assertSee('Monitor registral da matrícula')
        ->assertSee('Protocolo eletrônico de títulos')
        ->assertSee('Certidão de inteiro teor da matrícula')
        ->assertSee('Pesquisa de matrículas por CPF/CNPJ', false)
        ->assertSee('você vê o total antes de pagar', false);

    // Cada produto leva ao cadastro já com a fonte escolhida.
    $res->assertSee(route('signup').'?origem=imoveis&fonte=registradores_monitor_registral', false);
    // Sem travessão em texto lido pelo cliente (comentário de script não é texto lido).
    expect(strip_tags(preg_replace('~<(script|style)\b[\s\S]*?</\1>~', '', $res->getContent())))->not->toContain('—');
});

it('cada seção traz só produtos que existem no catálogo público, sem repetir', function () {
    $secoes = ImoveisPublicos::secoes();
    $chaves = collect($secoes)->flatMap(fn ($s) => array_column($s['itens'], 'chave'));

    expect(array_column($secoes, 'ancora'))->toBe(['descobrir', 'matricula', 'certidoes', 'vigiar', 'registrar', 'prefeitura-rural'])
        ->and($chaves->duplicates()->all())->toBe([])
        ->and($chaves->all())->toContain('registradores_eprotocolo', 'registradores_monitor_registral', 'pesquisa_previa_nacional', 'registradores_certidao_usucapiao');

    // Chave que não está no catálogo público não vira card vazio.
    $publicas = array_column(ResumoFontesPublicas::catalogoPublico(), 'chave');
    expect(array_diff($chaves->all(), $publicas))->toBe([]);
});

it('o card de imóveis da home e a página de imobiliárias levam à página de imóveis e cartório', function () {
    $url = route('solucoes.ferramenta', ['ferramenta' => 'imoveis']);
    get('/')->assertOk()->assertSee('href="'.$url.'"', false);
    get('/solucoes/imobiliarias')->assertOk()->assertSee('href="'.$url.'"', false);
});

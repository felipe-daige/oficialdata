<?php

use App\Services\PricingCatalogService;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\get;

uses(RefreshDatabase::class);

it('apresenta o trial real separado da recarga paga', function () {
    get('/precos')
        ->assertOk()
        ->assertSee('Comece com', false)
        ->assertSee("R$\u{A0}20,00 grátis")
        ->assertSee('Recarga mínima de R$&nbsp;100', false)
        ->assertDontSee('R$&nbsp;100 para ativar o primeiro saldo', false);
});

it('apresenta planos, kits de consulta e clearance com os catálogos atuais', function () {
    // A escada por CNPJ deixou de ser seção própria em 2026-08-19: Validação/Licitação/Compliance
    // são KITS (`consulta_kits`, `sistema = true`) e a vitrine lê o preço que a cobrança pratica.
    // Sem o seeder não há kit nenhum — e a página, corretamente, não inventa a seção.
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    $this->seed(\Database\Seeders\ConsultaKitSeeder::class);

    get('/precos')
        ->assertOk()
        ->assertSee('Plano Essencial')
        ->assertSee('Plano Pro')
        ->assertSee('Plano Equipe')
        ->assertSee('20 GB para arquivos e comprovantes')
        ->assertSee('Validação')
        ->assertSee('Licitação')
        ->assertSee('Compliance')
        // O preço do kit vem de `resumoKit`, não da escada morta de `monitoramento_planos`.
        ->assertSee('Kits prontos, quando o conjunto já é conhecido')
        // A seção antiga não pode voltar: ela anunciava R$ 3/4/5 por CNPJ.
        ->assertDontSee('A profundidade certa para cada decisão')
        ->assertDontSee('Consultas por CNPJ')
        // Clearance tem preço ÚNICO por documento desde 2026-07-13: os dois cards são pontos de
        // entrada (acervo × chave), não tiers. Não existe mais "Básico" (que implicava um "Full").
        ->assertSee('Clearance do acervo')
        ->assertSee('Busca avulsa')
        ->assertDontSee('Clearance Básico')
        ->assertSee('mesmo preço por documento');

    expect(collect(app(PricingCatalogService::class)->getComplianceSources())->pluck('status')->unique()->all())
        ->toBe(['ativo']);
});

it('mantém todos os cards de assinatura na matriz comercial aprovada', function () {
    $this->seed(SubscriptionPlanSeeder::class);

    $html = get('/precos')->assertOk()->getContent();

    // Escada de 2026-08-17: 6 tiers, o de topo com preço de tabela (deixou de ser sob consulta).
    // Nomes rebatizados em 2026-08-18 — o `codigo` NÃO acompanhou, e três tiers ficaram
    // deslocados um degrau (escritorio=Equipe, corporativo=Escritório, enterprise=Corporativo).
    // Aqui o casamento é NOME × preço de propósito: é o que o visitante lê na vitrine.
    foreach ([
        'Essencial' => ['99', '990', '15,00', '1 acesso individual incluído'],
        'Pro' => ['299', '2.990', '45,00', '2 acessos individuais incluídos'],
        'Equipe' => ['799', '7.990', '160,00', '5 acessos individuais incluídos'],
        'Escritório' => ['1.200', '12.000', '270,00', '12 acessos individuais incluídos'],
        'Corporativo' => ['3.000', '30.000', '750,00', '25 acessos individuais incluídos'],
    ] as $nome => [$mensal, $anual, $saldo, $acessos]) {
        // Ancorado no span do card: "Pro" solto casaria com qualquer "Processo" da página.
        expect($html)->toContain('pricing-plan-name">'.$nome.'<')
            ->toContain('data-annual-note="R$ '.$anual.' cobrados ao ano"')
            ->toContain("R$\u{A0}{$saldo} de saldo por mês")
            ->toContain($acessos);
    }

    // O desconto do tier é o argumento de subida — tem que estar no card, não só na fatura.
    expect($html)->toContain('5% de desconto')
        ->toContain('12% de desconto')
        ->toContain('18% de desconto')
        ->toContain('25% de desconto');

    expect($html)->toContain('Assento extra por R$ 39/mês via atendimento')
        ->toContain('grid-template-columns: repeat(3, minmax(0, 1fr))')
        ->not->toContain('Certificado digital A1 disponível')
        ->not->toContain('R$&nbsp;249')
        ->not->toContain('R$&nbsp;599')
        // O tier de topo virou tier de tabela: nada de "sob consulta" na vitrine.
        ->not->toContain('escopo e implantação personalizados');

    // Um bullet de PDF executivo por card: os tiers de ENTRADA (Gratuito e Essencial) saem com
    // marca d'água — a regra vive em `AppServiceProvider::TIERS_COM_MARCA_DAGUA`. Conta pelas duas
    // variantes e não pelo termo solto — "PDF executivo" também é rótulo de linha da matriz
    // comparativa e aparece na faixa "incluído em todos", então o total global não descreve
    // mais os cards.
    expect($html)->toContain('PDF executivo com marca d’água');
    expect(substr_count($html, 'PDF executivo com marca d’água'))->toBe(2);
    expect(substr_count($html, 'PDF executivo sem marca d’água'))->toBe(4);
});

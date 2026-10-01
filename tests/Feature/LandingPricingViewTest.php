<?php

use App\Services\PricingCatalogService;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\get;

uses(RefreshDatabase::class);

it('apresenta o bônus de qualificação separado da recarga paga', function () {
    get('/precos')
        ->assertOk()
        ->assertSee('Criar conta e ganhar até', false)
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
        // Escada 2026-10: `escritorio` passou a exibir o próprio nome (antes era "Equipe").
        ->assertSee('Plano Escritório')
        // Armazenamento do Essencial baixou de 20 GB para 5 GB na escada 2026-10.
        ->assertSee('5 GB para arquivos e comprovantes')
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

    // Escada 2026-10: 5 cards na vitrine, não 6 — `enterprise` saiu (`is_active => false`, agora
    // é só o plano do trial) e `SubscriptionPlan::allActive()` (quem alimenta `/precos`) não o
    // devolve mais. Nomes: só `profissional` (Pro) e `corporativo` (Comercial) ainda divergem do
    // `codigo` — `essencial` e `escritorio` passaram a exibir o nome igual ao `codigo`.
    // Aqui o casamento é NOME × preço de propósito: é o que o visitante lê na vitrine.
    foreach ([
        'Essencial' => ['470', '1 acesso individual incluído'],
        'Pro' => ['990', '3 acessos individuais incluídos'],
        'Escritório' => ['2.470', '5 acessos individuais incluídos'],
    ] as $nome => [$anual, $acessos]) {
        // Ancorado no span do card: "Pro" solto casaria com qualquer "Processo" da página.
        expect($html)->toContain('pricing-plan-name">'.$nome.'<')
            ->toContain('data-annual-note="R$ '.$anual.' cobrados ao ano"')
            ->toContain($acessos);
    }

    // Comercial (`corporativo`): assentos_inclusos virou 9999 na escada 2026-10 — o seatLabel do
    // card vira "Equipe sob medida" em vez de uma contagem (mesma regra que valia pro `enterprise`
    // antes dele sair da vitrine).
    expect($html)->toContain('pricing-plan-name">Comercial<')
        ->toContain('data-annual-note="R$ 8.990 cobrados ao ano"')
        ->toContain('Equipe sob medida');

    // 🔴 Cota substitui saldo incluso (`creditos_inclusos` = 0 nos quatro pagos) — a view pública
    // ainda não foi atualizada para mostrar a cota (fica para a Task 2/3 desta mesma frente,
    // `docs/comercial/precos-planos/` + progress.md "T1→T2/T3"); hoje os CINCO cards ativos
    // (Gratuito sempre foi 0 de saldo, os quatro pagos zeraram agora) caem no fallback. Nenhum
    // card mostra mais "de saldo por mês" — isso é esperado no estado atual do seeder, não um bug
    // desta task.
    expect(substr_count($html, 'Use o bônus ou saldo avulso'))->toBe(5)
        ->and($html)->not->toContain('de saldo por mês');

    // O desconto do tier é o argumento de subida — tem que estar no card, não só na fatura.
    // `desconto_pct` não mudou nesta task (só as cotas, preços, nomes e `creditos_inclusos`).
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
    // marca d'água — a regra vive em `AppServiceProvider::TIERS_COM_MARCA_DAGUA` (inalterada por
    // esta task). Conta pelas duas variantes e não pelo termo solto — "PDF executivo" também é
    // rótulo de linha da matriz comparativa. Escada 2026-10: só 5 cards agora (não 6), então "sem
    // marca d'água" caiu de 4 para 3 (profissional, escritorio, corporativo — `enterprise` saiu).
    expect($html)->toContain('PDF executivo com marca d’água');
    expect(substr_count($html, 'PDF executivo com marca d’água'))->toBe(2);
    expect(substr_count($html, 'PDF executivo sem marca d’água'))->toBe(3);
});

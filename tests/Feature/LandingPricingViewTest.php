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
        ->assertSee('Plano Profissional')
        // Escada 2026-10: `escritorio` passou a exibir o próprio nome (antes era "Equipe").
        ->assertSee('Plano Escritório')
        // Armazenamento do Essencial baixou de 20 GB para 5 GB na escada 2026-10. copy sedutora
        // 2026-10 (task-8): o bullet de armazenamento saiu do CARD (lista enxuta de benefícios);
        // o número de 5 GB segue visível na matriz comparativa completa.
        ->assertSee('5 GB')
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

    // copy sedutora 2026-10 (task-8): 4 cards pagos na vitrine, não 5 — o Gratuito segue existindo
    // no sistema, só não é mais um tier anunciado ao lado dos pagos (a view filtra 'free' antes do
    // loop). `enterprise` já tinha saído (`is_active => false`, agora é só o plano do trial) e
    // `SubscriptionPlan::allActive()` não o devolve mais. Nomes: só `profissional` (Pro) e
    // `corporativo` (Comercial) ainda divergem do `codigo`. Aqui o casamento é NOME × preço ×
    // usuários de propósito: é o que o visitante lê.
    // Escada 2026-10 (Task 3): o card fala em "usuários", não mais em "acessos individuais".
    foreach ([
        'Essencial' => ['588', 'Usuários — 1'],
        'Profissional' => ['1.308', 'Usuários — 3'],
        'Escritório' => ['3.564', 'Usuários — 5'],
    ] as $nome => [$anual, $usuarios]) {
        // Ancorado no span do card: "Pro" solto casaria com qualquer "Processo" da página.
        expect($html)->toContain('pricing-plan-name">'.$nome.'<')
            ->toContain('data-annual-note="R$ '.$anual.' cobrados ao ano"')
            ->toContain('<span>'.$usuarios.'</span>');
    }

    // Comercial (`corporativo`): assentos_inclusos = 9999 → "Usuários ilimitados" (spec §5.2).
    expect($html)->toContain('pricing-plan-name">Comercial<')
        ->toContain('data-annual-note="R$ 10.788 cobrados ao ano"')
        ->toContain('Usuários — ilimitados')
        ->not->toContain('Equipe sob medida');

    // Escada 2026-10 (Task 3): cota substitui saldo incluso e desconto por tier — o card mostra a
    // cota mensal e a linha "Equivale a R$ X" (ver PrecosEscada2026Test). Nenhum resto da escada
    // velha (saldo mensal, desconto %, assento extra no card) pode voltar.
    expect($html)->not->toContain('Use o bônus ou saldo avulso')
        ->not->toContain('de saldo por mês')
        ->toContain('Passou da cota? 80% de desconto nas consultas')
        ->not->toContain('Assento extra por R$')
        ->toContain('grid-template-columns: repeat(4, minmax(0, 1fr))')
        ->not->toContain('Certificado digital A1 disponível')
        ->not->toContain('R$&nbsp;249')
        ->not->toContain('R$&nbsp;599')
        // O tier de topo virou tier de tabela: nada de "sob consulta" na vitrine.
        ->not->toContain('escopo e implantação personalizados')
        // copy sedutora 2026-10 (task-8): nenhum card nem coluna de matriz chamados "Gratuito".
        ->not->toContain('pricing-plan-name">Gratuito<');

    // Escada 2026-10 (Task 3): o bullet de PDF executivo saiu dos cards (spec §5.2 fixa a lista de
    // bullets); a marca d'água por tier continua visível na matriz comparativa, que lê
    // `MatrizPlanos` / `AppServiceProvider::TIERS_COM_MARCA_DAGUA` (['free', 'essencial']). copy
    // sedutora 2026-10 (task-8): com o Gratuito fora da matriz pública, só a coluna do Essencial
    // carrega "Com marca d'água" — Pro, Escritório e Comercial ficam "Sem marca d'água".
    expect($html)->not->toContain('PDF executivo com marca d’água')
        ->and(substr_count($html, 'Com marca d’água'))->toBe(1)
        ->and(substr_count($html, 'Sem marca d’água'))->toBe(3);
});

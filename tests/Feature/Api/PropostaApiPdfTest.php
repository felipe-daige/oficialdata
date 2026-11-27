<?php

use App\Models\SubscriptionPlan;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\PropostaApiPdf;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    $this->seed(SubscriptionPlanSeeder::class);
});

it('usa a tarifa da API e mantém a oferta negociada separada dos planos de investigação', function () {
    // Desde 25/11/2026 o avulso da API é a taxa da tela do Gratuito (`planos.onr.taxas`).
    config()->set('api.onr_taxas.registradores_matricula', 123.0);
    config()->set('planos.onr.taxas.registradores_matricula', 999.0);

    $foraDaEscada = SubscriptionPlan::where('codigo', 'corporativo')->first()->replicate();
    $foraDaEscada->fill(['codigo' => 'investigacao_teste_pdf', 'nome' => 'Investigação fora da escada'])->save();

    $catalogo = Mockery::mock(CatalogoApisProprias::class);
    $catalogo->shouldReceive('porSlug')->with('pesquisa-previa-bens')->andReturnNull();
    $fontes = Mockery::mock(CatalogoFontesAvulsas::class);
    $fontes->shouldReceive('grupos')->withNoArgs()->andReturn([]);

    $dados = (new PropostaApiPdf($catalogo))->dados(' José Vitor ', '2026-10-28');
    $matricula = $dados['documentos'][0]['referencias']['MG'];

    expect($matricula['desde'])->toBe(round($matricula['minimo'] + 999 + $dados['execucao'], 2))
        ->and($dados['para'])->toBe('José Vitor')
        ->and($dados['testeAte'])->toBe('28/10/2026')
        ->and(array_column($dados['planos'], 'nome'))->not->toContain('Investigação fora da escada')
        ->and(collect($dados['planos'])->firstWhere('nome', 'Empresarial')['api'])->toBeNull()
        ->and(collect($dados['planos'])->firstWhere('nome', 'Empresarial')['resumo'])->not->toBeEmpty();
});

it('resume as outras famílias abertas por API, sem a lista "em desenvolvimento"', function () {
    $dados = app(PropostaApiPdf::class)->dados();
    $familias = collect($dados['familias']);

    expect($familias)->not->toBeEmpty()
        ->and($familias->pluck('label')->all())->not->toContain('Registro de imóveis')
        ->and($familias->sum('total'))->toBeGreaterThan(0)
        ->and($familias->every(fn ($f) => $f['avulso'] === null || $f['avulso'] > 0))->toBeTrue();

    $html = view('api_docs.proposta-pdf', $dados)->render();
    expect($html)->toContain('Outras consultas por API', 'Guia das APIs OficialData')
        ->not->toContain('Em desenvolvimento', 'em preparação');
    Http::assertNothingSent();
});

it('recusa datas inválidas antes de gerar o arquivo', function (string $data) {
    $this->artisan('api:proposta-pdf', ['--teste-ate' => $data])
        ->expectsOutput('Use --teste-ate=AAAA-MM-DD com uma data válida.')
        ->assertFailed();
})->with(['28/10/2026', '2026-02-30']);

it('compara os planos com benefícios atuais e usa as cotas próprias da oferta Empresarial', function () {
    config()->set('ofertas.empresarial.consultas', 777);
    config()->set('ofertas.empresarial.processos', 160);
    config()->set('ofertas.empresarial.oabs', 17);
    config()->set('ofertas.empresarial.partes', 12);
    config()->set('ofertas.empresarial.essencial', 3);
    config()->set('ofertas.empresarial.completo', 2);
    SubscriptionPlan::where('codigo', 'profissional')->update(['preco_mensal_centavos' => 11199]);

    $dados = app(PropostaApiPdf::class)->dados('Consultei');
    $planos = collect($dados['planos'])->keyBy('codigo');
    expect($planos['profissional']['preco_mes'])->toBe(111.99)
        ->and($planos['profissional']['destaque'])->toBeTrue()
        ->and(array_column($planos->only(['essencial', 'profissional', 'escritorio', 'corporativo'])->all(), 'beneficios'))
        ->sequence(
            fn ($beneficio) => $beneficio->toMatchArray(['consultas' => 15, 'processos' => 5]),
            fn ($beneficio) => $beneficio->toMatchArray(['consultas' => 35, 'processos' => 15]),
            fn ($beneficio) => $beneficio->toMatchArray(['consultas' => 100, 'processos' => 40]),
            fn ($beneficio) => $beneficio->toMatchArray(['consultas' => 320, 'processos' => 100]),
        )
        ->and($planos['empresarial']['beneficios'])->toMatchArray([
            'consultas' => 777, 'processos' => 160, 'oabs' => 17, 'buscas' => 12,
            'relatorios' => '3 Essencial + 2 Completo',
        ]);

    $html = view('api_docs.proposta-pdf', $dados)->render();
    expect($html)->toContain('Benefícios incluídos', 'Processos acompanhados', 'R$ 111,99', '3 Essencial + 2 Completo')
        ->and($html)->not->toContain('com processos ilimitados');
    Http::assertNothingSent();
});

it('recusa extensão que não seja PDF', function () {
    $this->artisan('api:proposta-pdf', ['--saida' => '/tmp/proposta-api.html'])
        ->expectsOutput('O caminho de saída deve terminar em .pdf.')
        ->assertFailed();
});

it('gera o PDF no design system, com capa e conteúdo', function () {
    $pdf = app(PropostaApiPdf::class)->render('Cliente de teste', '2026-12-31');

    expect(substr($pdf, 0, 5))->toBe('%PDF-')
        ->and(strlen($pdf))->toBeGreaterThan(20000);
});

it('não pede Idempotency-Key ao cliente', function () {
    // Decisão do Felipe (18–20/10/2026): chamada = token + dados; o header não aparece em material nenhum.
    $html = view('api_docs.proposta-pdf', app(PropostaApiPdf::class)->dados('Cliente de teste'))->render();

    expect($html)->toContain('POST /v1/consultas/{serviço}')
        ->and($html)->not->toContain('Idempotency-Key');
});

it('compara API avulsa, Escritório e Integrador em uma única tabela com os preços vigentes', function () {
    $dados = app(PropostaApiPdf::class)->dados('Consultei');

    expect($dados['comparativo']['mensal'])->toBe(97.0)
        ->and($dados['comparativo']['economia_mensal_escritorio'])->toBe(200.0)
        ->and($dados['comparativo']['desconto_mensal_escritorio'])->toBe(67)
        ->and(array_column($dados['comparativo']['linhas'], 'avulso'))->toBe([29.90, 29.90, 39.90])
        ->and(array_column($dados['comparativo']['linhas'], 'plano'))->toBe([2.90, 3.90, 4.90])
        ->and(array_column($dados['comparativo']['linhas'], 'desconto_percentual'))->toBe([90, 86, 87])
        ->and(array_column($dados['comparativo']['linhas'], 'equilibrio'))->toBe([4, 4, 3]);

    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.view('api_docs.proposta-pdf', $dados)->render());
    $xpath = new DOMXPath($dom);

    expect($xpath->query('//table[@class="prop-comparativo"]')->length)->toBe(1);
    $texto = $xpath->evaluate('string(//table[@class="prop-comparativo"])');
    expect($texto)->toContain('API avulsa', 'Escritório', 'Integrador', 'R$ 297,00', 'R$ 97,00',
        'R$ 29,90', 'R$ 39,90', 'R$ 2,90', 'R$ 3,90', 'R$ 4,90',
        '90% de desconto', '86% de desconto', '87% de desconto');

    foreach (['R$ 2,90', 'R$ 3,90', 'R$ 4,90'] as $i => $taxa) {
        $linha = $i + 1;
        expect(trim($xpath->evaluate('string(//table[@class="prop-comparativo"]/tbody/tr['.$linha.']/td[3])')))->toBe($taxa)
            ->and($xpath->evaluate('string(//table[@class="prop-comparativo"]/tbody/tr['.$linha.']/td[4])'))->toContain($taxa);
    }

    Http::assertNothingSent();
});

it('recalcula o desconto e o equilíbrio da proposta sem anunciar números fixos', function () {
    config()->set('planos.onr.taxas', [
        'pesquisa_previa_bens' => 8.0, 'registradores_matricula' => 12.0, 'registradores_certidao' => 16.0,
    ]);
    config()->set('planos.integradores.integrador.mensal', 8800);
    config()->set('planos.integradores.integrador.taxas', [
        'pesquisa_previa_bens' => 3.0, 'registradores_matricula' => 4.0, 'registradores_certidao' => 5.0,
    ]);
    SubscriptionPlan::where('codigo', 'escritorio')->update(['preco_mensal_centavos' => 49900]);

    $dados = app(PropostaApiPdf::class)->dados();
    $html = view('api_docs.proposta-pdf', $dados)->render();

    expect($dados['comparativo']['escritorio_mensal'])->toBe(499.0)
        ->and(array_column($dados['comparativo']['linhas'], 'equilibrio'))->toBe([18, 11, 8])
        ->and($html)->toContain('62% a 68%', 'R$ 88,00', 'R$ 499,00', 'R$ 411,00')
        ->and($html)->not->toContain('70% de desconto', 'R$ 97,00');

    Http::assertNothingSent();
});

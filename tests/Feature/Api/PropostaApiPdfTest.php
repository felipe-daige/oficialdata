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
    config()->set('api.onr_taxas.registradores_matricula', 123.0);
    config()->set('planos.onr.taxas.registradores_matricula', 999.0);

    $foraDaEscada = SubscriptionPlan::where('codigo', 'corporativo')->first()->replicate();
    $foraDaEscada->fill(['codigo' => 'investigacao_teste_pdf', 'nome' => 'Investigação fora da escada'])->save();

    $catalogo = Mockery::mock(CatalogoApisProprias::class);
    $catalogo->shouldReceive('porSlug')->with('pesquisa-previa-bens')->andReturnNull();
    $fontes = Mockery::mock(CatalogoFontesAvulsas::class);
    $fontes->shouldReceive('grupos')->with('PF')->andReturn([]);
    $fontes->shouldReceive('grupos')->with('PJ')->andReturn([]);

    $dados = (new PropostaApiPdf($catalogo, $fontes))->dados(' José Vitor ', '2026-10-28');
    $matricula = $dados['documentos'][0]['referencias']['MG'];

    expect($matricula['desde'])->toBe(round($matricula['minimo'] + 123 + $dados['execucao'], 2))
        ->and($dados['para'])->toBe('José Vitor')
        ->and($dados['testeAte'])->toBe('28/10/2026')
        ->and(array_column($dados['planos'], 'nome'))->not->toContain('Investigação fora da escada')
        ->and(collect($dados['planos'])->firstWhere('nome', 'Empresarial')['api'])->toBeNull()
        ->and(collect($dados['planos'])->firstWhere('nome', 'Empresarial')['resumo'])->not->toBeEmpty();
});

it('publica apenas certidões selecionáveis e conserva os recortes PF e PJ e por comarca', function () {
    $catalogo = Mockery::mock(CatalogoApisProprias::class);
    $catalogo->shouldReceive('porSlug')->with('pesquisa-previa-bens')->andReturnNull();
    $fontes = Mockery::mock(CatalogoFontesAvulsas::class);
    $civel = ['chave' => 'certidao_tjmg_civel', 'nome' => 'Certidão Cível (TJMG, por comarca)', 'selecionavel' => true];
    $fontes->shouldReceive('grupos')->with('PF')->andReturn([['fontes' => [
        $civel,
        ['chave' => 'certidao_tjmt_criminal', 'nome' => 'Certidão Criminal (TJMT)', 'selecionavel' => false],
        ['chave' => 'certidao_sem_estado', 'nome' => 'Certidão Cível (TJBA)'],
    ]]]);
    $fontes->shouldReceive('grupos')->with('PJ')->andReturn([['fontes' => [$civel]]]);
    $fontes->shouldReceive('precoDe')->once()->with('certidao_tjmg_civel', [], null)->andReturn(4.90);

    $dados = (new PropostaApiPdf($catalogo, $fontes))->dados();

    expect($dados['certidoes'])->toBe([
        ['tribunal' => 'TJMG', 'itens' => ['Cível (por comarca) · PF/PJ'], 'desde' => 4.90],
    ]);
});

it('recusa datas inválidas antes de gerar o arquivo', function (string $data) {
    $this->artisan('api:proposta-pdf', ['--teste-ate' => $data])
        ->expectsOutput('Use --teste-ate=AAAA-MM-DD com uma data válida.')
        ->assertFailed();
})->with(['28/10/2026', '2026-02-30']);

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

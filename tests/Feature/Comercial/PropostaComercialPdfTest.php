<?php

use App\Services\Comercial\PropostaComercialPdf;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/*
 * Proposta comercial OficialData (Felipe, 28/11/2026): o PDF canônico de venda. Parte 1, planos;
 * Parte 2, o Guia das APIs inteiro. Substituiu o portfólio comercial; os casos que valiam lá
 * (planos da vitrine, Integrador fora dos jurídicos, parceria só na edição dela, cartório
 * extraordinário) vieram para cá.
 */

beforeEach(function () {
    Http::preventStrayRequests();
    $this->seed(SubscriptionPlanSeeder::class);
});

/** Texto visível do HTML da view (o container de teste não tem `pdftotext`). */
function textoDaProposta(bool $brasilSalomao = false): string
{
    $html = view('reports.proposta-comercial', app(PropostaComercialPdf::class)->dados($brasilSalomao))->render();
    $html = preg_replace('#<(style|script)\b[^>]*>.*?</\1>#is', ' ', $html);

    return preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html)));
}

it('traz os planos da vitrine e deixa o Integrador fora dos planos jurídicos', function () {
    $dados = app(PropostaComercialPdf::class)->dados();

    // Nomes pela cota diária de localização desde 08/12/2026 (eram 50 e 100 por mês).
    expect(array_column($dados['investigativos'], 'nome'))->toBe(['Investigação 5', 'Investigação 15', 'Investigação Ilimitado'])
        ->and(array_column($dados['juridicos'], 'codigo'))->toContain('essencial', 'profissional', 'escritorio')
        ->and(array_column($dados['juridicos'], 'codigo'))->not->toContain('integrador')
        ->and(array_column($dados['investigativos'], 'codigo'))->not->toContain('integrador');
});

it('informa usuários e armazenamento de todos os planos e o ilimitado das ofertas de topo', function () {
    $servico = app(PropostaComercialPdf::class);
    $geral = collect($servico->dados()['limitesArquivos'])->keyBy('nome');
    $parceria = collect($servico->dados(true)['limitesArquivos'])->keyBy('nome');

    expect($geral)->toHaveCount(9)
        ->and($geral->get('Gratuito')['arquivos'])->toBe('250 MB')
        ->and($geral->get('Empresarial'))->toBe(['nome' => 'Empresarial', 'usuarios' => 'Ilimitados', 'arquivos' => 'Ilimitado'])
        // Parceiro = Comercial com desconto (09/12/2026): os limites do Comercial, sem o Escritório Especial.
        ->and($parceria)->toHaveCount(10)
        ->and($parceria->get('Parceiro, Brasil Salomão')['arquivos'])->toBe($geral->get('Comercial')['arquivos'])
        ->and($parceria->has('Escritório Especial, Brasil Salomão'))->toBeFalse();
});

/** A edição geral vai a qualquer cliente: as condições do Brasil Salomão não podem vazar nela. */
it('mostra a parceria só na edição Brasil Salomão', function () {
    expect(textoDaProposta())->not->toContain('Brasil Salomão')->not->toContain('Plano Parceiro')
        ->and(textoDaProposta(true))->toContain('Sua economia.')->toContain('Plano Parceiro')->toContain('Condições em detalhe.');
});

/**
 * Desde 31/10/2026 o cartório é EXTRAORDINÁRIO: a peça não pode afirmar que o pedido gasta cota. A
 * taxa por degrau continua publicada (a frase sai da config).
 */
it('diz que o cartório é extraordinário e publica a taxa do degrau', function () {
    expect(textoDaProposta())->toContain(App\Support\Consultas\PrecoOnr::textoTaxasNaCota())
        ->toContain('não consomem a cota de consultas')
        ->not->toContain('gastam a cota ordinária')
        ->not->toContain('também gastam a cota');
});

it('tem a Parte 2 inteira, com o Guia das APIs e as logos dos órgãos', function () {
    $dados = app(PropostaComercialPdf::class)->dados();
    $texto = textoDaProposta();

    expect($texto)->toContain('Parte 1: proposta comercial')->toContain('Parte 2: Guia das APIs')
        ->toContain('Todas as consultas')->toContain('cndt')->toContain('Cobertura por estado')
        ->and($dados['orgaos'])->not->toBeEmpty();
});

/** Toda âncora do sumário existe na view: senão a seção some do sumário sem ninguém notar. */
it('toda seção do sumário tem a âncora na view', function () {
    $html = view('reports.proposta-comercial', app(PropostaComercialPdf::class)->dados(true))->render();

    foreach (array_keys(PropostaComercialPdf::SUMARIO) as $id) {
        expect($html)->toContain('id="'.$id.'"');
    }
});

/** Felipe, 21 e 25/11/2026: sem travessão, sem a execução do cartório e sem "sob orçamento". */
it('não usa travessão, não cita a execução nem promete orçamento', function () {
    foreach ([false, true] as $brasilSalomao) {
        expect(textoDaProposta($brasilSalomao))->not->toContain('—')->not->toContain('Execução')
            ->not->toContain('R$ 0,48')->not->toContain('Sob orçamento')->not->toContain('Idempotency-Key');
    }
});

it('gera as duas edições pelo comando, com o sumário numerado', function () {
    $dir = sys_get_temp_dir().'/proposta-'.uniqid();

    $this->artisan('comercial:proposta-pdf', ['--saida' => $dir.'/geral.pdf'])->assertSuccessful();
    $this->artisan('comercial:proposta-pdf', ['--brasil-salomao' => true, '--saida' => $dir.'/bs.pdf'])->assertSuccessful();

    expect(file_get_contents($dir.'/geral.pdf'))->toStartWith('%PDF')
        ->and(file_get_contents($dir.'/bs.pdf'))->toStartWith('%PDF')
        ->and(strlen(file_get_contents($dir.'/bs.pdf')))->toBeGreaterThan(strlen(file_get_contents($dir.'/geral.pdf')));
});

it('recusa extensão que não seja PDF', function () {
    $this->artisan('comercial:proposta-pdf', ['--saida' => '/tmp/proposta.html'])
        ->expectsOutput('O caminho de saída deve terminar em .pdf.')
        ->assertFailed();
});

<?php

use App\Services\Api\GuiaCartorioApiPdf;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    $this->seed(SubscriptionPlanSeeder::class);
});

/** Texto corrido do HTML da view (o container de teste não tem `pdftotext`). */
function textoDoGuiaCartorio(bool $comPrecos): string
{
    $html = view('api_docs.guia-cartorio-pdf', app(GuiaCartorioApiPdf::class)->dados($comPrecos))->render();

    // Só o texto visível: os comentários do CSS do layout não chegam ao PDF.
    $html = preg_replace('#<(style|script)\b[^>]*>.*?</\1>#is', ' ', $html);

    return preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html)));
}

/**
 * O guia é repassado pelo integrador ao cliente dele: nenhum número pode estar digitado na view,
 * senão envelhece como o material do Marvin. Taxas e exemplo seguem a configuração.
 */
it('lê taxas e Integrador da configuração, sem número digitado', function () {
    // A cadeia dominial tem taxa própria desde 26/11/2026; a linha dela sai da mesma config.
    config()->set('consultas.registradores.cadeia_dominial.habilitado', true);
    config()->set('planos.onr.taxas', ['pesquisa_previa_bens' => 11.11, 'registradores_matricula' => 22.22, 'registradores_certidao' => 33.33, 'registradores_cadeia_dominial' => 44.44]);
    config()->set('planos.integradores.integrador.taxas', ['pesquisa_previa_bens' => 1.11, 'registradores_matricula' => 2.22, 'registradores_certidao' => 3.33, 'registradores_cadeia_dominial' => 4.44]);

    $dados = app(GuiaCartorioApiPdf::class)->dados();

    expect($dados['taxas'])->toBe(['pesquisa_previa_bens' => 11.11, 'registradores_matricula' => 22.22, 'registradores_certidao' => 33.33, 'registradores_cadeia_dominial' => 44.44])
        ->and(array_column($dados['integrador']['linhas'], 'avulso'))->toBe([11.11, 22.22, 33.33])
        ->and(array_column($dados['integrador']['linhas'], 'plano'))->toBe([1.11, 2.22, 3.33]);

    expect(textoDoGuiaCartorio(true))->toContain('R$ 22,22')->toContain('R$ 33,33')->toContain('R$ 2,22')
        ->toContain('R$ 44,44')->toContain('R$ 4,44');
});

/**
 * Felipe, 25/11/2026: o guia não fala da execução, e separa o que é fixo (taxa) do que é
 * estimativa (emolumento, que muda por cartório e por estado).
 */
it('não cita a execução e diz o que é fixo e o que é estimativa', function () {
    $texto = textoDoGuiaCartorio(true);

    expect($texto)->not->toContain('xecução')->not->toContain('R$ 0,48')
        ->toContain('O que é fixo')->toContain('O que varia')->toContain('Valores estimados');
});

/**
 * Inteiro teor em AC, CE, MA e RR: o cartório só informa o valor depois do pedido e o motor recusa
 * vender sem preço. O guia não pode chamar isso de "sob orçamento", que sugere um pedido possível.
 */
it('marca como indisponível o que não é vendido, sem prometer orçamento', function () {
    $cobertura = app(GuiaCartorioApiPdf::class)->dados()['cobertura'];

    expect($cobertura)->toHaveCount(27)
        ->and($cobertura['AC']['certidao'])->toBeNull()
        ->and($cobertura['MA']['previa'])->toBeNull()
        ->and($cobertura['SP']['certidao'])->toBeFloat();

    expect(textoDoGuiaCartorio(true))->toContain('Indisponível')->not->toContain('Sob orçamento');
});

it('a versão sem preços não mostra nenhum valor em reais', function () {
    $texto = textoDoGuiaCartorio(false);

    expect($texto)->not->toContain('R$')
        ->toContain('Disponível')
        ->toContain('Certidão de Inteiro Teor');
});

/** Texto lido por cliente: sem travessão (Felipe, 21/11/2026). */
it('não usa travessão em nenhuma das duas versões', function () {
    expect(textoDoGuiaCartorio(true))->not->toContain('—')
        ->and(textoDoGuiaCartorio(false))->not->toContain('—');
});

it('gera o PDF pelo comando nas duas versões', function () {
    $dir = sys_get_temp_dir().'/guia-cartorio-'.uniqid();

    $this->artisan('api:guia-cartorio-pdf', ['--saida' => $dir.'/com.pdf'])->assertSuccessful();
    $this->artisan('api:guia-cartorio-pdf', ['--sem-precos' => true, '--saida' => $dir.'/sem.pdf'])->assertSuccessful();

    expect(file_get_contents($dir.'/com.pdf'))->toStartWith('%PDF')
        ->and(file_get_contents($dir.'/sem.pdf'))->toStartWith('%PDF');
});

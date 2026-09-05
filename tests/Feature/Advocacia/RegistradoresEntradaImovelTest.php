<?php

use App\Services\Consultas\Cartorio\PrecoDocumentoCartorio;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;
use Illuminate\Support\Facades\Http;

/**
 * Os 4 campos do imóvel precisam existir em TRÊS lugares alinhados, senão o pedido é cobrado e
 * chega quebrado no cartório: config (o que a tela pede), JS (como desenha o input) e controller
 * (o que sobrevive à validação até virar `alvo`).
 *
 * Este teste existe porque a fonte é a primeira do motor endereçada pelo IMÓVEL e não pelo
 * documento do alvo — a rota fácil de errar é a UI mandar o campo e o controller descartá-lo em
 * silêncio, o que faz a fonte cair em `aplicavelPara() === false` sem ninguém entender por quê.
 */
$campos = ['imovel_matricula', 'imovel_cartorio', 'imovel_municipio', 'imovel_uf'];

it('exige os 4 campos do imóvel na config de requisitos', function () use ($campos) {
    expect(config('advocacia.requisitos_alvo.registradores_matricula'))
        ->toEqualCanonicalizing($campos);
});

it('desenha input para cada campo exigido — sem isto a tela pede o impossível', function () use ($campos) {
    // `CAMPOS_ALVO` mora em `campos-consulta.js` (registro único, consumido também pelo drawer do
    // canvas); `consulta-fontes.js` só o lê via `window.CamposConsulta`.
    $js = file_get_contents(public_path('js/campos-consulta.js'));

    foreach ($campos as $campo) {
        expect($js)->toContain("chave: '{$campo}'");
    }
});

it('aceita e preserva os 4 campos no controller', function () use ($campos) {
    $controller = file_get_contents(app_path('Http/Controllers/Dashboard/ConsultaController.php'));

    foreach ($campos as $campo) {
        // Regra de validação: sem ela o campo é descartado antes de chegar ao alvo.
        expect($controller)->toContain("dados_pf.*.{$campo}");
        // Montagem do alvo: sem ela o campo passa na validação e some mesmo assim.
        expect($controller)->toContain("'{$campo}' =>");
    }
});

it('fica indisponível — sem chamar nem cobrar — quando falta qualquer campo do imóvel', function () use ($campos) {
    // 🔴 Este teste ia à REDE, e por isso era vermelho intermitente (registrado como pendência em
    // docs/produtos/busca-de-bens/estado-atual.md §8.1 desde 2026-08-15).
    //
    // O caminho é longo e não estava à vista: `aplicavelPara()` chama `precoPara()`, que chama
    // `PrecoDocumentoCartorio::precoDe()`, que chama `CotacaoRiDigital::emolumento()` — e esse faz
    // `Http::get()` na página de taxas do RI Digital, com postback ASP.NET. Ou seja: a asserção
    // "faltando o campo X bloqueia" dependia de o portal do ONR estar no ar.
    //
    // A cotação é INCIDENTAL ao que o teste protege (os 4 campos do imóvel), então ela vira preço
    // fixo. `preventStrayRequests` é a trava permanente: qualquer chamada de rede nova neste
    // arquivo passa a falhar dizendo o que tentou fazer, em vez de voltar a ser um vermelho que
    // ninguém sabe explicar.
    Http::preventStrayRequests();
    $this->mock(PrecoDocumentoCartorio::class, function ($mock) {
        $mock->shouldReceive('precoDe')->andReturn(76.98);
    });

    $fonte = new RegistradoresMatriculaFonte;

    $completo = [
        'imovel_matricula' => '21916',
        'imovel_cartorio' => '1',
        'imovel_municipio' => 'Taquaritinga',
        'imovel_uf' => 'SP',
    ];

    expect($fonte->aplicavelPara($completo))->toBeTrue();

    foreach ($campos as $campo) {
        $faltando = $completo;
        unset($faltando[$campo]);

        expect($fonte->aplicavelPara($faltando))->toBeFalse("faltando {$campo} deveria bloquear");
    }
});

/**
 * `finalidade` é declaração jurídica ao cartório, não campo de formulário: `3` afirma que o
 * solicitante É titular de direito real. Se aparecesse na tela como os outros, o sistema estaria
 * oferecendo ao cliente uma declaração que ele pode marcar sem ler.
 */
it('não expõe finalidade como campo comum da tela', function () {
    expect(config('advocacia.requisitos_alvo.registradores_matricula'))
        ->not->toContain('imovel_finalidade');

    expect(file_get_contents(public_path('js/campos-consulta.js')))
        ->not->toContain("chave: 'imovel_finalidade'");
});

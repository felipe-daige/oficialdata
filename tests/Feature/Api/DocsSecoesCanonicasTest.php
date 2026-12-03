<?php

use App\Services\Api\CatalogoApisProprias;
use App\Support\Api\PaginaEndpointApi;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Documentação canônica (Felipe, 21/11/2026): toda API publica as MESMAS seções, na mesma ordem.
 * O que é próprio de uma API entra numa subseção fixa, nunca num `<h2>` novo, para quem leu uma
 * página saber onde está cada coisa em todas as outras.
 */
it('toda página pública de API tem as mesmas seções, na mesma ordem', function () {
    $esperado = array_values(PaginaEndpointApi::SECOES);
    $paginas = 0;

    foreach (array_keys(app(CatalogoApisProprias::class)->publicas()) as $slug) {
        $html = $this->get('https://api.oficialdata.com.br/docs/'.$slug)->assertOk()->getContent();
        preg_match_all('/<h2[^>]*>([^<]+)<\/h2>/', $html, $m);

        expect(array_map('trim', $m[1]))->toBe($esperado, $slug);
        $paginas++;
    }

    expect($paginas)->toBeGreaterThan(10);
});

it('cada página traz os três exemplos, o mapa de erros com um exemplo por código e nenhum travessão', function () {
    foreach (['cndt', 'pesquisa-previa-bens', 'processos-tjgo-primeiro-grau'] as $slug) {
        $html = $this->get('https://api.oficialdata.com.br/docs/'.$slug)->assertOk()->getContent();

        expect($html)
            ->toContain('data-epd-card="orcar"')
            ->toContain('data-epd-card="pedir"')
            ->toContain('data-epd-card="acompanhar"')
            ->toContain('data-epd-cod-pane="612"')
            ->toContain('data-epd-cod-pane="609"')
            ->toContain('data-epd-cod-pane="422"');

        $visivel = preg_replace('/<(script|style)\b.*?<\/\1>/s', '', $html);
        expect($visivel)->not->toContain('—', $slug);
    }
});

it('o texto de limites é da spec: a fila por sessão do ONR não aparece em outra API', function () {
    $cndt = $this->get('https://api.oficialdata.com.br/docs/cndt')->assertOk()->getContent();
    $previa = $this->get('https://api.oficialdata.com.br/docs/pesquisa-previa-bens')->assertOk()->getContent();

    expect($cndt)->not->toContain('sessão única por conta')->not->toContain('varrendo os cartórios');
    expect($previa)->toContain('sessão única por conta');
});

it('a tabela de erros diz o que cobra pela mesma regra do motor', function () {
    $linhas = collect(app(\App\Support\Api\ExemplosDeCodigoApi::class)->classes())->keyBy('classe');

    expect($linhas['retry']['cobra'])->toBe('devolve')
        ->and($linhas['fatal']['cobra'])->toBe('devolve')
        ->and($linhas['nao_encontrado']['cobra'])->toBe('cobra')
        ->and($linhas['erro_participante']['repetir'])->toBe('depois de corrigir')
        ->and($linhas['sucesso']['codigos'])->toContain(200, 202)
        ->and($linhas['transporte']['codigos'])->toBe([401, 402, 403, 422, 429]);

    $exemplo = app(\App\Support\Api\ExemplosDeCodigoApi::class)->exemplo(609, 12.19, [], []);
    expect($exemplo['json']['header']['billable'])->toBeFalse()
        ->and($exemplo['json']['errors'])->toContain(\App\Support\Api\ExemplosDeCodigoApi::DEVOLVIDO);
});

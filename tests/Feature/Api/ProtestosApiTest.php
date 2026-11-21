<?php

use App\Services\Api\CatalogoApisProprias;
use App\Support\Api\EscoposApi;
use App\Support\Api\FaixaPrecoApi;

/**
 * As duas APIs de protestos (§3.2 da spec). Elas são irmãs e a diferença que se vende é UMA: a
 * `protestos` traz a data de cada título, a `protestos-resumo` não.
 *
 * 🔴 A cascata (chamar a barata e só aprofundar no positivo) é do CLIENTE, não do servidor: quem
 * paga decide gastar. O que a gente faz é documentar o padrão.
 */
it('publica as duas apis de protestos com a faixa de preco de cada uma', function () {
    $catalogo = app(CatalogoApisProprias::class);

    $resumo = $catalogo->porSlug('protestos-resumo');
    $completa = $catalogo->porSlug('protestos');

    expect($resumo->chaveFonte())->toBe('protestos_resumo')
        // 🔴 FECHADA em 2026-11-11: a Sollos desativou as consultas de resumo (#39/#40) no nosso
        // contrato. O card segue publicado com o motivo; o endpoint, não. O preço fica escrito para
        // o dia em que voltar — e porque a tela continua vendendo a fonte quando ela estiver de pé.
        ->and($resumo->integravel())->toBeFalse()
        ->and(FaixaPrecoApi::precoDe('protestos_resumo'))->toBe(1.49)
        ->and($completa->chaveFonte())->toBe('protestos')
        ->and($completa->integravel())->toBeTrue()
        ->and(FaixaPrecoApi::precoDe('protestos'))->toBe(4.49);
});

it('so a api com data publica a data do protesto', function () {
    $catalogo = app(CatalogoApisProprias::class);
    $caminhos = fn (string $slug) => array_column($catalogo->porSlug($slug)->camposResposta(), 'caminho');

    expect($caminhos('protestos'))->toContain('registros[].data_protesto')
        ->and($caminhos('protestos-resumo'))->not->toContain('registros[].data_protesto');
});

it('nenhuma das duas promete documento nem credor', function () {
    $catalogo = app(CatalogoApisProprias::class);

    foreach (['protestos', 'protestos-resumo'] as $slug) {
        $campos = array_column($catalogo->porSlug($slug)->camposResposta(), 'caminho');

        expect($campos)->not->toContain('documento_url', $slug)
            ->and($campos)->not->toContain('registros[].credor', $slug)
            ->and($campos)->not->toContain('registros[].apresentante', $slug);
    }
});

it('nao revela o fornecedor em nada que o cliente le', function () {
    $catalogo = app(CatalogoApisProprias::class);

    foreach (['protestos', 'protestos-resumo'] as $slug) {
        $spec = $catalogo->porSlug($slug);
        $publicado = strtolower(json_encode([
            $spec->nome(), $spec->resumo(), $spec->descricao(), $spec->parametros(),
            $spec->camposResposta(), $spec->exemploResposta(), $spec->notas(), $spec->orgao(),
        ], JSON_UNESCAPED_UNICODE));

        expect($publicado)->not->toContain('sollos', $slug)
            ->and($publicado)->not->toContain('infosimples', $slug)
            ->and($publicado)->not->toContain('direct data', $slug);
    }
});

it('só a que tem endpoint é escopo emissível', function () {
    // O escopo é `consultas:<slug>` e `chavesEmissiveis()` só devolve o que tem endpoint atendendo —
    // por isso o resumo saiu da lista junto com o `integravel()`, em 2026-11-11. Token já emitido
    // com aquele escopo não vira erro: ele simplesmente não encontra rota.
    expect(app(EscoposApi::class)->chavesEmissiveis())
        ->toContain('consultas:protestos')
        ->not->toContain('consultas:protestos-resumo');
});

<?php

use App\Services\Captcha\TwoCaptcha;
use App\Services\Rpa\RpaClient;
use App\Services\Tjpa\TjpaCertidaoService;

/**
 * Laço do captcha do TJPA — a parte que decide quanto a certidão CUSTA.
 *
 * O desafio do TJPA é canvas + coordenadas (`CoordinatesTask`), não a grade da JUCER, e cada
 * rodada classificada é dinheiro. O que estes testes prendem é justamente a contabilidade e os
 * modos de parada: contar rodada não cobrada infla o custo no relatório, e seguir num desfecho
 * parado gasta as seis rodadas sem nunca chegar ao token.
 *
 * Contrato medido: docs/provedores/tjpa/certidoes.md §9 e §10.
 */
function robôTjpa(array $desafios, array $desfechos, ?array &$visto = null): RpaClient
{
    $rpa = Mockery::mock(RpaClient::class);
    $visto = ['descartou' => false, 'pesquisou' => false, 'pontos' => [], 'emitiu' => null];

    $rpa->shouldReceive('tjpaCertidaoAbrir')->andReturn(['sessao' => 's-1', 'expiraEmMs' => 1000]);

    $i = 0;
    $rpa->shouldReceive('tjpaCertidaoDesafio')->andReturnUsing(function () use ($desafios, &$i) {
        return $desafios[$i++] ?? ['pronto' => true];
    });

    $j = 0;
    $rpa->shouldReceive('tjpaCertidaoResponderDesafio')->andReturnUsing(
        function ($sessao, $pontos) use ($desfechos, &$j, &$visto) {
            $visto['pontos'][] = $pontos;

            return ['desfecho' => $desfechos[$j++] ?? 'TOKEN'];
        }
    );

    $rpa->shouldReceive('tjpaCertidaoPesquisar')->andReturnUsing(function () use (&$visto) {
        $visto['pesquisou'] = true;

        return ['estado' => 'SUCESSO'];
    });

    $rpa->shouldReceive('tjpaCertidaoEmitir')->andReturnUsing(function () use (&$visto) {
        $visto['emitiu'] = true;

        return [
            'temProcesso' => false,
            'titulo' => 'CERTIDÃO JUDICIAL CRIMINAL NEGATIVA',
            'codigoValidacao' => '202600377548',
            'documentoBase64' => base64_encode('%PDF-1.4 fingido'),
        ];
    });

    $rpa->shouldReceive('tjpaCertidaoDescartar')->andReturnUsing(function () use (&$visto) {
        $visto['descartou'] = true;

        return ['descartada' => true];
    });

    return $rpa;
}

/** Classificador fingido: devolve, em ordem, cada resposta da lista. */
function classificadorTjpa(array $respostas, ?array &$pedidos = null): TwoCaptcha
{
    $captcha = Mockery::mock(TwoCaptcha::class);
    $pedidos = [];
    $i = 0;

    $captcha->shouldReceive('resolverCoordenadas')->andReturnUsing(
        function ($imagem, $instrucao, $max) use ($respostas, &$i, &$pedidos) {
            $pedidos[] = ['instrucao' => $instrucao, 'max' => $max];

            return $respostas[$i++] ?? null;
        }
    );

    return $captcha;
}

$desafio = fn (string $texto = 'Por favor, clique nos elementos que são idênticos', ?int $max = null) => [
    'pronto' => false,
    'enunciado' => $texto,
    'imagem' => base64_encode('png'),
    'maxCliques' => $max,
    'animado' => false,
];

it('vence o captcha em duas rodadas e emite, contando só as rodadas pagas', function () use ($desafio) {
    $rpa = robôTjpa([$desafio(), $desafio()], ['OUTRA_RODADA', 'TOKEN'], $visto);
    $captcha = classificadorTjpa([[['x' => 10, 'y' => 20]], [['x' => 30, 'y' => 40]]]);

    $saida = (new TjpaCertidaoService($rpa, $captcha))->emitir('63112970000107');

    expect($saida['rodadas_captcha'])->toBe(2)
        ->and($saida['temProcesso'])->toBeFalse()
        ->and($saida['codigoValidacao'])->toBe('202600377548')
        ->and($visto['pesquisou'])->toBeTrue()
        ->and($visto['descartou'])->toBeTrue();
});

it('não cobra a rodada em que o classificador não respondeu', function () use ($desafio) {
    // "Workers could not solve" é rotina e o 2Captcha NÃO cobra por ela. Contá-la daria um
    // relatório de custo mentiroso — e é o número que decide o preço da fonte.
    $rpa = robôTjpa([$desafio(), $desafio()], ['TOKEN'], $visto);
    $captcha = classificadorTjpa([null, [['x' => 1, 'y' => 2]]]);

    $saida = (new TjpaCertidaoService($rpa, $captcha))->emitir('63112970000107');

    expect($saida['rodadas_captcha'])->toBe(1)
        ->and($visto['pontos'])->toHaveCount(1);
});

it('repassa o teto de cliques que o contêiner mediu no enunciado', function () use ($desafio) {
    // "Clique no ícone que é diferente" tem UMA resposta; sem o teto o trabalhador devolveu 2 e 3
    // pontos e derrubou a rodada.
    $rpa = robôTjpa([$desafio('Clique no ícone que é diferente', 1)], ['TOKEN'], $visto);
    $captcha = classificadorTjpa([[['x' => 5, 'y' => 6]]], $pedidos);

    (new TjpaCertidaoService($rpa, $captcha))->emitir('63112970000107');

    expect($pedidos[0]['max'])->toBe(1)
        ->and($pedidos[0]['instrucao'])->toBe('Clique no ícone que é diferente');
});

it('para quando a tela não troca de imagem, em vez de gastar as seis rodadas', function () use ($desafio) {
    $rpa = robôTjpa([$desafio(), $desafio(), $desafio()], ['TELA_PARADA'], $visto);
    $captcha = classificadorTjpa([[['x' => 1, 'y' => 1]], [['x' => 2, 'y' => 2]], [['x' => 3, 'y' => 3]]]);

    expect(fn () => (new TjpaCertidaoService($rpa, $captcha))->emitir('63112970000107'))
        ->toThrow(RuntimeException::class, 'parou sem trocar de imagem');

    // mesmo falhando, a aba volta para o contêiner: o teto é de 2 sessões, e esquecer uma trava
    // o pedido seguinte
    expect($visto['descartou'])->toBeTrue()
        ->and($visto['pontos'])->toHaveCount(1);
});

it('emite direto quando o hCaptcha libera sem desafio nenhum', function () {
    $rpa = robôTjpa([['pronto' => true]], [], $visto);
    $captcha = classificadorTjpa([]);

    $saida = (new TjpaCertidaoService($rpa, $captcha))->emitir('63112970000107');

    expect($saida['rodadas_captcha'])->toBe(0)
        ->and($visto['emitiu'])->toBeTrue();
});

it('devolve a aba mesmo quando a emissão estoura', function () use ($desafio) {
    $rpa = Mockery::mock(RpaClient::class);
    $descartou = false;
    $rpa->shouldReceive('tjpaCertidaoAbrir')->andReturn(['sessao' => 's-9']);
    $rpa->shouldReceive('tjpaCertidaoDesafio')->andReturn(['pronto' => true]);
    $rpa->shouldReceive('tjpaCertidaoPesquisar')->andReturn([]);
    $rpa->shouldReceive('tjpaCertidaoEmitir')->andThrow(new RuntimeException('origem caiu'));
    $rpa->shouldReceive('tjpaCertidaoDescartar')->andReturnUsing(function () use (&$descartou) {
        $descartou = true;

        return [];
    });

    expect(fn () => (new TjpaCertidaoService($rpa, classificadorTjpa([])))->emitir('63112970000107'))
        ->toThrow(RuntimeException::class, 'origem caiu');

    expect($descartou)->toBeTrue();
});

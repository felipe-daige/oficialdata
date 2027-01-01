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
            $pedidos[] = ['via' => 'coordenadas', 'instrucao' => $instrucao, 'max' => $max];

            return $respostas[$i++] ?? null;
        }
    );

    $captcha->shouldReceive('classificarGrade')->andReturnUsing(
        function ($grade, $instrucao, $ref, $linhas, $colunas) use ($respostas, &$i, &$pedidos) {
            $pedidos[] = ['via' => 'grade', 'instrucao' => $instrucao, 'ref' => $ref, 'linhas' => $linhas];

            return $respostas[$i++] ?? null;
        }
    );

    return $captcha;
}

$desafio = fn (string $texto = 'Por favor, clique nos elementos que são idênticos', ?int $max = null) => [
    'pronto' => false,
    'forma' => 'canvas',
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

it('recusa CPF sem estado civil antes de abrir sessão', function () {
    $rpa = Mockery::mock(RpaClient::class);
    $rpa->shouldNotReceive('tjpaCertidaoAbrir');

    expect(fn () => (new TjpaCertidaoService($rpa))->emitir('52998224725', 'CPF', nascimento: '17/05/1980'))
        ->toThrow(RuntimeException::class, 'exige estado civil');
});

it('recusa naturalidade ou nacionalidade sem suporte antes da sessão e do captcha', function (?string $uf, ?string $nacionalidade) {
    $rpa = Mockery::mock(RpaClient::class);
    $rpa->shouldNotReceive('tjpaCertidaoAbrir');

    expect(fn () => (new TjpaCertidaoService($rpa))->emitir('52998224725', 'CPF', estadoCivil: 'CASADO',
        nacionalidade: $nacionalidade, ufNascimento: $uf))
        ->toThrow(RuntimeException::class, 'nacionalidade brasileira e UF de nascimento válida');
})->with([[null, 'Brasileira'], ['XX', 'Brasileira'], ['MG', null], ['MG', 'Argentina']]);

it('devolve a aba mesmo quando a emissão estoura', function () {
    $rpa = Mockery::mock(RpaClient::class);
    $descartou = false;
    $rpa->shouldReceive('tjpaCertidaoAbrir')->andReturn(['sessao' => 's-9']);
    $rpa->shouldReceive('tjpaCertidaoDesafio')->andReturn(['pronto' => true]);
    $rpa->shouldReceive('tjpaCertidaoPesquisar')->andReturn(['estado' => 'SUCESSO']);
    $rpa->shouldReceive('tjpaCertidaoEmitir')->andThrow(new RuntimeException('origem caiu'));
    $rpa->shouldReceive('tjpaCertidaoDescartar')->andReturnUsing(function () use (&$descartou) {
        $descartou = true;

        return [];
    });

    expect(fn () => (new TjpaCertidaoService($rpa, classificadorTjpa([])))->emitir('63112970000107'))
        ->toThrow(RuntimeException::class, 'origem caiu');

    expect($descartou)->toBeTrue();
});

it('escolhe a tarefa pela FORMA da rodada, não por decisão de implantação', function () {
    // 🔴 O mesmo sitekey serviu quatro enunciados diferentes em oito giros (TJPA, 03/11). Robô que
    // fixa a forma na implantação quebra sozinho um dia, sem ninguém ter mudado nada dos dois
    // lados — por isso a escolha é por rodada.
    $grade = [
        'pronto' => false, 'forma' => 'grade', 'enunciado' => 'clique nos ônibus',
        'imagem' => base64_encode('png'), 'referencia' => base64_encode('ref'),
        'linhas' => 3, 'colunas' => 3, 'maxCliques' => null, 'animado' => false,
    ];
    $rpa = robôTjpa([$grade], ['TOKEN'], $visto);
    $captcha = classificadorTjpa([[1, 5, 9]], $pedidos);

    (new TjpaCertidaoService($rpa, $captcha))->emitir('63112970000107');

    expect($pedidos[0]['via'])->toBe('grade')
        ->and($pedidos[0]['ref'])->toBe(base64_encode('ref'))
        ->and($pedidos[0]['linhas'])->toBe(3)
        ->and($visto['pontos'][0])->toBe([1, 5, 9]);
});

it('cai no canvas quando a rodada não declara forma', function () {
    // Compatibilidade: contêiner antigo não manda `forma`, e o canvas era o único caminho.
    $rpa = robôTjpa([[
        'pronto' => false, 'enunciado' => 'x', 'imagem' => base64_encode('png'), 'maxCliques' => null,
    ]], ['TOKEN'], $visto);
    $captcha = classificadorTjpa([[['x' => 1, 'y' => 2]]], $pedidos);

    (new TjpaCertidaoService($rpa, $captcha))->emitir('63112970000107');

    expect($pedidos[0]['via'])->toBe('coordenadas');
});

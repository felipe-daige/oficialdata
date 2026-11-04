<?php

use App\Services\Captcha\DesafioNaAba;
use App\Services\Captcha\TwoCaptcha;
use App\Services\Rpa\RpaClient;
use App\Services\Tjrj\TjrjCertidaoRpaService;

/**
 * CJE do TJRJ dirigido no navegador. O que estes testes prendem é o que custa caro quando sai
 * errado: a contabilidade das rodadas (ela vira o preço da fonte), a escolha da tarefa pela forma
 * da rodada, e a aba sempre devolvida — o contêiner tem teto de sessões, e esquecer uma trava o
 * pedido seguinte.
 *
 * Contrato: docs/provedores/tjrj/cje-no-navegador.md.
 */
function robôCje(array $desafios, array $desfechos, ?array &$visto = null): RpaClient
{
    $rpa = Mockery::mock(RpaClient::class);
    $visto = ['descartou' => false, 'protocolou' => false, 'respostas' => [], 'abertura' => null];

    $rpa->shouldReceive('tjrjCertidaoAbrir')->andReturnUsing(function (...$args) use (&$visto) {
        $visto['abertura'] = $args;

        return ['sessao' => 'cje-1', 'url' => 'https://www3.tjrj.jus.br/CJE/certidao/judicial/resumo'];
    });

    $i = 0;
    $rpa->shouldReceive('tjrjCertidaoDesafio')->andReturnUsing(fn () => $desafios[$i++] ?? ['pronto' => true]);

    $j = 0;
    $rpa->shouldReceive('tjrjCertidaoResponderDesafio')->andReturnUsing(
        function ($sessao, $resposta) use ($desfechos, &$j, &$visto) {
            $visto['respostas'][] = $resposta;

            return ['desfecho' => $desfechos[$j++] ?? 'TOKEN'];
        }
    );

    $rpa->shouldReceive('tjrjCertidaoProtocolar')->andReturnUsing(function () use (&$visto) {
        $visto['protocolou'] = true;

        return ['numeroRequerimento' => '2026.6932155.102-1', 'competencia' => 'CV'];
    });

    $rpa->shouldReceive('tjrjCertidaoDescartar')->andReturnUsing(function () use (&$visto) {
        $visto['descartou'] = true;

        return [];
    });

    return $rpa;
}

function classificadorCje(array $respostas, ?array &$pedidos = null): TwoCaptcha
{
    $c = Mockery::mock(TwoCaptcha::class);
    $pedidos = [];
    $i = 0;

    $c->shouldReceive('resolverCoordenadas')->andReturnUsing(function ($img, $txt, $max) use ($respostas, &$i, &$pedidos) {
        $pedidos[] = ['via' => 'coordenadas', 'max' => $max];

        return $respostas[$i++] ?? null;
    });

    $c->shouldReceive('classificarGrade')->andReturnUsing(function ($g, $txt, $ref, $l, $col) use ($respostas, &$i, &$pedidos) {
        $pedidos[] = ['via' => 'grade', 'ref' => $ref];

        return $respostas[$i++] ?? null;
    });

    return $c;
}

function servicoCje(RpaClient $rpa, TwoCaptcha $captcha): TjrjCertidaoRpaService
{
    return new TjrjCertidaoRpaService($rpa, $captcha, new DesafioNaAba($captcha));
}

$canvas = fn () => [
    'pronto' => false, 'forma' => 'canvas', 'enunciado' => 'clique nos idênticos',
    'imagem' => base64_encode('png'), 'maxCliques' => null, 'animado' => false,
];

$requerente = ['tipoPessoa' => 'PJ', 'nome' => 'F. D. D. SERVICOS LTDA', 'documento' => '63112970000107', 'email' => 'x@y.z'];

it('vence o captcha e protocola, devolvendo o número do requerimento', function () use ($canvas, $requerente) {
    $rpa = robôCje([$canvas(), $canvas()], ['OUTRA_RODADA', 'TOKEN'], $visto);
    $captcha = classificadorCje([[['x' => 1, 'y' => 2]], [['x' => 3, 'y' => 4]]]);

    $saida = servicoCje($rpa, $captcha)->protocolar($requerente, 'CV', [], '2', 'Auditoria', '383');

    expect($saida['numeroRequerimento'])->toBe('2026.6932155.102-1')
        ->and($saida['rodadas_captcha'])->toBe(2)
        ->and($visto['protocolou'])->toBeTrue()
        ->and($visto['descartou'])->toBeTrue();
});

it('leva competência, finalidade e comarca até o contêiner', function () use ($canvas, $requerente) {
    // A comarca não é detalhe: o CJE é POR COMARCA, e mandar a errada devolve certidão de outro
    // lugar sem nenhum erro aparente.
    $rpa = robôCje([$canvas()], ['TOKEN'], $visto);

    servicoCje($rpa, classificadorCje([[['x' => 1, 'y' => 1]]]))
        ->protocolar($requerente, 'FC', [], '233', 'Auditoria', '383');

    [$req, $competencia, , $finalidade, , $comarca] = $visto['abertura'];

    expect($competencia)->toBe('FC')
        ->and($finalidade)->toBe('233')
        ->and($comarca)->toBe('383')
        ->and($req['documento'])->toBe('63112970000107');
});

it('não conta a rodada que o classificador não respondeu', function () use ($canvas, $requerente) {
    $rpa = robôCje([$canvas(), $canvas()], ['TOKEN'], $visto);
    $captcha = classificadorCje([null, [['x' => 9, 'y' => 9]]]);

    $saida = servicoCje($rpa, $captcha)->protocolar($requerente);

    expect($saida['rodadas_captcha'])->toBe(1)
        ->and($visto['respostas'])->toHaveCount(1);
});

it('escolhe a grade quando a rodada vem em grade', function () use ($requerente) {
    $grade = [
        'pronto' => false, 'forma' => 'grade', 'enunciado' => 'clique nos ônibus',
        'imagem' => base64_encode('png'), 'referencia' => base64_encode('ref'), 'linhas' => 3, 'colunas' => 3,
    ];
    $rpa = robôCje([$grade], ['TOKEN'], $visto);
    $captcha = classificadorCje([[2, 4]], $pedidos);

    servicoCje($rpa, $captcha)->protocolar($requerente);

    expect($pedidos[0]['via'])->toBe('grade')
        ->and($visto['respostas'][0])->toBe([2, 4]);
});

it('devolve a aba mesmo quando o protocolo estoura', function () use ($requerente) {
    $rpa = Mockery::mock(RpaClient::class);
    $descartou = false;
    $rpa->shouldReceive('tjrjCertidaoAbrir')->andReturn(['sessao' => 'cje-9']);
    $rpa->shouldReceive('tjrjCertidaoDesafio')->andReturn(['pronto' => true]);
    $rpa->shouldReceive('tjrjCertidaoProtocolar')->andThrow(new RuntimeException('o CJE caiu'));
    $rpa->shouldReceive('tjrjCertidaoDescartar')->andReturnUsing(function () use (&$descartou) {
        $descartou = true;

        return [];
    });

    $captcha = classificadorCje([]);

    expect(fn () => servicoCje($rpa, $captcha)->protocolar($requerente))
        ->toThrow(RuntimeException::class, 'o CJE caiu');

    expect($descartou)->toBeTrue();
});

it('para quando a tela não troca, em vez de gastar o teto de rodadas', function () use ($canvas, $requerente) {
    $rpa = robôCje([$canvas(), $canvas()], ['TELA_PARADA'], $visto);
    $captcha = classificadorCje([[['x' => 1, 'y' => 1]], [['x' => 2, 'y' => 2]]]);

    expect(fn () => servicoCje($rpa, $captcha)->protocolar($requerente))
        ->toThrow(RuntimeException::class, 'parou sem trocar de imagem');

    expect($visto['protocolou'])->toBeFalse()
        ->and($visto['descartou'])->toBeTrue();
});

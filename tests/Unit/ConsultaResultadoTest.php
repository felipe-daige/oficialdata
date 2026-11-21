<?php

uses(Tests\TestCase::class);

use App\Models\ConsultaResultado;
use App\Models\Participante;

it('não fabrica risco médio quando o resultado não tem dados avaliáveis', function () {
    $resultado = new ConsultaResultado(['resultado_dados' => []]);

    expect($resultado->calcularScore())
        ->toMatchArray([
            'scores' => [],
            'score_total' => null,
            'classificacao' => 'nao_avaliado',
        ]);
});

it('usa o regime textual do participante antes do fallback generico do crt', function () {
    $resultado = new ConsultaResultado([
        'resultado_dados' => [],
    ]);

    $resultado->setRelation('participante', new Participante([
        'regime_tributario' => 'Lucro Presumido',
        'crt' => '3',
    ]));

    expect($resultado->getRegimeTributarioLabel())->toBe('Lucro Presumido');
});

it('retorna regime normal quando apenas o crt 3 estiver disponivel', function () {
    $resultado = new ConsultaResultado([
        'resultado_dados' => [
            'crt' => 3,
        ],
    ]);

    expect($resultado->getRegimeTributarioLabel())->toBe('Regime Normal');
});

it('retorna a mensagem raiz do resultado para exibicao', function () {
    $resultado = new ConsultaResultado([
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'mensagem' => 'Participante localizado a partir do EFD.',
        ],
    ]);

    expect($resultado->getMensagemExibivel())->toBe('Participante localizado a partir do EFD.');
});

it('faz fallback para mensagem aninhada em blocos conhecidos', function () {
    $resultado = new ConsultaResultado([
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'cnd_federal' => [
                'status' => 'INDETERMINADO',
                'mensagem' => 'Receita sem dados suficientes para emitir a certidao.',
            ],
        ],
    ]);

    expect($resultado->getMensagemExibivel())->toBe('Receita sem dados suficientes para emitir a certidao.');
});

it('prioriza a mensagem publica de erro em resultados com falha', function () {
    $resultado = new ConsultaResultado([
        'status' => ConsultaResultado::STATUS_ERRO,
        'error_message' => 'Parametros obrigatorios nao foram enviados.',
        'resultado_dados' => [
            'mensagem' => 'Mensagem de sucesso que nao deve aparecer.',
        ],
    ]);

    // 🔴 REGRA REVISTA em 2026-08-21 (lote #354). Até aqui este teste exigia o genérico
    // ("instabilidade interna") no lugar do `error_message`, para não vazar detalhe interno. Mas
    // NESTA tabela o único escritor de `error_message` é `PersistenciaCnpj::gravar()`, com a
    // `mensagem` da FONTE — texto de cliente ou `code_message` da origem. Exceção nossa nunca chega
    // aqui: o `catch` do job grava só `origem: interno` via `marcarErroFonte()`, sem mensagem.
    //
    // O preço de esconder era alto: a linha do lote #354 dizia "instabilidade interna, fale com o
    // suporte" ao lado de um card que explicava que o cartório demorou e o valor tinha voltado —
    // e a versão falsa era a mais visível. Agora vale `forPublicFailure()`: mostra o texto real,
    // sanitizado (`strip_tags`), e só cai no genérico quando não há mensagem nenhuma.
    $mensagem = $resultado->getMensagemExibivel();
    expect($mensagem)->not->toBeNull();
    expect($mensagem)->not->toBe('Mensagem de sucesso que nao deve aparecer.');
    expect($mensagem)->toBe('Parametros obrigatorios nao foram enviados.');
});

it('sem error_message o erro continua caindo no texto generico', function () {
    $resultado = new ConsultaResultado([
        'status' => ConsultaResultado::STATUS_ERRO,
        'error_message' => null,
        'resultado_dados' => [],
    ]);

    expect($resultado->publicErrorMessage())->toContain('instabilidade interna');
});

it('mensagem de erro nunca entrega HTML para a tela', function () {
    $resultado = new ConsultaResultado([
        'status' => ConsultaResultado::STATUS_ERRO,
        'error_message' => 'Falhou <script>alert(1)</script> no cartorio.',
        'resultado_dados' => [],
    ]);

    expect($resultado->publicErrorMessage())
        ->not->toContain('<script>')
        ->toContain('no cartorio');
});

it('calcularScore devolve eixos e classifica o lote 997 como crítico', function () {
    $resultado = new ConsultaResultado(['resultado_dados' => require base_path('tests/Fixtures/Risco/lote997.php')]);
    $score = $resultado->calcularScore();

    expect($score['classificacao'])->toBe('critico')
        ->and($score)->toHaveKeys(['scores', 'eixos', 'cobertura', 'a_favor'])
        ->and($score['eixos']['credito']['classificacao'])->toBe('critico');
});

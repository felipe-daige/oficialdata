<?php

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\DiagnosticoFonteResolver;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\ResultadoDetalhePresenter;
use Tests\Support\FonteDiagnosticoFake;

/**
 * O resolver é o ponto único que traduz código do provedor em diagnóstico. O que ele NÃO pode
 * fazer é mudar o texto de quem não pediu: fonte sem override renderiza hoje o que renderizava
 * ontem. Ver docs/plataforma/camada-consultas/diagnostico-por-fonte.md.
 */

/** Troca o registry do container por um só com as fontes informadas. */
function registryDeTeste(Fonte ...$fontes): void
{
    app()->instance(FonteRegistry::class, new FonteRegistry($fontes));
}

test('fonte sem override devolve o diagnóstico global', function () {
    registryDeTeste(new FonteDiagnosticoFake('fonte_muda', []));

    $resolver = app(DiagnosticoFonteResolver::class);

    expect($resolver->override('fonte_muda', 620))->toBeNull()
        ->and($resolver->paraCard('fonte_muda', 620))->toBe($resolver->globalDe(620));
});

test('fonte com override devolve o dela, não o global', function () {
    registryDeTeste(new FonteDiagnosticoFake('fonte_com_620', [
        620 => ['rotulo' => 'Sem dados na origem', 'texto' => 'A origem não tem dados suficientes.'],
    ]));

    $resolver = app(DiagnosticoFonteResolver::class);

    expect($resolver->paraCard('fonte_com_620', 620)['rotulo'])->toBe('Sem dados na origem')
        ->and($resolver->paraCard('fonte_com_620', 620))->not->toBe($resolver->globalDe(620));
});

test('override que devolve null no código X cai no global naquele código', function () {
    registryDeTeste(new FonteDiagnosticoFake('fonte_so_620', [
        620 => ['rotulo' => 'Sem dados na origem', 'texto' => 'A origem não tem dados suficientes.'],
    ]));

    $resolver = app(DiagnosticoFonteResolver::class);

    // 606 não está no mapa da fonte → diagnosticoDe devolve null → global.
    expect($resolver->paraCard('fonte_so_620', 606))->toBe($resolver->globalDe(606));
});

test('código desconhecido cai no genérico de hoje', function () {
    registryDeTeste();

    $resolver = app(DiagnosticoFonteResolver::class);

    expect($resolver->globalDe(616))->toBeNull()
        ->and($resolver->paraCard(null, 616))->toBe([
            'rotulo' => 'Erro com o site de consultas do provedor',
            'texto' => 'O site de consultas oficial está instável no momento. Refaça a consulta.',
        ]);
});

test('override malformado é ignorado em produção e o global responde', function () {
    // Card mudo depois de uma consulta paga é pior que texto genérico. O shape quebrado é
    // problema do CI (DiagnosticoShapeGuardTest), não do cliente.
    registryDeTeste(new FonteDiagnosticoFake('fonte_quebrada', [
        620 => ['rotulo' => '', 'texto' => 'sem rótulo nenhum'],
    ]));

    $resolver = app(DiagnosticoFonteResolver::class);

    expect($resolver->override('fonte_quebrada', 620))->toBeNull()
        ->and($resolver->paraCard('fonte_quebrada', 620))->toBe($resolver->globalDe(620));
});

test('chave nula ou fonte inexistente nunca explode', function () {
    registryDeTeste();

    $resolver = app(DiagnosticoFonteResolver::class);

    expect($resolver->override(null, 620))->toBeNull()
        ->and($resolver->override('', 620))->toBeNull()
        ->and($resolver->override('fonte_que_nao_existe', 620))->toBeNull();
});

/**
 * REGRESSÃO DE TEXTO — snapshot do que uma fonte SEM override renderiza hoje. Esta feature é ponto
 * de extensão, não revisão de copy: se alguém "melhorar" um destes sem querer, o teste falha.
 * A asserção é sobre o card renderizado (o que o cliente lê), não sobre a tabela interna.
 */
test('fonte sem override renderiza exatamente o texto de hoje', function (int $codigo, string $status, string $rotulo, string $trecho) {
    $r = new App\Models\ConsultaResultado;
    $r->resultado_dados = [
        '_fontes_erro' => [
            'cndt' => ['origem' => 'infosimples', 'codigo' => $codigo, 'status' => $status, 'tentativas' => 0],
        ],
    ];

    $bloco = collect((new ResultadoDetalhePresenter)->blocos($r, ['cndt']))->firstWhere('chave', 'cndt');

    expect($bloco['badge']['label'])->toBe($rotulo)
        ->and($bloco['mensagem'])->toContain($trecho);
})->with([
    'configuração nossa' => [601, 'fatal', 'Indisponível (configuração)', 'problema de autenticação'],
    'parâmetro ausente' => [606, 'fatal', 'Consulta incompleta', 'seria cobrado de novo'],
    'dados recusados' => [608, 'erro_participante', 'Dados recusados pela origem', 'nome da mãe'],
    'órgão fora do ar' => [615, 'retry', 'Órgão fora do ar', 'fora do ar no momento'],
    'bloqueada na origem' => [620, 'erro_participante', 'Bloqueada na origem', 'autorização prévia no portal'],
]);

test('o 608 migrado para a fonte diz exatamente o mesmo que o global', function () {
    // A migração do `if ($codigo === 608)` do presenter para `AntecedentesPfFonte` não pode
    // mudar uma vírgula. Enquanto os dois textos existirem, este teste trava a divergência.
    $resolver = app(DiagnosticoFonteResolver::class);
    $daFonte = $resolver->override('antecedentes_pf', 608);

    expect($daFonte)->not->toBeNull()
        ->and($daFonte['rotulo'])->toBe($resolver->globalDe(608)['rotulo'])
        ->and($daFonte['texto'])->toBe($resolver->globalDe(608)['texto']);
});

<?php

use App\Services\Consultas\FonteRegistry;
use App\Support\NomeFonte;

test('resolve o rotulo do catalogo', function () {
    expect(NomeFonte::de('certidao_tjsp_falencias'))->toBe('Certidão de Falências e Recuperações: SAJ (TJSP)')
        ->and(NomeFonte::de('cnd_federal'))->toBe('CND Federal (Receita/PGFN)');
});

test('🔴 NUNCA devolve a chave crua — o identificador interno nao vai para o usuario', function () {
    // Foi o que um e-mail de cliente exibiu em 2026-08-30: "certidao_tjsp_falencias" no campo
    // Certidão, porque o worker rodava com config cache velho e o fallback era a própria chave.
    foreach (['certidao_tjsp_falencias', 'fonte_inexistente_qualquer', 'cnd_estadual'] as $chave) {
        expect(NomeFonte::de($chave))->not->toBe($chave)
            ->and(NomeFonte::de($chave))->not->toContain('_');
    }
});

test('humaniza a chave sem rotulo, com as siglas em caixa alta', function () {
    expect(NomeFonte::de('certidao_tjsp_novissima'))->toBe('Certidão TJSP Novissima')
        ->and(NomeFonte::de('cnd_municipal_xyz'))->toBe('CND Municipal Xyz')
        ->and(NomeFonte::de(''))->toBe('Consulta')
        ->and(NomeFonte::de(null))->toBe('Consulta');
});

test('toda fonte registrada tem rotulo de catalogo — humanizar e a rede, nao o padrao', function () {
    $sem = [];
    foreach (array_keys(app(FonteRegistry::class)->todas()) as $chave) {
        if (blank(config("consultas.fonte_nome.{$chave}"))) {
            $sem[] = $chave;
        }
    }

    expect($sem)->toBe([]);
});

test('🔴 o badge de progresso nunca mostra a chave: fallback do etapa_label e o NOME da fonte', function () {
    // O SSE exibiu `certidao_tjsp_criminal` no badge em 2026-08-30: o grupo da fonte não estava
    // entre as etapas daquele lote (montado com config cache velho) e `etapaParaFonte` usava a
    // CHAVE como rótulo de fallback.
    $job = new ReflectionClass(\App\Jobs\ProcessarConsultaJob::class);
    $instancia = $job->newInstanceWithoutConstructor();

    // Lote cujas etapas NÃO cobrem o grupo da fonte — é o caso que caía no fallback.
    $etapas = $job->getProperty('etapas');
    $etapas->setValue($instancia, [
        ['numero' => 1, 'chave' => 'inicializacao', 'label' => 'Preparando consulta'],
    ]);

    $metodo = $job->getMethod('etapaParaFonte');
    $metodo->setAccessible(true);
    [$numero, $label] = $metodo->invoke($instancia, 'certidao_tjsp_criminal');

    expect($label)->toBe('Certidão de Distribuição Criminal: SAJ (TJSP)')
        ->and($label)->not->toContain('_')
        ->and($numero)->toBe(1);
});

it('nome curto separa tribunal, grau e sistema, e cai no rótulo inteiro quando não conhece', function (string $chave, string $curto) {
    expect(NomeFonte::curto($chave))->toBe($curto);
})->with([
    ['pgfn_devedores', 'Dívida Ativa da União'],
    ['tjsp_esaj_primeiro_grau', 'TJSP, 1º Grau'],
    ['trf3_pje_primeiro_grau', 'Justiça Federal, TRF3, 1º Grau'],
    ['trf2_eproc_rj_primeiro_grau', 'Justiça Federal, TRF2 RJ, 1º Grau'],
    ['ceat_trt_digital_nacional_trt12', 'TRT12'],
    ['ceat_trt_nacional_trt2', 'TRT2, Processos Antigos'],
    ['pdpj_processos_stj', 'STJ'],
    ['pdpj_processos_tjsp_g2', 'TJSP, 2º Grau'],
]);

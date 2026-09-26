<?php

use App\Services\RiskScoreService;

/**
 * Limiar de cobertura do score: só é conclusivo com CND Federal + ≥2 certidões avaliadas.
 * Abaixo disso → 'inconclusivo' (evita "Baixo Risco" só com cadastro).
 */
beforeEach(function () {
    $this->svc = new RiskScoreService;
});

it('cobertura insuficiente quando só cadastral foi avaliado', function () {
    $scores = ['cadastral' => 0, 'cnd_federal' => null, 'cnd_estadual' => null, 'fgts' => null, 'trabalhista' => null];
    expect($this->svc->coberturaSuficiente($scores))->toBeFalse()
        ->and($this->svc->classificarComCobertura($scores))->toBe('inconclusivo');
});

it('cobertura insuficiente sem CND Federal, mesmo com 2 outras certidões', function () {
    $scores = ['cadastral' => 0, 'cnd_federal' => null, 'cnd_estadual' => 0, 'fgts' => 0, 'trabalhista' => null];
    expect($this->svc->coberturaSuficiente($scores))->toBeFalse()
        ->and($this->svc->classificarComCobertura($scores))->toBe('inconclusivo');
});

it('cobertura insuficiente com só a CND Federal (1 certidão)', function () {
    $scores = ['cadastral' => 0, 'cnd_federal' => 0, 'cnd_estadual' => null, 'fgts' => null, 'trabalhista' => null];
    expect($this->svc->coberturaSuficiente($scores))->toBeFalse()
        ->and($this->svc->classificarComCobertura($scores))->toBe('inconclusivo');
});

it('cobertura suficiente com CND Federal + 1 outra certidão → classificação numérica', function () {
    $scores = ['cadastral' => 0, 'cnd_federal' => 0, 'cnd_estadual' => 0, 'fgts' => null, 'trabalhista' => null];
    expect($this->svc->coberturaSuficiente($scores))->toBeTrue()
        ->and($this->svc->classificarComCobertura($scores))->toBe('baixo');
});

it('classifica risco alto quando federal irregular + estadual avaliadas', function () {
    // total renormalizado sobre federal(0.20)+estadual(0.15) = 70 → 'alto' (cadastral null p/ não diluir)
    $scores = ['cadastral' => null, 'cnd_federal' => 70, 'cnd_estadual' => 70, 'fgts' => null, 'trabalhista' => null];
    expect($this->svc->coberturaSuficiente($scores))->toBeTrue()
        ->and($this->svc->classificarComCobertura($scores))->toBe('alto');
});

it('nao_avaliado quando nada foi avaliado', function () {
    $scores = ['cadastral' => null, 'cnd_federal' => null, 'cnd_estadual' => null, 'fgts' => null, 'trabalhista' => null];
    expect($this->svc->classificarComCobertura($scores))->toBe('nao_avaliado');
});

it('label e cor do inconclusivo são explícitos e cinza', function () {
    expect($this->svc->getLabelClassificacao('inconclusivo'))->toBe('Consulta incompleta')
        ->and($this->svc->getCorClassificacao('inconclusivo'))->toBe('#9ca3af');
});

it('diz em linguagem de gente o que falta consultar para o risco sair', function () {
    $nada = ['cadastral' => 0, 'cnd_federal' => null, 'cnd_estadual' => null, 'fgts' => null, 'trabalhista' => null];
    $semFederal = ['cadastral' => 0, 'cnd_federal' => null, 'cnd_estadual' => 0, 'fgts' => 0, 'trabalhista' => null];
    $soFederal = ['cadastral' => 0, 'cnd_federal' => 0, 'cnd_estadual' => null, 'fgts' => null, 'trabalhista' => null];

    expect($this->svc->faltaParaConcluir($nada))->toBe('Para saber o risco, consulte a CND Federal e mais uma certidão (CND Estadual, FGTS ou CNDT).')
        ->and($this->svc->faltaParaConcluir($semFederal))->toBe('Para saber o risco, falta consultar a CND Federal.')
        ->and($this->svc->faltaParaConcluir($soFederal))->toBe('Para saber o risco, falta consultar mais uma certidão (CND Estadual, FGTS ou CNDT).')
        // Os três casos são mesmo incompletos pela regra — a frase não pode prometer menos que ela.
        ->and(array_map(fn ($s) => $this->svc->coberturaSuficiente($s), [$nada, $semFederal, $soFederal]))->toBe([false, false, false]);
});

// ---------- Piso de classificação por certidão positiva ----------

it('CND Estadual positiva isolada: score ponderado baixo (15) mas piso força alto', function () {
    // só estadual irregular; demais regulares → 70×0,15/0,70 = 15 (baixo numérico)
    $scores = ['cadastral' => 0, 'cnd_federal' => 0, 'cnd_estadual' => 70, 'fgts' => 0, 'trabalhista' => 0];
    expect($this->svc->calcularScoreTotal($scores))->toBe(15)
        ->and($this->svc->pisoPorCertidoes($scores))->toBe('alto')
        ->and($this->svc->classificarComCobertura($scores))->toBe('alto');

    $detalhamento = $this->svc->detalhar($scores);

    expect(collect($detalhamento)->sum('peso_efetivo_pct'))->toBe(100.0)
        ->and($detalhamento['cnd_estadual']['peso_base_pct'])->toBe(15.0)
        ->and($detalhamento['cnd_estadual']['peso_efetivo_pct'])->toBe(21.4)
        ->and($detalhamento['cnd_estadual']['contribuicao_pontos'])->toBe(15.0)
        ->and($detalhamento['cnd_estadual']['classificacao'])->toBe('alto')
        ->and($detalhamento['cnd_estadual']['hex'])->toBe('#dc2626');
});

it('CND Federal positiva isolada: piso alto (não fica baixo)', function () {
    $scores = ['cadastral' => 0, 'cnd_federal' => 70, 'cnd_estadual' => 0, 'fgts' => 0, 'trabalhista' => 0];
    expect($this->svc->classificarComCobertura($scores))->toBe('alto');
});

it('FGTS positiva isolada: piso médio', function () {
    $scores = ['cadastral' => 0, 'cnd_federal' => 0, 'cnd_estadual' => 0, 'fgts' => 50, 'trabalhista' => 0];
    expect($this->svc->pisoPorCertidoes($scores))->toBe('medio')
        ->and($this->svc->classificarComCobertura($scores))->toBe('medio');
});

it('CNDT positiva isolada: piso médio', function () {
    $scores = ['cadastral' => 0, 'cnd_federal' => 0, 'cnd_estadual' => 0, 'fgts' => 0, 'trabalhista' => 40];
    expect($this->svc->pisoPorCertidoes($scores))->toBe('medio')
        ->and($this->svc->classificarComCobertura($scores))->toBe('medio');
});

it('piso vence cobertura insuficiente: estadual positiva sem CND Federal não é inconclusivo', function () {
    // sem federal → cobertura insuficiente; mas há débito conhecido → 'alto', nunca 'inconclusivo'
    $scores = ['cadastral' => null, 'cnd_federal' => null, 'cnd_estadual' => 70, 'fgts' => null, 'trabalhista' => null];
    expect($this->svc->coberturaSuficiente($scores))->toBeFalse()
        ->and($this->svc->classificarComCobertura($scores))->toBe('alto');
});

it('cadastral INAPTA (100) força piso crítico', function () {
    $scores = ['cadastral' => 100, 'cnd_federal' => 0, 'cnd_estadual' => 0, 'fgts' => null, 'trabalhista' => null];
    expect($this->svc->pisoPorCertidoes($scores))->toBe('critico')
        ->and($this->svc->classificarComCobertura($scores))->toBe('critico');
});

it('tudo regular: sem piso e classificação numérica preservada', function () {
    $scores = ['cadastral' => 0, 'cnd_federal' => 0, 'cnd_estadual' => 0, 'fgts' => 0, 'trabalhista' => 0];
    expect($this->svc->pisoPorCertidoes($scores))->toBeNull()
        ->and($this->svc->classificarComCobertura($scores))->toBe('baixo');
});

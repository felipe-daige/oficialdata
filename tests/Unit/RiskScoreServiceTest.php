<?php

use App\Services\RiskScoreService;

beforeEach(function () {
    $this->svc = new RiskScoreService;
});

// ---------- subscores por categoria (shape ANINHADO real do resultado_dados) ----------

it('cadastral: ATIVA e regular (0), inapta e critico (100)', function () {
    expect($this->svc->calcularScores(['situacao_cadastral' => 'ATIVA'])['cadastral'])->toBe(0);
    expect($this->svc->calcularScores(['situacao_cadastral' => 'INAPTA'])['cadastral'])->toBe(100);
    expect($this->svc->calcularScores(['situacao_cadastral' => 'SUSPENSA'])['cadastral'])->toBe(50);
});

it('cadastral ausente e nao avaliado (null)', function () {
    expect($this->svc->calcularScores([])['cadastral'])->toBeNull();
});

it('cnd_federal negativa (shape aninhado) e regular (0)', function () {
    $scores = $this->svc->calcularScores(['cnd_federal' => ['status' => 'Negativa']]);
    expect($scores['cnd_federal'])->toBe(0);
});

it('cnd_federal positiva pura e irregular (penalidade 70)', function () {
    $scores = $this->svc->calcularScores(['cnd_federal' => ['status' => 'Positiva']]);
    expect($scores['cnd_federal'])->toBe(70);
});

it('cnd_federal INDISPONIVEL/indeterminada e nao avaliado (null), nunca irregular', function () {
    expect($this->svc->calcularScores(['cnd_federal' => ['status' => 'INDISPONIVEL']])['cnd_federal'])->toBeNull();
    expect($this->svc->calcularScores(['cnd_federal' => ['status' => 'Indeterminada']])['cnd_federal'])->toBeNull();
});

it('fgts REGULAR com conseguiu_emitir=false pontua como regular (0)', function () {
    // bug real: o FGTS volta status REGULAR + conseguiu_emitir=false; não pode virar null.
    $scores = $this->svc->calcularScores(['crf_fgts' => ['status' => 'REGULAR', 'conseguiu_emitir' => false]]);
    expect($scores['fgts'])->toBe(0);
});

it('subscores legados ficam nas 5 certidões fiscais (lidos por alertas e BI)', function () {
    $scores = $this->svc->calcularScores(['situacao_cadastral' => 'ATIVA']);
    expect(array_keys($scores))->toBe(['cadastral', 'cnd_federal', 'cnd_estadual', 'fgts', 'trabalhista']);
});

// A média ponderada, o piso por certidão e o detalhamento por peso deram lugar ao Score de Risco
// por eixos (13/11/2026) — testes em tests/Unit/Risco/.

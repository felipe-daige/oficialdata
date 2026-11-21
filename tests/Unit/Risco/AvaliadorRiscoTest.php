<?php

use App\Services\Risco\AvaliadorRisco;
use App\Services\Risco\Eixo;
use App\Services\Risco\Gravidade;
use App\Services\Risco\Sinal;
use App\Services\RiskScoreService;

uses(Tests\TestCase::class);

function sinal(string $eixo, string $gravidade, string $fonte = 'f', ?string $data = null): Sinal
{
    static $n = 0;

    return new Sinal($fonte.'_'.(++$n), $eixo, $gravidade, 'motivo '.$fonte, data: $data);
}

it('lote 997 sai crítico pelo crédito, com fiscal baixo e achado a favor', function () {
    $a = app(RiskScoreService::class)->avaliar(require base_path('tests/Fixtures/Risco/lote997.php'));

    expect($a['classificacao'])->toBe('critico')
        ->and($a['score_total'])->toBe(100)
        ->and($a['eixos']['credito']['classificacao'])->toBe('critico')
        ->and($a['eixos']['fiscal']['classificacao'])->toBe('baixo')
        ->and($a['a_favor'])->not->toBeEmpty();
});

it('o pior eixo vence: limpos não diluem um adverso', function () {
    $sinais = [sinal(Eixo::FISCAL, Gravidade::GRAVE)];
    for ($i = 0; $i < 10; $i++) {
        $sinais[] = sinal(Eixo::JUDICIAL, Gravidade::LIMPO);
    }
    $a = app(AvaliadorRisco::class)->avaliar($sinais, false);

    expect($a['classificacao'])->toBe('alto')
        ->and($a['score_total'])->toBe(70);
});

it('adversos extras somam 2 pontos cada, com teto de 10', function () {
    $tres = array_map(fn () => sinal(Eixo::JUDICIAL, Gravidade::MODERADO), range(1, 3));
    $oito = array_map(fn () => sinal(Eixo::JUDICIAL, Gravidade::MODERADO), range(1, 8));

    expect(app(AvaliadorRisco::class)->avaliar($tres, false)['eixos']['judicial']['score'])->toBe(44)
        ->and(app(AvaliadorRisco::class)->avaliar($oito, false)['eixos']['judicial']['score'])->toBe(50);
});

it('selo verde exige 2 eixos cobertos sem contar o cadastral', function () {
    $base = [
        new Sinal('situacao_cadastral', Eixo::CADASTRAL, Gravidade::LIMPO, 'ATIVA'),
        new Sinal('cnd_federal', Eixo::FISCAL, Gravidade::LIMPO, 'CND'),
        new Sinal('cndt', Eixo::FISCAL, Gravidade::LIMPO, 'CNDT'),
    ];
    $avaliador = app(AvaliadorRisco::class);

    expect($avaliador->avaliar($base, false)['classificacao'])->toBe('inconclusivo');
    expect($avaliador->avaliar([...$base, sinal(Eixo::JUDICIAL, Gravidade::LIMPO)], false)['classificacao'])->toBe('baixo');
});

it('cobertura fiscal: CND Federal + mais uma no CNPJ, só a Federal no CPF', function () {
    $federal = new Sinal('cnd_federal', Eixo::FISCAL, Gravidade::LIMPO, 'CND');
    $cndt = new Sinal('cndt', Eixo::FISCAL, Gravidade::LIMPO, 'CNDT');
    $avaliador = app(AvaliadorRisco::class);

    expect($avaliador->avaliar([$federal], false)['eixos']['fiscal']['coberto'])->toBeFalse()
        ->and($avaliador->avaliar([$federal, $cndt], false)['eixos']['fiscal']['coberto'])->toBeTrue()
        ->and($avaliador->avaliar([$federal], true)['eixos']['fiscal']['coberto'])->toBeTrue();
});

it('CPF regular com só a CND Federal é inconclusivo, com um eixo coberto', function () {
    $a = app(RiskScoreService::class)->avaliar([
        'cadastro_pf' => ['status' => 'REGULAR', 'situacao_cadastral' => 'REGULAR'],
        'cnd_federal' => ['status' => 'Negativa'],
    ]);

    expect($a['classificacao'])->toBe('inconclusivo')
        ->and($a['cobertura']['eixos_cobertos'])->toBe(['fiscal']);
});

it('sem resposta não cobre nem avalia o eixo', function () {
    $a = app(RiskScoreService::class)->avaliar(['cnd_federal' => ['status' => 'INDETERMINADO']]);

    expect($a['eixos']['fiscal']['classificacao'])->toBe('nao_consultado')
        ->and($a['eixos']['fiscal']['fontes_sem_resposta'])->toBe(1)
        ->and($a['classificacao'])->toBe('nao_avaliado')
        ->and($a['score_total'])->toBeNull();
});

it('marca o eixo desatualizado acima de 90 dias', function () {
    $velho = sinal(Eixo::JUDICIAL, Gravidade::LIMPO, 'f', now()->subDays(100)->toDateString());
    $novo = sinal(Eixo::FISCAL, Gravidade::LIMPO, 'f', now()->subDays(10)->toDateString());
    $a = app(AvaliadorRisco::class)->avaliar([$velho, $novo], false);

    expect($a['eixos']['judicial']['desatualizado'])->toBeTrue()
        ->and($a['eixos']['fiscal']['desatualizado'])->toBeFalse();
});

it('sempre devolve todos os eixos, não consultados quando sem sinal', function () {
    $a = app(AvaliadorRisco::class)->avaliar([], false);

    expect(array_keys($a['eixos']))->toBe(Eixo::TODOS)
        ->and(collect($a['eixos'])->pluck('classificacao')->unique()->all())->toBe(['nao_consultado'])
        ->and($a['classificacao'])->toBe('nao_avaliado');
});

it('diz quais eixos faltam para concluir', function () {
    $a = app(AvaliadorRisco::class)->avaliar([
        new Sinal('cnd_federal', Eixo::FISCAL, Gravidade::LIMPO, 'CND'),
        new Sinal('cndt', Eixo::FISCAL, Gravidade::LIMPO, 'CNDT'),
    ], false);

    expect($a['cobertura']['falta'])->toContain('Judicial')->toContain('Crédito')
        ->and($a['cobertura']['falta'])->not->toContain('Cadastral');
});

it('detalharEixos sem dado devolve sete linhas não consultadas', function () {
    $det = app(RiskScoreService::class)->detalharEixos(null);

    expect($det)->toHaveCount(7)
        ->and(collect($det)->pluck('avaliado')->unique()->all())->toBe([false])
        ->and(collect($det)->pluck('rotulo')->unique()->all())->toBe(['Não consultado']);
});

it('detalharEixos ordena pela visão do ator', function () {
    $a = app(RiskScoreService::class)->avaliar(require base_path('tests/Fixtures/Risco/lote997.php'));

    expect(array_key_first(app(RiskScoreService::class)->detalharEixos($a['eixos'], 'advogado')))->toBe('judicial')
        ->and(array_key_first(app(RiskScoreService::class)->detalharEixos($a['eixos'], 'contador')))->toBe('fiscal');
});

it('eixo consultado sem apontamento se lê "Sem apontamentos", não "Baixo Risco"', function () {
    $a = app(RiskScoreService::class)->avaliar(require base_path('tests/Fixtures/Risco/lote997.php'));

    expect(app(RiskScoreService::class)->detalharEixos($a['eixos'])['fiscal']['rotulo'])->toBe('Sem apontamentos');
});

it('inconclusivo se lê sem apontamentos no que foi consultado', function () {
    expect(app(RiskScoreService::class)->getLabelClassificacao('inconclusivo'))
        ->toBe('Sem apontamentos no que foi consultado');
});

it('metodologia lista os sete eixos e a regra de cobertura', function () {
    $m = app(RiskScoreService::class)->metodologiaEixos();

    expect(collect($m['eixos'])->pluck('label')->all())
        ->toBe(['Cadastral', 'Fiscal', 'Judicial', 'Crédito', 'Imóvel', 'Integridade', 'Ambiental'])
        ->and($m['cobertura'])->toContain('2 eixos')
        ->and($m['gravidades'])->not->toBeEmpty();
});

it('eixo imóvel conta para o selo e lidera a visão da imobiliária depois do crédito e do judicial', function () {
    $svc = app(RiskScoreService::class);
    $a = $svc->avaliar([
        'cnd_federal' => ['status' => 'Negativa'],
        'cndt' => ['status' => 'Negativa'],
        'leitura_matricula' => ['onus_vigentes' => [], 'onus_cancelados' => []],
    ]);

    expect($a['classificacao'])->toBe('baixo')
        ->and($a['cobertura']['eixos_cobertos'])->toContain('imovel')
        ->and(array_keys($svc->detalharEixos($a['eixos'], 'imobiliaria')))
        ->toBe(['credito', 'judicial', 'imovel', 'integridade', 'fiscal', 'cadastral', 'ambiental']);
});

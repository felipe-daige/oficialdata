<?php

use App\Services\Consultas\Fontes\Veicular\ConsultaVeicularNacionalFonte;
use Illuminate\Support\Facades\Http;

function fixtureVeicular(): array
{
    return json_decode(file_get_contents(base_path('tests/Fixtures/AppConsultaAi/consulta-veicular.json')), true);
}

it('normaliza_marca_modelo_restricoes_indicadores', function () {
    $fonte = new ConsultaVeicularNacionalFonte;
    $out = $fonte->normalizar(fixtureVeicular());
    $b = $out['veicular_base_nacional'];

    expect($out['consultas_realizadas'])->toBe(['veicular_base_nacional'])
        ->and($b['status_consulta'])->toBe('SUCESSO')
        ->and($b['marca'])->toBe('HONDA')
        ->and($b['modelo'])->toBe('CG 125 TITAN')
        ->and($b['placa'])->toBe('JYN-2637')
        ->and($b['uf'])->toBe('MT')
        ->and($b['anoFabricacao'])->toBe('1997')
        ->and($b['situacaoVeiculo'])->toBe('BAIXADO')
        ->and($b['restricoes'])->toBe(['BAIXA', 'SEM RESTRICAO'])
        ->and($b['rouboFurto'])->toBeFalse()
        ->and($b['renajud'])->toBeFalse()
        ->and($b)->toHaveKeys(['leilao', 'recall', 'sinistro']);
    expect($fonte->slug())->toBe('veicular/consulta-veicular')
        ->and($fonte->custoCreditos())->toBe(1.70);
});

it('veiculo_ausente_e_indeterminado', function () {
    $b = (new ConsultaVeicularNacionalFonte)->normalizar(['data' => ['retorno' => []]])['veicular_base_nacional'];
    expect($b['status_consulta'])->toBe('INDETERMINADO');
});

it('placa_invalida_recusa_sem_chamar', function () {
    Http::fake();
    $fonte = new ConsultaVeicularNacionalFonte;

    expect($fonte->aplicavelPara(['placa' => '123']))->toBeFalse()
        ->and($fonte->aplicavelPara(['placa' => 'JYN-2637']))->toBeTrue()
        ->and($fonte->params(['placa' => 'jyn-2637'])['documento'])->toBe('JYN2637');
    Http::assertNothingSent();
});

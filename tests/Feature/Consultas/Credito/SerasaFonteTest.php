<?php

use App\Models\User;
use App\Services\Consultas\Fontes\Credito\SerasaFonte;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Cria usuário: sem transação, as linhas ficavam no banco para os testes seguintes da suíte.
uses(RefreshDatabase::class);

function fixtureSerasa(): array
{
    return json_decode(file_get_contents(base_path('tests/Fixtures/AppConsultaAi/serasa-premium-v3.json')), true);
}

it('normaliza_score_e_restricoes', function () {
    $fonte = new SerasaFonte;
    $out = $fonte->normalizar(fixtureSerasa());
    $b = $out['serasa'];

    expect($out['consultas_realizadas'])->toBe(['serasa'])
        ->and($b['status'])->toBe('Positiva')
        ->and($b['status_consulta'])->toBe('SUCESSO')
        ->and($b['score']['valor'])->toBe(350)
        ->and($b['score']['faixa'])->toBe('high')
        ->and($b['score']['escala']['maximo'])->toBe(1000)
        ->and($b['resumo']['apontamentos'])->toBe(7)
        ->and($b['resumo']['protestos'])->toBe(5)
        ->and($b['restricoes']['protestos']['valor_total_centavos'])->toBe(1670981)
        ->and($b['restricoes']['refin']['registros'][0]['credor'])->toBe('NU FINANCEIRA S.A')
        ->and($b['restricoes']['acoes_judiciais'])->toBeNull()
        ->and($b['titular']['nome'])->toBe('MARIA APARECIDA DA SILVA')
        ->and($b['titular']['situacao_cadastral'])->toBe('REGULAR')
        ->and($b['socios'])->toHaveCount(4);
    expect($fonte->slug())->toBe('credito/serasa-premium-v3')
        ->and($fonte->custoCreditos())->toBe(4.0)
        ->and($fonte->aceitaPessoa())->toBe(['PF', 'PJ']);
});

it('sem_restricao_vira_negativa', function () {
    $raw = fixtureSerasa();
    $raw['data']['organizado']['resumo']['tem_restricao'] = false;
    $out = (new SerasaFonte)->normalizar($raw);

    expect($out['serasa']['status'])->toBe('Negativa')
        ->and($out['serasa']['nada_consta'])->toBeTrue()
        ->and($out['serasa']['status_consulta'])->toBe('NAO_ENCONTRADO');
});

it('sem_organizado_vira_indeterminado', function () {
    $raw = fixtureSerasa();
    unset($raw['data']['organizado']);

    expect((new SerasaFonte)->normalizar($raw)['serasa']['status'])->toBe('INDETERMINADO');
});

it('exige_deposito_bloqueia', function () {
    config()->set('advocacia.fontes_exigem_deposito', ['serasa']);
    // Saldo sem depósito: conta com R$ 0 paga no Pix da primeira consulta e não trava (20/11/2026).
    $user = User::factory()->create(['credits' => 10]);
    $fonte = new SerasaFonte;
    $alvo = ['documento' => '11144477735', 'user_id' => $user->id];

    expect($fonte->aplicavelPara($alvo))->toBeFalse()
        ->and($fonte->motivoIndisponivel($alvo))->toBe(\App\Support\Consultas\ExigeDeposito::MOTIVO)
        ->and($fonte->aplicavelPara(['documento' => '11144477735']))->toBeTrue();

    config()->set('advocacia.fontes_exigem_deposito', []);
    expect($fonte->aplicavelPara($alvo))->toBeTrue();
});

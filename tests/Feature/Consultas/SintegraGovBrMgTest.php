<?php

use App\Services\Consultas\Fontes\SintegraFonte;

/**
 * 🔴 SINTEGRA em MG exige LOGIN GOV.BR — o mesmo buraco que a CND Estadual fechou em 2026-08-28.
 *
 * Medido em produção em 2026-09-23 (lotes 734/735, alvo `09162318000143`, Betim/MG):
 *
 *   slug `sintegra/unificada` + `uf=MG` · `606` · **billable** · R$ 0,23
 *   errors: ["Um dos pares de parâmetros deve ser informado para login no gov.br:
 *            'login_cpf'/'login_senha' OU 'pkcs12_cert'/'pkcs12_pass'."]
 *
 * A unificada repassa para a SEFAZ-MG, que passou a exigir a credencial. Mesmos três casos da CND:
 * credencial vai nos params só nas UFs MEDIDAS, as outras não mudam, e sem credencial MG fica
 * INDISPONÍVEL (R$ 0) em vez de queimar o `606` faturado.
 */
beforeEach(function () {
    config()->set('consultas.sintegra.ufs_govbr', ['MG']);
    config()->set('consultas.govbr.login_cpf', '111.444.777-35');
    config()->set('consultas.govbr.login_senha', 'senha-de-sistema');
});

$alvoSintegraMg = ['documento' => '09162318000143', 'cnpj' => '09162318000143', 'uf' => 'MG'];
$alvoSintegraSp = ['documento' => '56012420000142', 'cnpj' => '56012420000142', 'uf' => 'SP'];

it('sintegra em MG manda a credencial GOV.BR sem mexer no alvo', function () use ($alvoSintegraMg) {
    $params = (new SintegraFonte)->params($alvoSintegraMg);

    expect($params['uf'])->toBe('MG')
        ->and($params['login_cpf'])->toBe('11144477735')
        ->and($params['login_senha'])->toBe('senha-de-sistema')
        ->and($params['cnpj'])->toBe('09162318000143');
});

it('sintegra nas demais UFs nao manda credencial', function () use ($alvoSintegraSp) {
    $params = (new SintegraFonte)->params($alvoSintegraSp);

    expect($params['uf'])->toBe('SP')
        ->and($params)->not->toHaveKey('login_cpf')
        ->and($params)->not->toHaveKey('login_senha');
});

it('sintegra sem credencial fica indisponivel em MG em vez de queimar o 606', function () use ($alvoSintegraMg) {
    config()->set('consultas.govbr.login_cpf', '');
    config()->set('consultas.govbr.login_senha', '');

    $fonte = new SintegraFonte;

    expect($fonte->aplicavelPara($alvoSintegraMg))->toBeFalse()
        ->and($fonte->motivoIndisponivel($alvoSintegraMg))->toContain('login GOV.BR');
});

it('sintegra sem credencial segue consultavel nas demais UFs', function () use ($alvoSintegraSp) {
    config()->set('consultas.govbr.login_cpf', '');
    config()->set('consultas.govbr.login_senha', '');

    expect((new SintegraFonte)->aplicavelPara($alvoSintegraSp))->toBeTrue();
});

<?php

// Retrocompatibilidade da env do trial: TRIAL_CREDITOS (legado, unidades) →
// saldo_reais (R$) na borda, sem mudar o valor silenciosamente num ambiente
// que não migrou. Ver config/trial.php.

function saldoReaisCom(array $env): float
{
    // O env() do Laravel lê de $_ENV/$_SERVER (adapters), não só de getenv/putenv — setar apenas
    // putenv não era visto e o config voltava o default (bug de teste). Sobrescreve os três e
    // restaura ao fim.
    $orig = [];
    foreach ($env as $k => $v) {
        $orig[$k] = ['env' => $_ENV[$k] ?? null, 'srv' => $_SERVER[$k] ?? null, 'put' => getenv($k)];
        if ($v === null) {
            putenv($k);
            unset($_ENV[$k], $_SERVER[$k]);
        } else {
            putenv("$k=$v");
            $_ENV[$k] = $v;
            $_SERVER[$k] = $v;
        }
    }

    // config/trial.php lê env() na hora — reavalia o arquivo.
    $valor = (require base_path('config/trial.php'))['saldo_reais'];

    foreach ($orig as $k => $o) {
        $o['put'] === false ? putenv($k) : putenv("$k={$o['put']}");
        $o['env'] === null ? ($_ENV = array_diff_key($_ENV, [$k => 0])) : ($_ENV[$k] = $o['env']);
        $o['srv'] === null ? ($_SERVER = array_diff_key($_SERVER, [$k => 0])) : ($_SERVER[$k] = $o['srv']);
    }

    return $valor;
}

it('usa TRIAL_SALDO_REAIS quando presente', function () {
    expect(saldoReaisCom(['TRIAL_SALDO_REAIS' => '15', 'TRIAL_CREDITOS' => null]))->toBe(15.0);
});

it('converte TRIAL_CREDITOS legado (×0,20) quando só a antiga existe', function () {
    // 60 unidades = R$ 12,00 — preserva o valor antigo do ambiente não migrado.
    expect(saldoReaisCom(['TRIAL_SALDO_REAIS' => null, 'TRIAL_CREDITOS' => '60']))->toBe(12.0);
});

it('a nova ganha da legada quando ambas existem', function () {
    expect(saldoReaisCom(['TRIAL_SALDO_REAIS' => '20', 'TRIAL_CREDITOS' => '60']))->toBe(20.0);
});

it('default R$20 quando nenhuma existe', function () {
    expect(saldoReaisCom(['TRIAL_SALDO_REAIS' => null, 'TRIAL_CREDITOS' => null]))->toBe(20.0);
});

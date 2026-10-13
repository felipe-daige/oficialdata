<?php

use App\Services\Correcao\MotorAtualizacaoJudicial;
use App\Services\Correcao\Regime\RegimeCalculo;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/** Regime determinístico p/ testar a agregação do Motor. */
function regimeStub(): RegimeCalculo
{
    return new class implements RegimeCalculo
    {
        public function aplicar(int $v, ?CarbonInterface $de, CarbonInterface $ate, bool $rende, ?CarbonInterface $deJuros = null): array
        {
            $corr = (int) round($v * 0.10);
            $juros = $rende ? (int) round(($v + $corr) * 0.05) : 0;

            return ['correcao_cents' => $corr, 'juros_cents' => $juros, 'indice_label' => 'X',
                'defasado' => false, 'corrigido_ate' => null, 'erro' => null];
        }

        public function rotulo(): string
        {
            return 'Stub';
        }

        public function baseLegal(): string
        {
            return 'Stub legal';
        }
    };
}

it('agrega débito, crédito e custas; crédito abate, custas só corrigem', function () {
    $lancamentos = [
        ['tipo' => 'debito', 'descricao' => 'Principal', 'valor_cents' => 100000, 'data' => '2024-01-01'],
        ['tipo' => 'credito', 'descricao' => 'Pagamento', 'valor_cents' => 50000, 'data' => '2024-01-01'],
        ['tipo' => 'custas', 'descricao' => 'Custas', 'valor_cents' => 20000, 'data' => '2024-01-01'],
    ];

    $m = (new MotorAtualizacaoJudicial)->calcular(regimeStub(), $lancamentos, Carbon::parse('2024-12-01'), [
        'multa_pct' => 10, 'multa_sobre_juros' => true,
        'tipo_sucumbenciais' => 'percentual', 'pct_sucumbenciais' => 10,
        'tipo_contratados' => 'fixo', 'contratados_fixo_cents' => 30000,
    ]);

    // débito: 100000 + 10% = 110000, juros 5% = 5500 → subtotal 115500.
    // crédito: 50000 + 10% = 55000, juros 5% = 2750 → subtotal 57750.
    // custas: 20000 + 10% = 22000, juros 0.
    expect($m['total_debitos_cents'])->toBe(115500)
        ->and($m['total_creditos_cents'])->toBe(57750)
        ->and($m['total_custas_cents'])->toBe(22000)
        ->and($m['juros_total_cents'])->toBe(2750)            // 5500 − 2750
        ->and($m['principal_atualizado_cents'])->toBe(57750)  // 115500 − 57750
        ->and($m['multa_cents'])->toBe(5775)                  // 10% de 57750
        ->and($m['sucumbenciais_cents'])->toBe(5775)          // 10% de 57750
        ->and($m['contratados_cents'])->toBe(30000)           // fixo
        ->and($m['total_geral_cents'])->toBe(85525)           // 57750 + 5775 + 22000
        ->and($m['linhas'][2]['juros_cents'])->toBe(0);       // custas sem juros
});

it('multa sem juros e honorários sobre a multa', function () {
    $lancamentos = [
        ['tipo' => 'debito', 'descricao' => 'Principal', 'valor_cents' => 100000, 'data' => '2024-01-01'],
        ['tipo' => 'credito', 'descricao' => 'Pagamento', 'valor_cents' => 50000, 'data' => '2024-01-01'],
    ];

    $m = (new MotorAtualizacaoJudicial)->calcular(regimeStub(), $lancamentos, Carbon::parse('2024-12-01'), [
        'multa_pct' => 10, 'multa_sobre_juros' => false, 'honorarios_sobre_multa' => true,
        'tipo_sucumbenciais' => 'percentual', 'pct_sucumbenciais' => 10,
    ]);

    // principal s/ juros = (110000 − 55000) = 55000 → multa 10% = 5500.
    // principal c/ juros = 57750 ; base honorários = 57750 + 5500 = 63250 → suc 10% = 6325.
    expect($m['multa_cents'])->toBe(5500)
        ->and($m['principal_atualizado_cents'])->toBe(57750)
        ->and($m['sucumbenciais_cents'])->toBe(6325);
});

it('sem data de atualização (ate null) ecoa o nominal e calcula honorários sobre ele', function () {
    $lancamentos = [
        ['tipo' => 'debito', 'descricao' => 'Principal', 'valor_cents' => 100000, 'data' => null],
    ];

    $m = (new MotorAtualizacaoJudicial)->calcular(regimeStub(), $lancamentos, null, [
        'tipo_sucumbenciais' => 'percentual', 'pct_sucumbenciais' => 10,
    ]);

    expect($m['principal_atualizado_cents'])->toBe(100000)
        ->and($m['juros_total_cents'])->toBe(0)
        ->and($m['sucumbenciais_cents'])->toBe(10000)
        ->and($m['linhas'][0]['correcao_cents'])->toBe(0);
});

it('"juros desde" mostra a data em que os juros de fato começam', function () {
    // Antes a coluna repetia só o campo digitado: em branco saía "—" com juros cobrados na linha,
    // e o leitor não sabia desde quando contavam.
    $m = (new MotorAtualizacaoJudicial)->calcular(regimeStub(), [
        ['tipo' => 'debito', 'valor_cents' => 100000, 'data' => '2024-01-10'],
        ['tipo' => 'debito', 'valor_cents' => 100000, 'data' => '2024-01-10', 'data_inicio_juros' => '2024-03-05'],
        ['tipo' => 'custas', 'valor_cents' => 20000, 'data' => '2024-01-10'],
    ], Carbon::parse('2024-12-01'), []);

    expect(array_column($m['linhas'], 'juros_desde'))->toBe(['2024-01-10', '2024-03-05', null]);
});

it('linha sem juros cobrados não ganha "juros desde"', function () {
    $semJuros = new class implements RegimeCalculo
    {
        public function aplicar(int $v, ?CarbonInterface $de, CarbonInterface $ate, bool $rende, ?CarbonInterface $deJuros = null): array
        {
            return ['correcao_cents' => 0, 'juros_cents' => 0, 'indice_label' => 'X', 'defasado' => false, 'corrigido_ate' => null, 'erro' => null];
        }

        public function rotulo(): string
        {
            return 'S';
        }

        public function baseLegal(): string
        {
            return 'S';
        }
    };

    $m = (new MotorAtualizacaoJudicial)->calcular($semJuros, [['tipo' => 'debito', 'valor_cents' => 100000, 'data' => '2024-01-10']], Carbon::parse('2024-12-01'), []);

    expect($m['linhas'][0]['juros_desde'])->toBeNull()
        ->and($m['linhas'][0]['trechos'])->toBe([]);
});

it('avisos do regime chegam à memória, sem repetir', function () {
    // Trecho sem série (ex.: poupança antes de 2012) tem de aparecer nas Ressalvas do PDF — antes
    // o valor saía nominal e ninguém sabia.
    $regime = new class implements RegimeCalculo
    {
        public function aplicar(int $v, ?CarbonInterface $de, CarbonInterface $ate, bool $rende, ?CarbonInterface $deJuros = null): array
        {
            return ['correcao_cents' => 0, 'juros_cents' => 0, 'indice_label' => 'X', 'defasado' => false,
                'corrigido_ate' => null, 'erro' => null, 'avisos' => ['Poupança (BCB) não tem número para 06/2010.']];
        }

        public function rotulo(): string
        {
            return 'Stub';
        }

        public function baseLegal(): string
        {
            return 'Stub';
        }
    };

    $m = (new MotorAtualizacaoJudicial)->calcular($regime, [
        ['tipo' => 'debito', 'valor_cents' => 1000, 'data' => '2010-06-10'],
        ['tipo' => 'debito', 'valor_cents' => 2000, 'data' => '2010-06-20'],
    ], Carbon::parse('2024-12-01'), []);

    expect($m['avisos'])->toBe(['Poupança (BCB) não tem número para 06/2010.']);
});

// ─── Honorários do cumprimento (art. 523) e total devido ─────────────────────

it('honorários do cumprimento (523): % sobre o principal, sem multa e sem sucumbência', function () {
    // Principal: 100000 → corrigido 110000 + juros 5500 = 115500.
    $r = (new MotorAtualizacaoJudicial)->calcular(
        regimeStub(),
        [['tipo' => 'debito', 'descricao' => 'Condenação', 'valor_cents' => 100000, 'data' => '2024-01-01']],
        Carbon::parse('2024-12-01'),
        [
            'multa_pct' => 10, 'multa_sobre_juros' => true, 'honorarios_sobre_multa' => false,
            'tipo_sucumbenciais' => 'percentual', 'pct_sucumbenciais' => 10,
            'pct_cumprimento' => 10,
        ],
    );

    expect($r['principal_atualizado_cents'])->toBe(115500)
        ->and($r['multa_cents'])->toBe(11550)
        ->and($r['sucumbenciais_cents'])->toBe(11550)
        ->and($r['cumprimento_cents'])->toBe(11550)
        // total_geral não muda de significado: principal + multa + custas, sem honorários.
        ->and($r['total_geral_cents'])->toBe(115500 + 11550)
        ->and($r['total_devido_cents'])->toBe(115500 + 11550 + 11550 + 11550);
});

it('cumprimento ignora honorarios_sobre_multa (decisão ii) e contratados ficam fora do total devido', function () {
    $r = (new MotorAtualizacaoJudicial)->calcular(
        regimeStub(),
        [['tipo' => 'debito', 'descricao' => 'Condenação', 'valor_cents' => 100000, 'data' => '2024-01-01']],
        Carbon::parse('2024-12-01'),
        ['multa_pct' => 10, 'honorarios_sobre_multa' => true, 'pct_cumprimento' => 10, 'pct_contratados' => 20],
    );

    expect($r['cumprimento_cents'])->toBe(11550)          // base 115500, sem a multa
        ->and($r['contratados_cents'])->toBe(25410)       // (115500 + 11550) × 20%
        ->and($r['total_devido_cents'])->toBe(115500 + 11550 + 11550);
});

it('sem pct_cumprimento a verba é zero e total_devido = total_geral + sucumbenciais', function () {
    $r = (new MotorAtualizacaoJudicial)->calcular(
        regimeStub(),
        [['tipo' => 'debito', 'descricao' => 'X', 'valor_cents' => 100000, 'data' => '2024-01-01']],
        Carbon::parse('2024-12-01'),
        ['pct_sucumbenciais' => 10],
    );

    expect($r['cumprimento_cents'])->toBe(0)
        ->and($r['total_devido_cents'])->toBe($r['total_geral_cents'] + $r['sucumbenciais_cents']);
});

it('juros_desde da linha é o que o regime informa (juros podem começar antes da data-base)', function () {
    $regime = new class implements RegimeCalculo
    {
        public function aplicar(int $v, ?CarbonInterface $de, CarbonInterface $ate, bool $rende, ?CarbonInterface $deJuros = null): array
        {
            return ['correcao_cents' => 0, 'juros_cents' => 500, 'indice_label' => 'X', 'defasado' => false,
                'corrigido_ate' => null, 'erro' => null, 'juros_desde' => '2023-10-17'];
        }

        public function rotulo(): string
        {
            return 'Stub';
        }

        public function baseLegal(): string
        {
            return 'Stub';
        }
    };

    $r = (new MotorAtualizacaoJudicial)->calcular(
        $regime,
        [['tipo' => 'debito', 'descricao' => 'Dano moral', 'valor_cents' => 100000, 'data' => '2024-11-06', 'data_inicio_juros' => '2023-10-17']],
        Carbon::parse('2025-01-31'),
        [],
    );

    expect($r['linhas'][0]['juros_desde'])->toBe('2023-10-17');
});

it('regime que corta os juros na data-base avisa quando a data dos juros é anterior', function () {
    $r = (new MotorAtualizacaoJudicial)->calcular(
        regimeStub(),
        [['tipo' => 'debito', 'descricao' => 'X', 'valor_cents' => 100000, 'data' => '2024-01-01', 'data_inicio_juros' => '2023-06-01']],
        Carbon::parse('2024-12-01'),
        [],
    );

    expect(implode(' ', $r['avisos']))->toContain('Juros de 01/06/2023 a 01/01/2024 não entraram');
});

it('custas_na_base_523: multa e honorários do 523 incidem sobre principal + custas; sucumbência não', function () {
    // Principal 100000 → 115500. Custas 20000 → 22000 (só correção). Base do 523 = 137500.
    $r = (new MotorAtualizacaoJudicial)->calcular(
        regimeStub(),
        [
            ['tipo' => 'debito', 'descricao' => 'Condenação', 'valor_cents' => 100000, 'data' => '2024-01-01'],
            ['tipo' => 'custas', 'descricao' => 'Custas iniciais', 'valor_cents' => 20000, 'data' => '2024-01-01'],
        ],
        Carbon::parse('2024-12-01'),
        [
            'multa_pct' => 10, 'multa_sobre_juros' => true, 'pct_cumprimento' => 10,
            'tipo_sucumbenciais' => 'percentual', 'pct_sucumbenciais' => 10,
            'custas_na_base_523' => true,
        ],
    );

    expect($r['total_custas_cents'])->toBe(22000)
        ->and($r['multa_cents'])->toBe(13750)
        ->and($r['cumprimento_cents'])->toBe(13750)
        ->and($r['sucumbenciais_cents'])->toBe(11550)
        ->and($r['total_devido_cents'])->toBe(115500 + 22000 + 13750 + 13750 + 11550);
});

it('sem custas_na_base_523 (modo avançado) as custas ficam fora da base da multa e do 523', function () {
    $r = (new MotorAtualizacaoJudicial)->calcular(
        regimeStub(),
        [
            ['tipo' => 'debito', 'descricao' => 'Condenação', 'valor_cents' => 100000, 'data' => '2024-01-01'],
            ['tipo' => 'custas', 'descricao' => 'Custas', 'valor_cents' => 20000, 'data' => '2024-01-01'],
        ],
        Carbon::parse('2024-12-01'),
        ['multa_pct' => 10, 'pct_cumprimento' => 10],
    );

    expect($r['multa_cents'])->toBe(11550)->and($r['cumprimento_cents'])->toBe(11550);
});

it('custas com rende_juros: juros entram nas custas e no total, separados dos juros da condenação', function () {
    $r = (new MotorAtualizacaoJudicial)->calcular(
        regimeStub(),
        [
            ['tipo' => 'debito', 'descricao' => 'Condenação', 'valor_cents' => 100000, 'data' => '2024-01-01'],
            ['tipo' => 'custas', 'descricao' => 'Custas', 'valor_cents' => 20000, 'data' => '2024-01-01', 'rende_juros' => true],
        ],
        Carbon::parse('2024-12-01'),
        ['multa_pct' => 10, 'custas_na_base_523' => true],
    );

    // custas: 20000 + 10% = 22000, juros 5% = 1100.
    expect($r['linhas'][1]['juros_cents'])->toBe(1100)
        ->and($r['juros_custas_cents'])->toBe(1100)
        ->and($r['total_custas_cents'])->toBe(23100)
        ->and($r['juros_total_cents'])->toBe(5500)
        ->and($r['multa_cents'])->toBe((int) round((115500 + 23100) * 0.10));
});

it('débito com rende_juros false não rende juros (verba sem juros moratórios)', function () {
    $r = (new MotorAtualizacaoJudicial)->calcular(
        regimeStub(),
        [['tipo' => 'debito', 'descricao' => 'X', 'valor_cents' => 100000, 'data' => '2024-01-01', 'rende_juros' => false]],
        Carbon::parse('2024-12-01'),
        [],
    );

    expect($r['juros_total_cents'])->toBe(0)->and($r['principal_atualizado_cents'])->toBe(110000);
});

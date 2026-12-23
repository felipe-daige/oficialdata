<?php

/*
 * Saídas do motor de cálculo para os PDFs da Peça Jurídica, montadas à mão no formato que
 * `MotorAtualizacaoJudicial` e `MotorCustoProcesso` devolvem. O PDF só lê essas chaves: medir a
 * folha não precisa de índice econômico nem de banco.
 */

$linha = function (string $descricao, string $tipo, string $data, int $original, float $fator, float $juros, ?string $jurosDesde = null, string $indice = 'ipca', string $ate = '2026-11'): array {
    $corrigido = (int) round($original * $fator);
    $centavosJuros = in_array($tipo, ['custas', 'despesas'], true) ? 0 : (int) round($corrigido * $juros / 100);
    $mesDe = date('Y-m', strtotime($data.' -1 month'));

    return [
        'descricao' => $descricao,
        'tipo' => $tipo,
        'data' => $data,
        'data_inicio_juros' => $jurosDesde,
        'vencimento' => null,
        'valor_original_cents' => $original,
        'indice_label' => strtoupper($indice),
        'correcao_cents' => $corrigido - $original,
        'valor_corrigido_cents' => $corrigido,
        'juros_cents' => $centavosJuros,
        'subtotal_cents' => $corrigido + $centavosJuros,
        'juros_desde' => $centavosJuros ? ($jurosDesde ?? $data) : null,
        'trechos' => [[
            'indice' => $indice,
            'mes_de' => $mesDe,
            'indice_de' => 6543.21,
            'mes_ate' => $ate,
            'indice_ate' => round(6543.21 * $fator, 2),
            'fator' => round(6543.21 * $fator, 2) / 6543.21,
        ]],
    ];
};

$totais = function (array $linhas, array $form, array $extra = []): array {
    $debCorr = $jurosDeb = $credCorr = $jurosCred = $custas = 0;
    foreach ($linhas as $l) {
        match ($l['tipo']) {
            'credito' => [$credCorr += $l['valor_corrigido_cents'], $jurosCred += $l['juros_cents']],
            'custas', 'despesas' => $custas += $l['subtotal_cents'],
            default => [$debCorr += $l['valor_corrigido_cents'], $jurosDeb += $l['juros_cents']],
        };
    }
    $principal = $debCorr + $jurosDeb - $credCorr - $jurosCred;
    $base523 = $principal + (! empty($form['custas_na_base_523']) ? $custas : 0);
    $multa = (int) round(max(0, $base523) * (float) ($form['multa_pct'] ?? 0) / 100);
    $sucumbencia = (int) round(max(0, $principal) * (float) ($form['pct_sucumbenciais'] ?? 0) / 100);
    $cumprimento = (int) round(max(0, $base523) * (float) ($form['pct_cumprimento'] ?? 0) / 100);

    return $extra + [
        'linhas' => $linhas,
        'total_custas_cents' => $custas,
        'juros_custas_cents' => 0,
        'juros_total_cents' => $jurosDeb - $jurosCred,
        'multa_cents' => $multa,
        'principal_atualizado_cents' => $principal,
        'sucumbenciais_cents' => $sucumbencia,
        'contratados_cents' => 0,
        'cumprimento_cents' => $cumprimento,
        'total_geral_cents' => $principal + $multa + $custas,
        'total_devido_cents' => $principal + $multa + $custas + $sucumbencia + $cumprimento,
        'regime_label' => 'IPCA + Taxa Legal',
        'base_legal' => 'Lei 14.905/2024; Código Civil, arts. 389 e 406.',
        'defasado' => false,
        'corrigido_ate' => '11/2026',
        'avisos' => [],
        'erro' => null,
    ];
};

return [
    'execucao' => function () use ($linha, $totais): array {
        $form = ['titulo' => 'Execução do contrato', 'regime' => 'taxa_legal', 'data_correcao' => '2026-12-15',
            'pct_sucumbenciais' => 10, 'tipo_sucumbenciais' => 'percentual', 'numero_processo' => '1008456-31.2025.8.26.0100'];
        $linhas = [
            $linha('Parcela 1 do contrato', 'debito', '2025-03-10', 4_850_000, 1.0712, 14.31),
            $linha('Parcela 2 do contrato', 'debito', '2025-04-10', 4_850_000, 1.0655, 13.12),
            $linha('Pagamento parcial', 'credito', '2025-08-22', 3_000_000, 1.0371, 7.81),
            $linha('Custas iniciais', 'custas', '2025-09-10', 486_000, 1.0194, 0),
        ];

        return [$form, $totais($linhas, $form)];
    },

    'cumprimento' => function () use ($linha, $totais): array {
        $form = ['titulo' => 'Cumprimento de sentença', 'regime' => 'personalizado', 'data_correcao' => '2026-12-15',
            'fases' => [['data_inicio' => '2024-01-01', 'indice' => 'ipca', 'juros_indice' => 'taxa_legal']],
            'multa_pct' => 10, 'pct_cumprimento' => 10, 'pct_sucumbenciais' => 15, 'tipo_sucumbenciais' => 'percentual',
            'custas_na_base_523' => true,
            'respostas_assistente' => ['fluxo' => 'sentenca', 'respostas' => ['data_intimacao' => '2026-10-20', 'intimado_523' => true]]];
        $linhas = [
            $linha('Dano moral', 'debito', '2025-06-12', 2_000_000, 1.0521, 9.84, '2024-09-03'),
            $linha('Dano material, conserto do veículo', 'debito', '2024-08-15', 1_234_590, 1.0874, 21.42, '2024-09-03'),
            $linha('Custas iniciais', 'custas', '2024-09-03', 98_765, 1.0821, 0),
        ];

        return [$form, $totais($linhas, $form)];
    },

    'limite' => function (int $quantos = 58) use ($linha, $totais): array {
        $form = ['titulo' => 'Execução de títulos', 'regime' => 'personalizado', 'data_correcao' => '2026-12-15',
            'fases' => [
                ['data_inicio' => '2019-01-01', 'indice' => 'ipcae', 'juros_taxa_mensal' => 1],
                ['data_inicio' => '2024-08-30', 'indice' => 'ipca', 'juros_indice' => 'taxa_legal'],
            ],
            'multa_pct' => 10, 'pct_sucumbenciais' => 10, 'tipo_sucumbenciais' => 'percentual'];
        $linhas = [];
        for ($i = 0; $i < $quantos; $i++) {
            $data = date('Y-m-d', strtotime('2019-02-05 +'.($i * 31).' days'));
            $descricao = $i % 7 === 3
                ? 'Duplicata mercantil '.(4100 + $i).', vencida e protestada no 2º Tabelionato de Protesto de Letras e Títulos da Capital'
                : 'Duplicata mercantil '.(4100 + $i);
            $linhas[] = $linha($descricao, $i % 13 === 12 ? 'credito' : 'debito', $data, 1_456_789_012 + $i * 1_000_003, 1.2 - $i * .002, 61.4 - $i * .9);
        }

        return [$form, $totais($linhas, $form, ['defasado' => true, 'corrigido_ate' => '10/2026',
            'avisos' => ['A Taxa Legal (Lei 14.905) só vale a partir de 30/08/2024; para o período anterior considere o Tema 810.']])];
    },

    'custo' => function (int $meses = 18, int $linhas = 6) {
        $base = [
            ['categoria' => 'equipe', 'categoria_label' => 'Equipe', 'descricao' => 'Sócia responsável', 'tipo' => 'hora', 'quantidade' => 1, 'horas' => 2, 'frequencia' => 'semana', 'valor_unit_cents' => 45_000, 'mes_inicio' => 1, 'reembolsavel' => false, 'alocacao_pct' => 100],
            ['categoria' => 'equipe', 'categoria_label' => 'Equipe', 'descricao' => 'Advogados associados', 'tipo' => 'hora', 'quantidade' => 2, 'horas' => 1.5, 'frequencia' => 'dia', 'valor_unit_cents' => 18_000, 'mes_inicio' => 1, 'reembolsavel' => false, 'alocacao_pct' => 50],
            ['categoria' => 'judicial', 'categoria_label' => 'Custos judiciais', 'descricao' => 'Perito contábil', 'tipo' => 'avulso', 'quantidade' => 1, 'horas' => 0, 'frequencia' => null, 'valor_unit_cents' => 1_850_000, 'mes_inicio' => 6, 'reembolsavel' => true, 'alocacao_pct' => 100],
            ['categoria' => 'deslocamento', 'categoria_label' => 'Deslocamento', 'descricao' => 'Audiências em Campinas', 'tipo' => 'avulso', 'quantidade' => 3, 'horas' => 0, 'frequencia' => null, 'valor_unit_cents' => 42_000, 'mes_inicio' => 10, 'reembolsavel' => true, 'alocacao_pct' => 100],
            ['categoria' => 'escritorio', 'categoria_label' => 'Escritório', 'descricao' => 'Acompanhamento processual', 'tipo' => 'recorrente', 'quantidade' => 1, 'horas' => 0, 'frequencia' => 'mes', 'valor_unit_cents' => 15_000, 'mes_inicio' => 1, 'reembolsavel' => false, 'alocacao_pct' => 100],
            ['categoria' => 'equipe', 'categoria_label' => 'Equipe', 'descricao' => 'Estagiário', 'tipo' => 'hora', 'quantidade' => 1, 'horas' => 12, 'frequencia' => 'total', 'valor_unit_cents' => 6_000, 'mes_inicio' => 3, 'reembolsavel' => false, 'alocacao_pct' => 100],
        ];
        $diasUteis = 21;
        $semanas = 4.33;
        $saida = [];
        $fluxo = array_fill(1, $meses, 0);
        for ($i = 0; $i < $linhas; $i++) {
            $l = $base[$i % count($base)];
            if ($i >= count($base)) {
                $l['descricao'] .= ' '.intdiv($i, count($base));
                $l['mes_inicio'] = 1 + ($i * 7) % $meses;
            }
            $avulso = $l['tipo'] === 'avulso' || $l['frequencia'] === 'total';
            $mesesEfetivos = $avulso ? 1 : $meses - $l['mes_inicio'] + 1;
            $horasMes = match ($l['frequencia']) {
                'dia' => $l['horas'] * $diasUteis, 'semana' => $l['horas'] * $semanas, 'mes' => $l['horas'], default => $l['horas'],
            };
            $horasTotais = $l['tipo'] === 'hora' ? round($l['quantidade'] * $horasMes * ($avulso ? 1 : $mesesEfetivos), 2) : 0;
            $bruto = match ($l['tipo']) {
                'hora' => (int) round($horasTotais * $l['valor_unit_cents']),
                'recorrente' => $l['quantidade'] * $l['valor_unit_cents'] * $mesesEfetivos,
                default => $l['quantidade'] * $l['valor_unit_cents'],
            };
            $total = (int) round($bruto * $l['alocacao_pct'] / 100);
            for ($m = $l['mes_inicio']; $m < $l['mes_inicio'] + $mesesEfetivos; $m++) {
                $fluxo[$m] += intdiv($total, $mesesEfetivos);
            }
            $saida[] = $l + ['meses_efetivos' => $mesesEfetivos, 'recortado' => false, 'horas_totais' => $horasTotais, 'bruto_cents' => $bruto, 'total_cents' => $total, 'detalhe' => ''];
        }
        $total = array_sum(array_column($saida, 'total_cents'));
        $reembolso = array_sum(array_map(fn ($l) => $l['reembolsavel'] ? $l['total_cents'] : 0, $saida));
        $categorias = [];
        foreach ($saida as $l) {
            $categorias[$l['categoria']] ??= ['categoria' => $l['categoria'], 'label' => $l['categoria_label'], 'linhas' => 0, 'horas' => 0, 'total_cents' => 0];
            $categorias[$l['categoria']]['linhas']++;
            $categorias[$l['categoria']]['horas'] += $l['horas_totais'];
            $categorias[$l['categoria']]['total_cents'] += $l['total_cents'];
        }
        $acumulado = 0;
        $form = ['titulo' => 'Ação revisional, Construtora Horizonte', 'numero_processo' => '5012345-67.2026.8.26.0114',
            'descricao' => 'Revisão de contrato de empreitada com perícia contábil e três audiências presenciais.',
            'observacoes' => 'Valores de hora conforme tabela interna de 2026.', 'duracao_meses' => $meses, 'dias_uteis_mes' => $diasUteis, 'semanas_mes' => $semanas];

        return [$form, [
            'linhas' => $saida,
            'por_categoria' => array_values(array_map(fn ($c) => $c + ['pct' => round($c['total_cents'] * 100 / max(1, $total), 1)], $categorias)),
            'horas_totais' => array_sum(array_column($saida, 'horas_totais')),
            'total_cents' => $total,
            'total_reembolsavel_cents' => $reembolso,
            'custo_liquido_cents' => $total - $reembolso,
            'media_mensal_cents' => intdiv($total, max(1, $meses)),
            'fluxo_mensal' => array_map(function ($m) use ($fluxo, &$acumulado) {
                $acumulado += $fluxo[$m];

                return ['mes' => $m, 'total_cents' => $fluxo[$m], 'acumulado_cents' => $acumulado];
            }, array_keys($fluxo)),
            'duracao_meses' => $meses,
            'dias_uteis_mes' => $diasUteis,
            'semanas_mes' => $semanas,
            'avisos' => [],
        ]];
    },
];

<?php

// Bônus de qualificação — substitui o trial automático de signup. Spec:
// docs/produtos/bonus-qualificacao.md. View, validação e serviço leem daqui; nenhum valor é
// digitado em outro lugar.
return [
    'valor_formulario' => (float) env('BONUS_QUALIFICACAO_FORMULARIO', 10),
    'teto_atendimento' => (float) env('BONUS_QUALIFICACAO_TETO_ATENDIMENTO', 40),
    'validade_dias' => (int) env('BONUS_QUALIFICACAO_VALIDADE_DIAS', 30),

    'opcoes' => [
        'ferramenta_atual' => [
            'jusbrasil' => 'Jusbrasil', 'jusfy' => 'Jusfy', 'despachante' => 'Despachante',
            'manual' => 'Planilha ou manual', 'outra' => 'Outra ferramenta', 'nenhuma' => 'Nenhuma',
        ],
        'gasto_mensal' => [
            'zero' => 'Nada', 'ate_100' => 'Até R$ 100', '100_500' => 'R$ 100 a R$ 500',
            '500_2000' => 'R$ 500 a R$ 2.000', 'acima_2000' => 'Acima de R$ 2.000',
        ],
        'tamanho_operacao' => [
            'ate_10' => 'Até 10', '11_50' => '11 a 50', '51_200' => '51 a 200', 'acima_200' => 'Mais de 200',
        ],
        'usuarios' => [
            'so_eu' => 'Só eu', '2_5' => '2 a 5', '6_20' => '6 a 20', 'acima_20' => 'Mais de 20',
        ],
        'consultas_prioritarias' => [
            'certidoes' => 'Certidões', 'processos' => 'Processos', 'bens' => 'Bens e imóveis',
            'cnpj_fiscal' => 'CNPJ e situação fiscal', 'notas' => 'Notas fiscais e SPED',
        ],
        'decisor' => [
            'eu' => 'Eu decido', 'socio' => 'Decido com sócio', 'outra_pessoa' => 'Outra pessoa decide',
        ],
        'prazo_decisao' => [
            'este_mes' => 'Este mês', 'ate_3_meses' => 'Nos próximos 3 meses', 'pesquisando' => 'Só pesquisando',
        ],
        'como_conheceu' => [
            'indicacao' => 'Indicação', 'google' => 'Google', 'instagram' => 'Instagram',
            'anuncio' => 'Anúncio', 'linkedin' => 'LinkedIn', 'outro' => 'Outro',
        ],
        'dias' => ['seg' => 'Seg', 'ter' => 'Ter', 'qua' => 'Qua', 'qui' => 'Qui', 'sex' => 'Sex'],
        'turnos' => ['manha' => 'Manhã', 'tarde' => 'Tarde', 'noite' => 'Noite'],
    ],
];

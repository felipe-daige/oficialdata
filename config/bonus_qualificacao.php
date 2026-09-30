<?php

// Bônus de qualificação — substitui o trial automático de signup. Spec:
// docs/produtos/bonus-qualificacao.md. View, validação, fila do admin e serviço leem daqui;
// nenhum valor nem pergunta é digitado em outro lugar.
return [
    'valor_formulario' => (float) env('BONUS_QUALIFICACAO_FORMULARIO', 10),
    // 2º degrau, só depois da conversa (reunião ou WhatsApp). Era 40 até 2026-09-30.
    'teto_atendimento' => (float) env('BONUS_QUALIFICACAO_TETO_ATENDIMENTO', 30),
    'validade_dias' => (int) env('BONUS_QUALIFICACAO_VALIDADE_DIAS', 30),

    // Blocos do formulário, na ordem em que aparecem.
    'secoes' => [
        'voce' => 'Sobre você',
        'consultas' => 'Suas consultas hoje',
        'conversa' => 'Contratação e conversa',
    ],

    /*
     * Perguntas de escolha. `multipla` = checkbox (resposta gravada como lista). `se` = só aparece
     * (e só é obrigatória) quando a área marcada inclui aquele valor. Chave de opção é o que fica
     * gravado em `trial_qualificacoes.respostas`: renomear chave quebra a leitura dos envios antigos
     * — acrescente, não troque.
     */
    'perguntas' => [
        'area_atuacao' => [
            'secao' => 'voce', 'multipla' => true,
            'pergunta' => 'Em que área você trabalha?',
            'opcoes' => [
                'advocacia' => 'Advocacia', 'contabilidade' => 'Contabilidade',
                'imobiliaria' => 'Imobiliária ou corretagem', 'empresa' => 'Jurídico ou fiscal de uma empresa',
                'outra' => 'Outra',
            ],
        ],
        'especialidades' => [
            'secao' => 'voce', 'multipla' => true, 'se' => 'advocacia',
            'pergunta' => 'Quais áreas do direito você atende?',
            'opcoes' => [
                'civel' => 'Cível', 'trabalhista' => 'Trabalhista', 'familia' => 'Família e sucessões',
                'credito' => 'Execução e recuperação de crédito', 'empresarial' => 'Empresarial',
                'imobiliario' => 'Imobiliário', 'tributario' => 'Tributário', 'criminal' => 'Criminal',
                'previdenciario' => 'Previdenciário',
            ],
        ],
        'regimes_clientes' => [
            'secao' => 'voce', 'multipla' => true, 'se' => 'contabilidade',
            'pergunta' => 'Em que regime estão os seus clientes?',
            'opcoes' => [
                'mei' => 'MEI', 'simples' => 'Simples Nacional', 'presumido' => 'Lucro Presumido', 'real' => 'Lucro Real',
            ],
        ],
        'operacoes_imobiliarias' => [
            'secao' => 'voce', 'multipla' => true, 'se' => 'imobiliaria',
            'pergunta' => 'Com que tipo de negócio você trabalha?',
            'opcoes' => [
                'venda' => 'Venda de imóveis usados', 'lancamentos' => 'Lançamentos', 'locacao' => 'Locação',
                'administracao' => 'Administração de carteira',
            ],
        ],
        'tamanho_operacao' => [
            'secao' => 'voce',
            'pergunta' => 'Quantos clientes, CNPJs ou processos você acompanha?',
            'opcoes' => ['ate_10' => 'Até 10', '11_50' => '11 a 50', '51_200' => '51 a 200', 'acima_200' => 'Mais de 200'],
        ],
        'usuarios' => [
            'secao' => 'voce',
            'pergunta' => 'Quantas pessoas usariam a plataforma?',
            'opcoes' => ['so_eu' => 'Só eu', '2_5' => '2 a 5', '6_20' => '6 a 20', 'acima_20' => 'Mais de 20'],
        ],
        'consultas_prioritarias' => [
            'secao' => 'consultas', 'multipla' => true,
            'pergunta' => 'Quais consultas você mais precisa?',
            'opcoes' => [
                'certidoes' => 'Certidões negativas', 'processos' => 'Processos e andamentos',
                'monitoramento' => 'Aviso quando um processo ou CNPJ muda', 'bens' => 'Bens e imóveis',
                'protestos' => 'Protestos', 'pessoas' => 'Localizar pessoas (CPF, telefone, e-mail)',
                'cnpj_fiscal' => 'CNPJ e situação fiscal', 'notas' => 'Notas fiscais e SPED',
                'calculos' => 'Cálculos judiciais',
            ],
        ],
        'volume_mensal' => [
            'secao' => 'consultas',
            'pergunta' => 'Quantas consultas vocês fazem por mês?',
            'opcoes' => ['ate_20' => 'Até 20', '21_100' => '21 a 100', '101_500' => '101 a 500', 'acima_500' => 'Mais de 500'],
        ],
        'ferramenta_atual' => [
            'secao' => 'consultas', 'multipla' => true,
            'pergunta' => 'O que você usa hoje para essas consultas?',
            'opcoes' => [
                'sites_oficiais' => 'Direto nos sites dos órgãos', 'jusbrasil' => 'Jusbrasil', 'escavador' => 'Escavador',
                'jusfy' => 'Jusfy', 'despachante' => 'Despachante', 'manual' => 'Planilha ou manual',
                'outra' => 'Outra ferramenta', 'nenhuma' => 'Nenhuma',
            ],
        ],
        'gasto_mensal' => [
            'secao' => 'consultas',
            'pergunta' => 'Quanto gasta por mês com isso?',
            'opcoes' => [
                'zero' => 'Nada', 'ate_100' => 'Até R$ 100', '100_500' => 'R$ 100 a R$ 500',
                '500_2000' => 'R$ 500 a R$ 2.000', 'acima_2000' => 'Acima de R$ 2.000',
            ],
        ],
        'maior_dor' => [
            'secao' => 'consultas', 'multipla' => true,
            'pergunta' => 'O que mais atrapalha hoje?',
            'opcoes' => [
                'tempo' => 'Demora para juntar tudo', 'custo' => 'Custo alto', 'manual' => 'Trabalho manual e retrabalho',
                'alerta' => 'Descobrir mudança tarde demais', 'ferramentas' => 'Muitas ferramentas separadas',
            ],
        ],
        'decisor' => [
            'secao' => 'conversa',
            'pergunta' => 'Quem decide a contratação?',
            'opcoes' => ['eu' => 'Eu decido', 'socio' => 'Decido com sócio', 'outra_pessoa' => 'Outra pessoa decide'],
        ],
        'prazo_decisao' => [
            'secao' => 'conversa',
            'pergunta' => 'Quando pretende decidir?',
            'opcoes' => ['este_mes' => 'Este mês', 'ate_3_meses' => 'Nos próximos 3 meses', 'pesquisando' => 'Só pesquisando'],
        ],
        'canal_preferido' => [
            'secao' => 'conversa',
            'pergunta' => 'Como prefere conversar?',
            'opcoes' => ['video' => 'Videochamada', 'telefone' => 'Ligação', 'whatsapp' => 'WhatsApp'],
        ],
        'como_conheceu' => [
            'secao' => 'conversa', 'multipla' => true,
            'pergunta' => 'Como conheceu a OficialData?',
            'opcoes' => [
                'indicacao' => 'Indicação', 'google' => 'Google', 'instagram' => 'Instagram',
                'anuncio' => 'Anúncio', 'linkedin' => 'LinkedIn', 'outro' => 'Outro',
            ],
        ],
    ],

    // Horário sugerido para a conversa: dia útil, a partir de amanhã, em até `reuniao_janela_dias`.
    'reuniao_janela_dias' => 21,
    'reuniao_horarios' => ['09:00', '09:30', '10:00', '10:30', '11:00', '11:30', '13:30', '14:00', '14:30',
        '15:00', '15:30', '16:00', '16:30', '17:00', '17:30'],

    // Rótulos dos envios anteriores a 2026-09-30, que traziam uma grade dia × turno.
    'legado_disponibilidade' => [
        'dias' => ['seg' => 'Seg', 'ter' => 'Ter', 'qua' => 'Qua', 'qui' => 'Qui', 'sex' => 'Sex'],
        'turnos' => ['manha' => 'manhã', 'tarde' => 'tarde', 'noite' => 'noite'],
    ],
];

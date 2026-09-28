<?php

return [
    // Rótulos legíveis dos campos de perfil coletados no signup.
    // Fonte única: usados no formulário público (/cadastro) e no
    // painel admin de usuários. Os valores (chaves) são o que persiste no banco.

    // LEGADO desde 2026-08-16: saiu do formulário, continua no admin e no histórico de quem
    // respondeu. As quatro opções são dores contábeis — advogado e imobiliária chutavam.
    // Substituído por `objetivos` (o que o titular quer fazer primeiro).
    'desafios' => [
        'documentos_espalhados' => 'Documentos espalhados sem histórico',
        'pendencias_fim_mes' => 'Corrida no fim do mês com pendências',
        'comunicacao_manual' => 'Comunicação manual sem rastreabilidade',
        'falta_visao' => 'Falta de visão do que está certo ou falta',
    ],

    // Faixa de faturamento = faixa de regime tributário. Só faz sentido para quem cadastra a
    // própria empresa ou o escritório contábil; para as demais personas o campo nem aparece
    // (ver PERSONAS_COM_FATURAMENTO no AuthController).
    'faturamento' => [
        'ate-360k' => 'Até R$ 360 mil',
        '360k-4.8m' => 'R$ 360 mil a R$ 4,8 milhões',
        '4.8m-300m' => 'R$ 4,8 milhões a R$ 300 milhões',
        'acima-300m' => 'Acima de R$ 300 milhões',
    ],

    /*
     * Personas oferecidas na etapa 1 — PADRÃO DE FÁBRICA.
     *
     * O admin pode sobrepor esta lista em `cadastro_opcoes` (painel › Cadastro). Enquanto não
     * cadastrar nada, é isto que a tela mostra. Os slugs são o que persiste em `users.persona`
     * e o que `User::VISOES` reconhece para empacotar a sidebar — slug fora de VISOES continua
     * válido, só cai na visão padrão.
     */
    'personas' => [
        'empresa' => ['label' => 'Minha própria empresa', 'ajuda' => 'Sou sócio, financeiro ou gestor dela'],
        'advogado' => ['label' => 'Sou advogado(a) / escritório', 'ajuda' => 'Atendo clientes e partes em processos'],
        'contador' => ['label' => 'Sou contador / escritório', 'ajuda' => 'Atendo várias empresas (clientes)'],
        'imobiliaria' => ['label' => 'Sou imobiliária / corretor', 'ajuda' => 'Avalio vendedores, compradores e locatários'],
        'outro' => ['label' => 'Outra área', 'ajuda' => 'Me conte qual — a plataforma atende mais gente'],
    ],

    // Personas que veem (e precisam responder) o faturamento. Fonte única lida pelo formulário,
    // pelo JS do wizard e pela validação do signup — divergir entre os três era o jeito de ter
    // campo obrigatório invisível na tela.
    'faturamento_personas' => ['empresa', 'contador'],

    // Volume esperado de consultas por mês. Vale para as cinco personas e é o único sinal do
    // cadastro que prevê recarga — por isso é obrigatório onde o faturamento deixou de ser.
    'volumes' => [
        'ate-10' => 'Até 10 por mês',
        '10-50' => '10 a 50 por mês',
        '50-200' => '50 a 200 por mês',
        'acima-200' => 'Mais de 200 por mês',
    ],

    /*
     * O que o titular quer fazer primeiro, por persona.
     *
     * Cada opção aponta para um destino REAL da área autenticada; o backend lê este mapa para
     * montar o redirect pós-cadastro (whitelist — o cliente nunca manda URL). Slug fora do
     * vocabulário da persona escolhida é rejeitado na validação e o destino cai no dashboard.
     *
     * `destino` é caminho relativo dentro de /app. Manter assim: o redirect do signup não aceita
     * outra coisa.
     */
    'objetivos' => [
        'contador' => [
            'regularidade-cliente' => [
                'label' => 'Checar a regularidade de um cliente',
                'ajuda' => 'CNDs federal, estadual e municipal, FGTS e CNDT em uma consulta só.',
                'destino' => '/app/consultas?kit=fiscal-compliance',
            ],
            'importar-efd' => [
                'label' => 'Importar EFD/SPED ou XML',
                'ajuda' => 'Sobe o arquivo e monta o acervo de notas do cliente.',
                'destino' => '/app/importacao/efd',
            ],
            'clearance-nota' => [
                'label' => 'Conferir notas fiscais na SEFAZ',
                'ajuda' => 'Compara o que foi declarado com o que a SEFAZ responde.',
                'destino' => '/app/notas',
            ],
            'bi-fiscal' => [
                'label' => 'Ver o BI fiscal',
                'ajuda' => 'Apuração, carga tributária e cruzamentos do acervo importado.',
                'destino' => '/app/bi/dashboard',
            ],
        ],

        'advogado' => [
            'certidoes-judiciais' => [
                'label' => 'Tirar certidões da parte contrária',
                'ajuda' => 'Kit Contencioso: certidões judiciais, trabalhistas, protestos e falência.',
                'destino' => '/app/consultas?kit=contencioso',
            ],
            'monitorar-processo' => [
                'label' => 'Monitorar processos',
                'ajuda' => 'Movimentações, prazos e vigilância da parte, com alerta por e-mail.',
                'destino' => '/app/processos',
            ],
            'busca-de-bens' => [
                'label' => 'Procurar bens de um CPF/CNPJ',
                'ajuda' => 'Imóveis da União, parcelas rurais, marcas no INPI e valores a receber.',
                'destino' => '/app/consultas?kit=busca-de-bens',
            ],
            'calculo-judicial' => [
                'label' => 'Calcular atualização ou custo de processo',
                'ajuda' => 'Atualização de débito e custo estimado antes de propor a ação.',
                'destino' => '/app/calculos',
            ],
        ],

        'imobiliaria' => [
            'due-diligence-vendedor' => [
                'label' => 'Analisar um vendedor antes da escritura',
                'ajuda' => 'Dívida ativa, execução federal e trabalhista, integridade. PF ou PJ.',
                'destino' => '/app/consultas?kit=imobiliaria-vendedor-pf',
            ],
            'triagem-inquilino' => [
                'label' => 'Triar um candidato à locação',
                'ajuda' => 'Dívida ativa federal, débitos trabalhistas e situação cadastral.',
                'destino' => '/app/consultas?kit=imobiliaria-locacao-inquilino',
            ],
            'matricula-imovel' => [
                'label' => 'Puxar matrícula de imóvel',
                'ajuda' => 'Certidão de matrícula pelo registro de imóveis, sem ir ao cartório.',
                'destino' => '/app/consultas',
            ],
        ],

        'empresa' => [
            'regularidade-propria' => [
                'label' => 'Ver a regularidade da minha empresa',
                'ajuda' => 'Situação cadastral e as certidões negativas em uma consulta só.',
                'destino' => '/app/consultas?kit=fiscal-compliance',
            ],
            'documentos-licitacao' => [
                'label' => 'Reunir documentos para licitação ou contrato',
                'ajuda' => 'CND Federal, FGTS e CNDT no formato que o edital pede.',
                'destino' => '/app/consultas?kit=fiscal-licitacao',
            ],
            'avaliar-terceiro' => [
                'label' => 'Avaliar um fornecedor ou cliente',
                'ajuda' => 'Consulta avulsa sobre o CPF/CNPJ da outra parte.',
                'destino' => '/app/consultas',
            ],
        ],

        'outro' => [
            'consulta-avulsa' => [
                'label' => 'Consultar um CPF ou CNPJ',
                'ajuda' => 'Catálogo aberto de fontes: você escolhe o que consultar.',
                'destino' => '/app/consultas',
            ],
            'certidoes-judiciais' => [
                'label' => 'Tirar certidões de alguém',
                'ajuda' => 'Certidões judiciais, trabalhistas, protestos e falência.',
                'destino' => '/app/consultas?kit=contencioso',
            ],
            'monitorar-processo' => [
                'label' => 'Acompanhar processos judiciais',
                'ajuda' => 'Movimentações e prazos, com alerta por e-mail.',
                'destino' => '/app/processos',
            ],
            'ainda-explorando' => [
                'label' => 'Ainda estou explorando',
                'ajuda' => 'Abre o painel com o saldo de teste liberado.',
                'destino' => '/app/dashboard',
            ],
        ],
    ],
    /*
     * "Como nos conheceu?" — obrigatório no cadastro v2 (2026-09-28). O slug persiste em
     * `users.origem_cadastro` (varchar 20). Complementa `users.origem_utm`, que é o que o
     * navegador trouxe da landing sem perguntar nada: a pessoa diz o canal, o UTM diz a campanha.
     */
    'origens' => [
        'google' => 'Busca no Google',
        'instagram' => 'Instagram',
        'linkedin' => 'LinkedIn',
        'youtube' => 'YouTube',
        'indicacao' => 'Indicação de alguém',
        'evento' => 'Evento ou palestra',
        'outro' => 'Outro',
    ],

    // CNAE principal (prefixo) → persona pré-marcada no cadastro. Ver App\Support\Cadastro\PersonaPorCnae.
    'persona_por_cnae' => [
        '6920' => 'contador',     // atividades de contabilidade, consultoria e auditoria contábil
        '6911' => 'advogado',     // atividades jurídicas (advocacia)
        '68' => 'imobiliaria',    // atividades imobiliárias (compra/venda, corretagem, gestão)
    ],
];

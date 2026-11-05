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
     * Intenções da etapa 2 — o PRIMEIRO nível da pergunta "o que você quer fazer primeiro".
     *
     * A tela mostra um cartão por intenção e só revela os subtipos (os `objetivos` abaixo) do
     * cartão escolhido: é o que mantém o peso visual de uma pergunta com a granularidade de
     * duas. A ordem daqui é a ordem dos cartões.
     *
     * `icone` é um slug desenhado em SVG no blade (`criar-conta.blade.php`), não um emoji nem
     * um glifo — glifo unicode muda de desenho em cada sistema.
     *
     * Intenção NÃO persiste em coluna própria: o que a conta guarda é o subtipo
     * (`users.objetivo_inicial`), e a intenção se deduz dele por este mapa. Uma coluna a mais
     * seria um segundo lugar para a mesma verdade.
     */
    'intencoes' => [
        'consultar' => [
            'label' => 'Consultar um documento',
            'ajuda' => 'Certidões e regularidade de um CPF ou CNPJ',
            'icone' => 'lupa',
            'pergunta' => 'Que tipo de consulta?',
        ],
        'investigar' => [
            'label' => 'Investigar alguém',
            'ajuda' => 'Patrimônio, sociedades e vínculos',
            'icone' => 'rede',
            'pergunta' => 'Investigar o quê?',
        ],
        'acompanhar' => [
            'label' => 'Acompanhar processos',
            'ajuda' => 'Movimentações, prazos e vigilância',
            'icone' => 'processo',
            'pergunta' => 'Começar por onde?',
        ],
        'rotina' => [
            'label' => 'Rotina do escritório',
            'ajuda' => 'Agenda, cálculos e notas fiscais',
            'icone' => 'agenda',
            'pergunta' => 'O que primeiro?',
        ],
    ],

    /*
     * O que o titular quer fazer primeiro, por persona — o SEGUNDO nível, agrupado por
     * `intencao`.
     *
     * Cada opção aponta para um destino REAL da área autenticada; o backend lê este mapa para
     * montar o redirect pós-cadastro (whitelist — o cliente nunca manda URL). Slug fora do
     * vocabulário da persona escolhida é rejeitado na validação e o destino cai no dashboard.
     *
     * `destino` é caminho relativo dentro de /app. Manter assim: o redirect do signup não aceita
     * outra coisa.
     *
     * `intencao` diz sob qual cartão a opção aparece. Objetivo SEM `intencao` não entra em
     * cartão nenhum: é saída de escape da tela (hoje só "Ainda estou explorando", que vira um
     * link discreto embaixo dos cartões). Persona sem nenhum objetivo numa intenção recebe a
     * união das outras personas naquela intenção — cartão aberto e vazio seria beco sem saída.
     */
    'objetivos' => [
        'contador' => [
            'regularidade-cliente' => [
                'label' => 'Regularidade de um cliente',
                'ajuda' => 'CNDs federal, estadual e municipal, FGTS e CNDT em uma consulta só.',
                'destino' => '/app/consultas?kit=fiscal-compliance',
                'intencao' => 'consultar',
            ],
            'importar-efd' => [
                'label' => 'Importar EFD/SPED ou XML',
                'ajuda' => 'Sobe o arquivo e monta o acervo de notas do cliente.',
                'destino' => '/app/importacao/efd',
                'intencao' => 'rotina',
            ],
            'clearance-nota' => [
                'label' => 'Conferir notas na SEFAZ',
                'ajuda' => 'Compara o que foi declarado com o que a SEFAZ responde.',
                'destino' => '/app/notas',
                'intencao' => 'rotina',
            ],
            'bi-fiscal' => [
                'label' => 'Ver o BI fiscal',
                'ajuda' => 'Apuração, carga tributária e cruzamentos do acervo importado.',
                'destino' => '/app/bi/dashboard',
                'intencao' => 'rotina',
            ],
        ],

        'advogado' => [
            'certidoes-judiciais' => [
                'label' => 'Certidões da parte contrária',
                'ajuda' => 'Kit Contencioso: certidões judiciais, trabalhistas, protestos e falência.',
                'destino' => '/app/consultas?kit=contencioso',
                'intencao' => 'consultar',
            ],
            'monitorar-processo' => [
                'label' => 'Por número de processo',
                'ajuda' => 'Movimentações, prazos e vigilância da parte, com alerta por e-mail.',
                'destino' => '/app/processos',
                'intencao' => 'acompanhar',
            ],
            'processos-por-oab' => [
                'label' => 'Pela minha OAB',
                'ajuda' => 'Traz os processos em que você figura como advogado e passa a vigiá-los.',
                'destino' => '/app/oab',
                'intencao' => 'acompanhar',
            ],
            'busca-de-bens' => [
                'label' => 'Bens de um CPF/CNPJ',
                'ajuda' => 'Imóveis da União, parcelas rurais, marcas no INPI e valores a receber.',
                'destino' => '/app/consultas?kit=busca-de-bens',
                'intencao' => 'investigar',
            ],
            'socios-vinculos' => [
                'label' => 'Sócios e vínculos',
                'ajuda' => 'Quem se liga a quem — a rede do documento antes de pedir a penhora.',
                'destino' => '/app/investigacao',
                'intencao' => 'investigar',
            ],
            'acervo-de-bens' => [
                'label' => 'Patrimônio já levantado',
                'ajuda' => 'O acervo de bens que a conta já reuniu, por documento.',
                'destino' => '/app/bens',
                'intencao' => 'investigar',
            ],
            'prazos-audiencias' => [
                'label' => 'Prazos e audiências',
                'ajuda' => 'Agenda do escritório, com assinatura .ics e alerta por e-mail.',
                'destino' => '/app/prazos',
                'intencao' => 'rotina',
            ],
            'calculo-judicial' => [
                'label' => 'Cálculos judiciais',
                'ajuda' => 'Atualização de débito e custo estimado antes de propor a ação.',
                'destino' => '/app/calculos',
                'intencao' => 'rotina',
            ],
        ],

        'imobiliaria' => [
            'due-diligence-vendedor' => [
                'label' => 'Vendedor antes da escritura',
                'ajuda' => 'Dívida ativa, execução federal e trabalhista, integridade. PF ou PJ.',
                'destino' => '/app/consultas?kit=imobiliaria-vendedor-pf',
                'intencao' => 'consultar',
            ],
            'triagem-inquilino' => [
                'label' => 'Candidato à locação',
                'ajuda' => 'Dívida ativa federal, débitos trabalhistas e situação cadastral.',
                'destino' => '/app/consultas?kit=imobiliaria-locacao-inquilino',
                'intencao' => 'consultar',
            ],
            'matricula-imovel' => [
                'label' => 'Matrícula de um imóvel',
                'ajuda' => 'Certidão de matrícula pelo registro de imóveis, sem ir ao cartório.',
                'destino' => '/app/consultas',
                'intencao' => 'investigar',
            ],
            'acompanhar-partes' => [
                'label' => 'Processos de uma parte',
                'ajuda' => 'Vigia o vendedor, o comprador ou o inquilino e avisa a cada movimentação.',
                'destino' => '/app/processos',
                'intencao' => 'acompanhar',
            ],
        ],

        'empresa' => [
            'regularidade-propria' => [
                'label' => 'Regularidade da minha empresa',
                'ajuda' => 'Situação cadastral e as certidões negativas em uma consulta só.',
                'destino' => '/app/consultas?kit=fiscal-compliance',
                'intencao' => 'consultar',
            ],
            'documentos-licitacao' => [
                'label' => 'Documentos de licitação',
                'ajuda' => 'CND Federal, FGTS e CNDT no formato que o edital pede.',
                'destino' => '/app/consultas?kit=fiscal-licitacao',
                'intencao' => 'consultar',
            ],
            'avaliar-terceiro' => [
                'label' => 'Fornecedor ou cliente',
                'ajuda' => 'Consulta avulsa sobre o CPF/CNPJ da outra parte.',
                'destino' => '/app/consultas',
                'intencao' => 'consultar',
            ],
            'processos-da-empresa' => [
                'label' => 'Processos da empresa',
                'ajuda' => 'Movimentações e prazos dos processos em que a empresa é parte.',
                'destino' => '/app/processos',
                'intencao' => 'acompanhar',
            ],
        ],

        'outro' => [
            'consulta-avulsa' => [
                'label' => 'Um CPF ou CNPJ qualquer',
                'ajuda' => 'Catálogo aberto de fontes: você escolhe o que consultar.',
                'destino' => '/app/consultas',
                'intencao' => 'consultar',
            ],
            'certidoes-judiciais' => [
                'label' => 'Certidões de alguém',
                'ajuda' => 'Certidões judiciais, trabalhistas, protestos e falência.',
                'destino' => '/app/consultas?kit=contencioso',
                'intencao' => 'consultar',
            ],
            'monitorar-processo' => [
                'label' => 'Por número de processo',
                'ajuda' => 'Movimentações e prazos, com alerta por e-mail.',
                'destino' => '/app/processos',
                'intencao' => 'acompanhar',
            ],
            'socios-vinculos' => [
                'label' => 'Sócios e vínculos',
                'ajuda' => 'Quem se liga a quem — a rede societária e patrimonial do documento.',
                'destino' => '/app/investigacao',
                'intencao' => 'investigar',
            ],
            // Sem `intencao` de propósito: é a saída de escape da tela, renderizada como link
            // discreto embaixo dos cartões. Ver `objetivosSemIntencao()`.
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
        // Resposta de assistente de IA é canal PRÓPRIO (2026-11-05), não "busca no Google" nem
        // "indicação": o visitante não viu anúncio nem clicou em link nosso, e o UTM chega vazio
        // (o assistente não carimba campanha). Jogar isso em "Outro" apagaria o único sinal de
        // que a plataforma aparece nas respostas — justamente o que se quer medir.
        'ia' => 'Resposta de IA (ChatGPT, Gemini, Claude)',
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

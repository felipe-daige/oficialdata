<?php

return [

    /**
     * Dados abertos da dívida ativa da União — republicados TRIMESTRALMENTE pela PGFN.
     *
     * Pasta por trimestre, sem login e sem captcha (medido em 2026-09-25):
     *
     *   https://dadosabertos.pgfn.gov.br/2026_trimestre_02/Dados_abertos_Nao_Previdenciario.zip  1,34 GB
     *
     * A posição 06/2026 saiu em 23/07/2026 — ~1 mês depois do fim do trimestre. Página oficial:
     * gov.br/pgfn/pt-br/assuntos/divida-ativa-da-uniao/transparencia-fiscal-1/dados-abertos
     */
    'origem' => [
        'base_url' => env('PGFN_DADOS_ABERTOS_URL', 'https://dadosabertos.pgfn.gov.br'),
        'timeout' => (int) env('PGFN_DADOS_ABERTOS_TIMEOUT', 1800),
        /** Quantos trimestres para trás a descoberta tenta antes de desistir. */
        'trimestres_para_tras' => 4,
    ],

    /** Sistema → arquivo da pasta. A ordem é a ordem da carga (o maior primeiro). */
    'arquivos' => [
        'SIDA' => 'Dados_abertos_Nao_Previdenciario.zip',
        'PREV' => 'Dados_abertos_Previdenciario.zip',
        'FGTS' => 'Dados_abertos_FGTS.zip',
    ],

    /**
     * Situações que fazem o alvo CONSTAR — o recorte da Lista de Devedores. Medido em 2026-09-25:
     * a revenda deu Negativa para CNPJ cuja única inscrição estava parcelada no SISPAR. As outras
     * situações da base (Benefício Fiscal, Garantia, Suspenso por decisão judicial, Em negociação)
     * saem em `outras_inscricoes`, informativas.
     */
    'situacoes_que_constam' => ['Em cobrança'],

    'trabalho' => [
        'diretorio' => env('PGFN_DADOS_ABERTOS_DIR', storage_path('app/pgfn')),

        /**
         * Pico medido/estimado em 2026-09-25: 1,34 GB (maior zip, apagado após o COPY) + ~6 GB
         * (snapshot novo com índice) + ~6 GB (snapshot anterior, que só cai depois da troca da
         * view). O piso de 16 GB cobre com folga — encher o disco derruba o Postgres da produção.
         */
        'disco_livre_minimo_gb' => (int) env('PGFN_DISCO_MINIMO_GB', 16),

        'lote' => (int) env('PGFN_LOTE', 50000),

        'work_mem_diff' => env('PGFN_WORK_MEM', '256MB'),
    ],

    /**
     * Sobrepõe "a base está carregada?" — `null` (produção) pergunta ao banco. Existe para o
     * teste não abrir conexão com o banco `rfb` de produção.
     */
    'disponivel_forcado' => env('PGFN_DEVEDORES_DISPONIVEL') === null
        ? null
        : filter_var(env('PGFN_DEVEDORES_DISPONIVEL'), FILTER_VALIDATE_BOOL),
];

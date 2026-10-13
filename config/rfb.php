<?php

return [

    /**
     * Dados Abertos do CNPJ — republicados mensalmente pela Receita Federal.
     *
     * A origem é um compartilhamento público Nextcloud do SERPRO. O caminho antigo
     * (`arquivos.receitafederal.gov.br/dados/cnpj/dados_abertos_cnpj/AAAA-MM/`) responde **404**
     * desde a virada de layout de 2026 — hoje o que existe é o WebDAV do share, autenticado com o
     * token do share como usuário e senha vazia (medido em 2026-08-18):
     *
     *   PROPFIND https://arquivos.receitafederal.gov.br/public.php/webdav/  (-u '<token>:')
     *
     * O token faz parte da URL pública do share (`/index.php/s/<token>`) — não é segredo, mas fica
     * em env porque a RFB já trocou o endereço uma vez.
     */
    'origem' => [
        'base_url' => env('RFB_DUMP_BASE_URL', 'https://arquivos.receitafederal.gov.br/public.php/webdav'),
        'token' => env('RFB_DUMP_TOKEN', 'YggdBLfdninEJX9'),
        'timeout' => (int) env('RFB_DUMP_TIMEOUT', 900),
    ],

    /**
     * Download em N conexões por arquivo, cada uma pedindo uma faixa (`Range:`) do mesmo arquivo.
     *
     * Medido em 2026-08-18 (VPS antiga): 1 conexão = 0,55 MB/s, 6 = 3,0 MB/s. Em 2026-09-25, na VPS
     * de São Paulo, o quadro INVERTEU — ver o comentário de `conexoes` abaixo.
     */
    'download' => [
        /**
         * 🔴 2, não 6 (remedido em 2026-09-25). A origem passou a ESTRANGULAR quem abre muitas
         * conexões: 6 simultâneas = ~0,9 MB/s no total (105–205 KB/s cada); 2 = ~8 MB/s (4 MB/s
         * cada); 1 = 5 MB/s. Com 6, as cargas de 2026-09-15 e 2026-09-25 não terminaram.
         */
        'conexoes' => (int) env('RFB_DUMP_CONEXOES', 2),
        'tentativas' => (int) env('RFB_DUMP_TENTATIVAS', 5),
        /** Aborta a faixa só se ficar abaixo disto (bytes/s) por `janela_lenta` segundos — e ela é retomada. */
        'velocidade_minima' => (int) env('RFB_DUMP_VELOCIDADE_MINIMA', 10240),
        'janela_lenta' => (int) env('RFB_DUMP_JANELA_LENTA', 120),
    ],

    /** Arquivos do quadro societário, usados na busca inversa sócio → empresas. */
    'arquivos' => [
        'padrao' => 'Socios%d.zip',
        'shards' => 10,
    ],

    /**
     * Contatos do cadastro oficial. A carga lê `Estabelecimentos*.zip`, mas persiste apenas CNPJ,
     * e-mail e telefones das linhas que possuem ao menos um desses contatos. O recorte mantém a
     * tabela pequena e cobre justamente a lacuna observada na minhareceita, sem duplicar razão
     * social, situação e endereço que ela já entrega.
     */
    'estabelecimentos' => [
        'padrao' => 'Estabelecimentos%d.zip',
        'shards' => 10,
        /**
         * Piso de disco livre para começar, com a conta MEDIDA em 2026-08-30 (antes era 18 GB, um
         * número sem conta que travava a carga num disco com 13 GB livres):
         *
         *   2,1 GB  o maior zip (`Estabelecimentos0.zip`; os outros nove têm ~320 MB e cada um é
         *           apagado assim que vira COPY, então o pico é UM zip, não dez)
         * + 4,7 GB  a tabela nova cheia (medido: 3,3 GB com 42,5 M contatos na carga 6)
         * + 4,7 GB  o snapshot anterior, que só cai em `descartarSnapshotsOrfaos()` DEPOIS da troca
         * ─────────
         *  ≈ 11,5 GB de pico. O piso de 12 GB cobre, e encher `/` derruba o Postgres da produção
         *  junto — é o mesmo raciocínio (e o mesmo número) do piso dos sócios logo abaixo.
         */
        'disco_livre_minimo_gb' => (int) env('RFB_CONTATOS_DISCO_MINIMO_GB', 12),
        'disponivel_forcado' => env('RFB_CONTATOS_DISPONIVEL') === null
            ? null
            : filter_var(env('RFB_CONTATOS_DISPONIVEL'), FILTER_VALIDATE_BOOL),
    ],

    'trabalho' => [
        /** Onde os .zip pousam antes de virar COPY. Cada um é apagado assim que é importado. */
        'diretorio' => env('RFB_DUMP_DIR', storage_path('app/rfb')),

        /**
         * Piso de disco livre para começar. O snapshot novo convive com o atual até a troca:
         * 4 GB (novo) + 4 GB (atual) + 0,7 GB (zips) ≈ 9 GB. Abaixo de 12 GB a carga não começa —
         * encher `/` derruba o Postgres da produção junto.
         */
        'disco_livre_minimo_gb' => (int) env('RFB_DUMP_DISCO_MINIMO_GB', 12),

        /** Linhas por lote no COPY. 50 mil = ~8 MB de pico de memória no PHP. */
        'lote' => (int) env('RFB_DUMP_LOTE', 50000),

        /** `work_mem` só da sessão do diff: o anti-join de 28 M × 28 M linhas roda uma vez por mês. */
        'work_mem_diff' => env('RFB_DUMP_WORK_MEM', '256MB'),
    ],

    /**
     * Qualificação do achado. **Nunca sobe de indício** — o CPF do sócio vem mascarado na origem
     * (`***342537**`, os 6 dígitos do meio), e o casamento é máscara + nome.
     *
     * Medido no shard 9 de 2026-08 (2,0 M linhas, 1/10 da base): a máscara sozinha aponta em média
     * **2,5 nomes distintos** (p99 = 9, máximo = 20) — e isso em um décimo da base, num espaço de
     * só 10^6 máscaras possíveis. Máscara sozinha não identifica ninguém. Com o nome completo
     * junto, 97,5% dos nomes ocorrem sob uma única máscara; o resto são homônimos de nome comum
     * (`JOSE CARLOS DA SILVA`, 171 máscaras no mesmo shard), e é para eles que o rótulo existe.
     */
    /**
     * Quantas empresas achadas ganham razão social pela minhareceita numa mesma busca. Ver
     * `ParticipacaoSocietariaFonte::comRazaoSocial()` — é grátis e cacheado, mas é HTTP dentro de
     * um job, e o alvo com 372 participações existe.
     */
    'enriquecimento_max' => (int) env('RFB_ENRIQUECIMENTO_MAX', 8),

    /**
     * Quantos sócios de cada empresa achada entram no resultado. O quadro societário vem de graça
     * na MESMA resposta da minhareceita que traz a razão social — o corte não é de custo, é de
     * tamanho do jsonb: uma sociedade com dezenas de cotistas multiplicada por 8 empresas viraria
     * megabytes por consulta. `total_socios` guarda o número cheio, então a tela nunca mente sobre
     * o tamanho do quadro.
     */
    'socios_max_por_empresa' => (int) env('RFB_SOCIOS_MAX_POR_EMPRESA', 12),

    /**
     * Sobrepõe a checagem "a base está carregada?" — `null` (produção) pergunta ao banco.
     *
     * Existe para o teste: perguntar de verdade faria a suíte depender de a carga mensal ter
     * rodado nesta máquina, e faria um `php artisan test` abrir conexão com o banco `rfb`.
     */
    'disponivel_forcado' => env('RFB_SOCIOS_DISPONIVEL') === null ? null : filter_var(env('RFB_SOCIOS_DISPONIVEL'), FILTER_VALIDATE_BOOL),

    'confianca' => 'INDICIO',
];

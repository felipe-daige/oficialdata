<?php

namespace App\Support\Alertas;

use App\Models\Alerta;
use App\Models\User;

/**
 * Registro ÚNICO dos tipos de alerta: o que cada um é, em que classe cai e a que verticais serve.
 *
 * Antes desta classe a taxonomia morava em três lugares — `AlertaCentralService::CLASSES`, o
 * literal `tabTipos` no JS da Central e a `categoria` que cada gerador gravava no registro — e os
 * três já discordavam em produção:
 *
 *   · `fornecedor_irregular` era classe `fornecedores` no PHP e `categoria = compliance` no banco;
 *   · `gap_temporal` era classe `importacao` no PHP e `categoria = notas_fiscais` no banco;
 *   · `pis_cofins_incompleto` nasce em NotasFiscaisAlertService com `categoria = notas_fiscais`,
 *     mas tinha classe própria `pis_cofins`.
 *
 * E o `tabTipos` listava CINCO tipos que nenhum gerador emite (`notas_sem_participante`,
 * `notas_data_futura`, `cnpj_situacao_irregular`, `participante_inativo`, `participante_sem_ie`)
 * enquanto DEZOITO tipos reais não cabiam em aba nenhuma — inclusive a família `processo_*`
 * inteira, que é o produto de advocacia. Eles só apareciam em "Todos".
 *
 * A regra daqui em diante: **tipo novo entra neste arquivo**. A aba, o filtro por vertical, o
 * agrupamento do PDF e — desde 2026-08-31, por `serveAVisao()` — o gate de e-mail leem tudo daqui.
 *
 * `verticais` usa as chaves de `User::VISOES` de propósito — a divisão do produto é a mesma da
 * navegação, e um segundo vocabulário para a mesma divisão divergiria na primeira vertical nova.
 * Um tipo pode servir a mais de uma: certidão vencida interessa ao contador (regularidade do
 * cliente) e à imobiliária (regularidade das partes do negócio).
 */
class CatalogoAlertas
{
    /**
     * Classes de alerta, na ordem em que aparecem como aba.
     *
     * @var array<string, array{label: string, cor: string}>
     */
    public const CLASSES = [
        'notas_fiscais' => ['label' => 'Notas Fiscais', 'cor' => '#374151'],
        'pis_cofins' => ['label' => 'PIS/COFINS', 'cor' => '#6d28d9'],
        'compliance' => ['label' => 'Compliance', 'cor' => '#4338ca'],
        'fornecedores' => ['label' => 'Fornecedores', 'cor' => '#b45309'],
        'importacao' => ['label' => 'Importação', 'cor' => '#0f766e'],
        'processos' => ['label' => 'Processos', 'cor' => '#1e4679'],
        'monitoramento' => ['label' => 'Monitoramento', 'cor' => '#0369a1'],
        'conta' => ['label' => 'Conta e consumo', 'cor' => '#6b7280'],
        'rede' => ['label' => 'Rede de relacionamento', 'cor' => '#0f766e'],
    ];

    /**
     * Um tipo, uma entrada. `classe` é obrigatória (é o que acaba com o balde "Outros") e
     * `verticais` nunca é vazio — tipo que não serve a ninguém não deveria ser emitido.
     *
     * @var array<string, array{label: string, classe: string, verticais: string[]}>
     */
    public const TIPOS = [
        // ── Qualidade do documento fiscal (NotasFiscaisAlertService) ──────────────────
        'notas_duplicadas' => ['label' => 'Notas duplicadas', 'classe' => 'notas_fiscais', 'verticais' => ['contador']],
        'notas_valor_zerado' => ['label' => 'Notas com valor zerado', 'classe' => 'notas_fiscais', 'verticais' => ['contador']],
        'notas_sem_itens' => ['label' => 'Notas sem itens', 'classe' => 'notas_fiscais', 'verticais' => ['contador']],
        'participantes_sem_cnpj' => ['label' => 'Participantes sem CNPJ', 'classe' => 'notas_fiscais', 'verticais' => ['contador']],
        'cfops_inconsistentes' => ['label' => 'CFOPs inconsistentes', 'classe' => 'notas_fiscais', 'verticais' => ['contador']],
        'ncm_faltando' => ['label' => 'NCM faltando', 'classe' => 'notas_fiscais', 'verticais' => ['contador']],
        'gap_temporal' => ['label' => 'Lacuna na linha do tempo das notas', 'classe' => 'notas_fiscais', 'verticais' => ['contador']],

        // ── Apuração ─────────────────────────────────────────────────────────────────
        'pis_cofins_incompleto' => ['label' => 'PIS/COFINS incompleto', 'classe' => 'pis_cofins', 'verticais' => ['contador']],

        // ── Rede: alguém do próprio cadastro citado por uma consulta já paga ─────────
        // 🔴 Só ADVOGADO. Que o titular de um telefone consultado seja também cliente da casa é
        // pergunta de execução e fraude — o contador e a imobiliária não fazem nada com isso, e
        // um tipo que "serve a todos" entra no resumo semanal de quem não pediu.
        //
        // ⚠️ Registrar aqui não é burocracia: `verticaisDe()` cai em TODAS as visões quando o
        // tipo é desconhecido, então tipo não declarado vaza para todo mundo em silêncio.
        'cruzamento_cadastro' => ['label' => 'Citado numa consulta sua', 'classe' => 'rede', 'verticais' => ['advogado']],

        // ── Regularidade de quem está do outro lado ──────────────────────────────────
        // Serve contador (carteira de clientes) e imobiliária (partes do negócio). Não serve
        // advogado: lá a regularidade que importa é processual, não cadastral.
        'situacao_irregular' => ['label' => 'Situação cadastral irregular', 'classe' => 'compliance', 'verticais' => ['contador', 'imobiliaria']],
        'situacao_cadastral_irregular' => ['label' => 'Situação cadastral irregular (notas)', 'classe' => 'compliance', 'verticais' => ['contador', 'imobiliaria']],
        'ie_irregular' => ['label' => 'Inscrição estadual irregular', 'classe' => 'compliance', 'verticais' => ['contador']],
        'certidao_positiva' => ['label' => 'Certidão positiva', 'classe' => 'compliance', 'verticais' => ['contador', 'imobiliaria']],
        'certidao_vencendo' => ['label' => 'Certidão vencendo', 'classe' => 'compliance', 'verticais' => ['contador', 'imobiliaria']],
        'consulta_vencida' => ['label' => 'Consulta vencida', 'classe' => 'compliance', 'verticais' => ['contador', 'imobiliaria']],
        'nunca_consultado' => ['label' => 'Nunca consultado', 'classe' => 'compliance', 'verticais' => ['contador', 'imobiliaria']],

        'fornecedor_irregular' => ['label' => 'Fornecedor irregular', 'classe' => 'fornecedores', 'verticais' => ['contador']],

        'gap_importacao' => ['label' => 'Mês sem importação EFD', 'classe' => 'importacao', 'verticais' => ['contador']],

        // ── Processual ───────────────────────────────────────────────────────────────
        'processo_movimentado' => ['label' => 'Processo movimentado', 'classe' => 'processos', 'verticais' => ['advogado']],
        'processo_movimentado_informativo' => ['label' => 'Processo movimentado (informativo)', 'classe' => 'processos', 'verticais' => ['advogado']],
        'processo_dados_alterados' => ['label' => 'Dados do processo alterados', 'classe' => 'processos', 'verticais' => ['advogado']],
        'processo_competencia_alterada' => ['label' => 'Competência do processo alterada', 'classe' => 'processos', 'verticais' => ['advogado']],
        'processo_novo_contra_parte' => ['label' => 'Processo novo contra a parte', 'classe' => 'processos', 'verticais' => ['advogado']],
        'radar_distribuicao' => ['label' => 'Radar de distribuição', 'classe' => 'processos', 'verticais' => ['advogado']],

        // ── Monitoramento recorrente de CNPJ ─────────────────────────────────────────
        'monitoramento_certidao_vencendo' => ['label' => 'Certidão vencendo (monitoramento)', 'classe' => 'monitoramento', 'verticais' => ['contador', 'imobiliaria']],
        'monitoramento_pendencias_surgiram' => ['label' => 'Pendências surgiram', 'classe' => 'monitoramento', 'verticais' => ['contador', 'imobiliaria']],
        'monitoramento_situacao_piorou' => ['label' => 'Situação piorou', 'classe' => 'monitoramento', 'verticais' => ['contador', 'imobiliaria']],
        'monitoramento_situacao_melhorou' => ['label' => 'Situação melhorou', 'classe' => 'monitoramento', 'verticais' => ['contador', 'imobiliaria']],
        // Mudança de UMA fonte entre ciclos (diff por fonte). As duas de cima resumem o ciclo
        // inteiro e só enxergam certidão de regularidade; estas nomeiam a fonte e por isso valem
        // para as TRÊS verticais — protesto e processo são do advogado, e ele não aparecia em
        // alerta de monitoramento nenhum antes disto.
        'monitoramento_fonte_piorou' => ['label' => 'Consulta mudou para pior', 'classe' => 'monitoramento', 'verticais' => ['contador', 'advogado', 'imobiliaria']],
        'monitoramento_fonte_melhorou' => ['label' => 'Consulta voltou ao normal', 'classe' => 'monitoramento', 'verticais' => ['contador', 'advogado', 'imobiliaria']],
        // Contagem de fonte sem veredito (participações, marcas, processos ambientais). Sem
        // "piorou/melhorou" de propósito: contagem não é veredito.
        'monitoramento_contagem_mudou' => ['label' => 'Contagem de consulta mudou', 'classe' => 'monitoramento', 'verticais' => ['contador', 'advogado', 'imobiliaria']],
        // Renovação automática de certidão (2026-10-14): serviço CONTRATADO, então serve às três
        // verticais — e nunca sai em e-mail imediato, só no resumo das 18h.
        'certidao_renovada' => ['label' => 'Certidão renovada', 'classe' => 'monitoramento', 'verticais' => ['contador', 'advogado', 'imobiliaria']],
        'certidao_renovacao_pausada' => ['label' => 'Renovação de certidão pausada', 'classe' => 'monitoramento', 'verticais' => ['contador', 'advogado', 'imobiliaria']],
        'certidao_renovacao_prevista' => ['label' => 'Renovação de certidão prevista', 'classe' => 'monitoramento', 'verticais' => ['contador', 'advogado', 'imobiliaria']],

        // ── Conta e consumo: não é de vertical nenhuma, é de quem paga ───────────────
        'saldo_baixo' => ['label' => 'Saldo baixo', 'classe' => 'conta', 'verticais' => ['contador', 'advogado', 'imobiliaria']],
        'monitoramento_pausado_saldo' => ['label' => 'Monitoramento pausado por saldo', 'classe' => 'conta', 'verticais' => ['contador', 'advogado', 'imobiliaria']],
        'monitoramento_pausado_falhas' => ['label' => 'Monitoramento pausado por falhas', 'classe' => 'conta', 'verticais' => ['contador', 'advogado', 'imobiliaria']],
        'monitoramento_freio_atuou' => ['label' => 'Freio de consumo atuou', 'classe' => 'conta', 'verticais' => ['contador', 'advogado', 'imobiliaria']],
        'monitoramento_consumo_80' => ['label' => 'Consumo em 80% do limite', 'classe' => 'conta', 'verticais' => ['contador', 'advogado', 'imobiliaria']],
    ];

    /**
     * Classe de um tipo. Tipo desconhecido cai em `conta` — o balde de menor dano: aparece na
     * Central e em todas as verticais, em vez de sumir da tela por não estar mapeado.
     *
     * Um tipo emitido e ausente daqui é BUG de catálogo, não estado normal. Quem quiser auditar,
     * `tiposForaDoCatalogo()` compara o catálogo com o que o banco realmente tem.
     */
    public static function classeDe(string $tipo): string
    {
        return self::TIPOS[$tipo]['classe'] ?? 'conta';
    }

    /** @return string[] */
    public static function verticaisDe(string $tipo): array
    {
        return self::TIPOS[$tipo]['verticais'] ?? User::VISOES;
    }

    /**
     * O alerta pode virar E-MAIL para quem navega nesta visão?
     *
     * Este é o consumidor que faltava desde 2026-08-12 — o docblock do topo prometia que "a
     * preferência de notificação" leria daqui "na rodada seguinte", e até 2026-08-31 só o filtro
     * da Central usava `verticaisDe()`. Enquanto isso o gate de e-mail olhava apenas categoria e
     * severidade: advogado que consultava um CNPJ recebia `certidao_positiva` e `consulta_vencida`,
     * tipos que este catálogo marca como `['contador', 'imobiliaria']`.
     *
     * 🔴 **Alerta de `categoria = monitoramento` SEMPRE passa.** Ele só existe porque o usuário
     * contratou o monitoramento (processual, de CNPJ ou vigilância de parte) — e a visão é
     * empacotamento de navegação, "nunca gate de compra" (ver `User::VISOES`). Calar um alerta
     * pago porque a sidebar está na outra visão é prazo perdido, que é exatamente o modo de falha
     * que o monitoramento existe para evitar. Só os detectores que rodam SOZINHOS no
     * `alertas:recalcular` (notas fiscais, PIS/COFINS, compliance, fornecedores, importação)
     * passam pelo filtro — são inferência nossa, não pedido do usuário.
     *
     * Tipo fora do catálogo cai em `User::VISOES` por `verticaisDe()` e chega a todo mundo: o
     * mesmo balde de menor dano de `classeDe()`. Some da caixa de entrada é pior que sobrar.
     */
    public static function serveAVisao(Alerta $alerta, string $visao): bool
    {
        if ($alerta->categoria === 'monitoramento') {
            return true;
        }

        return in_array($visao, self::verticaisDe($alerta->tipo), true);
    }

    public static function labelDe(string $tipo): string
    {
        return self::TIPOS[$tipo]['label'] ?? $tipo;
    }

    /**
     * Tipos de uma classe.
     *
     * @return string[]
     */
    public static function tiposDaClasse(string $classe): array
    {
        return array_keys(array_filter(self::TIPOS, fn (array $t) => $t['classe'] === $classe));
    }

    /**
     * Tipos que interessam a uma vertical.
     *
     * @return string[]
     */
    public static function tiposDaVertical(string $vertical): array
    {
        return array_keys(array_filter(
            self::TIPOS,
            fn (array $t) => in_array($vertical, $t['verticais'], true),
        ));
    }

    /**
     * Classes que têm ao menos um tipo da vertical — é o que decide quais ABAS aparecem quando o
     * usuário escolhe uma vertical na Central.
     *
     * @return array<string, array{label: string, cor: string}>
     */
    public static function classesDaVertical(?string $vertical): array
    {
        if ($vertical === null || ! in_array($vertical, User::VISOES, true)) {
            return self::CLASSES;
        }

        $tipos = self::tiposDaVertical($vertical);
        $classes = array_unique(array_map(fn (string $t) => self::TIPOS[$t]['classe'], $tipos));

        // Preserva a ordem canônica de CLASSES em vez da ordem de descoberta: a fila de abas não
        // pode dançar conforme o catálogo cresce.
        return array_filter(self::CLASSES, fn (string $c) => in_array($c, $classes, true), ARRAY_FILTER_USE_KEY);
    }

    /**
     * Verticais para o seletor, com o rótulo que a navegação já usa.
     *
     * @return array<string, string>
     */
    public static function verticais(): array
    {
        return User::VISOES_LABEL;
    }

    /**
     * Mapa `classe => tipos[]` que o JS da Central consome no lugar do literal `tabTipos`.
     *
     * @return array<string, string[]>
     */
    public static function mapaClasseTipos(): array
    {
        $out = [];
        foreach (array_keys(self::CLASSES) as $classe) {
            $out[$classe] = self::tiposDaClasse($classe);
        }

        return $out;
    }

    /**
     * Mapa `tipo => label` que o JS da Central consome no lugar do literal `formatTipoLabel`.
     *
     * O literal ficou parado em 2026-08: não conhecia nenhum tipo de processo nem de
     * monitoramento, e o fallback (`tipo.replace('_',' ')` + capitalização) mostrava a CHAVE
     * ao usuário — "Monitoramento Fonte Piorou" no lugar de "Consulta mudou para pior", sem
     * acento porque a chave não tem.
     *
     * @return array<string, string>
     */
    public static function mapaTipoLabel(): array
    {
        return array_map(fn (array $t) => $t['label'], self::TIPOS);
    }

    /**
     * Mapa `vertical => tipos[]` para o filtro de vertical no cliente.
     *
     * @return array<string, string[]>
     */
    public static function mapaVerticalTipos(): array
    {
        $out = [];
        foreach (User::VISOES as $vertical) {
            $out[$vertical] = self::tiposDaVertical($vertical);
        }

        return $out;
    }

    /**
     * Tipos que existem no banco e NÃO no catálogo. Rede de auditoria para o dia em que um
     * gerador novo esquecer de se registrar aqui — é assim que a taxonomia divergiu da última vez.
     *
     * @return string[]
     */
    public static function tiposForaDoCatalogo(): array
    {
        return Alerta::query()
            ->distinct()
            ->whereNotIn('tipo', array_keys(self::TIPOS))
            ->pluck('tipo')
            ->all();
    }
}

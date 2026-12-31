<?php

namespace App\Support\Planos;

use App\Models\SubscriptionPlan;
use Illuminate\Support\Collection;

/**
 * A matriz comparativa dos planos de assinatura — os MESMOS atributos para a tela autenticada
 * (`/app/planos`) e para a página pública de preços (`/precos`).
 *
 * Existe porque as duas telas já divergiram: o card público listava 11 atributos e omitia a
 * frequência mínima de varredura e a retenção do histórico, prometendo menos do que o plano
 * entrega. Enquanto cada view derivava os valores do seu próprio bloco `@php`, nada impedia que
 * uma ganhasse uma linha nova e a outra ficasse para trás — e ninguém percebe, porque quem edita
 * o painel não abre a landing.
 *
 * 🔴 Atributo novo entra AQUI, nunca direto na view. As duas telas leem daqui e passam a mostrar
 * juntas.
 *
 * A apresentação continua sendo de cada uma: o painel é Tailwind dentro do shell autenticado, a
 * pública é o CSS `pricing-*` do site. O que esta classe entrega é dado, não marcação.
 *
 * Spec comercial: docs/comercial/precos-planos/README.md.
 */
class MatrizPlanos
{
    public const PREVIA_NA_LOCALIZACAO = 'pesquisa de matrículas por estado pelo CPF/CNPJ, só o emolumento do cartório';

    public const CARTORIO_INVESTIGACAO = 'Cartório pelo preço do plano Gratuito.';

    /** Linhas do componente compartilhado pela home, preços e área autenticada. */
    public static function itensCard(array $coluna): array
    {
        $caps = $coluna['plano']->capabilities ?? [];
        if (($coluna['categoria'] ?? 'juridico') === SubscriptionPlan::CATEGORIA_INTEGRADOR) {
            // O card do integrador É a tabela de atacado. Linha curta, valor na frente e rótulo no
            // menor nome que ainda identifica o serviço: o card é estreito, e "Visualização de
            // matrícula a R$ 3,90 + emolumento" quebrava em três linhas. O emolumento é dito uma
            // vez só, na nota da cota ({@see cotaCard}). Cota mensal não entra porque ele não tem.
            $itens = [];
            foreach ([
                'pesquisa_previa_bens' => 'Pesquisa prévia',
                'registradores_matricula' => 'Matrícula',
                'registradores_certidao' => 'Inteiro teor',
            ] as $fonte => $rotulo) {
                $taxa = (float) \App\Support\Consultas\PrecoOnr::paraPlano($fonte, $coluna['codigo'])['taxa'];
                $itens[] = [$rotulo, 'R$ '.number_format($taxa, 2, ',', '.')];
            }
            $itens[] = ['Canal', 'API'];
            $assentos = $coluna['valores']['assentos'];
            $itens[] = ['Equipe', $assentos.' '.($assentos === 1 ? 'usuário' : 'usuários')];

            return $itens;
        }
        if (($coluna['categoria'] ?? 'juridico') === 'investigativo') {
            $assentos = $coluna['valores']['assentos'];

            return [
                ['Descontos da investigação', self::descontosInvestigacao($caps)],
                ['Sócios', 'grátis'],
                ['Ferramenta de investigação', ''],
                ['Equipe', $assentos.' '.($assentos === 1 ? 'usuário' : 'usuários')],
            ];
        }
        $itens = [];
        $oabs = (int) ($caps['oabs_monitoradas'] ?? 0);
        if ($oabs > 0) {
            $itens[] = [($caps['oab_somente_alertas'] ?? false) ? 'Alertas por OAB' : 'Processos por OAB ilimitados', $oabs.' '.($oabs === 1 ? 'OAB' : 'OABs')];
        }
        if (EscadaPlanos::diaria($caps)) {
            // Cota diária (08/12/2026): consultas por dia, excedente fixo, cartório sem taxa no topo.
            if (($processos = (int) ($caps['processos_monitorados_inclusos'] ?? 0)) > 0) {
                $itens[] = ['Processos acompanhados', (string) $processos];
            }
            $itens[] = ['Consultas gratuitas', $caps['consultas_inclusas_dia'].'/dia'];
            $itens[] = ['Além da cota', self::cobrancaConsultas($caps)];
            if (($cartorio = (int) ($caps['cartorio_inclusos_dia'] ?? 0)) > 0) {
                $itens[] = ['Cartório sem taxa', $cartorio.'/dia'];
            }
            $itens[] = ['Partes · semanal', $caps['partes_inclusas'].' '.((int) $caps['partes_inclusas'] === 1 ? 'busca automática' : 'buscas automáticas')];
            foreach (['essencial' => 'Relatório Essencial', 'completo' => 'Relatório Completo'] as $tipo => $rotulo) {
                if (($qtd = (int) ($caps['relatorios_'.$tipo.'_inclusos_mes'] ?? 0)) > 0) {
                    $itens[] = [$rotulo, $qtd.'/mês'];
                }
            }
            $itens[] = ['Desconto em relatórios', (int) ($caps['desconto_relatorios_pct'] ?? 0).'% de desconto'];
        } elseif ($caps['escada_ordinarias'] ?? false) {
            if (($processos = (int) ($caps['processos_monitorados_inclusos'] ?? 0)) > 0) {
                $itens[] = ['Processos acompanhados', (string) $processos];
            }
            $itens[] = ['Consultas ordinárias', $caps['consultas_inclusas_mes'].'/mês'];
            // Um desconto só quando extras e relatórios têm o mesmo % (escada pública, 2026-10-14);
            // o topo cobra extra a custo + margem e relatório com %, então segue em duas linhas.
            $unico = self::descontoAvulsa($caps) !== null && self::descontoAvulsa($caps) === (int) ($caps['desconto_relatorios_pct'] ?? -1);
            $itens[] = $unico
                ? ['Extras e relatórios', $caps['desconto_relatorios_pct'].'% de desconto']
                : ['Extraordinárias e excedentes', self::cobrancaConsultas($caps)];
            $itens[] = ['Partes · semanal', $caps['partes_inclusas'].' '.((int) $caps['partes_inclusas'] === 1 ? 'busca automática' : 'buscas automáticas')];
            foreach (['essencial' => 'Relatório Essencial', 'completo' => 'Relatório Completo'] as $tipo => $rotulo) {
                if (($qtd = (int) ($caps['relatorios_'.$tipo.'_inclusos_mes'] ?? 0)) > 0) {
                    $itens[] = [$rotulo, $qtd.'/mês'];
                }
            }
            if (! $unico) {
                $itens[] = ['Demais relatórios', $caps['desconto_relatorios_pct'].'% de desconto'];
            }
        } else {
            foreach ([
                'processos_monitorados_inclusos' => ['Processos de terceiros', ' acompanhados'],
                'consultas_inclusas_mes' => ['Consultas', '/mês'],
                'certidoes_inclusas_mes' => ['Certidões de tribunais', '/mês'],
                'protesto_divida_inclusas_mes' => ['CADIN Nacional', '/mês'],
            ] as $chave => [$rotulo, $sufixo]) {
                if ((int) ($caps[$chave] ?? 0) > 0) {
                    $itens[] = [$rotulo, number_format((int) $caps[$chave], 0, ',', '.').$sufixo];
                }
            }
        }
        $itens[] = ['Cálculos judiciais', $coluna['valores']['calculos']];
        $itens[] = ['Arquivos', $coluna['valores']['armazenamento']];
        $itens[] = ['Equipe', $coluna['valores']['assentos'] === 'Ilimitados' ? 'Usuários ilimitados' : $coluna['valores']['assentos'].' '.($coluna['valores']['assentos'] === 1 ? 'usuário' : 'usuários')];

        return $itens;
    }

    /**
     * Frase curta do item no card (2026-10-14, referência Jusfy): a parte que muda entre planos vai
     * em negrito e o resto lê como frase, em vez de "rótulo — valor" quebrando no meio.
     * Rótulo desconhecido cai no formato "rótulo — valor", nunca some.
     *
     * @return array{0: string, 1: string, 2: string} [antes, destaque, depois]
     */
    public static function fraseItem(string $rotulo, string $valor): array
    {
        $porMes = fn (string $v): ?int => preg_match('/^(\d+)\/mês$/u', $v, $m) ? (int) $m[1] : null;
        $porDia = fn (string $v): ?int => preg_match('/^(\d+)\/dia$/u', $v, $m) ? (int) $m[1] : null;
        // Com a cota diária (08/12/2026) o texto ao cliente não fala em "ordinária" nem "extraordinária".

        return match ($rotulo) {
            'Consultas gratuitas' => $porDia($valor) !== null
                ? ['', $porDia($valor).' consultas gratuitas', ' por dia']
                : ['Consultas gratuitas: ', $valor, ''],
            'Além da cota' => ['', $valor, ' além da cota do dia'],
            'Cartório sem taxa' => $porDia($valor) !== null
                ? ['', $porDia($valor).' atos de cartório', ' por dia sem taxa, só o emolumento']
                : ['Cartório sem taxa: ', $valor, ''],
            'Desconto em relatórios' => ['', $valor, ' nos relatórios'],
            'Processos por OAB ilimitados' => ['', $valor, ' com processos ilimitados'],
            'Alertas por OAB' => ['', $valor, ', só alertas'],
            'Extras e relatórios' => ['', $valor, ' em consultas pagas e relatórios'],
            'Descontos da investigação' => ['', '', $valor],
            'Demais relatórios' => ['', $valor, ' nos demais relatórios'],
            'Extraordinárias e excedentes' => preg_match('/^Custo \+ (R\$ [\d.,]+)/u', $valor, $c)
                ? ['Consultas além da cota a ', 'custo + '.$c[1], ' + impostos']
                : ['Consultas além da cota: ', $valor, ''],
            'Consultas ordinárias' => $porMes($valor) !== null
                ? ['', $porMes($valor).' consultas gratuitas', ' por mês']
                : ['Consultas gratuitas: ', $valor, ''],
            'Processos acompanhados' => ['Acompanhamento de ', $valor.' '.((int) $valor === 1 ? 'processo' : 'processos'), ' incluído'],
            'Partes · semanal' => ['', $valor, ' por novos processos, com verificação semanal'],
            'Relatório Essencial', 'Relatório Completo' => $porMes($valor) !== null
                ? ['', $porMes($valor).' '.$rotulo, ' por mês']
                : [$rotulo.' - ', $valor, ''],
            'Cálculos judiciais' => match (true) {
                $valor === 'Ilimitados' => ['Cálculos judiciais ', 'ilimitados', ''],
                (bool) preg_match('/^(\d+) por mês$/u', $valor, $m) => ['', $m[1].' cálculos judiciais', ' por mês'],
                default => ['Cálculos judiciais: ', $valor, ''],
            },
            'Arquivos' => ['', $valor, ' de arquivos'],
            'Equipe' => ['', $valor, ''],
            'Sócios' => ['Empresas em que a pessoa é sócia, ', $valor, ''],
            // Integrador (2026-10-30): valor na frente, serviço depois — o padrão da casa, e o que
            // cabe no card sem quebrar. O "+ emolumento" mora na nota da cota, não em cada linha.
            'Pesquisa prévia' => ['', $valor, ' na pesquisa prévia'],
            'Matrícula' => ['', $valor, ' na matrícula'],
            'Inteiro teor' => ['', $valor, ' no inteiro teor'],
            'Canal' => ['Consultas pela ', $valor, ', sem cota'],
            'Ferramenta de investigação' => ['', 'Ferramenta de investigação', ', do CPF às empresas e bens'],
            default => [$rotulo.' - ', $valor, ''],
        };
    }

    /** Categorias de vitrine, na ordem de comunicação (advogado primeiro, CLAUDE.md). */
    public const CATEGORIAS = ['juridico' => 'Jurídico', 'investigativo' => 'Investigativo', 'integrador' => 'Integrador'];

    /**
     * @param  array<string, array<string, mixed>>  $colunas
     * @return array<string, array<string, mixed>>
     */
    public static function daCategoria(array $colunas, string $categoria): array
    {
        return array_filter($colunas, fn ($c) => ($c['categoria'] ?? 'juridico') === $categoria);
    }

    /**
     * Categorias com pelo menos um plano PAGO, na ordem de `CATEGORIAS`.
     *
     * @param  array<string, array<string, mixed>>  $colunas
     * @return array<string, string>
     */
    public static function categorias(array $colunas): array
    {
        $tem = collect($colunas)->reject(fn ($c) => $c['codigo'] === 'free')->pluck('categoria')->unique()->all();

        return array_filter(self::CATEGORIAS, fn ($chave) => in_array($chave, $tem, true), ARRAY_FILTER_USE_KEY);
    }

    /**
     * O bloco de cota do card (número grande + rótulo). "Gratuitas" explícito: dentro da cota a
     * consulta não debita saldo (pedido do Felipe, 2026-10-14). `null` = plano sem cota (Gratuito).
     *
     * @return array{numero: string, por: string, rotulo: string, nota: string, data: string}|null
     */
    public static function cotaCard(array $coluna): ?array
    {
        $caps = $coluna['plano']->capabilities ?? [];
        // Integrador: o bloco de número grande não tem cota para mostrar (o plano não tem) nem,
        // desde 31/10/2026, crédito de volta. Carrega a ECONOMIA contra o avulso da API, que é a
        // oferta do plano. É aqui que o "+ emolumento" é dito, uma vez, em vez de em cada taxa.
        //
        // 🔴 O MENOR dos três descontos, com `floor`. Os reais são 71% na prévia, 74% na matrícula
        // e 75% no inteiro teor; o card não leva "até", então anunciar o maior seria falso na
        // prévia. Derivado da config — taxa nova entra no cálculo sem ninguém reescrever o número.
        if (($coluna['categoria'] ?? 'juridico') === SubscriptionPlan::CATEGORIA_INTEGRADOR) {
            $descontos = [];
            foreach (\App\Support\Consultas\PrecoOnr::FONTES as $fonte) {
                $avulso = \App\Support\Consultas\PrecoOnr::taxaAvulsaApi($fonte);
                $plano = (float) config("planos.integradores.{$coluna['codigo']}.taxas.{$fonte}", 0);
                if ($avulso > 0) {
                    $descontos[] = (int) floor((1 - $plano / $avulso) * 100);
                }
            }
            if ($descontos === []) {
                return null;
            }
            $pct = (string) min($descontos);

            return [
                'numero' => '−'.$pct.'%', 'por' => '', 'rotulo' => 'na taxa de cartório',
                'nota' => 'comparado ao avulso da API · emolumento à parte',
                'data' => $pct,
            ];
        }
        if (($coluna['categoria'] ?? 'juridico') === 'investigativo') {
            $credito = (int) ($caps['credito_inclusas_mes'] ?? 0);
            $creditoTxt = $credito.' '.($credito === 1 ? 'consulta' : 'consultas').' de crédito por mês';
            $previa = '. '.self::CARTORIO_INVESTIGACAO.' Na cota, '.self::PREVIA_NA_LOCALIZACAO.'.';
            if ($caps['localizacao_ilimitada'] ?? false) {
                return ['numero' => 'Ilimitadas', 'por' => '', 'rotulo' => 'localizações na cota', 'nota' => 'uso justo de '.(int) ($caps['localizacao_teto_dia'] ?? 0).' por dia · '.$creditoTxt.$previa, 'data' => 'ilimitada'];
            }
            // Cota diária de localização (08/12/2026).
            if (($dia = (int) ($caps['localizacao_inclusas_dia'] ?? 0)) > 0) {
                return ['numero' => (string) $dia, 'por' => '/dia', 'rotulo' => 'localizações na cota', 'nota' => 'todo dia, e '.$creditoTxt.$previa, 'data' => (string) $dia];
            }
            $n = (int) ($caps['localizacao_inclusas_mes'] ?? 0);

            return $n > 0 ? ['numero' => (string) $n, 'por' => '/mês', 'rotulo' => 'localizações na cota', 'nota' => 'e '.$creditoTxt.$previa, 'data' => (string) $n] : null;
        }
        if (EscadaPlanos::diaria($caps)) {
            $dia = (string) (int) $caps['consultas_inclusas_dia'];

            return ['numero' => $dia, 'por' => '/dia', 'rotulo' => 'consultas gratuitas', 'nota' => 'todo dia, inclusive certidões, sem custo por consulta', 'data' => $dia];
        }
        $n = $caps['consultas_inclusas_mes'] ?? null;

        return ($caps['escada_ordinarias'] ?? false) && $n !== null
            ? ['numero' => (string) $n, 'por' => '/mês', 'rotulo' => 'consultas gratuitas', 'nota' => 'inclusas na mensalidade, sem custo por consulta', 'data' => (string) $n]
            : null;
    }

    /** O card Empresarial (oferta sob consulta) como coluna — antes montado no partial da landing. */
    public static function colunaEmpresarial(): array
    {
        $oferta = config('ofertas.empresarial');
        $caps = EscadaPlanos::capabilities($oferta) + ['oabs_monitoradas' => $oferta['oabs'], 'extraordinarias_margem_centavos' => $oferta['extraordinarias_margem_centavos']];
        $base = collect(self::colunas(SubscriptionPlan::allActive()))->firstWhere('codigo', 'corporativo');

        return [
            'codigo' => 'empresarial', 'nome' => $oferta['rotulo'], 'categoria' => 'juridico',
            'preco_mes' => $oferta['mensalidade'], 'preco_ano' => 0, 'is_recomendado' => false,
            // Cota diária (08/12/2026): o Empresarial sai da tabela e vira proposta.
            'sob_consulta' => true,
            'plano' => new SubscriptionPlan(['capabilities' => $caps]),
            'valores' => $base['valores'],
        ];
    }

    /** Condição de consultas fora da cota, derivada das mesmas capabilities da cobrança. */
    public static function cobrancaConsultas(array $caps): string
    {
        if (EscadaPlanos::diaria($caps)) {
            return 'R$ '.number_format((float) ($caps['excedente_cota'] ?? 0), 2, ',', '.').' por consulta';
        }
        if (isset($caps['extraordinarias_margem_centavos'])) {
            return 'Custo + R$ '.number_format($caps['extraordinarias_margem_centavos'] / 100, 2, ',', '.').' + impostos/taxas';
        }

        $desconto = self::descontoAvulsa($caps);

        return $desconto !== null ? $desconto.'% de desconto' : 'Tabela avulsa';
    }

    /**
     * Os dois tiers que a escada quer vender — por `codigo`, que não é sempre o rótulo: na escada
     * 2026-10 só `profissional` (**Pro**) e `corporativo` (**Comercial**) ainda divergem do nome
     * exibido. `escritorio` passou a exibir o próprio nome (**Escritório**) — "Equipe" era o rótulo
     * antigo dele, antes da escada 2026-10.
     */
    public const CODIGO_RECOMENDADO = 'profissional';

    public const CODIGO_MELHOR_CUSTO = 'escritorio';

    /**
     * Rótulo de público de cada card (planos simples 2026-10, estilo Notion: diz PARA QUEM é o
     * tier, não o que ele tem). Código fora do mapa fica sem rótulo.
     */
    public const PUBLICO = [
        'free' => 'Para experimentar',
        'essencial' => 'Para o advogado autônomo',
        'profissional' => 'Para o escritório pequeno',
        'escritorio' => 'Para escritórios em crescimento',
        'corporativo' => 'Para operações grandes',
        'integrador' => 'Para quem revende por API',
    ];

    /**
     * As linhas da matriz, agrupadas. Só entra aqui o que VARIA entre tiers — o que é igual nos
     * seis está em `inclusoEmTodos()`, porque seis check idênticos em fila é ruído, não informação.
     *
     * Cada linha é [chave, rótulo, texto de ajuda].
     *
     * @return array<string, array<int, array{0:string,1:string,2:?string}>>
     */
    public static function grupos(): array
    {
        return [
            // Escada 2026-10: sucede o grupo `Comercial` (saldo/desconto por uso) — o argumento de
            // venda agora é cota por mês, não saldo em reais. As linhas de preço unitário
            // (`preco_avulsa`, `preco_varredura`) e o `desconto` percentual SAÍRAM da matriz: preço
            // da consulta extra e peso de fonte cara ficam fora do card de anúncio (spec §5.4).
            'O que o plano inclui' => [
                ['oabs', 'Monitoramento por OAB', 'Todas as intimações das suas OABs, em todos os tribunais, no dia em que saem. Sem limite de processos.'],
                ['partes', 'Monitoramento semanal de partes', 'Cada combinação conta um cliente, tribunal e grau. Fontes elegíveis; excedentes e verificações adicionais cobrados à parte.'],
                ['franquia_consultas', 'Consultas gratuitas por dia (inclui certidões)', 'Consultas a CNPJ, CPF, CNDs, protestos, sanções, processos e demais fontes. A cota renova todo dia à meia-noite. Além dela, R$ '.number_format((float) config('planos.cota_diaria.excedente', 0.5), 2, ',', '.').' por consulta; fontes de terceiros têm preço próprio, exibido antes do clique.'],
                ['cartorio_dia', 'Atos de cartório sem taxa por dia', 'Pesquisa prévia, matrícula e inteiro teor: você paga só o emolumento do cartório.'],
                ['relatorios_inclusos', 'Relatórios incluídos por mês', 'Uma UF, sem adicionais, nas composições elegíveis.'],
                ['desconto_relatorios', 'Desconto em relatórios', 'Vale para relatórios além dos incluídos. Respeita o piso de custos, impostos e taxas; emolumentos à parte.'],

                ['calculos', 'Cálculos judiciais', null],
                ['reunioes', 'Reuniões com o nosso time', null],
            ],
            'Análise e relatórios' => [
                ['export', 'Exportação', null],
                ['score_historico', 'Histórico de score de risco', null],
                ['pdf_executivo', 'PDF executivo', null],
            ],
            'Operação' => [
                ['api_tokens', 'Tokens, webhook e integração por API', 'Emissão de tokens Bearer, configuração de webhook e uso dos endpoints /v1. A API abre pela liberação manual da conta, pedida ao nosso time.'],
                ['frequencia', 'Frequência mínima de monitoramento', null],
                ['armazenamento', 'Armazenamento de arquivos', null],
                ['retencao', 'Retenção do histórico', null],
                ['agenda_ics', 'Prazos no Google Agenda / Outlook', null],
            ],
            'Equipe' => [
                ['assentos', 'Acessos individuais inclusos', null],
                ['assento_extra', 'Acesso adicional', null],
            ],
        ];
    }

    /** @return array<int, string> */
    public static function inclusoEmTodos(): array
    {
        return [
            'Clientes e participantes sem limite de cadastro',
            'Cálculos judiciais',
            'PDF executivo e dossiê de CNPJ',
            'Comece sem pagar: o Gratuito cobra só o que você usar',
        ];
    }

    /**
     * Uma coluna por plano, com os valores já formatados para a tela.
     *
     * `true` vira check, `false` vira travessão, string vira o texto — o contrato que as duas views
     * usam para desenhar a célula sem reinterpretar capability nenhuma.
     *
     * @param  Collection<int, SubscriptionPlan>  $planos
     * @param  ?string  $planoAtualCodigo  o tier do usuário logado; `null` na página pública, que
     *                                     não tem assinante para comparar
     * @return array<string, array<string, mixed>>
     */
    public static function colunas(Collection $planos, ?string $planoAtualCodigo = null): array
    {
        $exportMap = ['csv' => 'CSV', 'excel' => 'Excel', 'api' => 'API'];

        $colunas = [];

        foreach ($planos as $plano) {
            $caps = $plano->capabilities ?? [];
            $codigo = $plano->codigo;
            $isFree = $codigo === 'free';

            // O armazenamento tem fallback em config porque nem todo tier declara a capability —
            // ler direto de `$caps` faria o plano cair no "Ilimitado" por omissão, que é o oposto.
            $armazenamentoMb = array_key_exists('armazenamento_mb', $caps)
                ? $caps['armazenamento_mb']
                : config("arquivos.quota_por_plano_mb.{$codigo}", config('arquivos.quota_padrao_mb', 250));

            $exportList = collect($caps['export'] ?? [])->map(fn ($e) => $exportMap[$e] ?? $e)->implode(' + ');
            $frequenciaMin = (int) ($caps['frequencia_minima_dias'] ?? 30);
            $precoAssentoExtra = (int) $plano->preco_assento_extra_centavos;
            // OAB ausente ou zerada (0 é o caso do Gratuito, de propósito — ver global-constraints
            // da escada 2026-10) vira travessão: "0 OABs" leria como limite, não como ausência.
            $oabsN = (int) ($caps['oabs_monitoradas'] ?? 0);

            $colunas[$codigo] = [
                'plano' => $plano,
                'publico' => self::PUBLICO[$codigo] ?? null,
                // Âncora de preço do card recomendado ("R$ 3,30 por dia"): mês comercial de 30 dias.
                'preco_dia' => $plano->preco_mensal_centavos / 100 / 30,
                'resumo' => self::resumo($plano, $caps, $oabsN),
                'nome' => $plano->nome,
                'codigo' => $codigo,
                'categoria' => $plano->categoria(),
                'is_free' => $isFree,
                'is_atual' => $planoAtualCodigo !== null && $codigo === $planoAtualCodigo,
                'is_recomendado' => $codigo === self::CODIGO_RECOMENDADO,
                'is_melhor_custo' => $codigo === self::CODIGO_MELHOR_CUSTO,
                // Escada 2026-10: nenhum tier da vitrine é mais "ao custo" — o excedente de cota
                // passa a ser custo + margem fixa (`margem_avulsa`), mecanismo e selo diferentes.
                // O selo "Consultas ao custo" fica morto no código (header da view ainda o lê),
                // sempre `false`, até alguém reativar a decisão por config como fazia o 2026-09-02.
                'is_ao_custo' => false,
                'preco_mes' => $plano->preco_mensal_centavos / 100,
                'preco_ano' => $plano->preco_anual_centavos / 100,
                'valores' => [
                    'partes' => (int) ($caps['partes_inclusas'] ?? 0) > 0 ? $caps['partes_inclusas'].' combinações' : false,
                    'relatorios_inclusos' => implode(' + ', array_filter([($caps['relatorios_essencial_inclusos_mes'] ?? 0) > 0 ? $caps['relatorios_essencial_inclusos_mes'].' Essencial' : null, ($caps['relatorios_completo_inclusos_mes'] ?? 0) > 0 ? $caps['relatorios_completo_inclusos_mes'].' Completo' : null])) ?: false,
                    'desconto_relatorios' => isset($caps['desconto_relatorios_pct']) ? $caps['desconto_relatorios_pct'].'%' : false,
                    // Escada 2026-10: OAB, certidão, consulta e processo de terceiro são cota por
                    // mês — substituem o saldo em reais (`creditos_inclusos` = 0 nos 4 pagos) e o
                    // preço unitário/desconto, que saem da matriz (spec §5.4: preço da consulta
                    // extra e peso de fonte cara ficam fora do card de anúncio).
                    //
                    // OAB ausente ou zerada (Gratuito, de propósito) vira travessão — nunca "0
                    // OABs", que leria como limite e não como ausência.
                    'oabs' => $oabsN > 0
                        ? (($caps['oab_somente_alertas'] ?? false) ? 'Só alertas · ' : 'Ilimitado · ').$oabsN.' OAB'.($oabsN === 1 ? '' : 's')
                        : false,
                    // `false` = a linha some para este tier. Franquia ausente é "sem franquia", e
                    // escrever "0" ali sugeriria um limite de zero, que é outra coisa.
                    'certidoes' => ($cert = $caps['certidoes_inclusas_mes'] ?? null) === null
                        ? false
                        : number_format((int) $cert, 0, ',', '.').'/mês',
                    'franquia_consultas' => EscadaPlanos::diaria($caps)
                        ? number_format((int) $caps['consultas_inclusas_dia'], 0, ',', '.').'/dia'
                        : (($n = $caps['consultas_inclusas_mes'] ?? null) === null
                            ? false
                            : number_format((int) $n, 0, ',', '.').'/mês'),
                    'cartorio_dia' => EscadaPlanos::diaria($caps) && (int) ($caps['cartorio_inclusos_dia'] ?? 0) > 0
                        ? (int) $caps['cartorio_inclusos_dia'].'/dia'
                        : false,
                    'protesto_divida' => ($pd = $caps['protesto_divida_inclusas_mes'] ?? null) === null
                        ? false
                        : number_format((int) $pd, 0, ',', '.').'/mês',
                    'franquia_processos' => ($p = $caps['processos_monitorados_inclusos'] ?? null) === null
                        ? false
                        : number_format((int) $p, 0, ',', '.'),
                    // Sem capability própria: cálculo judicial é limitado só no Gratuito (2/mês) e
                    // ilimitado em todo plano pago — inclusive o `enterprise` do trial.
                    'calculos' => $isFree ? '2 por mês' : 'Ilimitados',
                    'reunioes' => (bool) ($caps['reunioes'] ?? false) ? 'Ilimitadas' : false,
                    'export' => $exportList !== '' ? $exportList : false,
                    'score_historico' => (bool) ($caps['score_historico'] ?? false),
                    'pdf_executivo' => in_array($codigo, \App\Providers\AppServiceProvider::TIERS_COM_MARCA_DAGUA, true)
                        ? 'Com marca d’água'
                        : 'Sem marca d’água',
                    'api_tokens' => (bool) ($caps['api_tokens'] ?? false),
                    'frequencia' => $frequenciaMin <= 1 ? 'Diária' : 'A cada '.$frequenciaMin.' dias',
                    'armazenamento' => $armazenamentoMb === null
                        ? 'Ilimitado'
                        // TB desde 2026-09-14: o topo passou a 1 TB (D9) e a vitrine exibia
                        // "1.024 GB", que é o mesmo número lido pior.
                        : ($armazenamentoMb >= 1024 * 1024
                            ? number_format($armazenamentoMb / (1024 * 1024), 0, ',', '.').' TB'
                            : ($armazenamentoMb >= 1024
                                ? number_format($armazenamentoMb / 1024, 0, ',', '.').' GB'
                                : number_format($armazenamentoMb, 0, ',', '.').' MB')),
                    // "Sem prazo", não "Ilimitada" — CDC art. 37: "ilimitado" só junto de OAB.
                    'retencao' => ($caps['retencao_meses'] ?? null) === null
                        ? 'Sem prazo'
                        : $caps['retencao_meses'].' meses',
                    'agenda_ics' => (bool) ($caps['agenda_ics'] ?? false),
                    // 9999 é "sem teto" (mesmo sentinel do card público, que já mostra "Usuários
                    // ilimitados" para este tier) — "Sob medida" e um preço de acesso extra juntos
                    // contradiziam o card: não dá pra cobrar por assento além de um limite que não
                    // existe.
                    'assentos' => $plano->assentos_inclusos >= 9999
                        ? 'Ilimitados'
                        : $plano->assentos_inclusos,
                    'assento_extra' => $plano->assentos_inclusos >= 9999
                        ? false
                        : ($precoAssentoExtra > 0
                            ? 'R$ '.number_format($precoAssentoExtra / 100, 0, ',', '.').'/mês'
                            : false),
                ],
            ];
        }

        return $colunas;
    }

    /**
     * Desconto percentual do plano nas consultas além da cota (`margem_avulsa` tipo desconto), ou
     * `null` quando o plano não usa a escada percentual. Fonte única dos cards — nunca literal.
     *
     * @param  array<string, mixed>  $caps
     */
    public static function descontosInvestigacao(array $caps): string
    {
        return 'Até '.(self::descontoAvulsa($caps) ?? 0).'% em consultas fora da cota. '
            .(int) ($caps['desconto_relatorios_pct'] ?? 0).'% em relatórios.';
    }

    /**
     * As linhas curtas da tela Planos do Estúdio, com os mesmos rótulos em toda a categoria: a
     * pessoa compara os planos linha a linha, e a gaveta mostra o antes e o depois da troca.
     *
     * @return array<string, string>
     */
    public static function linhasEstudio(SubscriptionPlan $plano): array
    {
        $caps = (array) ($plano->capabilities ?? []);
        $n = fn (string $chave): int => (int) ($caps[$chave] ?? 0);
        $relatorios = $n('desconto_relatorios_pct') > 0 ? $n('desconto_relatorios_pct').'%' : 'Não Tem';
        $pessoas = $plano->assentos_inclusos >= 9999 ? 'Sem Limite' : (string) max(1, (int) $plano->assentos_inclusos);

        if ($plano->categoria() === 'investigativo') {
            return [
                'Localizações por Dia' => (string) $n('localizacao_inclusas_dia'),
                'Consultas de Crédito por Mês' => (string) $n('credito_inclusas_mes'),
                'Desconto Fora da Cota' => 'Até '.(self::descontoAvulsa($caps) ?? 0).'%',
                'Desconto em Relatórios' => $relatorios,
                'Pessoas na Conta' => $pessoas,
            ];
        }

        $oabs = $n('oabs_monitoradas');

        return [
            'Consultas por Dia' => EscadaPlanos::diaria($caps) ? (string) $n('consultas_inclusas_dia')
                : ($n('consultas_inclusas_mes') > 0 ? $n('consultas_inclusas_mes').' por Mês' : 'Pagas por Uso'),
            'OABs' => $oabs === 0 ? 'Não Tem' : $oabs.(($caps['oab_somente_alertas'] ?? false) ? ', Só Alertas' : ''),
            'Partes Vigiadas' => $n('partes_inclusas') > 0 ? (string) $n('partes_inclusas') : 'Não Tem',
            'Cartório sem Taxa' => $n('cartorio_inclusos_dia') > 0 ? $n('cartorio_inclusos_dia').' por Dia' : 'Não Tem',
            'Desconto em Relatórios' => $relatorios,
            'Pessoas na Conta' => $pessoas,
        ];
    }

    public static function descontoAvulsa(array $caps): ?int
    {
        $m = (array) ($caps['margem_avulsa'] ?? []);

        return ($m['tipo'] ?? null) === 'desconto' && (float) ($m['valor'] ?? 0) > 0 ? (int) round((float) $m['valor']) : null;
    }

    /** O menor preço do Gratuito entre as categorias — o "a partir de" da vitrine. */
    public static function precoMinimoConsulta(): float
    {
        $precos = array_filter(array_map('floatval', (array) config('advocacia.preco_gratuito_por_categoria', [])));

        return $precos === [] ? 0.0 : min($precos);
    }

    /**
     * As linhas curtas do card (planos simples 2026-10): até 6, 7 quando o tier tem reunião com o
     * time (a linha do CADIN Nacional entrou em 2026-10-08). Tudo sai da capability — franquia ausente não vira linha, nunca "0".
     *
     * @param  array<string, mixed>  $caps
     * @return array<int, string>
     */
    private static function resumo(SubscriptionPlan $plano, array $caps, int $oabsN): array
    {
        // Integrador (2026-10-30): o resumo é o do ATACADO. Sem este ramo ele cairia no texto do
        // Gratuito, de onde herda as capabilities, e o card de quem revende falaria de alerta por OAB.
        if (($caps['categoria'] ?? null) === SubscriptionPlan::CATEGORIA_INTEGRADOR) {
            $real = fn (float $v): string => 'R$ '.number_format($v, 2, ',', '.');
            // "R$ 2,90 / 3,90 / 4,90": o símbolo UMA vez. Repetido três vezes a linha estourava a
            // célula da proposta em PDF, que é onde este resumo é lido.
            $taxas = array_map(
                fn (string $f) => number_format((float) \App\Support\Consultas\PrecoOnr::paraPlano($f, $plano->codigo)['taxa'], 2, ',', '.'),
                \App\Support\Consultas\PrecoOnr::FONTES,
            );
            $taxas[0] = 'R$ '.$taxas[0];

            return [
                $real($plano->preco_mensal_centavos / 100).'/mês, sem cota e sem crédito',
                'Cartório a '.implode(' / ', $taxas).' + emolumento',
                'Consultas pela API, sem cota',
            ];
        }
        if (EscadaPlanos::diaria($caps)) {
            $cartorio = (int) ($caps['cartorio_inclusos_dia'] ?? 0);

            return array_values(array_filter([
                $oabsN === 1 ? '1 OAB com processos ilimitados' : $oabsN.' OABs com processos ilimitados',
                $caps['consultas_inclusas_dia'].' consultas gratuitas por dia, incluindo certidões',
                self::cobrancaConsultas($caps).' além da cota do dia',
                $cartorio > 0 ? $cartorio.' atos de cartório por dia sem taxa, só o emolumento' : null,
                (int) $caps['partes_inclusas'] === 1 ? '1 combinação de partes com verificação semanal' : $caps['partes_inclusas'].' combinações de partes com verificação semanal',
                $caps['desconto_relatorios_pct'].'% de desconto em relatórios',
            ]));
        }
        if ($caps['escada_ordinarias'] ?? false) {
            return [
                $oabsN === 1 ? '1 OAB com processos ilimitados' : $oabsN.' OABs com processos ilimitados',
                $caps['consultas_inclusas_mes'].' consultas ordinárias/mês, incluindo certidões',
                (int) $caps['partes_inclusas'] === 1 ? '1 combinação de partes com verificação semanal' : $caps['partes_inclusas'].' combinações de partes com verificação semanal',
                $caps['desconto_relatorios_pct'].'% de desconto em consultas extras e relatórios',
            ];
        }

        $n = fn ($v) => number_format((int) $v, 0, ',', '.');
        $linhas = [];

        // "Ilimitado" só junto da OAB (CDC art. 37), sempre na frase canônica "copy sedutora
        // 2026-10" (task-8): "Monitoramento de processos ilimitado pela sua OAB". Sem OAB
        // (Gratuito) o argumento é o uso avulso.
        // OAB só de alertas (Gratuito, 2026-10-08) NÃO é "monitoramento ilimitado": sem a carteira
        // nos tribunais, prometer isso seria propaganda enganosa (CDC art. 37).
        $somenteAlertas = (bool) ($caps['oab_somente_alertas'] ?? false);
        if ($oabsN > 0 && ! $somenteAlertas) {
            $linhas[] = 'Monitoramento de processos ilimitado pela sua OAB · '.$oabsN.' OAB'.($oabsN === 1 ? '' : 's');
        } else {
            $linhas[] = 'Consultas a partir de R$ '.number_format(self::precoMinimoConsulta(), 2, ',', '.').', sem mensalidade';
            if ($oabsN > 0) {
                $linhas[] = 'Alertas de intimação da sua OAB · '.$oabsN.' OAB'.($oabsN === 1 ? '' : 's');
            }
        }
        // Cota de processos acompanhados e, só depois, o preço de quem passa dela (2026-10-31).
        // "De terceiros" distingue da OAB, que é ilimitada — sem essa palavra o número pareceria um
        // TETO do monitoramento, e ele não é.
        $procInclusos = (int) ($caps['processos_monitorados_inclusos'] ?? 0);

        if ($procInclusos > 0) {
            $linhas[] = $n($procInclusos).' '.($procInclusos === 1 ? 'processo' : 'processos').' de terceiros acompanhados, inclusos';
        }

        if (is_numeric($mensal = $caps['preco_mensal_processo'] ?? null)) {
            $linhas[] = ($procInclusos > 0 ? 'Processo a mais: R$ ' : 'Processo monitorado por R$ ')
                .number_format((float) $mensal, 2, ',', '.').'/mês';
        }

        // Certidões e consultas numa linha só (2026-10-08): abre espaço para o desconto sem o card crescer.
        $cert = $caps['certidoes_inclusas_mes'] ?? null;
        $cons = $caps['consultas_inclusas_mes'] ?? null;
        if ($cert !== null || $cons !== null) {
            $partes = [];
            if ($cert !== null) {
                $partes[] = $n($cert).' '.((int) $cert === 1 ? 'certidão' : 'certidões');
            }
            if ($cons !== null) {
                $partes[] = $n($cons).' '.((int) $cons === 1 ? 'consulta' : 'consultas');
            }
            $linhas[] = implode(' e ', $partes).' por mês incluídas';
        }
        // Cesta "CADIN Nacional" (repasse de 2026-10-08). "Pesquisas", nunca "consultas":
        // o cliente leria que saem da cota de consultas. O "+" marca que é a mais.
        if (($pd = $caps['protesto_divida_inclusas_mes'] ?? null) !== null) {
            $linhas[] = '+ '.$n($pd).' '.((int) $pd === 1 ? 'pesquisa' : 'pesquisas').' no CADIN Nacional por mês';
        }
        if ($plano->categoria() === SubscriptionPlan::CATEGORIA_INVESTIGATIVO) {
            $linhas[] = self::descontosInvestigacao($caps);
        } elseif (($desconto = self::descontoAvulsa($caps)) !== null) {
            $linhas[] = 'Passou da cota? '.$desconto.'% de desconto nas consultas';
        }
        $assentos = (int) $plano->assentos_inclusos;
        $linhas[] = $assentos >= 9999
            ? 'Usuários ilimitados'
            : $assentos.' '.($assentos === 1 ? 'usuário' : 'usuários');

        if ((bool) ($caps['reunioes'] ?? false)) {
            $linhas[] = 'Reuniões ilimitadas com o nosso time';
        }

        return $linhas;
    }
}

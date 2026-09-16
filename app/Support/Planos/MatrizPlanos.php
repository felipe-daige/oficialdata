<?php

namespace App\Support\Planos;

use App\Models\SubscriptionPlan;
use App\Support\Dinheiro;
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
    /**
     * Os dois tiers que a escada quer vender — por `codigo`, que desde o rebatismo de 2026-08-18
     * NÃO é o rótulo: `profissional` aparece como **Pro** e `escritorio` como **Equipe**.
     */
    public const CODIGO_RECOMENDADO = 'profissional';

    public const CODIGO_MELHOR_CUSTO = 'escritorio';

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
            'Comercial' => [
                ['saldo', 'Saldo incluso por mês', 'Crédito em reais liberado a cada ciclo, usável em qualquer produto.'],
                ['franquia_consultas', 'Consultas inclusas por mês', 'Consultas que não consomem saldo. Cada fonte consultada conta uma consulta; certidões de distribuição judicial contam 2 ou 3, porque custam mais caro na origem. Passando da franquia nada é bloqueado — o excedente sai pelo preço de custo.'],
                ['franquia_processos', 'Processos monitorados inclusos', 'Processos acompanhados sem custo por verificação. Acima da franquia, cada verificação sai pelo preço de custo da fonte — e os tribunais que lemos com robô próprio seguem em R$ 0,00.'],
                ['preco_avulsa', 'Preço por consulta avulsa (fonte)', 'Fontes pagas e sensíveis têm piso de R$ 1 por fonte após os descontos, no trial e nos demais planos. A assinatura Corporativo cobra preço de custo, incluindo fontes próprias a custo zero. Fontes próprias gratuitas são exceções. Acordos personalizados podem definir cortesia, custo ou preço negociado.'],
                ['preco_varredura', 'Preço por verificação de monitoramento', 'Preço FIXO por plano de cada verificação de processo — desde 2026-08-22 substitui o desconto percentual do tier, igual para carteira de 1 e de 1.000. No Corporativo é AO CUSTO desde 2026-09-02: você paga o repasse da consulta, R$ 0,00 nos tribunais que lemos com robô próprio e o preço da fonte nos demais. Vale igual na vigilância de partes, que multiplica esse número pelas verificações do mês.'],
                ['desconto', 'Desconto no restante das consultas avulsas', 'Percentual sobre o que ainda é cobrado por uso fora das duas linhas fixas acima. Não incide sobre emolumento de cartório nem vigilância de parte (preço tabelado próprio).'],
            ],
            'Análise e relatórios' => [
                ['bi', 'BI', null],
                ['export', 'Exportação', null],
                ['score_historico', 'Histórico de score fiscal', null],
                ['clearance_full', 'Clearance completo (tributo item a item)', null],
                ['pdf_executivo', 'PDF executivo', null],
            ],
            'Operação' => [
                ['api_tokens', 'Tokens, webhook e integração por API', 'Emissão de tokens Bearer, configuração de webhook e uso dos endpoints /v1. Exige assinatura ativa a partir do Essencial; trial não libera.'],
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
            'Monitoramentos pagos sem teto comercial',
            'Clearance em lote',
            'Qualquer produto e frequência, pagos com saldo',
            'PDF executivo e dossiê de CNPJ',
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
        $biMap = ['basico' => 'Básico', 'completo' => 'Completo'];
        $tetoMp = (int) config('services.mercadopago.preapproval_teto_centavos', 400000);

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
            $descontoPct = (float) ($caps['desconto_pct'] ?? 0);
            $precoAvulsa = (float) ($caps['preco_avulsa_infosimples'] ?? \App\Support\Consultas\PrecoAvulsaInfosimplesResolver::PADRAO);
            $precoVarredura = (float) ($caps['preco_varredura_processo'] ?? 1.00);
            // Plano AO CUSTO não tem UM preço por verificação: tem o repasse da fonte. Anunciar a
            // capability aqui exagerava o próprio preço — ela virou o valor só da fonte cujo custo
            // ainda não foi medido. O teto sai da tabela de custos medidos, não de um número
            // escrito na copy, para a vitrine não envelhecer quando uma fonte nova entrar.
            $aoCusto = in_array($codigo, (array) config('advocacia.planos_ao_custo', []), true);
            // As TRÊS tabelas, não só a medida na InfoSimples: desde 2026-09-02 o repasse alcança
            // também a certidão de duas etapas e a fonte de provedor próprio, e ler só a primeira
            // anunciava um teto de R$ 0,30 para quem pode pagar R$ 3,50 no `protestos`.
            $custosConhecidos = array_values(\App\Support\Consultas\CustoFonte::todos());
            $tetoCusto = $custosConhecidos !== [] ? max($custosConhecidos) : $precoVarredura;
            $pisoCusto = $custosConhecidos !== [] ? min($custosConhecidos) : $precoAvulsa;
            $frequenciaMin = (int) ($caps['frequencia_minima_dias'] ?? 30);
            $precoAssentoExtra = (int) $plano->preco_assento_extra_centavos;

            $colunas[$codigo] = [
                'plano' => $plano,
                'nome' => $plano->nome,
                'codigo' => $codigo,
                'is_free' => $isFree,
                'is_atual' => $planoAtualCodigo !== null && $codigo === $planoAtualCodigo,
                'is_recomendado' => $codigo === self::CODIGO_RECOMENDADO,
                'is_melhor_custo' => $codigo === self::CODIGO_MELHOR_CUSTO,
                // Selo do plano AO CUSTO. É um argumento de venda que só o topo tem, e ele estava
                // invisível: a decisão de 2026-09-02 vivia num config e aparecia no máximo como um
                // número menor numa linha da matriz.
                //
                // ⚠️ Desde a remedição de 2026-09-02 o rótulo alcança o catálogo inteiro: a
                // varredura, a vigilância, o repasse do ONR (`margem_onr_pct` = 0), as fontes com
                // custo medido, as certidões de duas etapas (`custo_provedor_ciclo`) e as de
                // provedor próprio (`custo_provedor_tabela`). A ÚNICA exceção viva é o canal API,
                // de propósito: lá o preço é único (`api.preco_consulta`) para não vender consulta
                // ao custo para quem revende. As linhas da matriz seguem dizendo a FAIXA, porque
                // "ao custo" é um intervalo — de R$ 0,00 a R$ 3,50 —, não um número.
                'is_ao_custo' => $aoCusto,
                'preco_mes' => $plano->preco_mensal_centavos / 100,
                'preco_ano' => $plano->preco_anual_centavos / 100,
                // Anual acima do teto do Mercado Pago não passa no cartão: o fechamento é assistido.
                'acima_teto' => $plano->preco_anual_centavos > $tetoMp,
                'valores' => [
                    'saldo' => $plano->creditos_inclusos > 0
                        ? Dinheiro::brl($plano->creditos_inclusos)
                        : false,
                    // `false` = a linha some para este tier. Franquia ausente é "sem franquia", e
                    // escrever "0" ali sugeriria um limite de zero, que é outra coisa.
                    'franquia_consultas' => ($n = $caps['consultas_inclusas_mes'] ?? null) === null
                        ? false
                        : number_format((int) $n, 0, ',', '.').'/mês',
                    'franquia_processos' => ($p = $caps['processos_monitorados_inclusos'] ?? null) === null
                        ? false
                        : number_format((int) $p, 0, ',', '.'),
                    // Mesma correção da linha de baixo: no plano AO CUSTO a avulsa também deixou
                    // de ter UM preço. Anunciar R$ 0,40 aqui enquanto a fatura debita R$ 0,24 é a
                    // mesma mentira que a vigilância contava até 2026-09-02.
                    'preco_avulsa' => $codigo === 'enterprise' ? 'Preço de custo · fontes próprias inclusas' : 'A partir de R$ '.number_format(max(1.0, $precoAvulsa), 2, ',', '.').' · fontes próprias gratuitas',
                    'preco_varredura' => $aoCusto
                        ? 'Ao custo — grátis a R$ '.number_format($tetoCusto, 2, ',', '.')
                        : 'R$ '.number_format($precoVarredura, 2, ',', '.'),
                    'desconto' => $descontoPct > 0
                        ? rtrim(rtrim(number_format($descontoPct, 1, ',', '.'), '0'), ',').'%'
                        : false,
                    'bi' => $biMap[$caps['bi'] ?? 'basico'] ?? 'Básico',
                    'export' => $exportList !== '' ? $exportList : false,
                    'score_historico' => (bool) ($caps['score_historico'] ?? false),
                    'clearance_full' => (bool) ($caps['clearance_full'] ?? false),
                    'pdf_executivo' => $isFree ? 'Com marca d’água' : 'Sem marca d’água',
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
                    'retencao' => ($caps['retencao_meses'] ?? null) === null
                        ? 'Ilimitada'
                        : $caps['retencao_meses'].' meses',
                    'agenda_ics' => (bool) ($caps['agenda_ics'] ?? false),
                    'assentos' => $plano->assentos_inclusos >= 9999
                        ? 'Sob medida'
                        : $plano->assentos_inclusos,
                    'assento_extra' => $precoAssentoExtra > 0
                        ? 'R$ '.number_format($precoAssentoExtra / 100, 0, ',', '.').'/mês'
                        : false,
                ],
            ];
        }

        return $colunas;
    }
}

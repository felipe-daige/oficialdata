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
                ['certidoes', 'Certidões de tribunais por mês', 'Certidões de distribuição judicial, trabalhista, eleitoral e dos tribunais superiores.'],
                ['franquia_consultas', 'Consultas por mês', 'Consultas a CNPJ, CPF, CNDs, protestos, sanções, processos e demais fontes. Fontes que custam mais caro na origem aparecem marcadas antes do clique.'],
                ['franquia_processos', 'Processos de terceiros monitorados', 'Processos de terceiros que você acompanha, além dos que chegam pela sua OAB.'],
                ['calculos', 'Cálculos judiciais', null],
                ['reunioes', 'Reuniões com o nosso time', null],
            ],
            'Análise e relatórios' => [
                ['bi', 'BI', null],
                ['export', 'Exportação', null],
                ['score_historico', 'Histórico de score fiscal', null],
                ['clearance_full', 'Clearance completo (tributo item a item)', null],
                ['pdf_executivo', 'PDF executivo', null],
            ],
            'Operação' => [
                ['api_tokens', 'Tokens, webhook e integração por API', 'Emissão de tokens Bearer, configuração de webhook e uso dos endpoints /v1. Exige assinatura a partir do Pro ou trial vigente, e a liberação manual da conta.'],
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
            'Clearance em lote',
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
                // Anual acima do teto do Mercado Pago não passa no cartão: o fechamento é assistido.
                'acima_teto' => $plano->preco_anual_centavos > $tetoMp,
                'valores' => [
                    // Escada 2026-10: OAB, certidão, consulta e processo de terceiro são cota por
                    // mês — substituem o saldo em reais (`creditos_inclusos` = 0 nos 4 pagos) e o
                    // preço unitário/desconto, que saem da matriz (spec §5.4: preço da consulta
                    // extra e peso de fonte cara ficam fora do card de anúncio).
                    //
                    // OAB ausente ou zerada (Gratuito, de propósito) vira travessão — nunca "0
                    // OABs", que leria como limite e não como ausência.
                    'oabs' => $oabsN > 0
                        ? 'Ilimitado · '.$oabsN.' OAB'.($oabsN === 1 ? '' : 's')
                        : false,
                    // `false` = a linha some para este tier. Franquia ausente é "sem franquia", e
                    // escrever "0" ali sugeriria um limite de zero, que é outra coisa.
                    'certidoes' => ($cert = $caps['certidoes_inclusas_mes'] ?? null) === null
                        ? false
                        : number_format((int) $cert, 0, ',', '.').'/mês',
                    'franquia_consultas' => ($n = $caps['consultas_inclusas_mes'] ?? null) === null
                        ? false
                        : number_format((int) $n, 0, ',', '.').'/mês',
                    'franquia_processos' => ($p = $caps['processos_monitorados_inclusos'] ?? null) === null
                        ? false
                        : number_format((int) $p, 0, ',', '.'),
                    // Sem capability própria: cálculo judicial é limitado só no Gratuito (2/mês) e
                    // ilimitado em todo plano pago — inclusive o `enterprise` do trial.
                    'calculos' => $isFree ? '2 por mês' : 'Ilimitados',
                    'reunioes' => (bool) ($caps['reunioes'] ?? false) ? 'Ilimitadas' : false,
                    'bi' => $biMap[$caps['bi'] ?? 'basico'] ?? 'Básico',
                    'export' => $exportList !== '' ? $exportList : false,
                    'score_historico' => (bool) ($caps['score_historico'] ?? false),
                    'clearance_full' => (bool) ($caps['clearance_full'] ?? false),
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
     * As linhas curtas do card (planos simples 2026-10): no máximo 5, 6 só quando o tier tem
     * reunião com o time. Tudo sai da capability — franquia ausente não vira linha, nunca "0".
     *
     * @param  array<string, mixed>  $caps
     * @return array<int, string>
     */
    private static function resumo(SubscriptionPlan $plano, array $caps, int $oabsN): array
    {
        $n = fn ($v) => number_format((int) $v, 0, ',', '.');
        $linhas = [];

        // "Ilimitado" só junto da OAB (CDC art. 37), sempre na frase canônica "copy sedutora
        // 2026-10" (task-8): "Monitoramento de processos ilimitado pela sua OAB". Sem OAB
        // (Gratuito) o argumento é o uso avulso.
        $linhas[] = $oabsN > 0
            ? 'Monitoramento de processos ilimitado pela sua OAB · '.$oabsN.' OAB'.($oabsN === 1 ? '' : 's')
            : 'Pague só o que usar';

        if (($cert = $caps['certidoes_inclusas_mes'] ?? null) !== null) {
            $linhas[] = $n($cert).' '.((int) $cert === 1 ? 'certidão' : 'certidões').' de tribunais/mês';
        }
        if (($cons = $caps['consultas_inclusas_mes'] ?? null) !== null) {
            $linhas[] = $n($cons).' '.((int) $cons === 1 ? 'consulta' : 'consultas').'/mês';
        }
        if (($proc = $caps['processos_monitorados_inclusos'] ?? null) !== null) {
            $linhas[] = $n($proc).' '.((int) $proc === 1 ? 'processo' : 'processos').' de terceiros';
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

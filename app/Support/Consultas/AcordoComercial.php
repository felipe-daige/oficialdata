<?php

namespace App\Support\Consultas;

use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Consultas\FonteRegistry;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class AcordoComercial
{
    /** Cotas negociadas novas, separadas dos benefícios herdados de planos legados. */
    public const COTAS = [
        'consultas_inclusas_mes', 'certidoes_inclusas_mes', 'protesto_divida_inclusas_mes',
        'processos_monitorados_inclusos', 'oabs_monitoradas',
        'partes_inclusas', 'relatorios_essencial_inclusos_mes', 'relatorios_completo_inclusos_mes',
    ];

    public static function condicoesDaOferta(string $chave): array
    {
        $oferta = config('ofertas.'.$chave);
        if (! is_array($oferta)) {
            throw new \InvalidArgumentException('Oferta comercial desconhecida.');
        }
        if (isset($oferta['plano'])) {
            return self::condicoesDoPlano($oferta);
        }

        return self::validar([
            'rotulo' => $oferta['rotulo'],
            'modo_consultas' => 'custo',
            'custo_com_impostos' => true,
            'cenprot_liberado' => true,
            'beneficios' => array_intersect_key(\App\Support\Planos\EscadaPlanos::capabilities($oferta), array_flip(['escada_ordinarias', 'desconto_relatorios_pct'])) + ['extraordinarias_margem_centavos' => $oferta['extraordinarias_margem_centavos']],
            'cotas' => [
                'consultas_inclusas_mes' => $oferta['consultas'],
                'certidoes_inclusas_mes' => $oferta['certidoes'],
                'protesto_divida_inclusas_mes' => $oferta['protesto_divida'],
                'processos_monitorados_inclusos' => $oferta['processos'],
                'oabs_monitoradas' => $oferta['oabs'],
                'partes_inclusas' => $oferta['partes'],
                'relatorios_essencial_inclusos_mes' => $oferta['essencial'],
                'relatorios_completo_inclusos_mes' => $oferta['completo'],
            ],
        ]);
    }

    /**
     * Oferta que é um plano vendável com outro preço (Parceiro Brasil Salomão = Comercial com 15% de
     * desconto, 09/12/2026). O acordo grava as condições do plano, cota diária incluída: o acordo não
     * herda cota diária sem gravá-la (`EntitlementService::planoDaAssinatura`), e gravada ela não muda
     * quando o plano mudar. Cobrança `normal`: fora da cota vale a regra do próprio plano.
     */
    private static function condicoesDoPlano(array $oferta): array
    {
        $caps = SubscriptionPlan::where('codigo', $oferta['plano'])->first()?->capabilities;
        if (! is_array($caps)) {
            throw new \InvalidArgumentException('Plano da oferta não encontrado: '.$oferta['plano']);
        }

        return self::validar([
            'rotulo' => $oferta['rotulo'],
            'modo_consultas' => 'normal',
            'cenprot_liberado' => true,
            'beneficios' => array_intersect_key($caps, array_flip([
                'escada_ordinarias', 'desconto_relatorios_pct', 'consultas_inclusas_dia', 'cartorio_inclusos_dia', 'excedente_cota',
            ])),
            'cotas' => array_intersect_key($caps, array_flip(self::COTAS)),
        ]);
    }

    public static function corporativoAssinado(?int $userId): bool
    {
        $assinatura = $userId === null ? null : User::find($userId)?->accountOwner()->subscription;

        return $assinatura?->vigente() && $assinatura->plan?->codigo === 'enterprise';
    }

    public static function para(User|int|null $user): ?array
    {
        $user = is_int($user) ? User::find($user) : $user;
        $sub = $user?->accountOwner()->subscription;

        if ($sub?->plan?->codigo !== SubscriptionPlan::CODIGO_PERSONALIZADO || ! $sub->vigente()) {
            return null;
        }
        $acordo = $sub->acordo_personalizado ?? [];
        // Preserva somente a cortesia já concedida pelo plano legado persistido.
        $acordo['modo_consultas'] ??= $sub->plan->capability('consumo_gratuito', false) === true ? 'cortesia' : 'normal';

        return $acordo;
    }

    public static function validar(array $dados): array
    {
        // O formulário escreve o preço além da cota com vírgula ("0,50").
        if (is_string($dados['beneficios']['excedente_cota'] ?? null)) {
            $dados['beneficios']['excedente_cota'] = str_replace(',', '.', trim($dados['beneficios']['excedente_cota']));
        }
        $regrasCotas = ['cotas' => ['sometimes', 'array:'.implode(',', self::COTAS)]];
        foreach (self::COTAS as $cota) {
            $regrasCotas['cotas.'.$cota] = ['nullable', 'integer', 'min:0', 'max:1000000'];
        }
        $dados = Validator::make($dados, array_merge($regrasCotas, [
            // O nome que a conta vê no lugar de "Personalizado". É do ACORDO, não do plano: a
            // linha `personalizado` é a forma que toda a máquina reconhece (`para()`, `vigente()`,
            // `planFor()`, o comando de expiração), e duplicá-la por cliente multiplicaria planos
            // para trocar uma string.
            'rotulo' => ['sometimes', 'nullable', 'string', 'max:60'],
            'modo_consultas' => ['required', Rule::in(['normal', 'custo', 'cortesia'])],
            // "Preço de custo" que inclui o imposto e a taxa da venda (ver `regra()`).
            'custo_com_impostos' => ['sometimes', 'boolean'],
            'cenprot_liberado' => ['required', 'boolean'],
            'beneficios' => ['sometimes', 'array'],
            'beneficios.assentos' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'beneficios.armazenamento_mb' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'beneficios.escada_ordinarias' => ['nullable', 'boolean'],
            'beneficios.desconto_relatorios_pct' => ['nullable', 'integer', 'min:0', 'max:100'],
            'beneficios.extraordinarias_margem_centavos' => ['nullable', 'integer', 'min:0', 'max:100000'],
            // Cota DIÁRIA (09/12/2026): o acordo só a tem se a gravar. Vazio = acordo de cota mensal.
            'beneficios.consultas_inclusas_dia' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'beneficios.cartorio_inclusos_dia' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'beneficios.excedente_cota' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'beneficios.api_tokens' => ['nullable', 'boolean'],
            'beneficios.clearance_full' => ['nullable', 'boolean'],
            'beneficios.score_historico' => ['nullable', 'boolean'],
            'beneficios.agenda_ics' => ['nullable', 'boolean'],
            // Teto de páginas por consulta (`ExpansaoPaginasService::tetoPaginas`): vazio herda o
            // padrão, 0 = sem teto. É o "liberar a relação completa" que o aviso manda pedir.
            'beneficios.teto_paginas' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'fontes' => ['sometimes', 'array'],
            'fontes.*' => ['array:modo,valor'],
            'fontes.*.modo' => ['required', Rule::in(['herdar', 'normal', 'custo', 'cortesia', 'fixo'])],
            'fontes.*.valor' => ['nullable', 'numeric', 'min:0', 'max:9999999.99'],
        ]))->validate();
        $beneficios = [];
        $inteiros = ['assentos', 'armazenamento_mb', 'teto_paginas', 'desconto_relatorios_pct', 'extraordinarias_margem_centavos', 'consultas_inclusas_dia', 'cartorio_inclusos_dia'];
        foreach (['assentos', 'armazenamento_mb', 'api_tokens', 'clearance_full', 'score_historico', 'agenda_ics', 'teto_paginas', 'escada_ordinarias', 'desconto_relatorios_pct', 'extraordinarias_margem_centavos', 'consultas_inclusas_dia', 'cartorio_inclusos_dia', 'excedente_cota'] as $chave) {
            if (isset($dados['beneficios'][$chave]) && $dados['beneficios'][$chave] !== '') {
                $valor = $dados['beneficios'][$chave];
                $beneficios[$chave] = match (true) {
                    $chave === 'excedente_cota' => round((float) $valor, 2),
                    in_array($chave, $inteiros, true) => (int) $valor,
                    default => (bool) $valor,
                };
            }
        }
        $fontes = [];
        foreach ($dados['fontes'] ?? [] as $chave => $regra) {
            if (! app(FonteRegistry::class)->get($chave)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['condicoes' => 'Fonte desconhecida: '.$chave]);
            }
            if ($regra['modo'] === 'herdar') {
                continue;
            }
            if ($regra['modo'] === 'fixo' && ! isset($regra['valor'])) {
                throw \Illuminate\Validation\ValidationException::withMessages(['condicoes' => 'Informe o preço fixo de '.$chave]);
            }
            $fontes[$chave] = ['modo' => $regra['modo'], 'valor' => $regra['modo'] === 'fixo' ? round((float) $regra['valor'], 2) : null];
        }

        $cotas = [];
        foreach (self::COTAS as $cota) {
            if (isset($dados['cotas'][$cota])) {
                $cotas[$cota] = (int) $dados['cotas'][$cota];
            }
        }

        return [
            'cotas' => $cotas,
            'rotulo' => self::rotuloLimpo($dados['rotulo'] ?? null),
            'modo_consultas' => $dados['modo_consultas'],
            'custo_com_impostos' => (bool) ($dados['custo_com_impostos'] ?? false),
            'cenprot_liberado' => (bool) $dados['cenprot_liberado'],
            'beneficios' => $beneficios,
            'fontes' => $fontes,
        ];
    }

    /** Nome negociado do acordo, ou `null` quando ele herda o rótulo do plano. */
    public static function rotulo(?array $acordo): ?string
    {
        return self::rotuloLimpo($acordo['rotulo'] ?? null);
    }

    private static function rotuloLimpo(mixed $valor): ?string
    {
        $valor = trim((string) ($valor ?? ''));

        return $valor === '' ? null : $valor;
    }

    /**
     * A regra de cobrança que vale para esta fonte, neste acordo.
     *
     * 🔴 **Cortesia nunca cobre repasse de cartório.** Cortesia é benefício sobre a NOSSA margem;
     * emolumento não é margem — é dinheiro de terceiro, cotado no cartório e pago pela nossa conta
     * PJ (ver `MargemOnrResolver`). Zerar a fonte de preço dinâmico não daria desconto, transferiria
     * a fatura: cada matrícula ou pesquisa prévia sairia do nosso caixa, sem teto, enquanto o acordo
     * durasse. Ela degrada para `custo` — repasse puro, margem 0, que é o mais barato que existe
     * sem virar prejuízo.
     *
     * Degradar AQUI, e não em cada chamador, é o que mantém `precoDe()`, `inclusaNoPlano()`,
     * `precificar()` e `MargemOnrResolver` dizendo a mesma coisa: os quatro já leem esta regra.
     * Fonte de repasse NOVA entra coberta, sem ninguém lembrar de listá-la.
     *
     * ⚠️ O que degrada é a cobrança PADRÃO do acordo, jamais a exceção escrita por fonte. Quem
     * marca Cortesia naquela fonte específica está decidindo pagar aquele cartório — decisão
     * comercial legítima, tomada num campo que diz isso. Proteger o default sem trancar a exceção
     * é a diferença entre uma salvaguarda e uma regra que o operador não consegue contornar.
     */
    public static function regra(?array $acordo, string $chave): array
    {
        $regra = self::regraSemImpostos($acordo, $chave);

        // "Preço de custo" com imposto e taxa (2026-10-08): o custo da consulta inclui o que a
        // venda paga de imposto e de taxa, senão cada consulta paga perde esse percentual. Vale
        // para o padrão e para a exceção `custo` por fonte. Repasse de cartório fica PURO: o
        // emolumento é dinheiro de terceiro e já sai pela regra própria (`MargemOnrResolver`).
        if ($regra['modo'] === 'custo' && ($acordo['custo_com_impostos'] ?? false) === true
            && ! self::ehRepasse($chave)) {
            $regra['fator'] = 1 / (1 - (float) config('advocacia.custo_impostos_taxas_pct', 15) / 100);
        }

        return $regra;
    }

    private static function regraSemImpostos(?array $acordo, string $chave): array
    {
        $excecao = $acordo['fontes'][$chave] ?? null;

        if ($excecao !== null) {
            return $excecao;
        }

        $modo = $acordo['modo_consultas'] ?? 'normal';
        $doTier = ($acordo['origem'] ?? null) === self::ORIGEM_TIER;

        // TODA exceção da condição automática mora aqui, e é por isso que `precoDe()`,
        // `inclusaNoPlano()`, `precificar()` e o `MargemOnrResolver` concordam sem nenhum deles
        // repetir a lista. Fonte nova entra coberta.
        $modoFinal = match (true) {
            // Emolumento de terceiro nunca é cortesia: zerá-lo transfere a fatura do cartório
            // para a nossa conta PJ, sem teto. Degrada para repasse puro, que é o mais barato
            // que existe sem virar prejuízo.
            $modo === 'cortesia' && self::ehRepasse($chave) => 'custo',

            // 🔴 **Cortesia também não cobre fonte cujo caminho próprio atende só PARTE do país**
            // (Felipe, 2026-11-09: *"então não entra por 00... entra por preço de revenda"*).
            //
            // É o mesmo raciocínio do emolumento, uma linha acima: a cortesia é benefício sobre a
            // NOSSA margem, e aqui, fora das UFs que o robô cobre, a chamada sai por provedor que
            // fatura. A `cnd_estadual` tem caminho nosso em MG e RS; nas outras 15 UFs da vitrine
            // ela sai pela InfoSimples a R$ 0,2232 (65 chamadas em 60 dias até 08/11/2026). A
            // `cnd_municipal` é pior: o caminho próprio (`webcidadao`) atende **só Piumhi/MG**.
            //
            // Zerá-la pagava o provedor e não cobrava nada — era a falha de
            // `PrecoCanalApiTest > Corporativo paga o custo do provedor atual na tela`, que
            // acusava R$ 0,00 onde o custo é R$ 0,28. Degrada para `custo`, o mais barato que
            // existe sem virar prejuízo, exatamente como o repasse.
            //
            // ⚠️ **Não dá para derivar isso de `CustoFonte::de()`**: aquele aplica o atalho do
            // caminho direto e devolve R$ 0,00 para estas duas chaves justamente porque existe
            // direta liberada — o mesmo engano que o docblock de `FaixaPrecoApi` registra. Por
            // isso a lista é declarada em `advocacia.fontes_custo_parcial_por_uf`: chave nova com
            // cobertura parcial entra lá no mesmo commit em que o caminho próprio nasce.
            $modo === 'cortesia' && self::ehCustoParcialPorUf($chave) => 'custo',

            // Repasse nunca recebe margem avulsa: emolumento segue a regra própria de cada plano.
            $modo === 'custo_mais' && self::ehRepasse($chave) => 'normal',

            // Direct Data fica FORA da condição automática do tier — cortesia ou custo (D7,
            // D21). É outro provedor, com custo próprio e mais alto, e escada DEDICADA em
            // `precos_por_plano` desenhada sobre ele. A franquia do topo é "tudo que usamos da
            // InfoSimples"; aqui o tier volta à escada, que é a decisão comercial escrita.
            //
            // Exceção (2026-10-08): a escada PERCENTUAL vale para elas também — o piso de custo +
            // margem mínima em `precoDe()` protege o custo alto, e a regra é uma só para o catálogo.
            $doTier && self::ehDirectData($chave)
                && ! ($modo === 'custo_mais' && ($acordo['margem']['tipo'] ?? null) === 'desconto') => 'normal',

            default => $modo,
        };

        return $modoFinal === 'custo_mais'
            ? ['modo' => 'custo_mais', 'margem' => $acordo['margem']]
            : ['modo' => $modoFinal];
    }

    /** A condição veio do TIER (automática), não de um acordo negociado. Ver {@see regra()}. */
    public const ORIGEM_TIER = 'tier';

    /** @see CustoFonte::ehDirectData() — o critério é a origem do custo, não lista de chaves. */
    private static function ehDirectData(string $chave): bool
    {
        return CustoFonte::ehDirectData($chave);
    }

    /** A fonte cobra emolumento de terceiro (cartório), cotado por alvo — não preço de tabela. */
    public static function ehRepasse(string $chave): bool
    {
        return app(FonteRegistry::class)->get($chave)
            instanceof \App\Services\Consultas\Contracts\FontePrecoDinamico;
    }

    /**
     * O caminho próprio desta chave cobre só PARTE do país? Então há fatura de terceiro no resto.
     *
     * Declarada em config e não inferida: ver a razão no `match` de {@see regraSemImpostos()}.
     */
    public static function ehCustoParcialPorUf(string $chave): bool
    {
        return in_array($chave, (array) config('advocacia.fontes_custo_parcial_por_uf', []), true);
    }

    /** Gratuidade pública exige fonte própria sem custo; dados sensíveis continuam cobrados. */
    public static function permiteGratuidade(string $chave): bool
    {
        return ! array_key_exists($chave, (array) config('advocacia.fontes_sensiveis', []))
            && ! self::ehRepasse($chave)
            && CustoFonte::de($chave) === 0.0;
    }

    /**
     * Piso de preço por fonte — **só para quem NÃO assina** (D21, 2026-09-14).
     *
     * 🔴 O piso de R$ 1,00 foi decidido em 2026-09-10 e continua valendo onde protege receita de
     * verdade: na conta sem mensalidade. Para quem assina, ele sobrepunha a escada
     * `preco_avulsa_infosimples` inteira — medido em 2026-09-14, Equipe e Escritório pagavam
     * R$ 1,00 apesar de a capability declarar 0,80 e 0,60, e a escada estava dormente desde que
     * foi criada.
     *
     * ⚠️ `$userId` nulo mantém o piso: vitrine deslogada, estimativa administrativa e todo caminho
     * sem comprador conhecido seguem no valor conservador. Ausência de contexto nunca vira desconto.
     *
     * ⚠️ Fonte SENSÍVEL mantém o piso em qualquer plano que não pague ao custo — ver
     * {@see pisoSeAplica()}.
     */
    public static function piso(string $chave, float $valor, ?int $userId = null): float
    {
        if ($chave === CndEstadualAdministrativa::CHAVE) {
            return self::piso('cnd_estadual', $valor, $userId);
        }
        if (self::permiteGratuidade($chave)) {
            return round($valor, 2);
        }

        // Tribunal da busca processual de preço único (10/11/2026): o R$ 1,00 é por BUSCA, aplicado
        // em `CatalogoFontesAvulsas::precificar()`. Por tribunal, 39 tribunais dariam R$ 39.
        $porBusca = BuscaProcessual::abrange($chave);
        $valor = ! $porBusca && self::pisoSeAplica($userId, $chave) ? max(1.0, $valor) : $valor;

        // 🔴 Piso no CUSTO, para qualquer fonte e qualquer plano (D20, 2026-09-14). Vender abaixo
        // do que a fonte nos custa é prejuízo por chamada, e o catálogo tem caso vivo: medido em
        // 2026-09-15, `vinculos_societarios` saía a R$ 1,00 — o default de `preco_fonte_default`,
        // porque ela não tem preço de tabela nem escada — contra R$ 3,00 de custo. Eram R$ 2,00
        // por consulta, em TODOS os tiers.
        //
        // Aqui e não em cada chamador: `precoDe()`, `grupos()` e `precificar()` já passam por este
        // piso, então fonte nova nasce coberta sem ninguém listar nada.
        //
        // ⚠️ Não alcança cortesia, inclusão de plano nem preço ao custo — os três devolvem antes
        // de chegar neste ponto, e é assim que gratuidade decidida continua sendo gratuidade.
        return round(max($valor, CustoFonte::de($chave) ?? 0.0), 2);
    }

    /** Dado pessoal de terceiro: piso próprio, por decisão de 2026-09-10 — ver {@see pisoSeAplica()}. */
    public static function ehSensivel(string $chave): bool
    {
        return array_key_exists($chave, (array) config('advocacia.fontes_sensiveis', []));
    }

    /**
     * O piso de R$ 1,00 se aplica a este comprador?
     *
     * Só para quem não tem assinatura ATIVA — Gratuito e trial. O trial resolve `enterprise` como
     * benefício mas não cria assinatura, e essa distinção é a mesma que
     * {@see corporativoAssinado()} já faz: quem não assina não recebe o que a assinatura paga.
     */
    private static function pisoSeAplica(?int $userId, string $chave): bool
    {
        // 🔴 Fonte SENSÍVEL guarda o piso em todo plano: é decisão de 2026-09-10, anterior e
        // independente da escada de preço por fonte (D21, 2026-09-14). O piso ali não protege
        // margem — existe porque dado pessoal de terceiro (antecedentes, mandado de prisão,
        // investigação de CPF) não é isca de tabela. A escada nova baixou o preço das fontes
        // COMUNS; ninguém pediu para baixar o dessas.
        return self::ehSensivel($chave) || ! self::temAssinaturaPaga($userId);
    }

    /** O piso de R$ 1,00 de quem não assina vale para este comprador? (por busca, na processual) */
    public static function semAssinaturaPaga(?int $userId): bool
    {
        return ! self::temAssinaturaPaga($userId);
    }

    /**
     * O comprador tem assinatura PAGA vigente?
     *
     * 🔴 O Gratuito TEM linha de assinatura (plano `free`, status ativa), então "existe assinatura
     * vigente" não distingue quem paga de quem não paga — e sem olhar o PLANO o Gratuito escapava
     * do piso, contra a decisão de 2026-09-14. Sem `$userId` a resposta é NÃO: vitrine deslogada e
     * estimativa administrativa seguem no valor conservador, porque ausência de contexto nunca
     * pode virar desconto.
     */
    private static function temAssinaturaPaga(?int $userId): bool
    {
        if ($userId === null) {
            return false;
        }

        // Uma vez por request/job, não uma por fonte — ver `AssinaturaPagaMemo`.
        return app(AssinaturaPagaMemo::class)->de($userId, function () use ($userId): bool {
            $assinatura = User::find($userId)?->accountOwner()->subscription;

            return (bool) $assinatura?->vigente() && $assinatura->plan?->codigo !== 'free';
        });
    }
}

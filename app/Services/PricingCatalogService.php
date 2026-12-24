<?php

namespace App\Services;

use App\Models\MonitoramentoPlano;
use App\Models\SaldoTransacao;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\Monitoramento\PlanoCatalog;

/**
 * Catálogo comercial. Todo valor monetário do produto — saldo, preço, custo, ledger —
 * é expresso diretamente em reais (R$). A unidade interna legada de "créditos"
 * (1 crédito = R$ 0,20) foi removida em 2026-07-14; `credit_transactions` e
 * `users.credits` armazenam R$ com 2 casas.
 */
class PricingCatalogService
{
    // Piso de depósito no sistema. Alinhado ao mínimo do provedor (InfoSimples ~R$100).
    public const MINIMUM_DEPOSIT = 100.00;

    public const FIRST_PURCHASE_LOCKED_PRODUCTS = ['compliance'];

    public function __construct(
        private \App\Services\Entitlements\EntitlementService $entitlements = new \App\Services\Entitlements\EntitlementService,
        private \App\Services\Admin\ComercialParametroService $comercial = new \App\Services\Admin\ComercialParametroService
    ) {}

    // Piso de quem é admin: deposita e configura a recarga com o valor que quiser (testes reais
    // com cartão próprio, ajustes). R$ 1 porque abaixo disso os gateways recusam a cobrança.
    public const MINIMO_ADMIN = 1.00;

    public function getMinimumDeposit(): float
    {
        return (float) $this->comercial->valor('minimum_deposit', self::MINIMUM_DEPOSIT);
    }

    // Piso do Pix da PRIMEIRA consulta (decisão do Felipe, 20/11/2026): a conta que nunca depositou
    // paga no Pix o valor da consulta que está montando, em vez do mínimo de R$ 100; da segunda em
    // diante volta o depósito normal. R$ 5 é o menor valor que o Asaas cobra (o cartão recusa
    // abaixo disso, medido nos depósitos de admin de R$ 1 e R$ 2); o troco fica como saldo.
    public const MINIMO_PRIMEIRA_CONSULTA = 5.00;

    /** Piso do depósito para QUEM age: o do catálogo, ou o de admin. */
    public function minimoPara(?User $ator, bool $primeiraConsulta = false): float
    {
        if ($ator?->is_admin) {
            return self::MINIMO_ADMIN;
        }
        if ($primeiraConsulta && $ator !== null && $this->primeiraConsultaLiberada($ator)) {
            return min(self::MINIMO_PRIMEIRA_CONSULTA, $this->getMinimumDeposit());
        }

        return $this->getMinimumDeposit();
    }

    /** A conta (pelo dono) ainda não teve nenhum depósito confirmado. */
    public function primeiraConsultaLiberada(User $user): bool
    {
        return ! $this->userHasFirstPurchase($user->accountOwner());
    }

    /**
     * Quanto o Pix da primeira consulta cobra para cobrir `custo` com o saldo atual, ou null se a
     * conta não tem direito (já depositou) ou o saldo já cobre. Arredonda para cima ao centavo.
     */
    public function valorPixPrimeiraConsulta(User $user, float $custo, float $saldo): ?float
    {
        $falta = round($custo - max(0.0, $saldo), 2);
        // Só o DONO: membro de equipe responde também ao teto de gasto da conta, que o Pix não move.
        if ($falta <= 0 || $user->accountOwner()->id !== $user->id || ! $this->primeiraConsultaLiberada($user)) {
            return null;
        }
        $valor = max(self::MINIMO_PRIMEIRA_CONSULTA, ceil($falta * 100) / 100);

        // Acima do depósito normal não há o que facilitar: a tela segue para a recarga comum.
        return $valor < $this->getMinimumDeposit() ? $valor : null;
    }

    public function getFirstPurchaseLockedProducts(): array
    {
        return self::FIRST_PURCHASE_LOCKED_PRODUCTS;
    }

    public function userHasFirstPurchase(User $user): bool
    {
        return SaldoTransacao::query()
            ->where('user_id', $user->id)
            ->where('type', 'purchase')
            ->where('amount', '>', 0)
            ->exists();
    }

    public function productRequiresFirstPurchase(string $productCode): bool
    {
        return in_array($productCode, self::FIRST_PURCHASE_LOCKED_PRODUCTS, true);
    }

    public function userCanUseProduct(User $user, string $productCode): bool
    {
        if ($this->entitlements->consumoGratuito($user)) {
            return true;
        }

        if (! $this->productRequiresFirstPurchase($productCode)) {
            return true;
        }

        return $this->userHasFirstPurchase($user);
    }

    /**
     * Status das consultas GRÁTIS do dia (24/12/2026): quem não assina tem
     * `trial.limite_gratuitas_dia` alvos consultados sem pagar por dia de São Paulo, com ou sem
     * depósito. Assinatura, acordo vigente, trial e admin não têm limite. O que conta é o alvo com
     * fonte grátis, com ou sem fonte paga no mesmo lote (`ConsultaLote::scopeGratuitos`), mais a
     * ficha pública que o Estúdio buscou na origem ({@see contarGratuitaEstudio}), tudo da conta
     * dona: os membros somam.
     *
     * `sobram` já desconta os `$novos` deste pedido. É o número que o rodapé mostra.
     *
     * @return array{limite: int, usados: int, restantes: int, sobram: int, bloqueado: bool, ilimitado: bool, mensagem?: string}
     */
    public function gratuitoCapStatus(User $user, int $novos = 0): array
    {
        $limite = (int) config('trial.limite_gratuitas_dia', 15);

        if (! $this->gratuitoCapSeAplica($user)) {
            return ['limite' => $limite, 'usados' => 0, 'restantes' => $limite, 'sobram' => $limite,
                'bloqueado' => false, 'ilimitado' => true];
        }

        $dono = $user->accountOwner();
        // O dia de São Paulo em UTC, como `PagamentoOrigemResolver::pagarComTeto`: a coluna é UTC.
        $usados = (int) \App\Models\ConsultaLote::where('user_id', $dono->id)
            ->where('created_at', '>=', \App\Services\Consultas\FranquiaCota::inicioDoDia())
            ->gratuitos(\App\Models\MonitoramentoPlano::where('codigo', 'gratuito')->value('id'))
            ->sum(\Illuminate\Support\Facades\DB::raw(\App\Models\ConsultaLote::ALVOS_GRATIS))
            + (int) \Illuminate\Support\Facades\Cache::get($this->chaveGratuitasEstudio($dono), 0);

        $bloqueado = ($usados + $novos) > $limite;

        return [
            'limite' => $limite,
            'usados' => $usados,
            'restantes' => max(0, $limite - $usados),
            'sobram' => max(0, $limite - $usados - $novos),
            'bloqueado' => $bloqueado,
            'ilimitado' => false,
        ] + ($bloqueado ? ['mensagem' => self::mensagemGratisEsgotado($limite)] : []);
    }

    public function gratuitoCapSeAplica(User $user): bool
    {
        return ! $user->is_admin && ! $user->accountOwner()->is_admin
            && $this->entitlements->planFor($user)->codigo === SubscriptionPlan::CODIGO_FREE;
    }

    /** O texto da recusa, igual em toda tela. A consulta recusada nunca cobra. */
    public static function mensagemGratisEsgotado(int $limite): string
    {
        return "As {$limite} Consultas Grátis de Hoje Acabaram. Voltam Amanhã, ou Assine para Ilimitado.";
    }

    /**
     * A ficha pública que a gaveta de Adicionar busca sozinha (razão social, situação e sócios) roda
     * fora de `ConsultaLote`. Sem migration, ela conta num contador da conta dona por dia de São
     * Paulo no cache, que expira com o dia. Uma vez por documento: a prévia e o complemento da ficha
     * criada do mesmo CNPJ contam 1. Resposta de cache não chama esta função.
     */
    public function contarGratuitaEstudio(User $user, string $documento): void
    {
        $dono = $user->accountOwner();
        $chave = $this->chaveGratuitasEstudio($dono);
        $expira = now('America/Sao_Paulo')->addDay()->startOfDay();
        if (\Illuminate\Support\Facades\Cache::add($chave.':'.$documento, true, $expira)) {
            \Illuminate\Support\Facades\Cache::add($chave, 0, $expira);
            \Illuminate\Support\Facades\Cache::increment($chave);
        }
    }

    /** Busca grátis do Estúdio ainda permitida: sem limite, com vaga, ou documento já contado hoje. */
    public function gratuitaEstudioLiberada(User $user, string $documento): bool
    {
        return ! $this->gratuitoCapStatus($user, 1)['bloqueado']
            || \Illuminate\Support\Facades\Cache::has($this->chaveGratuitasEstudio($user->accountOwner()).':'.$documento);
    }

    private function chaveGratuitasEstudio(User $dono): string
    {
        return 'gratuitas:estudio:'.$dono->id.':'.now('America/Sao_Paulo')->format('Y-m-d');
    }

    /**
     * Depósito livre: o valor escolhido pelo usuário, desde que acima do mínimo.
     * Devolve `null` abaixo do piso — é o guard de cobrança de todo o caminho de pagamento.
     */
    public function buildCustomDeposit(float $amount, ?User $ator = null, bool $primeiraConsulta = false): ?array
    {
        $normalizedAmount = round($amount, 2);

        if ($normalizedAmount < $this->minimoPara($ator, $primeiraConsulta)) {
            return null;
        }

        return [
            'slug' => 'custom',
            'nome' => 'Recarga personalizada',
            'creditos' => $normalizedAmount,
            'preco' => $normalizedAmount,
            'badge' => 'Valor livre',
            'usage_hint' => 'Você escolhe quanto pagar',
            'descricao' => 'Depósito livre acima do mínimo operacional: você compra só o saldo que fizer sentido agora.',
            'is_custom' => true,
            'kind' => 'custom',
        ];
    }

    /**
     * Seleção de checkout. Depósito livre é a ÚNICA forma de comprar saldo desde
     * 2026-08-19 — os pacotes fixos (`business`, `enterprise`) morreram; o valor
     * vem do usuário e o piso, do catálogo comercial. Qualquer outro slug é
     * inválido de propósito: o preço nunca vem do front.
     */
    public function resolveCheckoutSelection(string $slug, mixed $amount = null, ?User $ator = null, bool $primeiraConsulta = false): ?array
    {
        if ($slug !== 'custom') {
            return null;
        }

        $normalizedAmount = $this->normalizeAmount($amount);

        if ($normalizedAmount === null) {
            return null;
        }

        return $this->buildCustomDeposit($normalizedAmount, $ator, $primeiraConsulta);
    }

    /**
     * Fontes operacionais que compõem o produto Compliance.
     */
    public function getComplianceSources(): array
    {
        return [
            [
                'slug' => 'minha_receita',
                'nome' => 'Cadastro RFB (minhareceita.org)',
                'categoria' => 'Cadastral',
                'status' => 'ativo',
                'descricao_curta' => 'Situação cadastral, CNAEs, QSA, regime tributário.',
            ],
            [
                'slug' => 'cnd_federal',
                'nome' => 'CND Federal (PGFN/RFB)',
                'categoria' => 'Fiscal obrigatória',
                'status' => 'ativo',
                'descricao_curta' => 'Certidão Negativa de Débitos Federais e Dívida Ativa da União.',
            ],
            [
                'slug' => 'cnd_estadual',
                'nome' => 'CND Estadual (SEFAZ)',
                'categoria' => 'Fiscal obrigatória',
                'status' => 'ativo',
                'descricao_curta' => 'Certidão estadual nas 27 UFs via SEFAZ.',
            ],
            [
                'slug' => 'cnd_municipal',
                'nome' => 'CND Municipal (Prefeituras)',
                'categoria' => 'Fiscal obrigatória',
                'status' => 'ativo',
                'descricao_curta' => 'Certidão municipal por cidade do participante.',
            ],
            [
                'slug' => 'cndt',
                'nome' => 'CNDT (TST)',
                'categoria' => 'Trabalhista obrigatória',
                'status' => 'ativo',
                'descricao_curta' => 'Certidão Negativa de Débitos Trabalhistas, exigida em licitação.',
            ],
            [
                'slug' => 'crf_fgts',
                'nome' => 'CRF FGTS (Caixa)',
                'categoria' => 'FGTS obrigatória',
                'status' => 'ativo',
                'descricao_curta' => 'Certificado de Regularidade do FGTS.',
            ],
            [
                'slug' => 'sintegra',
                'nome' => 'SINTEGRA unificada',
                'categoria' => 'Cadastral estadual',
                'status' => 'ativo',
                'descricao_curta' => 'Inscrição estadual ativa, protege crédito de ICMS.',
            ],
        ];
    }

    /**
     * Catálogo comercial público dos produtos de consulta CNPJ ativos.
     *
     * A composição e a descrição vêm do PlanoCatalog para a landing não criar uma
     * segunda fonte de verdade. Due Diligence e Enterprise permanecem fora porque
     * estão inativos; Clearance tem catálogo e feature flags próprios.
     */
    public function getProductCatalog(): array
    {
        return collect(PlanoCatalog::definitions())
            ->filter(fn (array $plano) => ($plano['is_active'] ?? false) === true)
            ->map(fn (array $plano) => [
                'slug' => $plano['codigo'],
                'nome' => $plano['nome'],
                'descricao' => $plano['descricao'],
                'consultas_incluidas' => $plano['consultas_incluidas'],
                'is_gratuito' => $plano['is_gratuito'],
                'ordem' => $plano['ordem'],
            ])
            ->sortBy('ordem')
            ->values()
            ->all();
    }

    /**
     * Preço em reais de exibição legado de um plano da escada.
     * A escada morreu na migração à la carte (2026-07-22) — o preço real vem de fonte_precos/kits;
     * este método só alimenta telas legadas e vale o custo do PlanoCatalog (sem override comercial).
     */
    public function getProductPriceByPlan(MonitoramentoPlano $plan, ?User $user = null): float
    {
        if (\App\Support\Consultas\ConsumoPlano::gratuito($user)) {
            return 0.0;
        }

        return round((float) $plan->custo_creditos, 2);
    }

    /**
     * Total em R$ que o usuário já comprou (compras menos estornos de compra).
     */
    public function getPaidCreditsForUser(User $user): float
    {
        $purchased = (float) SaldoTransacao::query()
            ->where('user_id', $user->id)
            ->where('type', 'purchase')
            ->sum('amount');

        $refunded = abs((float) SaldoTransacao::query()
            ->where('user_id', $user->id)
            ->where('type', 'purchase_refund')
            ->sum('amount'));

        return round(max(0, $purchased - $refunded), 2);
    }

    /**
     * Retorna os dados de pricing para a landing page.
     * Cada produto tem {slug, nome, descricao, price} — sem matriz de faixas.
     */
    public function getLandingPricingData(): array
    {
        $products = array_map(function (array $product) {
            $plano = MonitoramentoPlano::where('codigo', $product['slug'])->first();
            $price = $plano ? $this->getProductPriceByPlan($plano) : 0.0;

            return [
                'slug' => $product['slug'],
                'nome' => $product['nome'],
                'descricao' => $product['descricao'],
                'consultas_incluidas' => $product['consultas_incluidas'],
                'is_gratuito' => $product['is_gratuito'],
                'price' => $price,
                'price_label' => \App\Support\Dinheiro::brl($price).'/consulta',
                'price_for_100' => $price * 100,
            ];
        }, $this->getProductCatalog());

        return [
            'minimum_deposit' => $this->getMinimumDeposit(),
            'products' => $products,
            'compliance_sources' => $this->getComplianceSources(),
        ];
    }

    /**
     * Retorna o resumo comercial do usuário para as views autenticadas.
     * Preço único por produto em R$, sem faixas de volume.
     */
    public function getCommercialSummaryForUser(User $user): array
    {
        $products = array_map(function (array $product) use ($user) {
            $plano = MonitoramentoPlano::where('codigo', $product['slug'])->first();
            $price = $plano ? $this->getProductPriceByPlan($plano, $user) : 0.0;

            return [
                'slug' => $product['slug'],
                'nome' => $product['nome'],
                'descricao' => $product['descricao'],
                'price' => $price,
                'price_label' => \App\Support\Dinheiro::brl($price).'/consulta',
            ];
        }, $this->getProductCatalog());

        return [
            'minimum_deposit' => $this->getMinimumDeposit(),
            'products' => $products,
        ];
    }

    private function normalizeAmount(mixed $amount): ?float
    {
        if ($amount === null || $amount === '') {
            return null;
        }

        if (is_string($amount)) {
            $amount = str_replace(',', '.', trim($amount));
        }

        if (! is_numeric($amount)) {
            return null;
        }

        return round($amount, 2);
    }
}

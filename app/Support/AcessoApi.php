<?php

namespace App\Support;

use App\Models\Account;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;

/**
 * Quem pode falar com a API pública — a decisão inteira, num lugar só.
 *
 * São DOIS gates em série, e a ordem importa na mensagem que o cliente lê:
 *
 * 1. **Plano** (`api_tokens`, capability do Pro para cima — Essencial não tem) **ou depósito**
 *    (`api.deposito_minimo` em compras pagas, decisão de 2026-10-14: integrador compra API
 *    pré-paga, sem mensalidade) **ou piloto** por conta. Comercial, automático, o cliente
 *    resolve sozinho assinando ou depositando.
 * 2. **Liberação manual** (`accounts.api_liberada_em`). Operacional, e é a que nasce FECHADA.
 *
 * 🔴 O segundo gate existe porque o produto ainda não sustenta autoatendimento, e isso é medido,
 * não receio: 3 das 16 fontes têm endpoint; o RPA serializa por conta (`WithoutOverlapping`,
 * ~72s por pedido, ≈50/hora por origem); nenhum lote com `origem = 'api'` existe em produção —
 * ou seja, nenhuma chamada paga atravessou o caminho inteiro ainda; e a latência publicada em
 * cada spec é literalmente "não medido". Um cliente que assina no cartão e integra hoje descobre
 * o teto de vazão com o ERP dele em produção — o pior lugar possível.
 *
 * Liberar é ato de operador, um cliente por vez, com motivo na trilha. A data em
 * `api_liberada_em` é o registro de quando aquela conta foi considerada pronta.
 *
 * ⚠️ **Não é gate de cobrança nem de LGPD** — esses continuam onde estavam (`api.escopo:{slug}`,
 * `finalidade` obrigatória em fonte sensível). É gate de MATURIDADE do produto, e o dia em que
 * a vazão e o p95 estiverem medidos ele sai por `config('api.liberacao_manual')`, sem migration
 * e sem tocar em conta nenhuma.
 */
final class AcessoApi
{
    /** Falta plano: o cliente resolve sozinho, assinando. */
    public const BLOQUEIO_PLANO = 'plano';

    /** Plano em dia, liberação manual pendente: só operador resolve. */
    public const BLOQUEIO_LIBERACAO = 'liberacao';

    /**
     * `null` = pode usar a API. String = o motivo, para quem precisa escolher a mensagem.
     *
     * `can()` consulta o plano efetivo, incluindo Corporativo durante o trial.
     * A liberação manual continua sendo exigida como nas assinaturas.
     */
    public static function bloqueio(?Account $conta): ?string
    {
        $dono = $conta?->owner;

        if (! $dono instanceof User) {
            return self::BLOQUEIO_PLANO;
        }

        if (! app(EntitlementService::class)->can($dono, 'api_tokens')
            && ! self::emPiloto($conta)
            && ! self::depositoAbre($dono)) {
            return self::BLOQUEIO_PLANO;
        }

        // Interruptor global do dia da abertura: com `false`, o gate de maturidade some para todo
        // mundo e sobra o comercial. Fica em config (não em coluna) porque é decisão de PRODUTO,
        // uma só, e não um atributo de cada conta.
        if (! config('api.liberacao_manual', true)) {
            return null;
        }

        return $conta->api_liberada_em === null ? self::BLOQUEIO_LIBERACAO : null;
    }

    /**
     * Piloto comercial por conta (`api.piloto_contas`): dispensa o gate de PLANO até o último dia,
     * inclusive, pela data de Brasília — o dia comercial, não o UTC que vira às 21h.
     */
    public static function emPiloto(Account $conta): bool
    {
        $piloto = self::piloto($conta);

        return $piloto !== null
            && ($piloto['ate'] === null || now('America/Sao_Paulo')->toDateString() <= $piloto['ate']);
    }

    /**
     * O piloto da conta, nas duas formas de `api.piloto_contas`:
     *
     * - `'AAAA-MM-DD'` — último dia fixo;
     * - `['dias_apos_uso' => N, 'ate_maximo' => 'AAAA-MM-DD']` — N dias a partir do dia da PRIMEIRA
     *   chamada paga pela API (2026-10-14: o combinado com o cliente foi contar do uso, porque a
     *   integração leva dias e um prazo corrido desde a liberação vencia antes da primeira consulta).
     *   Antes do uso, `ate` é `null` e o piloto vale até `ate_maximo` — que também corta os N dias.
     *
     * @return array{ate: ?string, iniciado: bool, dias_apos_uso: ?int}|null
     */
    public static function piloto(Account $conta): ?array
    {
        $regra = ((array) config('api.piloto_contas', []))[$conta->id] ?? null;

        if (is_string($regra) && $regra !== '') {
            return ['ate' => $regra, 'iniciado' => true, 'dias_apos_uso' => null];
        }

        if (! is_array($regra) || (int) ($regra['dias_apos_uso'] ?? 0) <= 0) {
            return null;
        }

        $dias = (int) $regra['dias_apos_uso'];
        $maximo = is_string($regra['ate_maximo'] ?? null) && $regra['ate_maximo'] !== '' ? $regra['ate_maximo'] : null;

        $primeira = \App\Models\ConsultaLote::query()
            ->where('user_id', $conta->owner_user_id)
            ->where('origem', \App\Models\ConsultaLote::ORIGEM_API)
            ->min('created_at');

        if ($primeira === null) {
            // Sem uso, sem data de fim própria: só o teto. Já passado, o piloto acabou.
            return $maximo !== null && now('America/Sao_Paulo')->toDateString() > $maximo
                ? null
                : ['ate' => null, 'iniciado' => false, 'dias_apos_uso' => $dias];
        }

        // `created_at` é UTC sem fuso (convenção do Laravel); o dia comercial é o de Brasília.
        $ate = \Illuminate\Support\Carbon::parse((string) $primeira, 'UTC')
            ->setTimezone('America/Sao_Paulo')->addDays($dias)->toDateString();

        return ['ate' => $maximo !== null && $maximo < $ate ? $maximo : $ate, 'iniciado' => true, 'dias_apos_uso' => $dias];
    }

    /** O depósito acumulado do dono alcança `api.deposito_minimo`. Mínimo `0` desliga o caminho. */
    public static function depositoAbre(User $dono): bool
    {
        $minimo = (float) config('api.deposito_minimo', 500);

        return $minimo > 0 && self::depositado($dono) >= $minimo;
    }

    /**
     * Quanto o DONO depositou de verdade: compras confirmadas (`purchase`) menos o que o Mercado
     * Pago estornou (`purchase_refund`, gravado negativo). A régua é a de
     * `PricingCatalogService::userHasFirstPurchase` — trial, bônus e crédito manual não entram,
     * senão uma cortesia abriria a porta que cobra.
     */
    public static function depositado(User $dono): float
    {
        return round((float) SaldoTransacao::query()
            ->where('user_id', $dono->id)
            ->whereIn('type', ['purchase', 'purchase_refund'])
            ->sum('amount'), 2);
    }

    public static function liberado(?Account $conta): bool
    {
        return self::bloqueio($conta) === null;
    }

    /**
     * A frase que o cliente lê. Separada por motivo porque a AÇÃO dele é diferente em cada caso:
     * num, contratar; no outro, falar com a gente. Mensagem genérica ("sem acesso") faz o cliente
     * do plano Corporativo tentar assinar de novo.
     */
    public static function mensagem(?string $bloqueio): string
    {
        return match ($bloqueio) {
            self::BLOQUEIO_PLANO => (float) config('api.deposito_minimo', 500) > 0
                ? 'A API exige assinatura ativa do plano Profissional ou superior, trial vigente ou R$ '
                    .number_format((float) config('api.deposito_minimo', 500), 2, ',', '.').' em depósitos de saldo na conta.'
                : 'A API exige assinatura ativa do plano Profissional ou superior ou trial vigente.',
            self::BLOQUEIO_LIBERACAO => 'O acesso à API está em liberação assistida: cada conta é habilitada individualmente pela nossa operação. Fale com o suporte para entrar na fila — a assinatura já está em dia.',
            default => '',
        };
    }
}

<?php

namespace App\Support;

/** Oferta pública: pedido de trial sujeito à aprovação manual, sem saldo. */
final class TrialOferta
{
    /** Trial manual de `trial.validade_dias` dias (3 desde 16/12/2026; hoje o Escritório). O nome é legado (já foi o Empresarial e o Comercial) e está gravado no banco. */
    public const MANUAL_COMERCIAL = 'trial_empresarial_admin';

    /** Trial de integrador: o plano Integrador por 15 dias (Felipe, 11/11/2026). */
    public const MANUAL_INTEGRADOR = 'trial_integrador_admin';

    /**
     * Os trials que o admin aprova à mão, por `users.trial_source`: que plano emprestam e por
     * quantos dias. Fonte única — quem pergunta "esta conta está num trial manual, e de qual
     * plano?" passa por aqui, em vez de comparar a string do Comercial em cada serviço.
     *
     * O de integrador existe porque quem vem integrar por API não quer cota de consulta na tela:
     * quer a taxa de cartório e o preço por requisição do Integrador, e a porta da API aberta.
     *
     * @return array<string, array{plano: string, dias: int}>
     */
    public static function manuais(): array
    {
        return [
            self::MANUAL_COMERCIAL => [
                'plano' => (string) config('trial.plano_manual_codigo', 'escritorio'),
                'dias' => (int) config('trial.validade_dias', 7),
            ],
            self::MANUAL_INTEGRADOR => [
                'plano' => (string) config('trial.integrador.plano_codigo', 'integrador'),
                'dias' => (int) config('trial.integrador.validade_dias', 15),
            ],
        ];
    }

    /**
     * Os trials que o admin ainda CONCEDE. O de integrador saiu em 07/12/2026, junto com o plano
     * (desconto por volume no lugar); quem já o tinha segue lido por {@see manuais()} até vencer.
     *
     * @return array<string, array{plano: string, dias: int}>
     */
    public static function concessiveis(): array
    {
        return array_diff_key(self::manuais(), [self::MANUAL_INTEGRADOR => true]);
    }

    public static function ehManual(?string $trialSource): bool
    {
        return $trialSource !== null && isset(self::manuais()[$trialSource]);
    }

    /** Código do plano que este trial empresta; `null` quando não é trial manual. */
    public static function planoCodigoDe(?string $trialSource): ?string
    {
        return self::manuais()[$trialSource ?? '']['plano'] ?? null;
    }

    public static function diasDe(string $trialSource): int
    {
        return self::manuais()[$trialSource]['dias'] ?? (int) config('trial.validade_dias', 7);
    }

    /** Nome comercial do plano de um tipo de trial, para mensagem ao admin. */
    public static function planoNomeDe(string $trialSource): string
    {
        $codigo = (string) self::planoCodigoDe($trialSource);

        return (string) (\App\Models\SubscriptionPlan::where('codigo', $codigo)->value('nome') ?: ucfirst($codigo));
    }

    public static function maximo(): float
    {
        return 0.0;
    }

    /**
     * Nome comercial do plano que o trial manual empresta — hoje o Escritório, lido do banco por
     * `trial.plano_manual_codigo`. Literal de queda para ambiente sem planos semeados.
     */
    public static function plano(): string
    {
        return (string) (\App\Models\SubscriptionPlan::where('codigo', config('trial.plano_manual_codigo', 'escritorio'))->value('nome')
            ?: 'Escritório');
    }

    public static function valorEPrazo(): string
    {
        return 'trial do plano '.self::plano().' de '.(int) config('trial.validade_dias', 7).' dias, sujeito à aprovação do administrador';
    }

    public static function comCondicao(): string
    {
        return 'conta grátis e solicite o '.self::valorEPrazo();
    }
}

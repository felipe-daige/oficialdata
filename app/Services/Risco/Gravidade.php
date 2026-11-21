<?php

namespace App\Services\Risco;

/**
 * Gravidade de um sinal do Score de Risco. Só `moderado`, `grave` e `critico` são adversas;
 * `a_favor` (valor a receber no BCB) e `sem_resposta` (INDETERMINADO, falha) nunca puxam o risco —
 * e `sem_resposta` também não conta como fonte avaliada. Ver
 * docs/produtos/score-risco/score-risco-eixos.md.
 */
final class Gravidade
{
    public const LIMPO = 'limpo';

    public const MODERADO = 'moderado';

    public const GRAVE = 'grave';

    public const CRITICO = 'critico';

    public const A_FAVOR = 'a_favor';

    public const SEM_RESPOSTA = 'sem_resposta';

    /** Pontos do eixo pela pior gravidade avaliada (0 = sem risco, 100 = pior). */
    public const PONTOS = [
        self::LIMPO => 0,
        self::MODERADO => 40,
        self::GRAVE => 70,
        self::CRITICO => 90,
    ];

    /** Classificação do eixo por gravidade — mesma escala de classificação do score global. */
    public const CLASSIFICACAO = [
        self::LIMPO => 'baixo',
        self::MODERADO => 'medio',
        self::GRAVE => 'alto',
        self::CRITICO => 'critico',
    ];

    /** Acréscimo por sinal adverso além do pior, com teto — nunca cruza a faixa da classificação. */
    public const PONTOS_POR_ADVERSO_EXTRA = 2;

    public const TETO_ADVERSO_EXTRA = 10;

    public static function adversa(string $gravidade): bool
    {
        return in_array($gravidade, [self::MODERADO, self::GRAVE, self::CRITICO], true);
    }

    /** Conta como fonte avaliada no eixo (limpa ou adversa). */
    public static function avaliada(string $gravidade): bool
    {
        return isset(self::PONTOS[$gravidade]);
    }

    public static function rank(string $gravidade): int
    {
        return match ($gravidade) {
            self::CRITICO => 4,
            self::GRAVE => 3,
            self::MODERADO => 2,
            self::LIMPO => 1,
            default => 0,
        };
    }
}

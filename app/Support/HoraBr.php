<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Hora do RELÓGIO DE QUEM LÊ, para o que o produto imprime e mostra.
 *
 * 🔴 O Laravel e o Postgres rodam em **UTC** por decisão de projeto (preserva a convenção dos
 * timestamps persistidos), e `now()->format('d/m/Y H:i')` devolve essa hora crua. Num comprovante
 * isso vira defeito visível: consulta feita às 23h40 de São Paulo sai datada do dia SEGUINTE,
 * 02h40 — o cliente lê uma consulta que ainda não aconteceu.
 *
 * Persistir continua em UTC. Só a exibição passa por aqui.
 */
final class HoraBr
{
    /** Fuso operacional do produto — o mesmo `TZ` da VPS e dos containers. */
    public const FUSO = 'America/Sao_Paulo';

    /** Agora, pronto para impressão. */
    public static function agora(string $formato = 'd/m/Y H:i'): string
    {
        return CarbonImmutable::now(self::FUSO)->format($formato);
    }

    /**
     * Instante persistido (ISO, timestamp do banco, Carbon) no fuso de leitura. Devolve `null` para
     * o que não é data — inventar hora num documento de prova é pior do que omiti-la.
     */
    public static function de(DateTimeInterface|string|null $valor, string $formato = 'd/m/Y H:i'): ?string
    {
        if ($valor instanceof DateTimeInterface) {
            return CarbonImmutable::instance($valor)->setTimezone(self::FUSO)->format($formato);
        }

        $valor = trim((string) $valor);

        if ($valor === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($valor)->setTimezone(self::FUSO)->format($formato);
        } catch (\Throwable) {
            return null;
        }
    }
}

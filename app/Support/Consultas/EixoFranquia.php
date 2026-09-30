<?php

namespace App\Support\Consultas;

/**
 * Em qual cota do plano uma fonte gasta (escada 2026-10).
 *
 * A família vem de `consultas.fonte_etapa` — a MESMA marca que monta as etapas do progresso —,
 * então fonte nova de certidão judicial nasce na cota certa sem ninguém listar nada.
 */
final class EixoFranquia
{
    public const CONSULTAS = 'consultas';

    public const CERTIDOES = 'certidoes';

    public static function de(string $chave): ?string
    {
        // Emolumento de cartório é dinheiro de terceiro: nunca incluso em cota.
        if (AcordoComercial::ehRepasse($chave)) {
            return null;
        }

        return config("consultas.fonte_etapa.{$chave}") === 'certidoes_judiciais'
            ? self::CERTIDOES
            : self::CONSULTAS;
    }

    /** Certidão conta 1 por célula; consulta usa o peso por custo. */
    public static function unidades(string $chave): int
    {
        return self::de($chave) === self::CERTIDOES ? 1 : PesoConsulta::de($chave);
    }
}

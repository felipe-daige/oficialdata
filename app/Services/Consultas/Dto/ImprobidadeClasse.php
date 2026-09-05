<?php

namespace App\Services\Consultas\Dto;

enum ImprobidadeClasse: string
{
    case NEGATIVA = 'NEGATIVA';
    case POSITIVA = 'POSITIVA';
    case INDETERMINADO = 'INDETERMINADO';

    /** Vocabulário das certidões/listas InfoSimples → CertidaoBadge classifica sem UI nova. */
    public function rotulo(): string
    {
        return match ($this) {
            self::NEGATIVA => 'Negativa',
            self::POSITIVA => 'Positiva',
            self::INDETERMINADO => 'INDETERMINADO',
        };
    }

    /** `null` só quando a entrada é `null`; texto desconhecido vira INDETERMINADO (nunca "negativa" por omissão). */
    public static function deRotulo(?string $rotulo): ?self
    {
        if ($rotulo === null) {
            return null;
        }

        return match (mb_strtolower(trim($rotulo))) {
            'negativa' => self::NEGATIVA,
            'positiva' => self::POSITIVA,
            default => self::INDETERMINADO,
        };
    }
}

<?php

namespace App\Services\Consultas\Dto;

/**
 * As três — e apenas três — classes legais de uma CNDT emitida (Certidão Negativa de Débitos
 * Trabalhistas, TST). Contrato medido da origem: `docs/provedores/tst/cndt-tst.md` §4.1.
 *
 * 🔴 `POSITIVA_COM_EFEITO_NEGATIVA` é REGULAR: existe débito, mas garantido ou com exigibilidade
 * suspensa. Tratá-la como a `POSITIVA` pura (que acusa "consta") já mordeu due diligence noutras
 * fontes — por isso é caso próprio, nunca derivado por omissão.
 */
enum CndtClasse: string
{
    case NEGATIVA = 'NEGATIVA';
    case POSITIVA_COM_EFEITO_NEGATIVA = 'POSITIVA_COM_EFEITO_NEGATIVA';
    case POSITIVA = 'POSITIVA';

    /** Rótulo que vai para `resultado_dados.status` e para a tela — a grafia que o container grava. */
    public function rotulo(): string
    {
        return match ($this) {
            self::NEGATIVA => 'Negativa',
            self::POSITIVA_COM_EFEITO_NEGATIVA => 'Positiva com Efeitos de Negativa',
            self::POSITIVA => 'Positiva',
        };
    }

    /** A certidão indica situação REGULAR? Só a `POSITIVA` pura acusa débito exigível. */
    public function regular(): bool
    {
        return $this !== self::POSITIVA;
    }

    /** Frase legal do desfecho — vai para `resultado_dados.mensagem`. */
    public function mensagemPadrao(): string
    {
        return match ($this) {
            self::NEGATIVA => 'Certidão Negativa de Débitos Trabalhistas emitida.',
            self::POSITIVA_COM_EFEITO_NEGATIVA => 'Certidão Positiva de Débitos Trabalhistas com Efeitos de Negativa (débito garantido ou com exigibilidade suspensa).',
            self::POSITIVA => 'Certidão Positiva de Débitos Trabalhistas.',
        };
    }

    /** Classe a partir do rótulo (ou do `value`); `null` quando não reconhece — nunca chuta. */
    public static function deRotulo(?string $rotulo): ?self
    {
        foreach (self::cases() as $caso) {
            if ($caso->rotulo() === $rotulo || $caso->value === $rotulo) {
                return $caso;
            }
        }

        return null;
    }
}

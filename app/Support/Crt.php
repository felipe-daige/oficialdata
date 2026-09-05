<?php

namespace App\Support;

/**
 * CRT — Código de Regime Tributário do emitente na NF-e (tag `emit/CRT`).
 *
 * Fonte única dos códigos, rótulos e da derivação a partir do regime da RFB.
 *
 * CRT ≠ regime tributário. O CRT é o que o emitente DECLARA no documento fiscal
 * (4 códigos); o `regime_tributario` é o que a Receita PUBLICA (Lucro Real,
 * Presumido, Arbitrado, Simples, MEI…). A comparação entre os dois é justamente o
 * alerta `CRT_DIVERGENTE` do ValidacaoContabilService. Por isso a derivação abaixo
 * é de mão única — regime → CRT, nunca o contrário: CRT 3 não diz se é Lucro Real
 * ou Presumido, então derivar de volta perderia informação.
 *
 * Código 4 (MEI) entrou no layout com a NT 2025.002 (Reforma Tributária); antes o
 * MEI emitia como CRT 1. Registro antigo com CRT 1 + porte MEI continua válido.
 */
class Crt
{
    public const SIMPLES = 1;

    public const SIMPLES_EXCESSO = 2;

    public const NORMAL = 3;

    public const MEI = 4;

    /** Rótulos oficiais (curtos) — usados nos selects de cadastro. */
    public const LABELS = [
        self::SIMPLES => 'Simples Nacional',
        self::SIMPLES_EXCESSO => 'Simples Nacional — excesso de sublimite',
        self::NORMAL => 'Regime Normal',
        self::MEI => 'Simples Nacional — MEI',
    ];

    /** Regra de validação do campo em formulários (`in:1,2,3,4`). */
    public static function regraValidacao(): string
    {
        return 'in:'.implode(',', array_keys(self::LABELS));
    }

    /** Código válido (1–4) ou null. Aceita string do formulário e int do banco. */
    public static function valido(mixed $valor): ?int
    {
        if ($valor === null || $valor === '' || ! is_numeric($valor)) {
            return null;
        }

        $crt = (int) $valor;

        return isset(self::LABELS[$crt]) ? $crt : null;
    }

    /** "1 - Simples Nacional" (com o código na frente, como aparece no XML). */
    public static function rotulo(mixed $valor): ?string
    {
        $crt = self::valido($valor);

        return $crt === null ? null : "{$crt} - ".self::LABELS[$crt];
    }

    /**
     * Regime publicado pela RFB → CRT provável.
     *
     * O excesso de sublimite (2) NUNCA é derivado: a RFB não publica sublimite, só a
     * opção pelo Simples. Quem estourou o sublimite tem que marcar na mão.
     */
    public static function doRegime(?string $regime): ?int
    {
        $texto = mb_strtoupper(trim((string) $regime));

        if ($texto === '' || $texto === 'NÃO INFORMADO' || $texto === 'NAO INFORMADO') {
            return null;
        }

        if (preg_match('/\bMEI\b|MICROEMPREENDEDOR/u', $texto)) {
            return self::MEI;
        }

        if (str_contains($texto, 'SIMPLES')) {
            return preg_match('/EXCESSO|SUBLIMITE/u', $texto) ? self::SIMPLES_EXCESSO : self::SIMPLES;
        }

        // Lucro Real/Presumido/Arbitrado e as formas de tributação sem lucro apurado
        // (imune/isenta) emitem como Regime Normal — nenhuma delas é Simples.
        if (preg_match('/LUCRO|NORMAL|ARBITRAD|IMUNE|ISENT/u', $texto)) {
            return self::NORMAL;
        }

        return null;
    }

    /**
     * Categoria de regime do CRT: 'simples' | 'normal' | 'mei'.
     * Usada onde só importa se o emitente credita imposto (Regime Normal) ou não.
     */
    public static function categoria(mixed $valor): ?string
    {
        return match (self::valido($valor)) {
            self::NORMAL => 'normal',
            self::MEI => 'mei',
            self::SIMPLES, self::SIMPLES_EXCESSO => 'simples',
            default => null,
        };
    }

    /** CRT do Simples em sentido largo (1, 2 ou 4) — quem destaca CSOSN, não CST. */
    public static function ehSimples(mixed $valor): bool
    {
        return in_array(self::categoria($valor), ['simples', 'mei'], true);
    }
}

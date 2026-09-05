<?php

namespace App\Support\Consultas;

/**
 * Emolumento da certidão de óbito por UF — fonte única do repasse que a `CertidaoObitoFonte` cobra.
 *
 * Existe como classe, e não como `config()` solto na fonte, por dois motivos que já morderam a casa:
 * a normalização da UF (o alvo traz `sp`, `SP` e ` SP `) precisa acontecer num lugar só, e a
 * ausência de UF tem de devolver `null` — nunca um default. Preço de repasse com UF chutada cobra
 * Alagoas e paga Pará.
 *
 * Medição e contrato da origem: docs/plataforma/rpa/crc-registro-civil/README.md.
 */
final class EmolumentoCrc
{
    /**
     * Emolumento da UF, em reais. `null` quando a UF não foi informada ou não está na tabela — e
     * `null` significa **fonte indisponível para este alvo**, não "usa o preço médio".
     */
    public static function paraUf(?string $uf): ?float
    {
        $uf = self::normalizar($uf);
        if ($uf === null) {
            return null;
        }

        $valor = data_get(config('crc.emolumentos_uf', []), $uf);

        return is_numeric($valor) && (float) $valor > 0 ? round((float) $valor, 2) : null;
    }

    /**
     * Custo total da origem para UMA certidão: emolumento + a busca que a precede.
     *
     * 🔴 A busca entra SEMPRE, inclusive quando o cliente informa o cartório. O operador confere o
     * assento antes de pagar o emolumento, e é essa conferência que impede pedir a certidão de um
     * homônimo — erro que custa o emolumento inteiro e não tem estorno na origem.
     */
    public static function custoOrigem(?string $uf): ?float
    {
        $emolumento = self::paraUf($uf);
        if ($emolumento === null) {
            return null;
        }

        return round($emolumento + (float) config('crc.busca_reais', 0), 2);
    }

    /** A UF mais barata da tabela — o piso honesto do "a partir de" na vitrine. */
    public static function menorCustoOrigem(): ?float
    {
        $valores = array_filter(
            array_map(fn ($v) => is_numeric($v) ? (float) $v : null, config('crc.emolumentos_uf', [])),
            fn ($v) => $v !== null && $v > 0,
        );

        if ($valores === []) {
            return null;
        }

        return round(min($valores) + (float) config('crc.busca_reais', 0), 2);
    }

    /** UFs com emolumento conhecido. Vazio = tabela não configurada e a fonte não vende. */
    public static function ufsDisponiveis(): array
    {
        return array_keys(array_filter(
            config('crc.emolumentos_uf', []),
            fn ($v) => is_numeric($v) && (float) $v > 0,
        ));
    }

    /** `SP` a partir de `sp`, ` Sp ` ou vazio. `null` quando não sobra sigla de 2 letras. */
    public static function normalizar(?string $uf): ?string
    {
        $uf = strtoupper(trim((string) $uf));

        return preg_match('/^[A-Z]{2}$/', $uf) === 1 ? $uf : null;
    }
}

<?php

namespace App\Support\Consultas;

/**
 * Inscrição imobiliária (o número do carnê do IPTU) como a prefeitura de cada SISTEMA a recebe.
 *
 * A numeração é local: cada sistema tem o seu formato, e o contribuinte a escreve com pontos,
 * espaços ou traço. Normalizar aqui, por sistema, deixa a fonte recusar um formato impossível
 * ANTES de gastar captcha e sem cobrar, e entrega ao driver o valor exatamente como o campo da
 * origem espera. Medido em 27/11/2026: `docs/provedores/prefeituras/sp-certidao-imovel.md` e
 * `pbh-cnd-online.md`.
 */
final class InscricaoImobiliaria
{
    /**
     * Valor pronto para a origem, ou `null` quando o formato não serve àquele sistema.
     *
     * - `sp_certidao_anonima`: SQL, 11 dígitos (setor 3, quadra 3, lote 4, dígito 1).
     * - `pbh_cnd_online`: índice cadastral `122085 005 0018` na máscara do campo
     *   (`122.085 .005 .001.8`). O índice com letra (`121374A027 0028`, visto em edital da PBH)
     *   segue a mesma divisão, com a letra no primeiro grupo; esse formato NÃO foi medido no portal.
     * - Demais (Tributos Web): espaços colapsados e aparados, como o portal recebe.
     */
    public static function normalizar(string $sistema, string $bruta): ?string
    {
        $limpa = trim(preg_replace('/\s+/', ' ', $bruta) ?? '');

        if ($limpa === '') {
            return null;
        }

        return match ($sistema) {
            'sp_certidao_anonima' => self::sql($limpa),
            'pbh_cnd_online' => self::indicePbh($limpa),
            default => $limpa,
        };
    }

    private static function sql(string $valor): ?string
    {
        $digitos = preg_replace('/\D/', '', $valor) ?? '';

        return strlen($digitos) === 11 && preg_match('/^[\d.\s-]+$/', $valor) === 1 ? $digitos : null;
    }

    private static function indicePbh(string $valor): ?string
    {
        $compacto = strtoupper(preg_replace('/[\s.\-]/', '', $valor) ?? '');

        if (preg_match('/^(\d{6}[A-Z]?)(\d{3})(\d{4})$/', $compacto, $m) !== 1) {
            return null;
        }

        return substr($m[1], 0, 3).'.'.substr($m[1], 3).' .'.$m[2].' .'.substr($m[3], 0, 3).'.'.substr($m[3], 3);
    }
}

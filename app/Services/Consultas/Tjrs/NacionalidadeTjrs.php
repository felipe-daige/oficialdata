<?php

namespace App\Services\Consultas\Tjrs;

/**
 * O `<select id="nacionalidade">` do TJRS tem 238 opções e fala por CÓDIGO.
 *
 * 🔴 Aqui só mora o **1 (Brasileiro)**, de propósito. A nacionalidade vai IMPRESSA na certidão, e
 * mandar `1` por default escreveria "Brasileiro" sobre um estrangeiro — afirmação falsa num
 * documento oficial. Sem correspondência, o campo não é enviado: o tribunal emite assim mesmo
 * (medido em 2026-09-21) e a lacuna sai em branco.
 *
 * ⚠️ Ampliar a tabela é barato (os 238 códigos estão no HTML do formulário) — mas só vale a pena
 * quando aparecer alvo estrangeiro de verdade. Todo alvo desta fonte tem RG brasileiro, porque a
 * origem o exige.
 */
final class NacionalidadeTjrs
{
    /** O código do formulário, ou `''` quando não dá para afirmar. */
    public static function codigo(string $texto): string
    {
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT', trim($texto));
        $normalizado = strtoupper((string) ($ascii === false ? trim($texto) : $ascii));

        return str_starts_with($normalizado, 'BRASILEIR') ? '1' : '';
    }
}

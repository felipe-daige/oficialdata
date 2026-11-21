<?php

namespace App\Support\Assistente;

use App\Support\Cnpj;

/**
 * Troca CPF e CNPJ digitados em texto livre por `[CPF]` / `[CNPJ]`, ANTES de o texto ir para o corpus.
 *
 * 🔴 Mascara pela FORMA, nunca pelo dígito verificador: um documento com um dígito trocado ainda é
 * quase um documento de alguém. Validar para mascarar deixaria vazar justamente o erro de digitação.
 * Preserva o que não é documento — número CNJ (7-2-4-1-2-4), valor em reais e data — porque o texto é
 * a evidência do que a pessoa pediu e CNJ é o dado que ela mais cola.
 *
 * Ordem importa: CNPJ numérico (14) antes do alfanumérico antes do CPF (11); do contrário o CPF comeria
 * os 11 primeiros dígitos de um CNPJ e deixaria "0001-44" para trás.
 *
 * 🔴 A máscara é pela FORMA, então um telefone de 11 dígitos também vira `[CPF]`: over-masking de propósito.
 * `[CPF]` no corpus NÃO é sinal de nada — não contar nem tratar como se a pessoa tivesse digitado um CPF.
 * Aceito por desenho: sequências de 12/13 dígitos e CNPJ alfanumérico sem pontuação, só letras e DV inválido.
 *
 * Espaçamento ao redor dos separadores é coberto de propósito: `529.982.247 - 25`, `11.222.333/0001 - 44`,
 * `11.222.333 / 0001-44` e `529. 982. 247- 25` (cópia de PDF/layout).
 *
 * E-mail também é mascarado (`[EMAIL]`): a coluna se chama `texto_mascarado` e é lida por admins por 180 dias.
 * Conservador: exige `@` entre dois pedaços e domínio com ponto e TLD de letras, então `@usuario` e "a @ b" ficam.
 *
 * CNPJ alfanumérico (IN RFB 2.229/2024): 12 posições `[0-9A-Z]` + 2 dígitos. O alfabeto é o de
 * `App\Support\Cnpj`; a letra minúscula também é mascarada (normaliza igual a `Cnpj::normalizar`).
 */
final class MascararDocumento
{
    // Branco = espaço, NBSP ou quebra de linha. O separador tolera branco AO REDOR de `.`, `-` e `/`, não só
    // entre os grupos: é o que sai de copiar documento de PDF ("529.982.247 - 25", "11.222.333 / 0001-44").
    private const B = '[\s\x{00A0}]*';

    // Hífens Unicode (U+2010..U+2015, U+2212) vêm da mesma cópia de PDF/Word que traz o NBSP: o traço do
    // documento colado costuma ser o en-dash, não o ASCII.
    private const TRACO = '\-\x{2010}-\x{2015}\x{2212}';

    private const SEP = self::B.'[.'.self::TRACO.']?'.self::B;

    private const SEP_BARRA = self::B.'[\/.'.self::TRACO.']?'.self::B;

    private const EMAIL = '/(?<![\w.+%-])[\w.+%-]+@[A-Za-z0-9-]+(?:\.[A-Za-z0-9-]+)*\.[A-Za-z]{2,}(?![\w-])/u';

    private const CNPJ_NUMERICO = '/(?<!\d)\d{2}'.self::SEP.'\d{3}'.self::SEP.'\d{3}'.self::SEP_BARRA.'\d{4}'.self::SEP.'\d{2}(?!\d)/u';

    // Colado no rótulo ("CNPJ00000000E08G14") também é documento: o rótulo não conta como letra vizinha.
    private const CNPJ_ALFANUMERICO = '/(?:(?<![0-9A-Z])|(?<=CNPJ))[0-9A-Z]{2}'.self::SEP.'[0-9A-Z]{3}'.self::SEP.'[0-9A-Z]{3}'.self::SEP_BARRA.'[0-9A-Z]{4}'.self::SEP.'\d{2}(?![0-9A-Z])/iu';

    // CPF também aparece com barras ("529/982/247-25"): barra entre os grupos de 3, nunca antes do DV.
    private const CPF = '/(?<!\d)\d{3}'.self::SEP_BARRA.'\d{3}'.self::SEP_BARRA.'\d{3}'.self::SEP.'\d{2}(?!\d)/u';

    public static function aplicar(string $texto): string
    {
        // UTF-8 inválido faria preg_* devolver null e o texto original vazaria; limpa antes.
        $texto = mb_scrub($texto);
        $texto = preg_replace(self::EMAIL, '[EMAIL]', $texto) ?? '[TEXTO NÃO MASCARÁVEL]';
        $texto = preg_replace(self::CNPJ_NUMERICO, '[CNPJ]', $texto) ?? '[TEXTO NÃO MASCARÁVEL]';
        $texto = preg_replace_callback(self::CNPJ_ALFANUMERICO, static function (array $m): string {
            $achado = $m[0];
            // Palavra comum de 14 letras terminada em 2 dígitos não é documento. Vale como documento o que
            // tem pontuação de CNPJ, algum dígito entre as 12 primeiras posições ou DV que fecha.
            $pontuado = preg_match('/[.\/'.self::TRACO.']/u', $achado) === 1;
            $digitoNaBase = preg_match('/\d/', substr(preg_replace('/[^0-9A-Za-z]/', '', $achado), 0, 12)) === 1;

            return $pontuado || $digitoNaBase || Cnpj::valido($achado) ? '[CNPJ]' : $achado;
        }, $texto) ?? '[TEXTO NÃO MASCARÁVEL]';

        return preg_replace(self::CPF, '[CPF]', $texto) ?? '[TEXTO NÃO MASCARÁVEL]';
    }
}

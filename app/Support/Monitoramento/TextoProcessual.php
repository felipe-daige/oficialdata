<?php

namespace App\Support\Monitoramento;

/**
 * Texto do tribunal pronto para LISTA: sem os códigos da tabela do CNJ, sem caixa alta e, no
 * assunto, só a folha da árvore.
 *
 * Os tribunais publicam a mesma classe de três jeitos ("Execução Fiscal", "EXECUÇÃO FISCAL",
 * "[CÍVEL] EXECUÇÃO FISCAL (1116)") e o assunto como caminho inteiro da árvore, às vezes cortado
 * no meio do parêntese ("DIREITO TRIBUTÁRIO (14) - Impostos (5916) - ICMS/ Imposto sobre
 * Circulação de Mercadorias (5946"). Numa linha de tabela isso vira ruído; o texto original
 * continua na tela do processo e no `title` da linha.
 *
 * Só exibição: nunca gravar o resultado de volta no processo.
 */
final class TextoProcessual
{
    /** Palavras que ficam minúsculas no meio do título ("Embargos à Execução Fiscal"). */
    private const MINUSCULAS = [
        'a', 'à', 'ao', 'aos', 'as', 'às', 'com', 'contra', 'da', 'das', 'de', 'do', 'dos',
        'e', 'em', 'na', 'nas', 'no', 'nos', 'o', 'os', 'ou', 'para', 'pela', 'pelo', 'por', 'sem',
    ];

    public static function classe(?string $classe): string
    {
        $texto = self::semCodigos((string) $classe);
        // Prefixo de competência que alguns PJe colam na classe: "[CÍVEL] EXECUÇÃO FISCAL".
        $texto = trim((string) preg_replace('/^\[[^\]]*\]\s*/u', '', $texto));

        return self::semCaixaAlta($texto);
    }

    /**
     * A folha do assunto. Dois formatos convivem no acervo:
     *  - do tronco para a folha, com " - " ("DIREITO TRIBUTÁRIO (14) - Impostos (5916) - ICMS");
     *  - da folha para o tronco, com ", " e o ramo em caixa alta no fim ("ICMS, Impostos, DIREITO
     *    TRIBUTÁRIO").
     * Sigla por extenso vira o nome curto: "ICMS/ Imposto sobre Circulação…" → "ICMS".
     */
    public static function assunto(?string $assunto): string
    {
        $texto = trim(rtrim(trim((string) $assunto), '…'));
        if ($texto === '') {
            return '';
        }

        // Mais de um assunto colado sem separador: o segundo recomeça em "DIREITO …". Depois de
        // vírgula é o ramo do formato folha → tronco ("…, Obrigações, DIREITO CIVIL"), não corta.
        $cadeias = preg_split('/(?<!,)\s+(?=DIREITO\s+\p{Lu})/u', $texto) ?: [$texto];
        $texto = $cadeias[0];

        if (str_contains($texto, ' - ')) {
            $partes = array_values(array_filter(array_map('trim', explode(' - ', self::semCodigos($texto)))));
            $folha = end($partes) ?: '';
        } elseif (str_contains($texto, ', ')) {
            $partes = array_values(array_filter(array_map('trim', explode(', ', self::semCodigos($texto)))));
            $folha = self::caixaAlta(end($partes) ?: '') ? $partes[0] : implode(', ', $partes);
        } else {
            $folha = self::semCodigos($texto);
        }

        // Só quando o resto é a sigla por extenso; "ICMS / Incidência sobre o Ativo Fixo" é folha
        // mais específica e fica inteira.
        if (preg_match('/^(\p{Lu}{2,6})\s*\/\s*(Imposto|Contribuição|Taxa)\b/u', $folha, $m) === 1) {
            return $m[1];
        }

        return self::semCaixaAlta(trim($folha));
    }

    /**
     * Comarca curta para a coluna do tribunal: "Foro de Americana" → "Americana",
     * "SALVADOR" → "Salvador", "Brasília - Fórum Des. …" → "Brasília". Devolve vazio quando o
     * foro é o próprio tribunal ("Tribunal Regional Federal da 1ª Região").
     */
    public static function comarca(?string $foro): string
    {
        $texto = trim((string) $foro);
        if ($texto === '' || preg_match('/^tribunal\b/iu', $texto) === 1) {
            return '';
        }

        $texto = trim(explode(' - ', $texto)[0]);
        $texto = trim((string) preg_replace('/^(foro|comarca|f[óo]rum)\s+(regional\s+)?(de|da|do)\s+/iu', '', $texto));

        return self::semCaixaAlta($texto);
    }

    /** Tira "(1116)", e também o "(5946" que o tribunal deixou sem fechar. */
    private static function semCodigos(string $texto): string
    {
        $texto = (string) preg_replace('/\s*\(\d{1,6}(\)|(?=\s|$))/u', '', $texto);

        return trim((string) preg_replace('/\s{2,}/u', ' ', $texto));
    }

    private static function caixaAlta(string $texto): bool
    {
        $letras = preg_replace('/[^\p{L}]/u', '', $texto) ?? '';
        if (mb_strlen($letras) < 4) {
            return false;
        }
        $maiusculas = preg_replace('/[^\p{Lu}]/u', '', $letras) ?? '';

        return mb_strlen($maiusculas) / mb_strlen($letras) > 0.7;
    }

    private static function semCaixaAlta(string $texto): string
    {
        if (! self::caixaAlta($texto)) {
            return $texto;
        }

        $palavras = explode(' ', mb_convert_case(mb_strtolower($texto), MB_CASE_TITLE));
        foreach ($palavras as $i => $palavra) {
            if ($i > 0 && in_array(mb_strtolower($palavra), self::MINUSCULAS, true)) {
                $palavras[$i] = mb_strtolower($palavra);
            }
        }

        return implode(' ', $palavras);
    }
}

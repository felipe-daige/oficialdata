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
    /** Siglas com vogal que a regra "sem vogal é sigla" não pega. */
    private const SIGLAS = [
        'INSS', 'ICMS', 'IPTU', 'IPVA', 'IPI', 'IOF', 'IR', 'IRPF', 'IRPJ', 'PIS', 'ITBI', 'ITCMD',
        'COFINS', 'CSLL', 'OAB', 'SUS', 'CEF', 'DETRAN', 'IBAMA', 'INPI', 'ANATEL', 'ANVISA', 'IE',
        'CDA', 'CEP', 'DOU', 'DJE', 'DJEN', 'TJ', 'TRT', 'TRF', 'II', 'III', 'IV', 'VI', 'VII', 'VIII',
        'IX', 'XI', 'XII',
        // Sufixo societário no nome da parte: "Transleg Transportes LTDA", nunca "Ltda - Me".
        'LTDA', 'ME', 'EPP', 'EIRELI',
    ];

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
        $texto = self::semPontaSolta(rtrim(trim((string) $assunto), '…'));
        if ($texto === '') {
            return '';
        }

        // Mais de um assunto colado sem separador: o segundo recomeça em "DIREITO …". Depois de
        // vírgula é o ramo do formato folha → tronco ("…, Obrigações, DIREITO CIVIL"), não corta.
        $cadeias = preg_split('/(?<!,)\s+(?=DIREITO\s+\p{Lu})/u', $texto) ?: [$texto];
        $texto = $cadeias[0];

        if (str_contains($texto, ' - ')) {
            $partes = array_values(array_filter(array_map('trim', explode(' - ', self::semPontaSolta(self::semCodigos($texto))))));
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

        return self::semCaixaAlta(self::semPontaSolta($folha));
    }

    /**
     * O ramo do direito, a raiz da árvore do assunto: "…, Impostos, DIREITO TRIBUTÁRIO" e
     * "DIREITO TRIBUTÁRIO (14) - Impostos (5916) - …" → "Direito Tributário". Vazio quando o
     * tribunal publicou só a folha.
     */
    public static function ramo(?string $assunto): string
    {
        $texto = self::semPontaSolta(rtrim(trim((string) $assunto), '…'));
        if ($texto === '') {
            return '';
        }

        $cadeias = preg_split('/(?<!,)\s+(?=DIREITO\s+\p{Lu})/u', $texto) ?: [$texto];
        $texto = self::semPontaSolta(self::semCodigos($cadeias[0]));

        $candidato = match (true) {
            str_contains($texto, ' - ') => explode(' - ', $texto)[0],
            str_contains($texto, ', ') => (string) last(explode(', ', $texto)),
            default => '',
        };

        $candidato = trim($candidato);

        return preg_match('/^direito\s+\p{L}/iu', $candidato) === 1 ? self::semCaixaAlta($candidato) : '';
    }

    /**
     * Vara sem o que a linha já diz: "Juízo da 1ª Vara Cível … da Comarca de Ouro Fino", com o foro
     * Ouro Fino, vira "1ª Vara Cível …". "2º Juízo" e "Juízo Federal" são o nome do órgão e ficam;
     * comarca diferente do foro também fica.
     */
    public static function vara(?string $vara, ?string $foro = null): string
    {
        $texto = trim((string) preg_replace('/\s+/u', ' ', (string) $vara));
        if ($texto === '') {
            return '';
        }

        $texto = self::semCaixaAlta($texto);
        $texto = (string) preg_replace('/^Ju[íi]zo\s+d[ao]\s+(?=(?:\d+\s*[ºª°o]\s+)?Vara\b)/iu', '', $texto);

        $comarca = self::comarca($foro);
        if ($comarca !== ''
            && preg_match('/^(.*\S)\s+d[ao]\s+(?:Comarca|Foro(?:\s+Regional)?)\s+d[aoe]s?\s+(.+)$/iu', $texto, $m) === 1
            && \App\Support\NomeParte::normalizar($m[2]) === \App\Support\NomeParte::normalizar($comarca)) {
            $texto = $m[1];
        }

        return trim($texto);
    }

    /**
     * Advogado com a inscrição separada do nome. As fontes colam a OAB no fim
     * ("GABRIEL PRATA SP229234") ou no começo ("(SP076544) JOSE MATTHES"). OAB reconhecida sai como
     * "OAB/SP 229.234"; outro registro (procurador do estado, "AGE10606119") sai como veio.
     *
     * @return array{nome: string, inscricao: ?string}
     */
    public static function advogado(?string $bruto): array
    {
        $texto = trim((string) preg_replace('/\s+/u', ' ', (string) $bruto));
        $token = null;

        if (preg_match('/^\(([A-Z]{2,4}\d+[A-Z]?)\)\s*(.+)$/u', $texto, $m) === 1) {
            [$token, $texto] = [$m[1], $m[2]];
        } elseif (preg_match('/^(.+?)\s+([A-Z]{2,4}\d+[A-Z]?)$/u', $texto, $m) === 1) {
            [$texto, $token] = [$m[1], $m[2]];
        }

        $inscricao = null;
        if ($token !== null) {
            $oab = \App\Support\Oab::completa($token);
            $inscricao = $oab === null
                ? $token
                : 'OAB/'.$oab->uf.' '.number_format((int) $oab->numero, 0, ',', '.').$oab->complemento;
        }

        return ['nome' => self::nome($texto), 'inscricao' => $inscricao];
    }

    /**
     * Nome de parte sem caixa alta: "ESTADO DE MINAS GERAIS" → "Estado de Minas Gerais",
     * "INSTITUTO NACIONAL DO SEGURO SOCIAL - INSS" → "… Social - INSS". Nome já em caixa mista
     * fica como o tribunal publicou.
     */
    public static function nome(?string $nome): string
    {
        $texto = trim((string) preg_replace('/\s+/u', ' ', (string) $nome));

        return trim((string) preg_replace('/\bS(?: ?\/ ?| )a\b/u', 'S/A', self::semCaixaAlta($texto)));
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

    /** Tira o " -" que sobra quando o tribunal corta o texto no meio do separador. */
    private static function semPontaSolta(string $texto): string
    {
        return trim($texto, " \t\n\r\0\x0B-–,;");
    }

    /**
     * Palavra a palavra: conectivo em minúscula (fora a primeira), sigla mantida (sem vogal, como
     * STF e CTN, ou conhecida, como INSS e ICMS), o resto com inicial maiúscula.
     */
    private static function semCaixaAlta(string $texto): string
    {
        if (! self::caixaAlta($texto)) {
            return $texto;
        }

        $primeira = true;

        return (string) preg_replace_callback('/\p{L}+/u', function (array $m) use (&$primeira) {
            $palavra = $m[0];
            $minuscula = mb_strtolower($palavra);
            $eraPrimeira = $primeira;
            $primeira = false;

            if (in_array(mb_strtoupper($palavra), self::SIGLAS, true)
                || (mb_strlen($palavra) >= 2 && preg_match('/[aeiouáàâãéêíóôõú]/u', $minuscula) !== 1)) {
                return mb_strtoupper($palavra);
            }

            if (! $eraPrimeira && in_array($minuscula, self::MINUSCULAS, true)) {
                return $minuscula;
            }

            return mb_convert_case($minuscula, MB_CASE_TITLE);
        }, $texto);
    }
}

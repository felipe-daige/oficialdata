<?php

namespace App\Support;

/**
 * Sigla da fonte — a "marca" de quem não tem brasão.
 *
 * Fontes multi-origem (CND Estadual sai de 27 SEFAZ) ou derivadas (Análise Fiscal não tem órgão
 * emissor) não podem exibir um brasão honesto. Antes elas carregavam a marca da casa, e três
 * cards diferentes chegavam ao usuário com a MESMA arte — o slot deixava de identificar a fonte.
 * Aqui a sigla vira a identidade: curada em `orgaos.siglas` quando o nome não abrevia sozinho,
 * derivada do nome quando abrevia.
 *
 * 🔴 A curadoria existe porque o nome sozinho colide: "CND Estadual (SEFAZ)" e "CND Municipal"
 * dão os mesmos "CND" na regra automática — dois cards vizinhos, a mesma placa.
 */
class SiglaFonte
{
    /** Teto de caracteres: 5 ainda cabe no slot de 44px do catálogo (fonte 9px). */
    public const MAX = 5;

    public static function de(string $chave, string $nome): string
    {
        if (RegistroImoveisApresentacao::fonte($chave)) {
            return match ($chave) {
                'pesquisa_previa_bens' => 'BENS',
                'registradores_matricula' => 'MAT',
                'registradores_certidao' => 'CERT',
                default => 'RI',
            };
        }

        $curada = config("orgaos.siglas.{$chave}");

        if (is_string($curada) && $curada !== '') {
            return mb_substr($curada, 0, self::MAX);
        }

        return self::derivar($nome);
    }

    /**
     * Monograma determinístico a partir do nome. Mesma regra que as views usavam inline — vive
     * aqui para que catálogo, vitrine de APIs e página da fonte não desandem uma da outra.
     */
    public static function derivar(string $nome): string
    {
        // Sigla explícita no começo do nome (2+ maiúsculas seguidas) é o que o usuário já lê como
        // marca do órgão.
        // 🔴 `{2,}` sem teto, e o corte fica no `mb_substr`. Com `{2,5}` a sigla MAIS LONGA que 5
        // nunca casava: em "SINTEGRA" o quantificador parava em 'SINTE', o `\b` falhava porque o
        // próximo caractere ainda é letra, e o backtracking descia até 'SI' falhando igual.
        if (preg_match('/^([A-ZÇÃÕÁÉÍÓÚÂÊÔ]{2,})\b/u', $nome, $m)) {
            return mb_substr($m[1], 0, 4);
        }

        $palavras = preg_split('/[\s\-—\/]+/u', $nome, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $iniciais = collect($palavras)
            ->reject(fn ($p) => in_array(mb_strtolower($p), ['de', 'da', 'do', 'das', 'dos', 'e', 'em', 'a', 'o'], true))
            ->take(3)
            ->map(fn ($p) => mb_strtoupper(mb_substr(ltrim($p, '('), 0, 1)))
            ->implode('');

        return $iniciais !== '' ? $iniciais : mb_strtoupper(mb_substr($nome, 0, 2));
    }
}

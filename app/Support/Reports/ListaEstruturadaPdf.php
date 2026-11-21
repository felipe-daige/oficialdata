<?php

namespace App\Support\Reports;

/**
 * Lê as linhas de lista que o presenter entrega como texto corrido
 * ("Nome: FULANA · CPF: 186.886.208-90 · Nascimento: 27/12/1974") e devolve o mesmo dado em
 * campos, para o PDF mostrar em tabela ou em ficha. Não inventa nem descarta nada: o trecho que
 * não tem rótulo continua colado ao valor anterior, e lista sem rótulos segue como linha simples.
 */
final class ListaEstruturadaPdf
{
    /** Acima disto o valor não cabe em coluna de tabela e a lista vira ficha por registro. */
    private const LARGURA_COLUNA = 46;

    /**
     * @param  array<int, mixed>  $linhas
     * @return array{forma: 'simples'|'tabela'|'fichas', linhas: array, colunas?: list<string>, registros?: list<array<string, string>>}
     */
    public static function de(array $linhas): array
    {
        $linhas = array_values(array_map(fn ($linha) => trim((string) $linha), $linhas));
        $registros = [];
        foreach ($linhas as $linha) {
            $campos = self::campos($linha);
            if (count($campos) < 2) {
                return ['forma' => 'simples', 'linhas' => $linhas];
            }
            $registros[] = $campos;
        }
        if ($registros === []) {
            return ['forma' => 'simples', 'linhas' => $linhas];
        }

        $colunas = [];
        $maior = 0;
        foreach ($registros as $campos) {
            foreach ($campos as $rotulo => $valor) {
                $colunas[$rotulo] = true;
                $maior = max($maior, mb_strlen($valor));
            }
        }
        $colunas = array_keys($colunas);

        return [
            'forma' => count($colunas) <= 5 && $maior <= self::LARGURA_COLUNA ? 'tabela' : 'fichas',
            'linhas' => $linhas,
            'colunas' => $colunas,
            'registros' => $registros,
        ];
    }

    /** @return array<string, string> rótulo → valor, na ordem em que aparecem */
    private static function campos(string $linha): array
    {
        $campos = [];
        $ultimo = null;
        foreach (explode(' · ', $linha) as $trecho) {
            if (preg_match('/^([^:·]{1,40}): (.+)$/us', trim($trecho), $m) && ! isset($campos[trim($m[1])])) {
                $ultimo = trim($m[1]);
                $campos[$ultimo] = trim($m[2]);
            } elseif ($ultimo !== null) {
                $campos[$ultimo] .= ' · '.trim($trecho);
            } else {
                return [];
            }
        }

        return $campos;
    }
}

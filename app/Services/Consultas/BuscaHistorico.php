<?php

namespace App\Services\Consultas;

use Illuminate\Database\Eloquent\Builder;

class BuscaHistorico
{
    /** Colunas internas; parâmetros do usuário permanecem vinculados, inclusive curingas. */
    public static function campos(Builder|\Illuminate\Database\Query\Builder $query, array $colunas, string $busca): void
    {
        $acentos = 'áàâãäéèêëíìîïóòôõöúùûüç';
        $ascii = 'aaaaaeeeeiiiiooooouuuuc';
        $termo = strtr(mb_strtolower($busca), array_combine(mb_str_split($acentos), str_split($ascii)));
        $documento = preg_match('/^[\d.\/\s-]+$/', $termo) ? preg_replace('/\D/', '', $termo) : null;
        $query->where(function ($query) use ($colunas, $acentos, $ascii, $termo, $documento) {
            foreach ($colunas as $coluna) {
                $sql = ($query instanceof Builder ? $query->getQuery() : $query)->getGrammar()->wrap($coluna);
                $valor = $documento && (str_contains($coluna, 'documento') || preg_match('/(?:^|->|_)(cpf|cnpj)$/', $coluna))
                    ? $documento : $termo;
                if ($valor === $documento) {
                    $sql = "regexp_replace($sql, '[^0-9]', '', 'g')";
                }
                $query->orWhereRaw("translate(lower($sql), ?, ?) LIKE ?", [
                    $acentos, $ascii, '%'.addcslashes($valor, '\\%_').'%',
                ]);
            }
        });
    }
}

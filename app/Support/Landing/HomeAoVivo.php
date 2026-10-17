<?php

namespace App\Support\Landing;

use App\Support\Planos\MatrizPlanos;
use Illuminate\Support\Collection;

/** Dados comerciais vivos das seções de catálogo e planos da home. */
final class HomeAoVivo
{
    public static function dados(array $catalogo, Collection $planos): array
    {
        $colunas = MatrizPlanos::colunas($planos);
        $investigativos = MatrizPlanos::daCategoria($colunas, 'investigativo');

        return [
            'grupos' => collect($catalogo)->groupBy('grupo')->sortByDesc(fn ($itens) => $itens->count()),
            'catalogo' => array_map(fn ($f) => [
                'n' => $f['nome'], 'o' => $f['orgao_nome'], 'p' => $f['preco'],
                'a' => $f['preco_a_partir_de'], 'g' => $f['grupo'], 'd' => $f['documentos'],
            ], $catalogo),
            'planos' => MatrizPlanos::daCategoria($colunas, 'juridico'),
            'investigacao_desde' => $investigativos ? min(array_column($investigativos, 'preco_mes')) : null,
        ];
    }
}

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
        $categorias = [];
        foreach (['juridico' => 'Jurídica', 'investigativo' => 'Investigativa'] as $categoria => $nome) {
            $pagos = array_filter(MatrizPlanos::daCategoria($colunas, $categoria), fn ($coluna) => ! $coluna['is_free']);
            if ($pagos !== []) {
                $categorias[$categoria] = ['nome' => $nome, 'planos' => array_map(self::planoCard(...), $pagos)];
            }
        }

        return [
            'grupos' => collect($catalogo)->groupBy('grupo')->sortByDesc(fn ($itens) => $itens->count()),
            'catalogo' => array_map(fn ($f) => [
                'n' => $f['nome'], 'o' => $f['orgao_nome'], 'p' => $f['preco'],
                'a' => $f['preco_a_partir_de'], 'g' => $f['grupo'], 'd' => $f['documentos'],
            ], $catalogo),
            'planos' => MatrizPlanos::daCategoria($colunas, 'juridico'),
            'plano_gratuito' => isset($colunas['free']) ? self::planoCard($colunas['free']) : null,
            'categorias_planos' => $categorias,
            'investigacao_desde' => $investigativos ? min(array_column($investigativos, 'preco_mes')) : null,
        ];
    }

    /** Síntese de apresentação; preços, cotas e frases continuam na matriz comercial. */
    private static function planoCard(array $coluna): array
    {
        $rotulos = $coluna['is_free']
            ? ['Alertas por OAB']
            : (($coluna['categoria'] ?? 'juridico') === 'investigativo'
                ? ['Extras e relatórios', 'Ferramenta de investigação', 'Equipe']
                : ['Processos por OAB ilimitados', 'Partes · semanal', 'Extras e relatórios', 'Extraordinárias e excedentes']);
        $itens = collect(MatrizPlanos::itensCard($coluna))->keyBy(fn ($item) => $item[0]);
        $cota = MatrizPlanos::cotaCard($coluna);
        // Planos legados sem escada mantêm a cota que a home já publicava.
        if ($cota === null && ! $coluna['is_free'] && ($coluna['categoria'] ?? 'juridico') === 'juridico' && ($n = (int) ($coluna['plano']->capabilities['consultas_inclusas_mes'] ?? 0)) > 0) {
            $cota = ['numero' => (string) $n, 'por' => '/mês', 'rotulo' => 'consultas', 'nota' => 'Incluídas na mensalidade', 'data' => (string) $n];
        }

        return $coluna + [
            'cota_home' => $cota,
            'itens_home' => collect($rotulos)->filter(fn ($rotulo) => $itens->has($rotulo))->take(3)
                ->map(fn ($rotulo) => MatrizPlanos::fraseItem(...$itens[$rotulo]))->all(),
        ];
    }
}

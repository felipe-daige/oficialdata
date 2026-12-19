<?php

namespace App\Support\Ficha;

/**
 * Cards do início e de Relatórios na conta.
 *
 * Combina as opções de EscolhaFicha com o catálogo público ou da conta. Só a área da conta
 * consulta preços e inclui links que abrem o pedido na gaveta.
 * Relatório novo no catálogo aparece no fim mesmo sem linha aqui.
 */
final class VitrineRelatorios
{
    /** Quantos logos cabem no card; o resto vira "+N". */
    private const LOGOS = 7;

    /**
     * @return list<array{slug: string, nome: string, icone: string, situacao: string, frase: string, confere: list<array{0: string, 1: string}>, disponivel: bool, url: ?string, preco: ?string, valor: ?string, apoio: string, logos: list<array{nome: string, src: string}>, mais: int}>
     */
    public static function todos(bool $publico = false): array
    {
        $cards = EscolhaFicha::opcoes();
        $catalogo = array_column($publico ? ProdutosFicha::todos() : ProdutosFicha::catalogoArea(), null, 'slug');
        $ordem = array_merge(array_keys(array_intersect_key($cards, $catalogo)), array_keys(array_diff_key($catalogo, $cards)));

        return array_map(function (string $slug) use ($cards, $catalogo) {
            // A página pública dispensa a consulta de preços e usa links para os produtos.
            $p = $catalogo[$slug] + ['preco' => null, 'url' => null];
            $logos = OrgaosFicha::daFicha($slug);
            // "R$ 129 + emolumento": o valor em destaque e o apoio embaixo.
            preg_match('/^(R\$ [\d.,]+)\s*(.*)$/u', (string) $p['preco'], $preco);

            return ($cards[$slug] ?? ['situacao' => $p['curto'], 'frase' => $p['texto'] ?? $p['pergunta'], 'confere' => []]) + [
                'slug' => $slug, 'nome' => $p['nome'], 'icone' => $p['icone'], 'disponivel' => $p['disponivel'],
                'url' => $p['url'], 'preco' => $p['preco'], 'valor' => $preco[1] ?? $p['preco'], 'apoio' => $preco[2] ?? '',
                'logos' => array_slice($logos, 0, self::LOGOS), 'mais' => max(0, count($logos) - self::LOGOS),
            ];
        }, $ordem);
    }
}

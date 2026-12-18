<?php

namespace App\Support\Ficha;

/**
 * Os cards da tela Relatórios da conta (`/app/relatorios`, desenho aprovado pelo Felipe em 17/12/2026).
 *
 * Aqui mora só o que é do card: a ordem, a situação do cliente, a frase e os quatro itens conferidos. Nome,
 * preço, portão e endereço vêm de `ProdutosFicha::catalogoArea()`, e os logos, de `OrgaosFicha::daFicha()`.
 * Relatório novo no catálogo aparece no fim mesmo sem linha aqui.
 */
final class VitrineRelatorios
{
    /** Quantos logos cabem no card; o resto vira "+N". */
    private const LOGOS = 7;

    /** @return array<string, array{situacao: string, frase: string, confere: list<array{0: string, 1: string}>}> */
    private static function cards(): array
    {
        $inicio = EscolhaFicha::opcoes();
        $card = fn (string $slug, string $frase) => ['situacao' => $inicio[$slug]['rotulo'], 'frase' => $frase, 'confere' => $inicio[$slug]['confere']];

        return [
            'posso-comprar' => $card('posso-comprar', 'Diz se dá para fechar negócio e o que resolver antes de assinar.'),
            'pronto-para-anunciar' => $card('pronto-para-anunciar', 'Mostra o que pode travar a venda e entrega o texto do anúncio.'),
            'posso-alugar' => $card('posso-alugar', 'Confere inquilino e fiador e sugere a garantia do contrato.'),
            'vigia-ate-a-escritura' => ['situacao' => 'Já dei o sinal', 'frase' => 'Avisa se aparecer problema entre o sinal e a assinatura.',
                'confere' => [['balanca', 'Processos'], ['alerta', 'Protestos'], ['livro', 'Matrícula'], ['sino', 'Avisos']]],
            'kit-da-escritura' => ['situacao' => 'Vou para a escritura', 'frase' => 'As certidões que o tabelião pede, emitidas e reunidas num PDF.',
                'confere' => [['certificado', 'Inteiro teor'], ['balanca', 'Cíveis'], ['predio', 'Trabalhista'], ['recibo', 'IPTU']]],
            'imoveis-da-pessoa' => ['situacao' => 'Vou investigar uma pessoa', 'frase' => 'Onde o CPF ou CNPJ aparece em cartórios e cadastros de bens.',
                'confere' => [['casa', 'Cartórios'], ['mapa', 'Terras rurais'], ['predio', 'Da União'], ['dinheiro', 'A receber']]],
        ];
    }

    /**
     * @return list<array{slug: string, nome: string, icone: string, situacao: string, frase: string, confere: list<array{0: string, 1: string}>, disponivel: bool, url: ?string, preco: ?string, valor: ?string, apoio: string, logos: list<array{nome: string, src: string}>, mais: int}>
     */
    public static function todos(): array
    {
        $cards = self::cards();
        $catalogo = array_column(ProdutosFicha::catalogoArea(), null, 'slug');
        $ordem = array_merge(array_keys(array_intersect_key($cards, $catalogo)), array_keys(array_diff_key($catalogo, $cards)));

        return array_map(function (string $slug) use ($cards, $catalogo) {
            $p = $catalogo[$slug];
            $logos = OrgaosFicha::daFicha($slug);
            // "R$ 129 + emolumento": o valor em destaque e o apoio embaixo.
            preg_match('/^(R\$ [\d.,]+)\s*(.*)$/u', (string) $p['preco'], $preco);

            return ($cards[$slug] ?? ['situacao' => $p['curto'], 'frase' => $p['texto'], 'confere' => []]) + [
                'slug' => $slug, 'nome' => $p['nome'], 'icone' => $p['icone'], 'disponivel' => $p['disponivel'],
                'url' => $p['url'], 'preco' => $p['preco'], 'valor' => $preco[1] ?? $p['preco'], 'apoio' => $preco[2] ?? '',
                'logos' => array_slice($logos, 0, self::LOGOS), 'mais' => max(0, count($logos) - self::LOGOS),
            ];
        }, $ordem);
    }
}

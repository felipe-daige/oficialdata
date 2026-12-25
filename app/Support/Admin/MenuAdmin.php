<?php

namespace App\Support\Admin;

/**
 * As sete abas do admin novo, sem sub-itens (docs/produtos/admin/README.md).
 *
 * Fila nova vira linha em Hoje, nunca aba nova. Aba que ainda não foi refeita aponta para a tela
 * antiga equivalente; trocar a rota aqui troca o rail, a faixa do celular e a busca do cabeçalho
 * (que posta na aba Clientes) de uma vez.
 */
final class MenuAdmin
{
    /** @var list<array{0: string, 1: string, 2: string, 3: string}> chave, rótulo, ícone, rota */
    private const ABAS = [
        ['hoje', 'Hoje', 'relogio', 'app.admin.index'],
        ['clientes', 'Clientes', 'equipe', 'app.admin.usuarios.index'],
        ['consultas', 'Consultas', 'lista', 'app.admin.consultas'],
        ['dinheiro', 'Dinheiro', 'carteira', 'app.admin.analytics'],
        ['fontes', 'Fontes', 'tela', 'app.admin.fontes.index'],
        ['ofertas', 'Ofertas', 'estrela', 'app.admin.planos.index'],
        ['sistema', 'Sistema', 'escudo', 'app.admin.sistema'],
    ];

    /**
     * @return list<array{chave: string, rotulo: string, icone: string, href: string, atual: bool, contagem: int}>
     */
    public static function itens(string $atual): array
    {
        return array_map(fn (array $aba) => [
            'chave' => $aba[0],
            'rotulo' => $aba[1],
            'icone' => $aba[2],
            'href' => route($aba[3]),
            'atual' => $aba[0] === $atual,
            'contagem' => 0,
        ], self::ABAS);
    }
}

<?php

namespace App\Support\Admin;

use App\Services\Admin\FilaHoje;

/**
 * As sete abas do admin novo, sem sub-itens (docs/produtos/admin/README.md).
 *
 * Fila nova vira linha em Hoje, nunca aba nova. Desde a Entrega 3 as sete apontam para telas do
 * admin novo; trocar a rota aqui troca o rail, a faixa do celular e a busca do cabeçalho (que leva
 * à aba Clientes) de uma vez.
 */
final class MenuAdmin
{
    /** @var list<array{0: string, 1: string, 2: string, 3: string}> chave, rótulo, ícone, rota */
    private const ABAS = [
        ['hoje', 'Hoje', 'relogio', 'app.admin.index'],
        ['clientes', 'Clientes', 'equipe', 'app.admin.clientes'],
        ['consultas', 'Consultas', 'lista', 'app.admin.consultas'],
        ['dinheiro', 'Dinheiro', 'carteira', 'app.admin.dinheiro'],
        ['fontes', 'Fontes', 'tela', 'app.admin.fontes'],
        ['ofertas', 'Ofertas', 'estrela', 'app.admin.ofertas'],
        ['sistema', 'Sistema', 'escudo', 'app.admin.sistema'],
    ];

    /** @return array<string, string> */
    public static function destinos(): array
    {
        return array_column(array_map(fn (array $aba) => [route($aba[3]), $aba[1]], self::ABAS), 1, 0);
    }

    /** Endereço de uma aba, para link de tela que leva a ela (ex.: "Ver todos" de Hoje para Clientes). */
    public static function href(string $chave): string
    {
        foreach (self::ABAS as $aba) {
            if ($aba[0] === $chave) {
                return route($aba[3]);
            }
        }

        throw new \InvalidArgumentException("Aba do admin desconhecida: {$chave}");
    }

    /**
     * @return list<array{chave: string, rotulo: string, icone: string, href: string, atual: bool, contagem: int}>
     */
    public static function itens(string $atual): array
    {
        // Só Hoje leva número: quantas filas pedem ação, a mesma conta das linhas da tela.
        $hoje = count(app(FilaHoje::class)->linhas());

        return array_map(fn (array $aba) => [
            'chave' => $aba[0],
            'rotulo' => $aba[1],
            'icone' => $aba[2],
            'href' => route($aba[3]),
            'atual' => $aba[0] === $atual,
            'contagem' => $aba[0] === 'hoje' ? $hoje : 0,
        ], self::ABAS);
    }
}

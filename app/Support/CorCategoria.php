<?php

namespace App\Support;

/**
 * Cor da categoria do catálogo — a mesma em todas as vitrines.
 *
 * Vivia inline em `_catalogo-fontes.blade.php`. Saiu de lá quando a placa de sigla
 * (`<x-marca-fonte>`) passou a aparecer também na vitrine pública e na página da fonte: a mesma
 * consulta pintada de duas cores em duas telas lê como duas coisas diferentes.
 *
 * Paleta sóbria do design system; hex literal porque Tailwind v4 compila cor em oklch e nem todo
 * browser renderiza. Categoria nova cai no cinza-ardósia — nunca em cor aleatória.
 */
class CorCategoria
{
    public const PADRAO = '#475569';

    private const MAPA = [
        'pessoa_fisica' => '#6b7280',
        'judicial' => '#7c3aed',
        'integridade' => '#9f1239',
        'ambiental' => '#047857',
        'patrimonio' => '#0369a1',
        // Dois grupos de imóvel desde 2026-08-26: registro (urbano e rural) e rural puro. Cores
        // vizinhas de propósito — são temas irmãos —, distintas o bastante para a tarja não
        // parecer a mesma categoria repetida.
        'imoveis_registro' => '#0f766e',
        'imoveis_rural' => '#4d7c0f',
        'processual' => '#4338ca',
        'passivo' => '#b45309',
        // Bureau de crédito (2026-10-07): vermelho-escuro, distinto do passivo. #b91c1c e não #9a3412:
        // o tema escuro clareia #b91c1c sozinho (dark-theme.css → #fca5a5); o #9a3412 ficava
        // vermelho-escuro sobre fundo escuro, ilegível.
        'credito' => '#b91c1c',
        'fiscal' => '#1e4679',
        'societaria_licencas' => '#475569',
    ];

    public static function de(?string $chaveGrupo): string
    {
        return self::MAPA[$chaveGrupo] ?? self::PADRAO;
    }
}

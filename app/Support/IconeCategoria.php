<?php

namespace App\Support;

/**
 * Ícone de cada categoria do catálogo (`advocacia.grupos`), como o atributo `d` de um `<path>` em
 * viewBox 24. Mapa único para a tela de consultas e a documentação da API (23/11/2026): as duas
 * desenham os mesmos chips de categoria, e duas cópias do mapa divergiriam como já aconteceu com
 * a paleta (ver `CorCategoria`).
 *
 * `currentColor` faz o mesmo desenho acompanhar o estado do botão: cinza em repouso e branco
 * quando o filtro fica ativo. Categoria nova cai na etiqueta genérica em vez de nascer sem ícone.
 *
 * 🔴 Desenhados para 14px, que é o tamanho em que eles REALMENTE aparecem — não para os 24 da
 * viewBox. A regra que sobrou de medir a fileira: nenhum vão interno abaixo de ~5 unidades
 * (com traço 1.8, sobra menos de 1,9px de miolo e o desenho vira mancha). Foi o que matou a
 * leva anterior — janelinhas `h.01` em prédio e casa, três pautas dentro do marcador fiscal,
 * documento + lupa espremidos na mesma caixa.
 *
 * A outra regra é a SILHUETA: são 12 chips numa fileira só, e quem varre a linha lê contorno,
 * não detalhe. Por isso registro de imóveis (casa) e imóvel rural (gleba no mapa) deixaram de
 * ser duas casinhas quase iguais, e pesquisa processual virou pasta em vez de documento com
 * lupa — a lupa já é o ícone do campo de busca logo acima, e repeti-la aqui fazia o chip
 * parecer um segundo botão de busca.
 */
class IconeCategoria
{
    private const ICONES = [
        '' => 'M3.5 4.5h7v7h-7v-7Zm10 0h7v7h-7v-7Zm-10 10h7v7h-7v-7Zm10 0h7v7h-7v-7Z',
        // Cabeça menor e ombro mais baixo que o desenho anterior: encostados, os dois viravam uma
        // pastilha só no tamanho real.
        'pessoa_fisica' => 'M12 11a3.6 3.6 0 1 0 0-7.2 3.6 3.6 0 0 0 0 7.2ZM5 21a7 7 0 0 1 14 0',
        'judicial' => 'M12 4v16M6 7h12M6 7 3 13h6L6 7Zm12 0-3 6h6l-3-6ZM8.5 20h7',
        'integridade' => 'M12 3.2 19 6v5.3c0 4.3-2.8 7.8-7 9.5-4.2-1.7-7-5.2-7-9.5V6l7-2.8Zm-3.2 8.6 2.2 2.2 4.2-4.2',
        // A nervura agora nasce DENTRO da folha; antes começava em (5,19), fora do contorno, e
        // aparecia como um risco solto na diagonal.
        'ambiental' => 'M20 4c-8 0-15 3-15 9.5A5.5 5.5 0 0 0 10.5 19C17 19 20 12 20 4Zm-12 13c2.5-4.5 6-7.5 10-9',
        'patrimonio' => 'M3.5 8.5h17V20h-17V8.5Zm5 0V6.5a2 2 0 0 1 2-2h3a2 2 0 0 1 2 2v2',
        'imoveis_registro' => 'M3.5 10.5 12 3.5l8.5 7V20.5h-17V10.5Zm6 10V15h5v5.5',
        // Gleba de mapa, não casa: é o que separa este chip do de registro na varredura da fileira.
        'imoveis_rural' => 'M9 4 3 6.5v13.5L9 17.5l6 2.5 6-2.5V4l-6 2.5L9 4Zm0 0v13.5m6-11V20',
        'processual' => 'M3.5 6.5h5.5l2 2.5h9.5v11h-17V6.5Z',
        'passivo' => 'M12 3.5 2.5 20.5h19L12 3.5Zm0 6.5v4.5m0 3.5h.01',
        // Cartão de crédito: o grupo do bureau (2026-10-07).
        'credito' => 'M3 6.5h18v11H3v-11Zm0 3.5h18M6.5 14.5h4',
        'fiscal' => 'M14.5 2.5H7A1.5 1.5 0 0 0 5.5 4v16A1.5 1.5 0 0 0 7 21.5h10a1.5 1.5 0 0 0 1.5-1.5V6.5l-4-4Zm0 0V6.5h4M8.5 14l2.5 2.5 4.5-4.5',
        'societaria_licencas' => 'M3.5 21V4h10v17M13.5 10h7v11M2.5 21h19M6.5 8.5h3.5M6.5 13h3.5M16.5 14.5h2',
    ];

    // Etiqueta com furo — nenhuma das 12 categorias usa esta forma, então categoria nova aparece
    // como "ainda sem ícone" em vez de se disfarçar de uma das existentes.
    private const GENERICO = 'M20.5 12.5 12.5 20.5a2 2 0 0 1-2.8 0l-6.2-6.2a2 2 0 0 1-.6-1.4V4.5a1 1 0 0 1 1-1h8.4a2 2 0 0 1 1.4.6l6.8 6.8a2 2 0 0 1 0 2.6ZM7.5 8h.01';

    public static function de(?string $chaveGrupo): string
    {
        return self::ICONES[(string) $chaveGrupo] ?? self::GENERICO;
    }
}

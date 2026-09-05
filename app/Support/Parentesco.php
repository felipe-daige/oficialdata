<?php

namespace App\Support;

use App\Services\Rfb\NomeCanonico;

/**
 * Grau de parentesco em português de gente — a forma ÚNICA de escrevê-lo em todo o produto.
 *
 * ## Por que isto existe
 *
 * O mesmo grau chega escrito de jeitos diferentes conforme a origem: a ficha investigativa manda
 * `MAE` e `IRMA(O)` (caixa alta, sem acento), o inventário (`obito_parentescos`) manda `Irmão(A)`,
 * e o caminho da filiação escreve `Mãe` na mão dentro do `GrafoService`. Resultado até 2026-08-29:
 * o MESMO parentesco aparecia como `MAE` no card do canvas e como `Mãe` no relatório da consulta,
 * e `IRMA(O)` convivia com `Irmão(A)` na mesma tela. O mapa vivia privado no
 * `ResultadoDetalhePresenter`, então só o relatório era bonito.
 *
 * Toda superfície que exibe parentesco passa por aqui: card e aresta do canvas, drawer do nó,
 * relatório de consulta e ficha investigativa.
 *
 * ## A regra do desconhecido
 *
 * Grau fora do mapa passa **INTACTO**. Chutar acento em palavra desconhecida erra mais do que não
 * mexer, e recasear às cegas é a mesma aposta com outro nome. O caminho para deixar um grau bonito
 * é acrescentá-lo ao mapa — quem o vê cru na tela sabe exatamente o que a origem mandou.
 *
 * A forma canônica é feminina-primeiro (`Filha(o)`, `Irmã(o)`), como o produto já publicava.
 */
final class Parentesco
{
    /**
     * Chave = grau em forma canônica (`NomeCanonico`: maiúscula, sem acento, sem espaço dobrado),
     * com os parênteses de gênero removidos. É por isso que `IRMA(O)`, `IRMAO(A)`, `Irmão(A)` e
     * `irma` caem todos na MESMA linha: depois de normalizados os quatro viram `IRMA`.
     *
     * @var array<string, string>
     */
    private const MAPA = [
        'MAE' => 'Mãe',
        'PAI' => 'Pai',
        'FILHA' => 'Filha(o)',
        'FILHO' => 'Filha(o)',
        'IRMA' => 'Irmã(o)',
        'IRMAO' => 'Irmã(o)',
        // A origem não diz o gênero do avô: `AVO` sem acento serve para os dois, e escolher um
        // seria afirmar o que ninguém informou.
        'AVO' => 'Avó/Avô',
        'BISAVO' => 'Bisavó/Bisavô',
        'NETA' => 'Neta(o)',
        'NETO' => 'Neta(o)',
        'BISNETA' => 'Bisneta(o)',
        'BISNETO' => 'Bisneta(o)',
        'CONJUGE' => 'Cônjuge',
        'ESPOSA' => 'Cônjuge',
        'ESPOSO' => 'Cônjuge',
        'COMPANHEIRA' => 'Companheira(o)',
        'COMPANHEIRO' => 'Companheira(o)',
        'TIA' => 'Tia(o)',
        'TIO' => 'Tia(o)',
        'PRIMA' => 'Prima(o)',
        'PRIMO' => 'Prima(o)',
        'SOBRINHA' => 'Sobrinha(o)',
        'SOBRINHO' => 'Sobrinha(o)',
        'CUNHADA' => 'Cunhada(o)',
        'CUNHADO' => 'Cunhada(o)',
        'SOGRA' => 'Sogra',
        'SOGRO' => 'Sogro',
        'GENRO' => 'Genro',
        'NORA' => 'Nora',
        'ENTEADA' => 'Enteada(o)',
        'ENTEADO' => 'Enteada(o)',
        'MADRASTA' => 'Madrasta',
        'PADRASTO' => 'Padrasto',
        'PADRASTRO' => 'Padrasto',
    ];

    /** Grau pronto para a tela. `null` quando a origem não mandou nada. */
    public static function rotulo(?string $bruto): ?string
    {
        $bruto = trim((string) $bruto);

        if ($bruto === '') {
            return null;
        }

        return self::MAPA[self::chave($bruto)] ?? $bruto;
    }

    /**
     * Forma comparável de um grau: é o que permite descobrir que `MAE` e `Mãe` são a mesma coisa
     * sem repetir a lista de acentos em cada chamador.
     */
    public static function chave(string $bruto): string
    {
        // Os parênteses de gênero (`FILHA(O)`, `Irmão(A)`) são ruído da origem, não informação: o
        // rótulo canônico já traz os dois gêneros. Retirá-los é o que faz `IRMA(O)` e `IRMAO(A)`
        // convergirem para a mesma chave.
        $limpo = (string) preg_replace('/\([^)]*\)/', '', $bruto);

        return NomeCanonico::normalizar($limpo);
    }
}

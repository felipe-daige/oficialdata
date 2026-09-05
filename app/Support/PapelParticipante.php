<?php

namespace App\Support;

/**
 * Fonte única do papel de um participante na carteira.
 *
 * O papel é DECLARADO na criação, nunca derivado na leitura: derivar custaria `EXISTS` em três
 * tabelas por linha em toda listagem, e o volume que a advocacia projeta (escritório com dezenas
 * de milhares de partes) transformaria isso em custo permanente para resolver um drift raro.
 * Declarado é O(1) na leitura; o drift vira visível pelo comando `participantes:auditar-papel`,
 * que é o único problema real do declarado.
 *
 * **Papel não é gate** (regra dura nº 4 de docs/plataforma/identidade/README.md): não bloqueia rota, não muda
 * preço, não esconde nada. Papel errado é incômodo de organização, nunca porta fechada.
 */
final class PapelParticipante
{
    /** Fornecedor ou cliente — aparece nas notas fiscais do usuário. */
    public const CONTRAPARTE_COMERCIAL = 'contraparte_comercial';

    /** Figura em processo judicial acompanhado pelo usuário. */
    public const PARTE_PROCESSUAL = 'parte_processual';

    /** Consultado por diligência: sem nota e sem processo. */
    public const INVESTIGADO = 'investigado';

    /**
     * Papel de quem nasce sem declaração.
     *
     * NÃO é o valor mais provável — `contraparte_comercial` seria, porque quase todo participante
     * tem nota. É justamente por isso que ele não serve: um escritor novo que esquecesse de
     * declarar herdaria o rótulo certo por acidente e a omissão nunca apareceria. `investigado`
     * num participante com 1.078 notas salta na auditoria.
     */
    public const PADRAO = self::INVESTIGADO;

    /**
     * @return array<int, string>
     */
    public static function valores(): array
    {
        return [self::CONTRAPARTE_COMERCIAL, self::PARTE_PROCESSUAL, self::INVESTIGADO];
    }

    public static function tituloCampo(): string
    {
        return 'Que tipo de parte é esta';
    }

    /**
     * @return array<int, array{valor: string, titulo: string, hex: string}>
     */
    public static function opcoes(): array
    {
        return [
            [
                'valor' => self::CONTRAPARTE_COMERCIAL,
                'titulo' => 'Contraparte comercial',
                'hex' => '#0f766e',
            ],
            [
                'valor' => self::PARTE_PROCESSUAL,
                'titulo' => 'Parte processual',
                'hex' => '#b45309',
            ],
            [
                'valor' => self::INVESTIGADO,
                'titulo' => 'Investigado',
                'hex' => '#6b7280',
            ],
        ];
    }

    public static function rotulo(?string $papel): string
    {
        foreach (self::opcoes() as $opcao) {
            if ($opcao['valor'] === $papel) {
                return $opcao['titulo'];
            }
        }

        return '—';
    }

    public static function hex(?string $papel): string
    {
        foreach (self::opcoes() as $opcao) {
            if ($opcao['valor'] === $papel) {
                return $opcao['hex'];
            }
        }

        return '#9ca3af';
    }

    public static function regraValidacao(): string
    {
        return 'in:'.implode(',', self::valores());
    }

    /**
     * Papel derivado do movimento observado. Fonte única da PRECEDÊNCIA — o backfill e a auditoria
     * chamam esta mesma função, então não podem discordar.
     *
     * Ordem: parte_processual > contraparte_comercial > investigado (Felipe, 2026-08-06).
     * Litígio vence porque o balde processual é pequeno e se lê inteiro, enquanto o comercial tem
     * centenas de linhas que ninguém varre; e porque a nota chega por importação enquanto o
     * vínculo com o processo é ato deliberado de alguém.
     */
    public static function derivar(bool $temProcesso, bool $temNota): string
    {
        return match (true) {
            $temProcesso => self::PARTE_PROCESSUAL,
            $temNota => self::CONTRAPARTE_COMERCIAL,
            default => self::INVESTIGADO,
        };
    }
}

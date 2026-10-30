<?php

namespace App\Support\Consultas;

/**
 * Lê o CNM (Código Nacional de Matrícula) `CCCCCC.L.NNNNNNN-DD`: CNS do cartório, tipo do livro,
 * matrícula local e dois dígitos verificadores. Só extrai o CNS e a matrícula curta — NÃO valida
 * o DV nem afirma que o código é autêntico; a regra de uso está em
 * `docs/produtos/busca-matricula-localizacao.md`.
 */
final class Cnm
{
    /** Devolve `['cns' => 6 dígitos, 'matricula' => sem zeros à esquerda]`, ou null se não for CNM. */
    public static function de(string $valor): ?array
    {
        $digitos = preg_replace('/\D/', '', $valor) ?? '';

        if (strlen($digitos) !== 16) {
            return null;
        }

        // Campo local de 7 dígitos; o zero à esquerda é preenchimento, não parte do número.
        $matricula = ltrim(substr($digitos, 7, 7), '0');

        return [
            'cns' => substr($digitos, 0, 6),
            'matricula' => $matricula === '' ? '0' : $matricula,
        ];
    }
}

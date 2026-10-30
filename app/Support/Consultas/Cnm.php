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
    /**
     * Devolve `['cns' => 6 dígitos, 'matricula' => sem zeros à esquerda]`, ou null se não for CNM.
     *
     * @return array{cns: string, matricula: string}|null
     */
    public static function de(string $valor): ?array
    {
        // Um número embrulhado em palavras não é endereçamento: só dígitos, pontos, hífens e espaços.
        $limpo = trim($valor);
        if (preg_match('/^[\d.\s-]+$/', $limpo) !== 1) {
            return null;
        }

        $digitos = preg_replace('/\D/', '', $limpo) ?? '';

        if (strlen($digitos) !== 16) {
            return null;
        }

        // Campo local de 7 dígitos; o zero à esquerda é preenchimento, não parte do número.
        // Campo todo zerado não é matrícula existente: não há o que endereçar.
        $campo = substr($digitos, 7, 7);
        $matricula = ltrim($campo, '0');
        if ($matricula === '') {
            return null;
        }

        $cns = substr($digitos, 0, 6);

        // 🔴 CNS `000000` não existe em serventia nenhuma — e é exatamente a forma que um NÚMERO DE
        // MATRÍCULA preenchido com zeros à esquerda produz: `21916` em 16 casas é
        // `0000000000021916`, que lido como CNM viraria "serventia 000000, matrícula 219". O
        // contrato publicado do `imovel_matricula` aceita zeros à esquerda, então esse payload é
        // legítimo; tratá-lo como CNM reescreveria a matrícula do cliente e pagaria o emolumento
        // por OUTRO documento, na serventia certa, sem nada a jusante perceber. Pelo mesmo motivo
        // do campo local zerado: zero não é identificador, é preenchimento.
        if (ltrim($cns, '0') === '') {
            return null;
        }

        return [
            'cns' => $cns,
            'matricula' => $matricula,
        ];
    }
}

<?php

namespace App\Support\Consultas;

/**
 * Matrícula do imóvel igual ao CPF/CNPJ consultado: erro de preenchimento, nunca um imóvel.
 *
 * Caso real (lote #1151, 20/11/2026): o integrador mandou o CPF do consulente também em
 * `imovel_matricula`. O pedido foi aceito, debitado, levado até a tela de confirmação do ONR — que
 * mostrou outro imóvel e o robô recusou (`imóvel divergente`) — e só então estornado, com uma
 * mensagem que não dizia o que corrigir.
 *
 * Compara só os dígitos e sem zeros à esquerda, como o próprio robô compara a matrícula na
 * confirmação: `027.338.910-65`, `02733891065` e `2733891065` são o mesmo número.
 *
 * As duas fontes do RI Digital (visualização e inteiro teor) chamam isto em `recusaDefinitiva()`,
 * então a recusa vale na tela e na API, antes da cotação e sem cobrar.
 */
final class MatriculaIgualDocumento
{
    public const MOTIVO = 'O número da matrícula informado é igual ao CPF/CNPJ consultado (campo imovel_matricula '
        .'na API). Informe o número da matrícula do imóvel, que aparece na certidão ou no registro. '
        .'Nenhum pedido foi feito e nada foi cobrado.';

    /** @param  array<string, mixed>  $alvo */
    public static function motivo(array $alvo): ?string
    {
        $matricula = self::digitos($alvo['imovel_matricula'] ?? null);
        $documento = self::digitos($alvo['documento'] ?? null);

        return $matricula !== '' && $matricula === $documento ? self::MOTIVO : null;
    }

    private static function digitos(mixed $valor): string
    {
        return is_scalar($valor) ? ltrim((string) preg_replace('/\D/', '', (string) $valor), '0') : '';
    }
}

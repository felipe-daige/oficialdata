<?php

namespace App\Services\Asaas;

/**
 * De quem é a cobrança, a assinatura ou o cliente no Asaas.
 *
 * 🔴 A OficialData e a Ficha do Imóvel usam a MESMA conta do Asaas com bancos separados
 * (`config('app.papel')`). Cada webhook recebe as cobranças das duas, e os ids repetem: sem isto, o
 * `deposito:5` da Ficha creditaria o pagamento 5 da OficialData. Todo `externalReference` passa por
 * {@see com()} e toda leitura por {@see minha()}.
 */
final class PrefixoReferencia
{
    public const FICHA = 'ficha:';

    /**
     * Cliente criado só para ser TOMADOR de nota fiscal (`nfse:tomador:{doc}`). Fica fora da busca por
     * documento do checkout: senão o próximo depósito de quem tem aquele CNPJ cairia nele.
     */
    public const NFSE = 'nfse:';

    public static function com(string $referencia): string
    {
        return self::atual().$referencia;
    }

    /** A referência sem o prefixo, ou null se ela é do outro lado. */
    public static function minha(?string $referencia): ?string
    {
        if ($referencia === null) {
            return null;
        }
        $prefixo = self::atual();

        return match (true) {
            $prefixo !== '' => str_starts_with($referencia, $prefixo) ? substr($referencia, strlen($prefixo)) : null,
            default => str_starts_with($referencia, self::FICHA) ? null : $referencia,
        };
    }

    private static function atual(): string
    {
        return config('app.papel') === 'ficha' ? self::FICHA : '';
    }
}

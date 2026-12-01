<?php

namespace App\Support\Reports;

use App\Models\RelatorioPedido;
use App\Support\Ficha\MarcaFicha;
use App\Support\Marca;
use App\Support\PdfReport;

/**
 * Com que marca o PDF de um relatório sai. O padrão é a OficialData; o pedido aberto pela Ficha do
 * Imóvel carrega `composicao.marca = ficha` (`PedidoFichaService`).
 *
 * A marca vem do PEDIDO, não do host nem da config: quem monta o PDF é o worker, que não tem
 * requisição da Ficha e pode não ter `FICHA_URL`.
 */
final class MarcaPdf
{
    public const FICHA = 'ficha';

    private function __construct(
        public readonly string $nome,
        public readonly string $simbolo,
        public readonly string $caixa,
        public readonly bool $ficha,
    ) {}

    public static function de(RelatorioPedido $pedido): self
    {
        return data_get($pedido->composicao, 'marca') === self::FICHA ? self::ficha() : self::oficialData();
    }

    public static function oficialData(): self
    {
        return new self(Marca::nome(), PdfReport::simboloDataUri(), '#061122', false);
    }

    public static function ficha(): self
    {
        return new self(MarcaFicha::NOME, PdfReport::simboloFichaDataUri(), '#1F7A5A', true);
    }
}

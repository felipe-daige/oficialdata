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
        /** Data URI. OficialData: símbolo branco que vai dentro da caixa. Ficha: o logo inteiro, sem caixa. */
        public readonly string $simbolo,
        public readonly string $caixa,
        public readonly bool $ficha,
        /** Número do pedido que o comprador da Ficha vê; null = o do próprio relatório. */
        public readonly ?int $pedido = null,
        /** Marca da imobiliária do plano (`MarcaCliente::paraPdf`): logo no topo e contato no fim. Só na Ficha. */
        public readonly ?array $cliente = null,
    ) {}

    public static function de(RelatorioPedido $pedido): self
    {
        return data_get($pedido->composicao, 'marca') === self::FICHA
            ? self::ficha((int) data_get($pedido->composicao, 'ficha_pedido') ?: null, MarcaCliente::paraPdf(data_get($pedido->composicao, 'marca_cliente')))
            : self::oficialData();
    }

    public static function oficialData(): self
    {
        return new self(Marca::nome(), PdfReport::simboloDataUri(), '#061122', false);
    }

    public static function ficha(?int $pedido = null, ?array $cliente = null): self
    {
        return new self(MarcaFicha::NOME, PdfReport::logoFichaDataUri(), '#10422E', true, $pedido, $cliente);
    }
}

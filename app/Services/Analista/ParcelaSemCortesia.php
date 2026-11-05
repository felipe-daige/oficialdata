<?php

namespace App\Services\Analista;

use App\Services\Consultas\Contracts\FontePrecoDinamico;
use App\Services\Consultas\FonteRegistry;

/**
 * Quanto de um débito agregado NÃO pode ser pago com crédito de campanha (cortesia).
 *
 * 🔴 Emolumento é dinheiro nosso que sai para um terceiro (cartório) e não volta; pagá-lo com
 * cortesia seria entregar a taxa de um estranho a outro estranho. Quem é fonte de repasse se
 * descobre pela interface `FontePrecoDinamico` — nunca por lista escrita à mão, para que fonte de
 * repasse nova já nasça coberta. É a mesma regra que `AcordoComercial::regra()` aplica à cortesia
 * comercial.
 */
final class ParcelaSemCortesia
{
    /**
     * @param  list<string>  $fontesAplicaveis  chaves das fontes que o lote executa
     * @param  array<string, float|int|string>  $custosPorFonte  chave => quanto o lote paga por ela (soma dos alvos)
     */
    public static function de(array $fontesAplicaveis, array $custosPorFonte): float
    {
        $registry = app(FonteRegistry::class);
        $soma = 0.0;

        foreach (array_unique($fontesAplicaveis) as $chave) {
            if ($registry->get((string) $chave) instanceof FontePrecoDinamico) {
                $soma += (float) ($custosPorFonte[$chave] ?? 0.0);
            }
        }

        return round($soma, 2);
    }
}

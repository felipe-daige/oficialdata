<?php

namespace App\Support\Reports;

/** Formatação de exibição; nunca altera o valor usado nos cálculos do relatório. */
final class ValorMonetarioPdf
{
    public static function formatar(mixed $valor, bool $compacto = false): string
    {
        if ($valor === null || $valor === '') {
            return 'Não informada';
        }

        $texto = trim((string) $valor);
        $numero = preg_replace('/^R\$\s*/u', '', $texto);
        if (preg_match('/^\d{1,3}(?:\.\d{3})+(?:,\d{1,2})?$|^\d+,\d{1,2}$/', $numero)) {
            $numero = str_replace(',', '.', str_replace('.', '', $numero));
        } elseif (! preg_match('/^\d+(?:\.\d{1,2})?$/', $numero)) {
            return $texto; // Faixas e qualificadores da origem não viram um valor exato.
        }

        $centavos = (int) round((float) $numero * 100);
        if ($compacto && $centavos >= 100000 && $centavos < 100000000 && $centavos % 100000 === 0) {
            return 'R$ '.($centavos / 100000).' mil';
        }

        return 'R$ '.number_format($centavos / 100, 2, ',', '.');
    }
}

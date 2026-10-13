<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Telefone brasileiro com DDD: 10 dígitos (fixo) ou 11 (celular, nono dígito = 9).
 * Valida só quando PRESENTE — a obrigatoriedade fica com `required` no chamador.
 *
 * A máscara do formulário já entrega no formato certo; esta regra existe porque máscara
 * é conveniência de teclado, não validação: colar, autofill e POST direto passam por fora.
 */
class TelefoneBr implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (blank($value)) {
            return;
        }

        if (! is_string($value) || preg_match('/[^0-9\s()+.\-]/', $value)) {
            $fail('Informe um telefone com DDD, usando apenas números e a pontuação da máscara.');

            return;
        }

        $digitos = preg_replace('/\D/', '', (string) $value);
        if (in_array(strlen($digitos), [12, 13], true) && str_starts_with($digitos, '55')) {
            $digitos = substr($digitos, 2);
        }

        $tamanho = strlen($digitos);

        if ($tamanho !== 10 && $tamanho !== 11) {
            $fail('Informe um telefone com DDD, no formato (11) 91234-5678.');

            return;
        }

        $ddds = [11, 12, 13, 14, 15, 16, 17, 18, 19, 21, 22, 24, 27, 28, 31, 32, 33, 34, 35, 37, 38, 41, 42, 43, 44, 45, 46, 47, 48, 49, 51, 53, 54, 55, 61, 62, 63, 64, 65, 66, 67, 68, 69, 71, 73, 74, 75, 77, 79, 81, 82, 83, 84, 85, 86, 87, 88, 89, 91, 92, 93, 94, 95, 96, 97, 98, 99];
        if (! in_array((int) substr($digitos, 0, 2), $ddds, true)) {
            $fail('O DDD informado não existe.');

            return;
        }

        if ($tamanho === 10 && ! in_array($digitos[2], ['2', '3', '4', '5'], true)) {
            $fail('Informe o celular com 9 dígitos após o DDD, ou um telefone fixo válido.');

            return;
        }

        if ($tamanho === 11 && $digitos[2] !== '9') {
            $fail('Celular com 11 dígitos precisa começar com 9 após o DDD.');
        }
    }
}

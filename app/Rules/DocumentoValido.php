<?php

namespace App\Rules;

use App\Support\Documento;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Valida o CPF **ou** CNPJ quando PRESENTE (a obrigatoriedade fica com required/required_if no
 * chamador, igual à irmã `CpfValido`).
 *
 * Fonte única do "documento inválido" do cadastro. Até 2026-09-08 o signup só media
 * `strlen ∈ {11,14}` — e a checagem estava DUPLICADA no `signup()` e no
 * `validarEtapaSignup()`. Passou o cliente #497 (`27845163000104`, DV que não fecha).
 * O DV é a única parte da validação que não depende de origem externa nenhuma, então é a
 * única que pode barrar: ver `Documento::valido()` para o custo de deixar passar.
 */
class DocumentoValido implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (filled($value) && ! Documento::valido((string) $value)) {
            $fail('Informe um CPF ou CNPJ válido.');
        }
    }
}

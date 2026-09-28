<?php

namespace App\Support\Cadastro;

/**
 * CNAE principal → persona SUGERIDA no cadastro. É só a pré-marcação do chip: quem decide é o
 * clique da pessoa (advogado em empresa comum teria o CNAE "errado"). Prefixos em
 * `config('cadastro.persona_por_cnae')`, do mais específico para o mais genérico.
 */
final class PersonaPorCnae
{
    public static function sugerir(int|string|null $cnae): ?string
    {
        $digitos = preg_replace('/\D/', '', (string) $cnae);
        if ($digitos === '') {
            return null;
        }

        foreach (config('cadastro.persona_por_cnae', []) as $prefixo => $persona) {
            if (str_starts_with($digitos, (string) $prefixo)) {
                return $persona;
            }
        }

        return null;
    }
}

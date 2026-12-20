<?php

namespace App\Support\Consultas;

use Illuminate\Validation\ValidationException;

/**
 * Chaves antigas ainda podem chegar por seleções persistidas ou URLs anteriores à retirada.
 * A leitura dos lotes e comprovantes originais permanece independente desta política de venda.
 */
final class FontesRetiradas
{
    public const CHAVES = ['protestos_resumo', 'protestos-resumo'];

    public static function contem(string $chave): bool
    {
        return in_array($chave, self::CHAVES, true);
    }

    /**
     * @param  list<string>  $chaves
     * @return list<string>
     */
    public static function filtrar(array $chaves): array
    {
        return array_values(array_diff($chaves, self::CHAVES));
    }

    /** Um pedido explícito com fonte retirada não pode receber o preço padrão de outra consulta. */
    public static function validar(array $chaves): void
    {
        if (array_intersect($chaves, self::CHAVES) !== []) {
            throw ValidationException::withMessages(['fontes' => 'Uma das consultas foi retirada do catálogo. Revise sua seleção.']);
        }
    }
}

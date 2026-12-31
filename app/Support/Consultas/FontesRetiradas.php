<?php

namespace App\Support\Consultas;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Chaves antigas ainda podem chegar por seleções persistidas ou URLs anteriores à retirada.
 * A leitura dos lotes e comprovantes originais permanece independente desta política de venda.
 */
final class FontesRetiradas
{
    private const RESUMO = ['protestos_resumo', 'protestos-resumo'];

    private const CENPROT_SP = ['cenprot_sp_protestos', 'cenprot-sp-protestos', 'cenprot-sp/protestos'];

    public const CHAVES = [...self::RESUMO, ...self::CENPROT_SP];

    public static function nomeHistorico(string $chave): ?string
    {
        return match (true) {
            in_array($chave, self::RESUMO, true) => 'Protestos Nacionais: resumo, sem datas',
            in_array($chave, self::CENPROT_SP, true) => 'Protestos em Cartório de São Paulo (CENPROT-SP)',
            default => null,
        };
    }

    /** A vitrine já não envia as chaves antigas na busca textual do histórico. */
    public static function buscarNoHistorico(string $busca): array
    {
        $palavras = preg_split('/[^a-z0-9]+/', strtolower(Str::ascii($busca)), -1, PREG_SPLIT_NO_EMPTY);
        if (! $palavras) {
            return [];
        }

        return array_values(array_filter(self::CHAVES, static fn (string $chave) => Str::containsAll(
            strtolower(Str::ascii(self::nomeHistorico($chave).' '.$chave)), $palavras
        )));
    }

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

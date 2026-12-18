<?php

namespace App\Services\Relatorios;

use App\Support\Cpf;
use App\Support\Reports\LaudoImovel;

/**
 * A consulta "CPF pelo nome" da Ficha do Imóvel (18/12/2026) em campos: o mesmo resultado serve à API
 * (`resultado.candidatos`), ao PDF e à tela. Leitura pura do bloco da fonte `busca_cpf_por_nome`.
 *
 * 🔴 Nome igual não é a mesma pessoa: saem todos os candidatos que a base devolveu, com nascimento e sexo, e nunca
 * dizemos qual deles é o procurado. `total_base` maior que a lista = a base achou mais do que mostrou.
 */
final class CandidatosPorNome
{
    public const ACHOU = 'achou';

    public const NADA = 'nada';

    /**
     * @param  array<string, mixed>  $bloco
     * @return array{situacao: string, total_base: int, lista: list<array{nome: ?string, cpf: string, nascimento: ?string, sexo: ?string}>}
     */
    public static function montar(array $bloco): array
    {
        $lista = [];
        foreach (array_filter((array) ($bloco['candidatos'] ?? []), 'is_array') as $c) {
            $cpf = Cpf::digitos((string) ($c['cpf'] ?? ''));
            if (! Cpf::valido($cpf)) {
                continue;
            }
            $texto = fn (string $k) => filled($c[$k] ?? null) ? trim((string) $c[$k]) : null;
            $lista[$cpf] ??= ['nome' => ($n = $texto('nome')) === null ? null : LaudoImovel::nome($n), 'cpf' => Cpf::formatar($cpf),
                'nascimento' => $texto('nascimento'), 'sexo' => self::sexo($texto('sexo'))];
        }
        $lista = array_values($lista);

        return ['situacao' => $lista === [] ? self::NADA : self::ACHOU, 'total_base' => max(count($lista), (int) ($bloco['total_origem'] ?? 0)), 'lista' => $lista];
    }

    private static function sexo(?string $v): ?string
    {
        return match (mb_strtoupper(mb_substr((string) $v, 0, 1))) {
            'F' => 'Feminino',
            'M' => 'Masculino',
            default => null,
        };
    }
}

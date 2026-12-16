<?php

namespace App\Support\Ficha;

use App\Services\Relatorios\LeitorResultados;
use App\Support\Uf;

/**
 * As fontes de processos de uma pessoa, um tribunal por casa (pedido do Felipe, 16/12/2026). A busca no Brasil inteiro
 * pergunta a 89 sistemas, mas são 53 tribunais: cada um aparece uma vez, no lugar da Justiça dele, em ordem, com o 1º e o 2º
 * grau juntos.
 *
 * Tribunal que respondeu num grau e calou no outro é "em parte": nunca entra como "sem processo".
 */
final class TribunaisDaPessoa
{
    public const CONSTA = 'consta';

    public const OK = 'ok';

    public const PARCIAL = 'parcial';

    public const SEM = 'sem';

    private const GRUPOS = ['estadual' => 'Justiça estadual', 'federal' => 'Justiça Federal', 'trabalho' => 'Justiça do Trabalho', 'superior' => 'Superiores e militar'];

    private const MILITARES = ['TJMSP', 'TJMMG', 'TJMRS'];

    /**
     * @param  list<array<string, mixed>>  $fontes  as fontes do tema processos
     * @param  list<array<string, mixed>>  $processos
     * @return array{total: int, conta: array<string, int>, grupos: list<array<string, mixed>>, calados: list<string>, outras: list<array<string, mixed>>}
     */
    public static function de(array $fontes, array $processos = []): array
    {
        $tribunais = [];
        $outras = [];
        foreach ($fontes as $f) {
            $sigla = self::sigla((string) ($f['rotulo'] ?? ''));
            if ($sigla === null) {
                $outras[] = $f;

                continue;
            }
            $tribunais[$sigla]['graus'][self::grau((string) $f['rotulo'])][] = (string) ($f['situacao'] ?? '');
        }
        $achados = array_count_values(array_filter(array_map(fn ($p) => self::sigla((string) ($p['tribunal'] ?? '')), $processos)));

        $grupos = [];
        $conta = [self::CONSTA => 0, self::OK => 0, self::PARCIAL => 0, self::SEM => 0];
        $calados = [];
        foreach ($tribunais as $sigla => $t) {
            $todas = array_merge(...array_values($t['graus']));
            $estado = self::estado($todas);
            $conta[$estado]++;
            $grupo = self::grupo($sigla);
            [$curto, $nome] = self::nomes($sigla, $grupo);
            $graus = array_map(self::estado(...), $t['graus']);
            $linha = ['sigla' => $sigla, 'curto' => $curto, 'nome' => $nome, 'estado' => $estado, 'n' => $achados[$sigla] ?? 0,
                // Sistema que responde pelo tribunal inteiro vale para os dois graus que não têm resposta própria.
                'grau1' => $graus['1'] ?? $graus['0'] ?? null, 'grau2' => $graus['2'] ?? $graus['0'] ?? null];
            $grupos[$grupo][] = $linha;
            if (in_array($estado, [self::PARCIAL, self::SEM], true)) {
                $calados[] = $sigla;
            }
        }
        // Pela região, quando tem número (TRT2 antes de TRT10); senão, pelo alfabeto.
        $ordem = fn (string $a, string $b) => [self::regiao($a), $a] <=> [self::regiao($b), $b];
        foreach ($grupos as &$lista) {
            usort($lista, fn ($a, $b) => $ordem($a['sigla'], $b['sigla']));
        }
        unset($lista);
        usort($calados, fn ($a, $b) => [array_search(self::grupo($a), array_keys(self::GRUPOS), true), self::regiao($a), $a] <=> [array_search(self::grupo($b), array_keys(self::GRUPOS), true), self::regiao($b), $b]);

        return [
            'total' => count($tribunais), 'conta' => $conta, 'calados' => $calados, 'outras' => $outras,
            'grupos' => array_values(array_map(fn (string $chave) => ['nome' => self::GRUPOS[$chave], 'tribunais' => $grupos[$chave],
                'falta' => count(array_filter($grupos[$chave], fn ($t) => in_array($t['estado'], [self::PARCIAL, self::SEM], true)))],
                array_values(array_filter(array_keys(self::GRUPOS), fn ($c) => isset($grupos[$c]))))),
        ];
    }

    /** @param  list<string>  $situacoes */
    private static function estado(array $situacoes): string
    {
        $responderam = count(array_filter($situacoes, fn ($s) => in_array($s, [LeitorResultados::POSITIVA, LeitorResultados::NEGATIVA], true)));

        return match (true) {
            in_array(LeitorResultados::POSITIVA, $situacoes, true) => self::CONSTA,
            $responderam === 0 => self::SEM,
            $responderam < count($situacoes) => self::PARCIAL,
            default => self::OK,
        };
    }

    /** "TJBA / PJe: Processos do 1º grau (Bahia)" e "CEAT física: TRT2" dizem o tribunal pela sigla. */
    public static function sigla(string $rotulo): ?string
    {
        return preg_match('/\b(TJDFT|TJM(?:SP|MG|RS)|TJ[A-Z]{2}|TR[FT]\d{1,2}|STJ|STF|STM|TSE|TST)\b/', $rotulo, $m) === 1 ? $m[1] : null;
    }

    private static function grau(string $rotulo): string
    {
        return preg_match('/\b([12])º grau/u', $rotulo, $m) === 1 ? $m[1] : '0';
    }

    private static function grupo(string $sigla): string
    {
        return match (true) {
            in_array($sigla, self::MILITARES, true) => 'superior',
            str_starts_with($sigla, 'TJ') => 'estadual',
            str_starts_with($sigla, 'TRF') => 'federal',
            str_starts_with($sigla, 'TRT') => 'trabalho',
            default => 'superior',
        };
    }

    private static function regiao(string $sigla): int
    {
        return preg_match('/^TR[FT](\d+)$/', $sigla, $m) === 1 ? (int) $m[1] : 0;
    }

    /** @return array{0: string, 1: string} o texto da casa (SP, 2ª) e o nome por extenso */
    private static function nomes(string $sigla, string $grupo): array
    {
        if ($grupo === 'estadual') {
            $uf = $sigla === 'TJDFT' ? 'DF' : substr($sigla, 2);

            return [$uf, Uf::nome($uf)];
        }
        if (($regiao = self::regiao($sigla)) > 0) {
            return [$regiao.'ª', $regiao.'ª Região'];
        }

        return [in_array($sigla, self::MILITARES, true) ? 'M '.substr($sigla, 3) : $sigla, in_array($sigla, self::MILITARES, true) ? 'Justiça Militar, '.Uf::nome(substr($sigla, 3)) : $sigla];
    }
}

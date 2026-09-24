<?php

namespace App\Services\Correcao;

use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

/**
 * Séries do IBGE lidas direto na fonte: SIDRA (apisidra.ibge.gov.br).
 *
 * O IPEADATA republica o mesmo número-índice do IPCA (conferido em 2026-09-24: 08/2026 = 7633,23
 * nos dois), mas cálculo de cumprimento de sentença cita "IPCA/IBGE" — a fonte primária é o
 * que a parte contrária e o perito conferem. O IPEADATA fica de reserva no `RepositorioIndices`.
 */
class SidraClient
{
    // HTTPS obrigatório pelo mesmo motivo do IpeadataClient: o feed alimenta cálculo monetário.
    private const BASE = 'https://apisidra.ibge.gov.br/values';

    /** slug interno → tabela/variável do SIDRA (número-índice, base dez/1993 = 100) */
    private const SERIES = [
        'ipca' => ['tabela' => 1737, 'variavel' => 2266],
    ];

    public static function serve(string $indice): bool
    {
        return isset(self::SERIES[$indice]);
    }

    /**
     * @return array<int,array{mes:string,valor:float}> número-índice, ordenado por mês asc
     */
    public function buscarSerie(string $indice): array
    {
        $serie = self::SERIES[$indice]
            ?? throw new InvalidArgumentException("Índice não servido pelo SIDRA: {$indice}");

        $resp = Http::acceptJson()
            ->connectTimeout(5)
            ->timeout(20)
            ->get(self::BASE."/t/{$serie['tabela']}/n1/all/v/{$serie['variavel']}/p/all", ['formato' => 'json']);

        if (! $resp->successful() || ! is_array($resp->json())) {
            throw new RuntimeException("SIDRA respondeu HTTP {$resp->status()} para {$indice}.");
        }

        // A 1ª linha é o cabeçalho (rótulos das colunas). Mês ainda não publicado vem como
        // "..." ou "-" — descartado, nunca lido como zero.
        $pontos = collect(array_slice($resp->json(), 1))
            ->filter(fn ($l) => is_numeric($l['V'] ?? null) && preg_match('/^\d{6}$/', (string) ($l['D3C'] ?? '')))
            ->map(fn ($l) => [
                'mes' => substr($l['D3C'], 0, 4).'-'.substr($l['D3C'], 4, 2).'-01',
                'valor' => (float) $l['V'],
            ])
            ->sortBy('mes')
            ->values()
            ->all();

        if ($pontos === []) {
            throw new RuntimeException("SIDRA devolveu série vazia para {$indice}.");
        }

        return $pontos;
    }
}

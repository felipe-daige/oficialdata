<?php

namespace App\Services\Correcao;

use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

class BcbClient
{
    // HTTPS obrigatório: alimenta cálculo monetário; HTTP permitiria MITM injetar índices falsos.
    private const BASE = 'https://api.bcb.gov.br/dados/serie/bcdata.sgs';

    /**
     * slug → [serie BCB, frequência, ano_inicio]
     * 'diaria' = valores diários; pegamos o último valor de cada mês como taxa mensal.
     * 'mensal' = um valor por mês, já a taxa mensal.
     * ano_inicio para diaria limita o volume (BCB retorna ~365 pts/request).
     */
    private const SERIES = [
        'poupanca' => ['serie' => 196,  'freq' => 'mensal', 'inicio' => '2012-05'],
        'cdi' => ['serie' => 4391, 'freq' => 'mensal', 'inicio' => '2000-01'],
        'tjlp' => ['serie' => 7828, 'freq' => 'mensal', 'inicio' => '2000-01'],
        // TR: série diária (acum. no mês). Início 2010 = 16 chunks; pre-2010 TR era ~0.5%/a, impacto mínimo.
        'tr' => ['serie' => 226,  'freq' => 'diaria', 'inicio' => '2010'],
    ];

    /**
     * @return array<int,array{mes:string,valor:float}> número-índice acumulado, ordenado por mês asc
     */
    public function buscarSerie(string $indice): array
    {
        $config = self::SERIES[$indice]
            ?? throw new InvalidArgumentException("Índice BCB desconhecido: {$indice}");

        $raw = $config['freq'] === 'diaria'
            ? $this->buscarDiariaEmChunks($config['serie'], (int) $config['inicio'])
            : $this->buscarMensal($config['serie'], $config['inicio']);

        // Séries diárias (TR): o último valor de cada mês = taxa mensal acumulada no mês.
        if ($config['freq'] === 'diaria') {
            $porMes = [];
            foreach ($raw as $p) {
                if (! is_array($p) || ! isset($p['mes'], $p['valor'])) {
                    continue;
                }
                $porMes[$p['mes']] = $p['valor'];
            }
            $raw = array_map(
                fn ($mes, $val) => ['mes' => $mes, 'valor' => $val],
                array_keys($porMes),
                array_values($porMes),
            );
        }

        $pontos = collect($raw)->sortBy('mes')
            ->map(fn ($p) => ['mes' => $p['mes'], 'valor' => $p['valor']])
            ->values()->all();

        return $this->acumularVariacao($pontos);
    }

    /**
     * Busca série mensal (um único request; BCB suporta ~300 pontos mensais).
     *
     * @return array<int,array{mes:string,valor:float}>
     */
    private function buscarMensal(int $serie, string $inicio): array
    {
        [$ano, $mes] = explode('-', $inicio);
        $dataInicial = "01/{$mes}/{$ano}";

        $resp = $this->http()->get(self::BASE.".{$serie}/dados", [
            'formato' => 'json',
            'dataInicial' => $dataInicial,
            'dataFinal' => now()->format('d/m/Y'),
        ]);

        return $this->parsearPontos($resp->json() ?? []);
    }

    /**
     * Busca série diária em chunks anuais.
     * BCB limita registros por request; 1 ano de dados diários cabe no limite.
     *
     * @return array<int,array{mes:string,valor:float}>
     */
    private function buscarDiariaEmChunks(int $serie, int $anoInicio): array
    {
        $pontos = [];
        $anoFim = (int) now()->format('Y');

        for ($ano = $anoInicio; $ano <= $anoFim; $ano++) {
            $resp = $this->http()->get(self::BASE.".{$serie}/dados", [
                'formato' => 'json',
                'dataInicial' => "01/01/{$ano}",
                'dataFinal' => "31/12/{$ano}",
            ]);

            $novos = $this->parsearPontos($resp->json() ?? []);
            $pontos = array_merge($pontos, $novos);
        }

        return $pontos;
    }

    private function http(): \Illuminate\Http\Client\PendingRequest
    {
        return Http::acceptJson()
            // Mesmo motivo do IpeadataClient: handshake pendurado é o modo de falha destas fontes.
            ->connectTimeout(5)
            ->timeout(20)
            ->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (compatible; OficialDataCalc/1.0)',
            ]);
    }

    /**
     * @param  array<mixed>  $data  Resposta bruta do BCB
     * @return array<int,array{mes:string,valor:float}>
     */
    private function parsearPontos(array $data): array
    {
        return collect($data)
            ->filter(fn ($p) => is_array($p) && isset($p['data'], $p['valor']))
            ->map(fn ($p) => [
                'mes' => Carbon::createFromFormat('d/m/Y', $p['data'])->startOfMonth()->format('Y-m-01'),
                'valor' => (float) str_replace(',', '.', $p['valor']),
            ])
            ->all();
    }

    /**
     * Converte variação % mensal em número-índice acumulado (base 100 no 1º mês).
     *
     * @param  array<int,array{mes:string,valor:float}>  $pontos
     * @return array<int,array{mes:string,valor:float}>
     */
    private function acumularVariacao(array $pontos): array
    {
        $indice = 100.0;
        $resultado = [];

        foreach ($pontos as $i => $p) {
            $indice = $i === 0 ? 100.0 : $indice * (1 + $p['valor'] / 100);
            $resultado[] = ['mes' => $p['mes'], 'valor' => round($indice, 6)];
        }

        return $resultado;
    }
}

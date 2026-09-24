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
     * slug → [serie BCB, início]. Todas mensais: um valor por mês, já a taxa do mês (%).
     *
     * TR = série 7811 (TR do 1º dia do mês, a das tabelas judiciais). Até 2026-09-24 era a diária
     * 226 pegando o último valor do mês: 1 chamada por ano e só desde 2010, então débito anterior
     * ficava sem correção nenhuma, calado.
     *
     * Taxa Legal = série 29543, a que o BCB publica pela Res. CMN 5.171/2024 (art. 406 §1º do CC).
     */
    private const SERIES = [
        'poupanca' => ['serie' => 196,  'inicio' => '2012-05'],
        'cdi' => ['serie' => 4391, 'inicio' => '2000-01'],
        'tjlp' => ['serie' => 7828, 'inicio' => '2000-01'],
        'tr' => ['serie' => 7811, 'inicio' => '1991-01'],
        'taxa_legal' => ['serie' => 29543, 'inicio' => '2024-08'],
    ];

    /**
     * @return array<int,array{mes:string,valor:float}> número-índice acumulado, ordenado por mês asc
     */
    public function buscarSerie(string $indice): array
    {
        $config = self::SERIES[$indice]
            ?? throw new InvalidArgumentException("Índice BCB desconhecido: {$indice}");

        $pontos = collect($this->buscarMensal($config['serie'], $config['inicio']))
            ->sortBy('mes')
            ->values()->all();

        return $this->acumularVariacao($pontos);
    }

    /**
     * Busca série mensal (um único request; a janela de 10 anos do BCB só vale para série diária).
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
     * Converte variação % mensal em número-índice acumulado.
     *
     * @param  array<int,array{mes:string,valor:float}>  $pontos
     * @return array<int,array{mes:string,valor:float}>
     */
    private function acumularVariacao(array $pontos): array
    {
        return IndiceAcumulado::deVariacoes($pontos);
    }
}

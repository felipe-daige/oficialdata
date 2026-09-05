<?php

namespace App\Services\Correcao;

use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

class IpeadataClient
{
    // HTTPS obrigatório: o feed alimenta cálculo monetário; HTTP permitiria
    // MITM injetar índices falsos. Guzzle verifica o certificado por padrão.
    private const BASE = 'https://www.ipeadata.gov.br/api/odata4';

    /** slug interno → SERCODIGO do IPEADATA */
    private const SERIES = [
        'inpc' => 'PRECOS12_INPC12',
        'ipca' => 'PRECOS12_IPCA12',
        'igpm' => 'IGP12_IGPM12',
        'igpdi' => 'IGP12_IGPDI12',        // IGP-DI: número-índice mensal
        'inccdi' => 'IGP12_INCC12',          // INCC-DI: número-índice mensal
        'ipcae' => 'PRECOS12_IPCA15G12',    // IPCA-15 (= IPCA-E): variação %
        'selic' => 'BM12_TJOVER12',         // Selic over % a.m.: variação %
    ];

    /** séries publicadas como variação % mensal (precisam acumular p/ virar índice) */
    private const SERIES_VARIACAO = ['ipcae', 'selic'];

    /**
     * @return array<int,array{mes:string,valor:float}> número-índice, ordenado por mês asc
     */
    public function buscarSerie(string $indice): array
    {
        $codigo = self::SERIES[$indice]
            ?? throw new InvalidArgumentException("Índice desconhecido: {$indice}");

        // `connectTimeout` separado do `timeout`: fonte de governo fora do ar não recusa conexão,
        // ela some — o handshake fica pendurado até o teto. Sem este limite, a indisponibilidade do
        // IPEADATA custava ~10s por leitura de série na tela do processo.
        $resp = Http::acceptJson()
            ->connectTimeout(5)
            ->timeout(15)
            ->get(self::BASE."/Metadados('{$codigo}')/Valores");

        $pontos = collect($resp->json('value', []))
            ->map(fn ($p) => [
                'mes' => substr((string) $p['VALDATA'], 0, 7).'-01',
                'valor' => (float) $p['VALVALOR'],
            ])
            ->sortBy('mes')
            ->values()
            ->all();

        if (in_array($indice, self::SERIES_VARIACAO, true)) {
            $pontos = $this->acumularVariacao($pontos);
        }

        return $pontos;
    }

    /**
     * Converte variação % mensal em número-índice acumulado (base 100 no 1º mês).
     * A razão entre dois meses equivale ao produtório das variações do intervalo.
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

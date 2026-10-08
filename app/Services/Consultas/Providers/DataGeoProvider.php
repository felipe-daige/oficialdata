<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use Illuminate\Support\Facades\Http;

/**
 * DataGEO — infraestrutura de dados espaciais da SEMIL/SIMA (IDE-SP), servida por GeoServer.
 *
 * Gêmeo do `CetesbProvider` na natureza (origem pública, sem token, `billable: false`) e oposto
 * dele na forma: aqui não há ASP dos anos 2000 para raspar — há um endpoint OGC WFS que devolve
 * `FeatureCollection` em JSON. Por isso o parser não existe: o `raw` sai da própria resposta.
 *
 * 🔴 **A origem do dado de áreas contaminadas NÃO é `cetesb.sp.gov.br`.** Aquele domínio está atrás
 * de AWS WAF Bot Control e responde `202` a tudo, inclusive aos PDFs que ele mesmo publica. O
 * cadastro que a CETESB divulga está servido aqui, aberto — contrato medido em
 * `docs/provedores/cetesb/cetesb-areas-contaminadas.md` (2026-08-26, custo R$ 0,00).
 *
 * Duas armadilhas do GeoServer que o desenho já contorna:
 *   1. **WFS global desabilitado.** `/geoserver/wfs` responde `Service WFS is disabled`; quem
 *      atende é o endpoint POR WORKSPACE (`/geoserver/datageo/ows`). Não trocar a URL base.
 *   2. **`startIndex` estoura** (`ows:ExceptionReport`). Não se pagina: manda-se `count` como teto
 *      e lê-se `totalFeatures`, que continua trazendo o total REAL do filtro mesmo truncado —
 *      medido com `%POSTO%` (3.401 casamentos, `count=1`).
 *
 * 🔴 **Corpo que não é `FeatureCollection` vira `retry`, nunca "nada consta".** O GeoServer
 * responde `200` com XML de exceção quando o `cql_filter` não casa com o esquema; ler isso como
 * negativa afirmaria ausência de passivo ambiental por causa de um erro nosso de sintaxe — é o bug
 * do `certidao_tcu` com o sinal invertido, e aqui sem cobrança para doer e avisar.
 */
class DataGeoProvider implements ConsultaProvider
{
    // A resposta É o comprovante nesta origem (o GeoServer não emite documento nenhum): guardamos
    // os bytes de cada requisição com URL, params e SHA-256, para o PDF dizer de onde o dado veio.
    use \App\Services\Consultas\Providers\Concerns\ColetaPaginasDaOrigem;

    /**
     * Camadas atendidas, por slug. Mapa explícito de propósito: `typeNames` vindo de fora seria
     * uma porta para consultar qualquer camada do estado a partir do payload de uma fonte.
     */
    private const CAMADAS = [
        // Áreas Contaminadas e Reabilitadas (CETESB). Existe uma irmã `..._FILTRO_SEM_POSTOS_...`
        // com 2.614 feições — a diferença de 4.657 é posto de combustível, que é justamente o
        // passivo mais comum. Usar a COMPLETA.
        'datageo/areas-contaminadas' => 'datageo:VWM_AREAS_CONTAMINADAS_GEODADOS_CETESB_PTO',
    ];

    public function nome(): string
    {
        return 'datageo';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->zerarPaginas();

        $camada = self::CAMADAS[$slug] ?? null;

        if ($camada === null) {
            return $this->falha('fatal', 0, "Camada do DataGEO não mapeada para o slug {$slug}.");
        }

        $filtro = $this->filtro($params);

        if ($filtro === null) {
            return $this->falha('fatal', 0, 'A consulta ao DataGEO precisa de um nome para pesquisar.');
        }

        $base = rtrim((string) config('consultas.providers.datageo.base_url'), '/');
        $timeout = (int) config('consultas.providers.datageo.timeout', 45);
        $teto = max(1, (int) config('consultas.providers.datageo.max_feicoes', 200));

        $query = [
            'service' => 'WFS',
            'version' => '2.0.0',
            'request' => 'GetFeature',
            'typeNames' => $camada,
            'outputFormat' => 'application/json',
            // Teto de feições DETALHADAS. `totalFeatures` continua dizendo quantas casaram de
            // verdade — o corte aparece no resultado, nunca some em silêncio.
            'count' => $teto,
            'cql_filter' => $filtro,
        ];

        try {
            $resposta = Http::timeout($timeout)
                ->withHeaders([
                    'User-Agent' => (string) config(
                        'consultas.providers.datageo.user_agent',
                        'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
                    ),
                    'Accept' => 'application/json',
                ])
                ->get($base, $query);
        } catch (\Throwable $e) {
            return $this->falha('retry', 0, 'O DataGEO não respondeu: '.$e->getMessage());
        }

        $this->coletarPagina('Consulta ao DataGEO (SEMIL/SIMA)', 'GET', $base, $query, $resposta);

        if ($resposta->status() >= 500) {
            return $this->falha('retry', $resposta->status(), 'O DataGEO não respondeu.');
        }

        if ($resposta->status() !== 200) {
            return $this->falha('retry', $resposta->status(), 'O DataGEO recusou a consulta.');
        }

        $corpo = json_decode($resposta->body(), true);

        // `ows:ExceptionReport` chega como XML dentro de um `200` — cai aqui, e cai como retry.
        if (! is_array($corpo) || ($corpo['type'] ?? null) !== 'FeatureCollection' || ! is_array($corpo['features'] ?? null)) {
            return $this->falha('retry', 200, 'O DataGEO respondeu num formato não reconhecido.');
        }

        $feicoes = $corpo['features'];
        $total = (int) ($corpo['totalFeatures'] ?? count($feicoes));

        if ($feicoes === [] && $total === 0) {
            return new RespostaProvider(
                'nao_encontrado',
                200,
                [
                    'nome_pesquisado' => $params['nome'] ?? '',
                    'municipio' => $params['municipio'] ?? null,
                    'total_areas' => 0,
                    'areas' => [],
                ],
                'Nenhuma área com nome semelhante no cadastro do DataGEO.',
                billable: false,
                price: 0.0,
                paginas: $this->paginasColetadas(),
            );
        }

        return new RespostaProvider(
            'sucesso',
            200,
            [
                'nome_pesquisado' => $params['nome'] ?? '',
                'municipio' => $params['municipio'] ?? null,
                'total_areas' => $total,
                'areas_detalhadas' => count($feicoes),
                // O que passou do teto continua contado em `total_areas` — some do detalhamento,
                // não da consulta.
                'areas_omitidas' => max(0, $total - count($feicoes)),
                'areas' => $this->areas($feicoes),
            ],
            billable: false,
            price: 0.0,
            paginas: $this->paginasColetadas(),
        );
    }

    /**
     * `properties` achatado, com a coordenada do ponto ao lado. A geometria não é enfeite: é o que
     * permite conferir no mapa se a área é mesmo a do alvo, num casamento que se faz por NOME.
     *
     * @param  list<mixed>  $feicoes
     * @return list<array<string, mixed>>
     */
    private function areas(array $feicoes): array
    {
        $areas = [];

        foreach ($feicoes as $feicao) {
            if (! is_array($feicao)) {
                continue;
            }

            $propriedades = is_array($feicao['properties'] ?? null) ? $feicao['properties'] : [];
            $coordenadas = $feicao['geometry']['coordinates'] ?? null;

            if (is_array($coordenadas) && count($coordenadas) >= 2) {
                // GeoJSON é [longitude, latitude] — invertê-las põe o ponto no meio do oceano.
                $propriedades['longitude'] = $coordenadas[0];
                $propriedades['latitude'] = $coordenadas[1];
            }

            $areas[] = $propriedades;
        }

        return $areas;
    }

    /**
     * Monta o `cql_filter`. O nome chega da Fonte já reduzido ao NÚCLEO (sem sufixo societário) —
     * aqui só se escapa e se monta.
     *
     * ⚠️ **`Municipio` é comparado por igualdade e a base grafa COM acento**: `'SAO PAULO'` casa
     * ZERO enquanto `'SÃO PAULO'` casa 2.765. Como o município do alvo pode chegar sem acento
     * (dump da RFB), o que vai para o filtro é um ESQUELETO — cada vogal e cada `C` viram `_`, o
     * curinga de um caractere do `ILIKE`. `S_O P__LO` casa as duas grafias; um município errado
     * casaria por acidente é ruído visível na coluna Município, ao passo que o filtro exato
     * produziria um "nada consta" falso, que é afirmação.
     *
     * @param  array<string, mixed>  $params
     */
    private function filtro(array $params): ?string
    {
        $nome = trim((string) ($params['nome'] ?? ''));

        if ($nome === '') {
            return null;
        }

        $filtro = "Razao_Social ILIKE '%".$this->escapar($nome)."%'";

        $municipio = trim((string) ($params['municipio'] ?? ''));

        if ($municipio !== '') {
            $filtro .= " AND Municipio ILIKE '".$this->esqueleto($municipio)."'";
        }

        return $filtro;
    }

    /** Aspas simples dobradas (a fuga do CQL) e curingas do `ILIKE` neutralizados. */
    private function escapar(string $valor): string
    {
        return str_replace(["'", '%', '_'], ["''", ' ', ' '], $valor);
    }

    /** Vogais e cedilha viram `_` para o `ILIKE` casar a grafia acentuada e a sem acento. */
    private function esqueleto(string $municipio): string
    {
        $limpo = $this->escapar(mb_strtoupper($municipio, 'UTF-8'));

        return (string) preg_replace('/[AEIOUÁÀÃÂÉÊÍÓÔÕÚÜCÇ]/u', '_', $limpo);
    }

    private function falha(string $status, int $code, string $mensagem): RespostaProvider
    {
        return new RespostaProvider($status, $code, [], $mensagem, billable: false, price: 0.0);
    }
}

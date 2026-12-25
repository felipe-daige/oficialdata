<?php

namespace App\Services\Consultas\Geo;

use App\Support\Egresso\CadeiaIncompleta;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

abstract class LeitorGeo
{
    public function __construct(protected readonly array $camada, protected readonly ?OrcamentoGeo $orcamento = null) {}

    private static function http(string $url, float $timeout): PendingRequest
    {
        $http = Http::timeout($timeout)->connectTimeout(min(10.0, $timeout))
            ->withoutRedirecting()->acceptJson();

        return $http->withOptions(self::opcoesTls($url));
    }

    public static function opcoesTls(string $url): array
    {
        if (parse_url($url, PHP_URL_HOST) === 'geoserver.funai.gov.br'
            && ($bundle = CadeiaIncompleta::bundle('funai')) !== null) {
            return ['verify' => $bundle];
        }

        return [];
    }

    /** Uma chamada dentro do orçamento do mapa; falha de transporte vira origem indisponível. */
    protected function responder(string $url, array $params, bool $post = false): Response
    {
        $timeout = max(0.001, (float) config('consultas.providers.geo_publico.timeout', 20));
        if ($this->orcamento !== null) {
            $timeout = min($timeout, $this->orcamento->iniciarChamada());
        }
        $http = self::http($url, $timeout);
        try {
            return $post ? $http->asForm()->post($url, $params) : $http->get($url, $params);
        } catch (ConnectionException|TransferException) {
            throw new OrigemIndisponivel($this->camada['rotulo']);
        }
    }

    protected function ler(array $params, bool $post = false): array
    {
        $resposta = $this->responder($this->camada['url'], $params, $post);

        $json = $resposta->json();
        // O decode associativo confunde objeto vazio com lista vazia.
        if (isset($json['features']) && $json['features'] === [] && ! is_array($resposta->object()->features ?? null)) {
            throw new OrigemIndisponivel($this->camada['rotulo']);
        }
        if (! $resposta->ok() || isset($json['error']) || ! is_array($json['features'] ?? null)
            || ! array_is_list($json['features'])) {
            throw new OrigemIndisponivel($this->camada['rotulo']);
        }

        $campo = $this->camada['tipo'] === 'arcgis' ? 'attributes' : 'properties';
        foreach ($json['features'] as $feicao) {
            if (! is_array($feicao[$campo] ?? null) || $feicao[$campo] === []) {
                throw new OrigemIndisponivel($this->camada['rotulo']);
            }
        }

        return $json;
    }

    protected function filtroDocumento(string $documento, bool $raiz = false): string
    {
        $numero = preg_replace('/[.\/ -]/', '', $documento);
        $mascara = match (strlen($numero)) {
            11 => '###.###.###-##',
            14 => '##.###.###/####-##',
            default => throw new InvalidArgumentException('CPF ou CNPJ inválido.'),
        };
        if (! ctype_digit($numero) || empty($this->camada['documento'])) {
            throw new InvalidArgumentException('Documento ou camada inválida.');
        }
        $i = 0;
        $formatado = preg_replace_callback('/#/', function () use (&$i, $numero) {
            return $numero[$i++];
        }, $mascara);

        if ($raiz && strlen($numero) === 14) {
            $prefixo = substr($numero, 0, 8);
            $pontuado = substr($formatado, 0, 10);
            $campo = $this->camada['documento'];

            return $this->filtroPrefixo($campo, [$prefixo, $pontuado]);
        }

        return $this->camada['documento']." IN ('$numero','$formatado')";
    }

    /** SQL do ArcGIS. O WFS troca por `strStartsWith`: ver LeitorWfs. */
    protected function filtroPrefixo(string $campo, array $prefixos): string
    {
        return '('.implode(' OR ', array_map(fn ($p) => "$campo LIKE '$p%'", $prefixos)).')';
    }
}

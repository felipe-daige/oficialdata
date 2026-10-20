<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * CAR — dados e polígono do imóvel pelo WFS público do GeoServer do SICAR, no lugar da revenda
 * InfoSimples (`car/imovel`, R$ 0,20 por chamada).
 *
 * Família SPU/CETESB: origem pública e gratuita, sem login, sem captcha, respondendo a HTTP puro.
 * `billable: false` e `price: 0.0` são declaração — não há provedor no meio nem captcha comprado.
 * Contrato e medições: `docs/provedores/sicar/README.md` e `smokes.md` (2026-10-20).
 *
 * Uma requisição: `GetFeature` na camada da UF (`sicar:sicar_imoveis_<uf>`, a UF é o prefixo do
 * número) com `CQL_FILTER=cod_imovel='<CAR>'`. O número vai SEM os pontos que o recibo imprime — o
 * próprio site do SICAR os remove (`formataCodigoCar`) antes de consultar.
 *
 * 🔴 **Erro do GeoServer vem com `200`.** Camada inexistente ou filtro inválido devolvem um
 * `ServiceExceptionReport` em XML com status 200. Só JSON com `features` é resposta; o resto é
 * `retry`. `features: []` num JSON válido é o "CAR não encontrado" honesto.
 *
 * 🔴 **O número entra no CQL, então é validado aqui** (`UF-IBGE7-código`, só `[A-Z0-9-]`). Aspas no
 * alvo virariam filtro arbitrário na origem; número malformado é `fatal` sem cobrança.
 *
 * A saída imita o `data[0]` da InfoSimples (`car`, `area`, `municipio`, `status`, `tipo`,
 * `coordenadas`) e acrescenta o que a camada tem e a revenda não mandava (condição, UF, módulos
 * fiscais, datas, geometria GeoJSON), para a `CarImovelFonte` normalizar sem ramo novo.
 */
class SicarWfsProvider implements ConsultaProvider
{
    /** Siglas de `status_imovel` na camada, rotuladas como a revenda as entregava. */
    private const STATUS = [
        'AT' => 'Ativo',
        'PE' => 'Pendente',
        'SU' => 'Suspenso',
        'CA' => 'Cancelado',
    ];

    /** Siglas de `tipo_imovel` (IRU é o caso comum; AST e PCT são os outros tipos do SICAR). */
    private const TIPO = [
        'IRU' => 'Imóvel Rural',
        'AST' => 'Assentamento de Reforma Agrária',
        'PCT' => 'Território de Povos e Comunidades Tradicionais',
    ];

    private const UFS = [
        'AC', 'AL', 'AM', 'AP', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MG', 'MS', 'MT', 'PA', 'PB',
        'PE', 'PI', 'PR', 'RJ', 'RN', 'RO', 'RR', 'RS', 'SC', 'SE', 'SP', 'TO',
    ];

    public function nome(): string
    {
        return 'sicar_wfs';
    }

    /**
     * @param  array{car?:string}  $params
     */
    public function consultar(string $slug, array $params): RespostaProvider
    {
        $car = self::normalizarCar((string) ($params['car'] ?? ''));

        if ($car === null) {
            return new RespostaProvider('fatal', 422, ['_faltando' => 'car'],
                'O número do CAR não está no formato do SICAR (UF-código do município-código do imóvel). O valor volta ao seu saldo.',
                billable: false, price: 0.0);
        }

        $base = rtrim((string) config('consultas.providers.sicar_wfs.base_url'), '/');
        $query = [
            'service' => 'WFS',
            'version' => '1.0.0',
            'request' => 'GetFeature',
            'typeName' => 'sicar:sicar_imoveis_'.strtolower(substr($car, 0, 2)),
            'outputFormat' => 'application/json',
            'CQL_FILTER' => "cod_imovel='{$car}'",
        ];

        try {
            $resposta = Http::timeout((int) config('consultas.providers.sicar_wfs.timeout', 30))
                ->withHeaders(['Accept' => 'application/json'])
                ->get($base, $query);
        } catch (\Throwable $e) {
            return $this->falha(0, 'O SICAR não respondeu: '.$e->getMessage());
        }

        $json = $resposta->status() === 200 ? $resposta->json() : null;

        if (! is_array($json) || ! is_array($json['features'] ?? null)) {
            return $this->falha($resposta->status(), 'O SICAR respondeu num formato não reconhecido (HTTP '.$resposta->status().').');
        }

        if ($json['features'] === []) {
            $mensagem = "O número {$car} não foi encontrado no Cadastro Ambiental Rural.";

            return new RespostaProvider('nao_encontrado', 200, $this->envelope(612, [], $mensagem),
                $mensagem, billable: false, price: 0.0, origemRespondeu: true);
        }

        $feicao = (array) $json['features'][0];

        return new RespostaProvider('sucesso', 200, $this->envelope(200, [$this->dataDe($car, $feicao)]),
            billable: false, price: 0.0, origemRespondeu: true);
    }

    /**
     * O número como a camada o guarda: maiúsculo, sem espaço e sem os pontos do recibo. `null` quando
     * não tem a forma `UF-IBGE7-código` — que é também o que torna seguro pô-lo no CQL.
     */
    public static function normalizarCar(string $car): ?string
    {
        $limpo = strtoupper(str_replace(['.', ' '], '', trim($car)));

        if (preg_match('/^([A-Z]{2})-\d{7}-[0-9A-Z]{8,64}$/', $limpo, $m) !== 1 || ! in_array($m[1], self::UFS, true)) {
            return null;
        }

        return $limpo;
    }

    /** @return array<string, mixed> */
    private function dataDe(string $car, array $feicao): array
    {
        $p = (array) ($feicao['properties'] ?? []);
        $geometria = is_array($feicao['geometry'] ?? null) ? $feicao['geometry'] : null;
        $vertices = $this->vertices($geometria);
        $status = (string) ($p['status_imovel'] ?? '');
        $tipo = (string) ($p['tipo_imovel'] ?? '');

        return array_filter([
            'car' => (string) ($p['cod_imovel'] ?? $car),
            'area' => isset($p['area']) ? (float) $p['area'] : null,
            'municipio' => $p['municipio'] ?? null,
            'uf' => $p['uf'] ?? null,
            'codigo_municipio_ibge' => $p['cod_municipio_ibge'] ?? null,
            'status' => self::STATUS[$status] ?? ($status !== '' ? $status : null),
            'tipo' => self::TIPO[$tipo] ?? ($tipo !== '' ? $tipo : null),
            'condicao' => $p['condicao'] ?? null,
            'modulos_fiscais' => isset($p['m_fiscal']) ? (float) $p['m_fiscal'] : null,
            'data_criacao' => $this->data($p['dat_criacao'] ?? null),
            'data_atualizacao' => $this->data($p['data_atualizacao'] ?? null),
            'total_vertices' => $vertices,
            // 🔴 Teto de propósito: a geometria vai para `resultado_dados` de cada consulta, e imóvel
            // grande tem dezenas de milhares de vértices. Acima do teto fica só a contagem.
            'geometria' => $geometria !== null && $vertices <= (int) config('consultas.providers.sicar_wfs.max_vertices', 5000)
                ? $geometria
                : null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    /** Vértices do polígono, somando anéis e partes (a camada publica `MultiPolygon`). */
    private function vertices(?array $geometria): int
    {
        $coordenadas = (array) ($geometria['coordinates'] ?? []);
        $poligonos = ($geometria['type'] ?? null) === 'Polygon' ? [$coordenadas] : $coordenadas;
        $total = 0;

        foreach ($poligonos as $aneis) {
            foreach ((array) $aneis as $anel) {
                $total += count((array) $anel);
            }
        }

        return $total;
    }

    /** `2022-12-27T21:53:54.036Z` → `27/12/2022`, no dia de São Paulo (a convenção dos cards). */
    private function data(mixed $iso): ?string
    {
        if (! is_string($iso) || trim($iso) === '') {
            return null;
        }

        try {
            return Carbon::parse($iso)->setTimezone('America/Sao_Paulo')->format('d/m/Y');
        } catch (\Throwable) {
            return null;
        }
    }

    /** Envelope no formato da InfoSimples — `code`, `data`, `header.requested_at`. */
    private function envelope(int $code, array $data, ?string $mensagem = null): array
    {
        return array_filter([
            'code' => $code,
            'code_message' => $mensagem,
            'data' => $data,
            'header' => ['requested_at' => Carbon::now()->toIso8601String()],
        ], fn ($v) => $v !== null);
    }

    private function falha(int $code, string $mensagem): RespostaProvider
    {
        return new RespostaProvider('retry', $code, [], $mensagem, billable: false, price: 0.0);
    }
}

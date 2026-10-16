<?php

namespace App\Services\Rpa;

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Providers\GeoSampaProvider;
use Illuminate\Support\Facades\Http;

/** GET sem alvo/solver/emissão. Resultado alimenta o vigia compartilhado, nunca gates comerciais. */
class CanariosHttpPublicos
{
    public const INTERVALO_MINUTOS = 360;

    /** @return array<string, array<string, mixed>> contrato de cada entrada/camada, sem segredos */
    public static function catalogo(): array
    {
        $alvos = [
            'http_siam' => ['rotulo' => 'SIAM · formulário público', 'provider' => 'siam',
                'config' => 'consultas.providers.siam.base_url', 'caminho' => '/index.jsp',
                'campos' => ['cpf_cnpj', 'cpf_cnpj_emp'], 'tipo' => 'formulario'],
            'http_spu' => ['rotulo' => 'SPU · entrada pública CPF/CNPJ', 'provider' => 'spu_cadastro',
                'config' => 'consultas.providers.spu_cadastro.base_url', 'caminho' => '/Cadastro/Cad_ConsPedido.asp',
                'campos' => ['SelRIP', 'TextRip'], 'opcoes' => ['SelRIP' => ['CPF', 'CNPJ']], 'tipo' => 'formulario'],
            'http_datageo' => ['rotulo' => 'DataGEO · áreas contaminadas CETESB', 'provider' => 'datageo',
                'config' => 'consultas.providers.datageo.base_url', 'tipo' => 'wfs',
                'camada' => 'datageo:VWM_AREAS_CONTAMINADAS_GEODADOS_CETESB_PTO',
                'campos' => ['Razao_Social', 'Municipio', 'Classificacao_Atual', 'MGEOM']],
        ];
        $geo = GeoSampaProvider::camadasParaCanario();
        $camadas = [$geo['lote'] => ['rotulo' => 'GeoSampa · lote compartilhado', 'slugs' => array_keys($geo['fontes']),
            'campos' => ['ge_poligono', 'cd_setor_fiscal', 'cd_quadra_fiscal', 'cd_lote']]];
        foreach ($geo['fontes'] as $slug => $entradas) {
            foreach ($entradas as $entrada) {
                $camada = $entrada['camada'];
                $camadas[$camada]['rotulo'] = 'GeoSampa · '.$entrada['rotulo'];
                $camadas[$camada]['slugs'][] = $slug;
                $camadas[$camada]['campos'] = array_values(array_unique(array_merge($camadas[$camada]['campos'] ?? [],
                    [$entrada['geometria']], match ($entrada['filtro'] ?? '') {
                        'sql' => ['cd_setor_fiscal', 'cd_quadra_fiscal', 'cd_lote'],
                        'sql_lote_fiscal' => ['cd_setor_fiscal', 'cd_quadra_fiscal', 'cd_lote_fiscal'],
                        'sql_concatenado' => ['cd_sql_imovel_notificado'],
                        default => [],
                    })));
            }
        }
        foreach ($camadas as $camada => $spec) {
            $alvos['http_gs_'.substr(hash('sha256', $camada), 0, 12)] = $spec + [
                'provider' => 'geosampa', 'config' => 'consultas.providers.geosampa.base_url',
                'tipo' => 'wfs', 'camada' => $camada,
            ];
        }

        return $alvos;
    }

    /** A execução de revenda/desligada não mantém expectativa artificial de relato próprio. */
    public static function fontesPorAlvo(FonteRegistry $registry): array
    {
        $mapa = [];
        foreach (self::catalogo() as $id => $spec) {
            $mapa[$id] = array_values(array_map(fn ($f) => $f->chave(), array_filter($registry->todas(),
                fn ($f) => $f->provider() === $spec['provider']
                    && (! isset($spec['slugs']) || in_array($f->slug(), $spec['slugs'], true)))));
        }

        return $mapa;
    }

    public function medir(array $spec): array
    {
        $base = rtrim((string) config($spec['config']), '/');
        if (! in_array(parse_url($base, PHP_URL_SCHEME), ['http', 'https'], true) || ! parse_url($base, PHP_URL_HOST)) {
            return ['estado' => 'CONFIGURACAO_INVALIDA', 'http' => 0];
        }
        $query = $spec['tipo'] === 'wfs' ? [
            'service' => 'WFS', 'version' => '2.0.0', 'request' => 'DescribeFeatureType',
            'typeName' => $spec['camada'], 'outputFormat' => 'application/json',
        ] : [];
        try {
            $resposta = Http::connectTimeout(5)->timeout(15)->withUserAgent('Mozilla/5.0')
                ->withOptions(['allow_redirects' => false, 'stream' => true])
                ->get($base.($spec['caminho'] ?? ''), $query);
            $stream = $resposta->toPsrResponse()->getBody();
            if ($stream->isSeekable()) {
                $stream->rewind();
            }
            $corpo = '';
            while (! $stream->eof() && strlen($corpo) <= 262144) {
                $trecho = $stream->read(min(16384, 262145 - strlen($corpo)));
                if ($trecho === '') {
                    break;
                }
                $corpo .= $trecho;
            }

            return self::interpretar($spec, $resposta->status(), $corpo);
        } catch (\Illuminate\Http\Client\ConnectionException) {
            return ['estado' => 'ERRO_REDE', 'http' => 0];
        } catch (\Throwable) {
            return ['estado' => 'INDEFINIDO', 'http' => 0];
        }
    }

    public static function interpretar(array $spec, int $http, string $corpo): array
    {
        $base = ['http' => $http];
        if ($http === 401) {
            return $base + ['estado' => 'AUTENTICACAO_RECUSADA'];
        }
        if (in_array($http, [202, 403, 429], true)) {
            return $base + ['estado' => 'BLOQUEADO'];
        }
        if ($http !== 200) {
            return $base + ['estado' => $http >= 500 || $http === 0 ? 'ERRO_REDE' : 'CONTRATO_ALTERADO'];
        }
        if (strlen($corpo) > 262144 || trim($corpo) === '') {
            return $base + ['estado' => 'CONTRATO_ALTERADO'];
        }
        if ($spec['tipo'] === 'wfs') {
            $dados = json_decode($corpo, true);
            $tipos = is_array($dados['featureTypes'] ?? null) ? $dados['featureTypes'] : [];
            $tipo = count($tipos) === 1 && is_array($tipos[0] ?? null) ? $tipos[0] : [];
            $campos = array_column(is_array($tipo['properties'] ?? null) ? $tipo['properties'] : [], 'name');
            $nome = explode(':', $spec['camada'], 2)[1] ?? $spec['camada'];
            if (($tipo['typeName'] ?? null) !== $nome) {
                return $base + ['estado' => 'CONTRATO_ALTERADO'];
            }
        } else {
            $doc = new \DOMDocument;
            $anterior = libxml_use_internal_errors(true);
            try {
                $doc->loadHTML($corpo, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
                $campos = [];
                foreach ((new \DOMXPath($doc))->query('//input[@name]|//select[@name]|//textarea[@name]') as $campo) {
                    $campos[] = $campo->getAttribute('name');
                    $exigidas = $spec['opcoes'][$campo->getAttribute('name')] ?? [];
                    if ($exigidas !== []) {
                        $opcoes = [];
                        foreach ($campo->getElementsByTagName('option') as $opcao) {
                            $opcoes[] = $opcao->getAttribute('value');
                        }
                        if (array_diff($exigidas, $opcoes) !== []) {
                            return $base + ['estado' => 'CONTRATO_ALTERADO'];
                        }
                    }
                }
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($anterior);
            }
        }

        return $base + ['estado' => array_diff($spec['campos'], $campos) === [] ? 'VIVO' : 'CONTRATO_ALTERADO'];
    }
}

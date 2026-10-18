<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Contracts\ProviderComIdentidadeTecnica;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Onr\Mapa\AcessoVisitante;
use App\Services\Consultas\Onr\Mapa\CatalogoCamadas;
use App\Services\Consultas\Onr\Mapa\EntradaMapa;
use App\Services\Consultas\Onr\Mapa\FalhaMapa;
use App\Services\Consultas\Onr\Mapa\HttpMapa;
use Illuminate\Validation\ValidationException;

final class OnrMapaProvider implements ConsultaProvider, ProviderComIdentidadeTecnica
{
    public function __construct(private CatalogoCamadas $catalogo, private AcessoVisitante $acesso, private HttpMapa $http) {}

    public function nome(): string
    {
        return 'onr_mapa';
    }

    public function identidadeObservacao(string $slug, array $params): string
    {
        // Parâmetros são montados a partir de EntradaMapa. Página/offset/consulta_id não votam novamente.
        try {
            if (! is_array($params['entrada'] ?? null)) {
                throw new \InvalidArgumentException;
            }
            $entrada = EntradaMapa::validar($params['entrada'] ?? [], $this->catalogo)->dados;
        } catch (ValidationException|\InvalidArgumentException) {
            return 'tecnico:'.hash_hmac('sha256', $slug.'|entrada_invalida', (string) config('app.key'));
        }
        unset($entrada['camadas']);

        return 'tecnico:'.hash_hmac('sha256', $slug.'|'.json_encode($entrada, JSON_THROW_ON_ERROR), (string) config('app.key'));
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        if (! config('onr_mapa.ativo', false)) {
            return $this->resposta('nao_aplicavel', 0, ['erro' => 'integracao_desativada'], true);
        }
        try {
            if (! str_starts_with($slug, 'mapa/') || ! is_array($params['entrada'] ?? null)) {
                throw new \InvalidArgumentException;
            }
            $camada = $this->catalogo->camada(substr($slug, 5));
            if ($slug !== 'mapa/'.$camada['chave']) {
                throw new \InvalidArgumentException;
            }
            $entrada = EntradaMapa::validar($params['entrada'] ?? [], $this->catalogo);
            if (! in_array($camada['chave'], $entrada->dados['camadas'], true)) {
                throw new \InvalidArgumentException;
            }
            $offset = $params['offset'] ?? 0;
            $pagina = min(200, max(1, (int) config('onr_mapa.por_pagina', 50)));
            if (! is_int($offset) || $offset < 0 || $offset % $pagina !== 0 || $offset >= $pagina * (int) config('onr_mapa.max_paginas', 10)) {
                throw new \InvalidArgumentException;
            }
            $query = $entrada->parametrosArcGis($camada, $offset);
            $limite = $params['limite'] ?? $query['resultRecordCount'];
            if (! is_int($limite) || $limite < 1 || $limite > $query['resultRecordCount']) {
                throw new \InvalidArgumentException;
            }
            $query['resultRecordCount'] = $limite;
            $prazo = min((float) ($params['prazo'] ?? INF), microtime(true) + min(25, max(1, (int) config('onr_mapa.deadline', 25))));
            $token = $this->acesso->token(prazo: $prazo);
            for ($tentativa = 0; $tentativa < 2; $tentativa++) {
                $dados = $this->http->consultar($camada, [...$query, 'token' => $token], $prazo);
                if (array_key_exists('error', $dados) && (! is_array($dados['error']) || ! isset($dados['error']['code']))) {
                    throw new FalhaMapa('schema_incompativel', 200);
                }
                $codigo = $dados['error']['code'] ?? null;
                if (in_array($codigo, [498, 499], true) && $tentativa === 0) {
                    $token = $this->acesso->token($token, $prazo);

                    continue;
                }
                if ($codigo !== null) {
                    $motivo = match ((int) $codigo) {
                        498, 499 => 'credencial_expirada', 401, 403 => 'acesso_recusado',
                        429 => 'limite_origem', 400 => 'consulta_recusada', default => 'erro_origem',
                    };
                    throw new FalhaMapa($motivo, (int) $codigo, in_array((int) $codigo, [400, 401, 403, 429, 498, 499], true));
                }
                $this->validarResposta($dados, $camada, (int) $query['resultRecordCount']);
                // Não devolver campos extras, mensagens/links HTML nem credenciais eventualmente ecoados.
                $feicoes = [];
                foreach ($dados['features'] as $feicao) {
                    $atributos = array_intersect_key($feicao['attributes'], array_flip($camada['campos']));
                    foreach ($atributos as $valor) {
                        if ($valor !== null && ! is_scalar($valor)) {
                            throw new FalhaMapa('schema_incompativel', 200);
                        }
                    }
                    if ($camada['chave'] === 'rib' && (string) ($atributos['nivel_acesso'] ?? '') !== '1') {
                        throw new FalhaMapa('publicidade_incompativel', 200, true);
                    }
                    $feicoes[] = ['attributes' => $atributos, 'geometry' => is_array($feicao['geometry'] ?? null) ? $feicao['geometry'] : null];
                }

                return $this->resposta($feicoes === [] ? 'nao_encontrado' : 'sucesso', 200, [
                    'features' => $feicoes, 'spatialReference' => is_array($dados['spatialReference'] ?? null) ? $dados['spatialReference'] : null,
                    'exceededTransferLimit' => (bool) ($dados['exceededTransferLimit'] ?? false),
                    'recebidas' => count($dados['features']), 'tamanho_pagina' => (int) $query['resultRecordCount'],
                ]);
            }
        } catch (ValidationException|\InvalidArgumentException) {
            return $this->resposta('erro_participante', 0, ['erro' => 'entrada_invalida'], true);
        } catch (FalhaMapa $e) {
            return $this->resposta('retry', $e->http, ['erro' => $e->motivo], $e->neutra);
        }

        return $this->resposta('retry', 0, ['erro' => 'erro_origem']);
    }

    private function validarResposta(array $dados, array $camada, int $limite): void
    {
        if (! isset($dados['features']) || ! is_array($dados['features']) || ! array_is_list($dados['features'])
            || count($dados['features']) > $limite
            || (isset($dados['exceededTransferLimit']) && ! is_bool($dados['exceededTransferLimit']))) {
            throw new FalhaMapa('schema_incompativel', 200);
        }
        foreach ($dados['features'] as $feicao) {
            if (! is_array($feicao) || ! is_array($feicao['attributes'] ?? null)) {
                throw new FalhaMapa('schema_incompativel', 200);
            }
            $id = $feicao['attributes'][$camada['id']] ?? null;
            if ((! is_int($id) && ! (is_string($id) && ctype_digit($id))) || (float) $id < 0) {
                throw new FalhaMapa('schema_incompativel', 200);
            }
        }
    }

    private function resposta(string $status, int $codigo, array $raw, bool $neutra = false): RespostaProvider
    {
        return new RespostaProvider($status, $codigo, $raw, billable: false, price: 0.0, origemRespondeu: $neutra ? true : null);
    }
}

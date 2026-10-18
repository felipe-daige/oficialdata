<?php

namespace App\Services\Consultas\Onr\Mapa;

use App\Support\Egresso\Egresso;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Somente leitura nos dois hosts fixos da ONR. Sem redirecionamento, proxy pago ou cookies RI. */
final class HttpMapa
{
    public function pagina(?float $prazo = null): string
    {
        return $this->requisitar('https://mapa.onr.org.br/', null, $prazo);
    }

    public function consultar(array $camada, array $params, ?float $prazo = null): array
    {
        if (! preg_match('/^[a-zA-Z0-9_]+$/D', $camada['servico'])) {
            throw new FalhaMapa('configuracao_invalida', neutra: true);
        }
        $corpo = $this->requisitar(CatalogoCamadas::BASE.$camada['servico'].'/FeatureServer/0/query', $params, $prazo);
        try {
            $dados = json_decode($corpo, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new FalhaMapa('resposta_invalida', 200);
        }
        if (! is_array($dados)) {
            throw new FalhaMapa('resposta_invalida', 200);
        }

        return $dados;
    }

    private function requisitar(string $url, ?array $params, ?float $prazo): string
    {
        if (! config('onr_mapa.ativo', false)) {
            throw new FalhaMapa('integracao_desativada', neutra: true);
        }
        $saida = Egresso::para('onr_mapa');
        if ($saida->recusa() || $saida->tipo !== 'direto') {
            // A sobreposição operacional não autoriza gasto para esta integração.
            throw new FalhaMapa('egresso_nao_gratuito', neutra: true);
        }
        $restante = $prazo === null ? 25.0 : $prazo - microtime(true);
        if ($restante <= 0) {
            throw new FalhaMapa('prazo_global', neutra: true);
        }
        $maximo = min(6_000_000, max(1024, (int) config('onr_mapa.max_bytes', 3_000_000)));
        $http = $saida->aplicar(Http::withHeaders([
            'Referer' => 'https://mapa.onr.org.br/',
            'User-Agent' => 'OficialData-Mapa/1.0 (+https://oficialdata.com.br)',
        ])->connectTimeout(min(3, $restante))->timeout(min($restante, 15, max(1, (int) config('onr_mapa.timeout', 8))))
            ->withOptions([
                'allow_redirects' => false,
                'on_headers' => static function ($resposta) use ($maximo) {
                    if ((int) $resposta->getHeaderLine('Content-Length') > $maximo) {
                        throw new FalhaMapa('resposta_muito_grande');
                    }
                },
                'progress' => static function ($total, $recebidos) use ($maximo) {
                    if ($recebidos > $maximo || $total > $maximo) {
                        throw new FalhaMapa('resposta_muito_grande');
                    }
                },
            ]));
        try {
            $resposta = $params === null ? $http->get($url) : $http->asForm()->post($url, $params);
        } catch (FalhaMapa $e) {
            throw $e;
        } catch (ConnectionException) {
            throw new FalhaMapa('falha_transporte');
        } catch (\GuzzleHttp\Exception\GuzzleException) {
            throw new FalhaMapa('falha_transporte');
        }
        $codigo = $resposta->status();
        if ($codigo === 403 || $codigo === 401) {
            throw new FalhaMapa('acesso_recusado', $codigo, true);
        }
        if ($codigo === 429) {
            throw new FalhaMapa('limite_origem', $codigo, true);
        }
        if ($codigo >= 300 && $codigo < 400) {
            throw new FalhaMapa('redirecionamento_recusado', $codigo, true);
        }
        if (! $resposta->successful()) {
            throw new FalhaMapa('falha_http', $codigo);
        }
        if (strlen($resposta->body()) > $maximo) {
            throw new FalhaMapa('resposta_muito_grande', $codigo);
        }

        return $resposta->body();
    }
}

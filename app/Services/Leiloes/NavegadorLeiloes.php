<?php

namespace App\Services\Leiloes;

use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class NavegadorLeiloes
{
    private array $config;

    private float $proximo = 0;

    private bool $recusada = false;

    public function __construct(string|array $fonte)
    {
        $this->config = is_array($fonte) ? $fonte : config("leiloes.fontes.{$fonte}", []);
    }

    public function pagina(string $url): string
    {
        if ($this->recusada) {
            throw new ColetaRecusada('Coleta interrompida pela fonte.');
        }

        for ($salto = 0; $salto <= 5; $salto++) {
            $this->validar($url);
            $espera = $this->proximo - hrtime(true) / 1e9;
            if ($espera > 0) {
                usleep((int) ceil($espera * 1e6));
            }
            try {
                $resposta = Http::withoutRedirecting()
                    ->withUserAgent('Mozilla/5.0 (compatible; LeitorLeiloes/1.0)')
                    ->timeout(20)->get($url);
            } catch (ConnectionException) {
                throw new RuntimeException('Falha de conexão com a fonte.');
            } finally {
                $this->proximo = hrtime(true) / 1e9 + max(1, $this->config['pausa'] ?? 1);
            }

            $status = $resposta->status();
            if (in_array($status, [403, 429], true)) {
                $this->recusada = true;
                throw new ColetaRecusada("Coleta recusada (HTTP {$status}).");
            }
            if ($status === 200) {
                return $resposta->body();
            }
            $destino = $resposta->header('Location');
            if (! in_array($status, [301, 302, 303, 307, 308], true) || ! $destino) {
                throw new RuntimeException("Falha na leitura (HTTP {$status}).");
            }
            $url = (string) UriResolver::resolve(new Uri($url), new Uri($destino));
        }

        throw new RuntimeException('Excesso de redirecionamentos.');
    }

    private function validar(string $url): void
    {
        $partes = parse_url($url);
        if (($partes['scheme'] ?? '') !== 'https'
            || ! in_array($partes['host'] ?? '', $this->config['hosts'] ?? [], true)
            || isset($partes['user']) || isset($partes['port'])
            || preg_match('~[\x00-\x20\\\\]~', $url)) {
            throw new RuntimeException('URL fora da fonte.');
        }

        $caminho = rawurldecode($partes['path'] ?? '/');
        if (preg_match('~(?:^|/)\.{1,2}(?:/|$)|[\\\\%]~', $caminho)) {
            throw new RuntimeException('Caminho ambíguo.');
        }
        foreach ($this->config['proibidos'] as $prefixo) {
            if (str_starts_with('/'.ltrim($caminho, '/'), $prefixo)) {
                throw new RuntimeException('Caminho proibido pela fonte.');
            }
        }
        foreach ($this->config['queries_proibidas'] as $parametro) {
            if (str_contains(rawurldecode($partes['query'] ?? ''), $parametro)) {
                throw new RuntimeException('Parâmetro proibido pela fonte.');
            }
        }
    }
}

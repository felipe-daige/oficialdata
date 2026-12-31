<?php

namespace App\Services\ListasPublicas;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Baixa os arquivos de uma lista pública para o diretório de trabalho.
 *
 * GET simples, sem credencial: as origens são downloads abertos (as quatro primeiras medidas da VPS em
 * 07/12/2026, IPv4 direto). Falha de rede ou status ≠ 200 derruba a carga inteira, e a versão
 * publicada anterior continua no ar.
 *
 * URL com `{AAAAMM}` é arquivo mensal (PEP): vale o último mês publicado.
 */
class OrigemListasPublicas
{
    private const MESES_ATRAS = 6;

    /**
     * @return array{arquivos: array<string,string>, bytes: int, modificado: ?string}
     */
    public function baixar(string $lista, string $diretorio): array
    {
        $urls = (array) config("listas_publicas.origens.{$lista}", []);

        if ($urls === []) {
            throw new RuntimeException("Lista sem origem configurada: {$lista}.");
        }

        $arquivos = [];
        $bytes = 0;
        $modificado = null;

        foreach ($urls as $nome => $url) {
            $destino = $diretorio.'/'.$nome;

            $resposta = str_contains($url, '{AAAAMM}')
                ? $this->ultimoMes($lista, $nome, $url, $destino)
                : $this->get($url, $destino);

            if (! $resposta->successful()) {
                throw new RuntimeException("Download de {$nome} ({$lista}) devolveu HTTP {$resposta->status()}.");
            }

            // Com `sink`, o corpo vai para o arquivo; no fake de teste ele volta só na resposta.
            if (! is_file($destino) || filesize($destino) === 0) {
                file_put_contents($destino, $resposta->body());
            }

            $tamanho = (int) filesize($destino);
            if ($tamanho === 0) {
                throw new RuntimeException("Download de {$nome} ({$lista}) veio vazio.");
            }

            $arquivos[$nome] = $destino;
            $bytes += $tamanho;

            if (($lm = $resposta->header('Last-Modified')) !== '' && ($ts = strtotime($lm)) !== false) {
                $modificado = max($modificado ?? '', gmdate('Y-m-d', $ts));
            }
        }

        return ['arquivos' => $arquivos, 'bytes' => $bytes, 'modificado' => $modificado];
    }

    private function get(string $url, string $destino): Response
    {
        return Http::timeout((int) config('listas_publicas.download.timeout', 600))
            ->withHeaders(['User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) OficialData listas publicas'])
            ->withOptions(['sink' => $destino, 'force_ip_resolve' => 'v4'])
            ->get($url);
    }

    /**
     * Tenta o mês corrente (São Paulo) e recua até {@see self::MESES_ATRAS} meses enquanto a origem
     * responde 403 ou 404, que é como o portal diz "ainda não publicado". Outro erro volta na hora.
     */
    private function ultimoMes(string $lista, string $nome, string $url, string $destino): Response
    {
        $mes = now('America/Sao_Paulo')->startOfMonth();

        for ($i = 0; $i <= self::MESES_ATRAS; $i++) {
            $resposta = $this->get(str_replace('{AAAAMM}', $mes->format('Ym'), $url), $destino);

            if (! in_array($resposta->status(), [403, 404], true)) {
                return $resposta;
            }

            File::delete($destino);              // o `sink` gravou o corpo do erro
            $mes->subMonth();
        }

        throw new RuntimeException("Download de {$nome} ({$lista}): nenhum mês publicado nos últimos ".self::MESES_ATRAS." (HTTP {$resposta->status()}).");
    }
}

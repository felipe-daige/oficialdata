<?php

namespace App\Services\ListasPublicas;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Baixa os arquivos de uma lista pública para o diretório de trabalho.
 *
 * GET simples, sem credencial: as quatro origens são downloads abertos (medido da VPS em
 * 07/12/2026, IPv4 direto). Falha de rede ou status ≠ 200 derruba a carga inteira, e a versão
 * publicada anterior continua no ar.
 */
class OrigemListasPublicas
{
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

            $resposta = Http::timeout((int) config('listas_publicas.download.timeout', 600))
                ->withHeaders(['User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) OficialData listas publicas'])
                ->withOptions(['sink' => $destino, 'force_ip_resolve' => 'v4'])
                ->get($url);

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
}

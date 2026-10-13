<?php

namespace App\Services\Pgfn;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Onde moram os zips da PGFN, e como baixá-los.
 *
 * Não há listagem de diretório: a descoberta testa por `HEAD` a pasta dos trimestres recentes, do
 * mais novo para o mais velho, e fica com a primeira em que o zip do não previdenciário existe.
 */
class OrigemDadosAbertosPgfn
{
    /** Pasta do trimestre mais recente publicado (`2026_trimestre_02`), ou null. */
    public function ultimoTrimestre(): ?string
    {
        $data = CarbonImmutable::now('America/Sao_Paulo');
        $arquivo = (string) collect(config('pgfn.arquivos'))->first();

        for ($i = 0; $i <= (int) config('pgfn.origem.trimestres_para_tras', 4); $i++) {
            $alvo = $data->subQuarters($i);
            $pasta = sprintf('%d_trimestre_%02d', $alvo->year, $alvo->quarter);

            $resposta = Http::timeout(30)->head($this->url($pasta, $arquivo));

            if ($resposta->successful()) {
                return $pasta;
            }
        }

        return null;
    }

    /** @return int bytes gravados */
    public function baixar(string $trimestre, string $arquivo, string $destino): int
    {
        $resposta = Http::timeout((int) config('pgfn.origem.timeout', 1800))
            ->sink($destino)
            ->get($this->url($trimestre, $arquivo));

        if (! $resposta->successful()) {
            throw new RuntimeException("A PGFN respondeu {$resposta->status()} para {$trimestre}/{$arquivo}.");
        }

        $esperado = (int) $resposta->header('Content-Length');
        $gravado = (int) filesize($destino);

        if ($esperado > 0 && $gravado !== $esperado) {
            throw new RuntimeException("Download truncado de {$arquivo}: {$gravado} de {$esperado} bytes.");
        }

        return $gravado;
    }

    private function url(string $trimestre, string $arquivo): string
    {
        return rtrim((string) config('pgfn.origem.base_url'), '/')."/{$trimestre}/{$arquivo}";
    }
}

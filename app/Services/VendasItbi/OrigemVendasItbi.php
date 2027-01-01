<?php

namespace App\Services\VendasItbi;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/** Descobre e baixa os arquivos mais recentes de cada prefeitura. Downloads abertos, sem credencial. */
class OrigemVendasItbi
{
    private const TENTATIVAS = 4;

    private const MESES = ['janeiro' => 1, 'fevereiro' => 2, 'marco' => 3, 'abril' => 4, 'maio' => 5, 'junho' => 6, 'julho' => 7,
        'agosto' => 8, 'setembro' => 9, 'outubro' => 10, 'novembro' => 11, 'dezembro' => 12];

    /** @return list<string> caminhos locais, do mais antigo ao mais novo */
    public function baixar(string $cidade, string $diretorio): array
    {
        $saida = [];
        foreach ($cidade === 'sao_paulo' ? $this->saoPaulo() : $this->ckan($cidade) as $i => $url) {
            $destino = "{$diretorio}/{$i}";
            $this->arquivo($url, $destino);
            $saida[] = $destino;
        }

        return $saida;
    }

    /**
     * A planilha do ano corrente troca de nome a cada publicação: `GUIAS DE ITBI PAGAS (30122026).xlsx`. A do ano
     * fechado mantém a última data ou só o ano. Os dois mais novos cobrem sempre 12 meses.
     *
     * @return list<string>
     */
    private function saoPaulo(): array
    {
        $html = $this->texto((string) config('vendas_itbi.cidades.sao_paulo.origem'));
        preg_match_all('/href="([^"]+\.xlsx[^"]*)"/i', $html, $achados);
        $porData = [];
        foreach (array_unique($achados[1]) as $href) {
            $url = str_replace(' ', '%20', html_entity_decode($href));
            $nome = rawurldecode(basename((string) parse_url($url, PHP_URL_PATH)));
            if (! preg_match('/^guias.de.itbi.pagas/i', $nome)) {
                continue;
            }
            $data = match (true) {
                (bool) preg_match('/(\d{2})(\d{2})(20\d{2})/', $nome, $m) => "{$m[3]}-{$m[2]}-{$m[1]}",
                (bool) preg_match('/(20\d{2})/', $nome, $m) => ((int) $m[1] + 1).'-01-31',
                default => null,
            };
            if ($data !== null) {
                $porData[$data] = $url;
            }
        }
        ksort($porData);
        if (count($porData) < 2) {
            throw new RuntimeException('A página da Prefeitura de São Paulo não mostrou as planilhas do ITBI.');
        }

        return array_values(array_slice($porData, -2));
    }

    /** @return list<string> */
    private function ckan(string $cidade): array
    {
        $config = (array) config("vendas_itbi.cidades.{$cidade}");
        $porMes = [];
        foreach ((array) data_get(json_decode($this->texto((string) $config['api']), true), 'result.resources', []) as $r) {
            $nome = Str::ascii(Str::lower((string) ($r['name'] ?? '')));
            // "2026 - Novembro - ITBI Relatórios" (BH) ou "ITBI 2026" (Porto Alegre). O acumulado "01/2008 a 05/2024" fica fora.
            if (! in_array(strtoupper((string) ($r['format'] ?? '')), ['CSV', 'ZIP'], true) || str_contains($nome, ' a ')
                || ! preg_match('/\b(20\d{2})\b/', $nome, $ano)) {
                continue;
            }
            $mes = collect(self::MESES)->first(fn (int $n, string $m) => str_contains($nome, $m), 0);
            $porMes[sprintf('%s-%02d', $ano[1], $mes)] = (string) $r['url'];
        }
        ksort($porMes);
        if (count($porMes) < (int) $config['arquivos']) {
            throw new RuntimeException("O portal de {$config['nome']} listou menos arquivos que o esperado.");
        }

        return array_values(array_slice($porMes, -(int) $config['arquivos']));
    }

    private function texto(string $url): string
    {
        $r = $this->http()->get($url);
        if (! $r->successful() || $r->body() === '') {
            throw new RuntimeException("A origem do ITBI respondeu HTTP {$r->status()}.");
        }

        return $r->body();
    }

    /** O portal de BH às vezes devolve uma página HTML com 200 no lugar do CSV: espera e tenta de novo. */
    private function arquivo(string $url, string $destino): void
    {
        for ($i = 1; $i <= self::TENTATIVAS; $i++) {
            $r = $this->http()->withOptions(['sink' => $destino])->get($url);
            // No fake de teste o `sink` não grava: o corpo volta só na resposta.
            if (! is_file($destino) || filesize($destino) === 0) {
                file_put_contents($destino, $r->body());
            }
            $inicio = ltrim((string) file_get_contents($destino, length: 200), "\xEF\xBB\xBF \r\n\t");
            if ($r->successful() && $inicio !== '' && ! str_starts_with($inicio, '<')) {
                return;
            }
            @unlink($destino);
            usleep((int) config('vendas_itbi.espera_retentativa_ms') * 1000 * $i);
        }

        throw new RuntimeException('Um arquivo do ITBI não veio depois de '.self::TENTATIVAS.' tentativas.');
    }

    private function http(): \Illuminate\Http\Client\PendingRequest
    {
        return Http::timeout((int) config('vendas_itbi.timeout'))->withOptions(['force_ip_resolve' => 'v4'])
            ->withHeaders(['User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) OficialData dados abertos']);
    }
}

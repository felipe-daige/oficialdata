<?php

namespace App\Services\Leiloes;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class PosicaoGeoSampa
{
    /** @return array{lat: float, lon: float, posicao: 'lote'|'quadra'}|null */
    public function localizar(array $imovel): ?array
    {
        $sql = (string) ($imovel['contribuinte'] ?? '');
        $rua = self::logradouro((string) ($imovel['logradouro'] ?? ''));
        $numero = ltrim(trim((string) ($imovel['numero'] ?? '')), '0');

        try {
            if (preg_match('/^\d{10,11}$/D', $sql)) {
                $quadra = "cd_setor_fiscal='".substr($sql, 0, 3)."' AND cd_quadra_fiscal='".substr($sql, 3, 3)."'";
                $exato = $this->buscar($quadra." AND cd_lote='".substr($sql, 6, 4)."'");
                if ($exato !== []) {
                    return $this->centro($exato, 'lote');
                }

                // No condomínio vertical o SQL da unidade pode faltar na camada de lotes.
                $lotes = $this->buscar($quadra);
                $mesmaPorta = array_filter($lotes, function ($lote) use ($rua, $numero) {
                    $p = $lote['properties'];

                    return $rua !== '' && $numero !== ''
                        && ltrim((string) ($p['cd_numero_porta'] ?? ''), '0') === $numero
                        && self::logradouro($p['nm_logradouro_completo'] ?? '') === $rua;
                });

                if ($mesmaPorta || $lotes) {
                    return $mesmaPorta ? $this->centro($mesmaPorta, 'lote') : $this->centro($lotes, 'quadra');
                }
            }

            if ($rua === '' || ! ctype_digit($numero)) {
                return null;
            }
            // A prefeitura abrevia títulos ("R DR ZUQUIM"): busca pela última palavra e compara a rua já normalizada.
            $literal = str_replace(["'", '%', '_'], ["''", '', ''], Str::afterLast($rua, ' '));
            $lotes = array_filter($this->buscar("nm_logradouro_completo LIKE '%{$literal}' AND cd_numero_porta='{$numero}'"),
                fn ($lote) => self::logradouro((string) ($lote['properties']['nm_logradouro_completo'] ?? '')) === $rua);
            $quadras = [];
            foreach ($lotes as $lote) {
                $p = $lote['properties'];
                if (! isset($p['cd_setor_fiscal'], $p['cd_quadra_fiscal'])) {
                    return null;
                }
                $quadras[$p['cd_setor_fiscal'].'-'.$p['cd_quadra_fiscal']] = true;
            }

            if ($quadras) {
                return count($quadras) === 1 ? $this->centro($lotes, 'lote') : null;
            }

            return $this->vizinho($rua, $literal, (int) $numero);
        } catch (Throwable) {
            // Falha temporária ou GeoJSON inválido. A próxima carga tenta de novo.
            return null;
        }
    }

    /** Prédio fora da camada de lotes: o ponto vai para a porta mais próxima da mesma rua, como aproximado. */
    private function vizinho(string $rua, string $literal, int $numero): ?array
    {
        $portas = implode(',', array_map(fn ($n) => "'{$n}'", range(max(1, $numero - 60), $numero + 60)));
        $lotes = array_values(array_filter($this->buscar("nm_logradouro_completo LIKE '%{$literal}' AND cd_numero_porta IN ({$portas})"),
            fn ($lote) => self::logradouro((string) ($lote['properties']['nm_logradouro_completo'] ?? '')) === $rua));
        $setores = array_unique(array_map(fn ($lote) => $lote['properties']['cd_setor_fiscal'] ?? '', $lotes));
        // Ruas de mesmo nome em bairros distantes caem em setores diferentes: sem certeza, sem ponto.
        if (count($setores) !== 1) {
            return null;
        }
        usort($lotes, fn ($a, $b) => abs((int) $a['properties']['cd_numero_porta'] - $numero) <=> abs((int) $b['properties']['cd_numero_porta'] - $numero));

        return $this->centro([$lotes[0]], 'quadra');
    }

    public static function logradouro(string $texto): string
    {
        $texto = Str::squish(str_replace(['.', '’'], [' ', "'"], Str::upper(Str::ascii($texto))));
        [$tipo, $nome] = array_pad(explode(' ', $texto, 2), 2, '');
        $abreviacoes = ['RUA' => 'R', 'AVENIDA' => 'AV', 'PRACA' => 'PC', 'ALAMEDA' => 'AL',
            'TRAVESSA' => 'TV', 'ESTRADA' => 'EST', 'RODOVIA' => 'ROD', 'LARGO' => 'LR'];

        // Títulos como a prefeitura escreve, e "de/da/do" que um lado costuma omitir.
        $titulos = ['DOUTOR' => 'DR', 'DOUTORA' => 'DRA', 'PROFESSOR' => 'PROF', 'PROFESSORA' => 'PROFA', 'CONSELHEIRO' => 'CONS', 'PADRE' => 'PDE', 'PE' => 'PDE', 'CORONEL' => 'CEL',
            'GENERAL' => 'GAL', 'GEN' => 'GAL', 'CAPITAO' => 'CAP', 'MAJOR' => 'MAJ', 'TENENTE' => 'TTE', 'TEN' => 'TTE', 'SARGENTO' => 'SGT', 'ENGENHEIRO' => 'ENG', 'COMENDADOR' => 'COM', 'COMEND' => 'COM',
            'MARECHAL' => 'MAL', 'BRIGADEIRO' => 'BRIG', 'SENADOR' => 'SEN', 'DEPUTADO' => 'DEP', 'PRESIDENTE' => 'PRES', 'DOM' => 'D', 'DONA' => 'D', 'SANTO' => 'STO', 'SANTA' => 'STA', 'SAO' => 'S', 'BARAO' => 'BR', 'NOSSA' => 'NSRA', 'SENHORA' => '', 'MINISTRO' => 'MIN',
            'VISCONDE' => 'VISC', 'MARQUES' => 'MARQ', 'DESEMBARGADOR' => 'DESEM', 'CONEGO' => 'CON', 'CONDE' => 'CD', 'MONSENHOR' => 'MONS', 'VEREADOR' => 'VER', 'DE' => '', 'DA' => '', 'DO' => '', 'DOS' => '', 'DAS' => '', 'E' => ''];
        $nome = Str::squish(implode(' ', array_map(fn ($p) => $titulos[$p] ?? $p, explode(' ', $nome))));

        return trim(($abreviacoes[$tipo] ?? $tipo).' '.$nome);
    }

    private function buscar(string $filtro): array
    {
        $resposta = Http::acceptJson()->withoutRedirecting()->timeout((int) config('leiloes.geosampa.timeout', 20))
            ->get(config('leiloes.geosampa.url'), [
                'service' => 'WFS', 'version' => '2.0.0', 'request' => 'GetFeature',
                'typeNames' => 'geoportal:lote_cidadao', 'outputFormat' => 'application/json',
                'srsName' => 'EPSG:4326', 'cql_filter' => $filtro,
            ]);
        $corpo = $resposta->json();
        // ExceptionReport também vem com HTTP 200. Uma página truncada pode esconder outra quadra.
        if (! $resposta->ok() || ($corpo['type'] ?? null) !== 'FeatureCollection'
            || ! is_array($corpo['features'] ?? null)
            || (int) ($corpo['numberMatched'] ?? $corpo['totalFeatures'] ?? 0) > count($corpo['features'])) {
            throw new \RuntimeException('Resposta incompleta do GeoSampa.');
        }

        return $corpo['features'];
    }

    /** Centro da caixa que envolve os polígonos, em longitude e latitude. */
    private function centro(array $lotes, string $precisao): ?array
    {
        $oeste = $sul = INF;
        $leste = $norte = -INF;
        foreach ($lotes as $lote) {
            $geometria = $lote['geometry'];
            $poligonos = match ($geometria['type']) {
                'Polygon' => [$geometria['coordinates']],
                'MultiPolygon' => $geometria['coordinates'],
                default => [],
            };
            foreach ($poligonos as $poligono) {
                foreach ($poligono[0] as [$x, $y]) {
                    $oeste = min($oeste, $x);
                    $leste = max($leste, $x);
                    $sul = min($sul, $y);
                    $norte = max($norte, $y);
                }
            }
        }
        $lat = ($sul + $norte) / 2;
        $lon = ($oeste + $leste) / 2;
        if (! is_finite($lat) || ! is_finite($lon) || $lat < -24.05 || $lat > -23.33 || $lon < -46.85 || $lon > -46.35) {
            return null;
        }

        return ['lat' => round($lat, 6), 'lon' => round($lon, 6), 'posicao' => $precisao];
    }
}

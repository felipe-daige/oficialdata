<?php

namespace App\Services\Investigacao;

use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/** Recorte rural de uma ficha. O CAR descreve a área e não identifica seu titular. */
final class RuralLoteEstudio
{
    public function ler(array $dados): ?array
    {
        $fonte = function (string $chave) use ($dados): array {
            $bloco = $dados[$chave] ?? [];
            if (! is_array($bloco) || isset($dados['_fontes_erro'][$chave]) || ! empty($bloco['nada_consta'])) {
                return [];
            }

            $estado = strtoupper((string) ($bloco['status_consulta'] ?? $bloco['status'] ?? ''));

            return in_array($estado, ['', 'SUCESSO', 'POSITIVA'], true) ? $bloco : [];
        };

        $car = $fonte('car_imovel');
        $demonstrativo = $fonte('car_demonstrativo');
        $ccir = $fonte('sncr_ccir');
        $cafir = $fonte('cafir_imovel');
        $sigef = $fonte('sigef_parcelas');
        $detalhe = $fonte('sigef_detalhes_parcela');
        if (! ($car || $demonstrativo || $ccir || $cafir || $sigef || $detalhe)) {
            return null;
        }

        // Uma ficha pode ter mais de um imóvel. Identificadores conflitantes
        // impedem atribuir o titular ou as sobreposições ao contorno errado.
        if ($this->divergem($car['identificadores']['car'] ?? null, $demonstrativo['identificadores']['car'] ?? null)
            || $this->divergem($ccir['identificadores']['codigo_imovel'] ?? null, $cafir['identificadores']['codigo_imovel_rural'] ?? null)) {
            return null;
        }

        $imoveis = [];
        if ($car || $demonstrativo || $ccir || $cafir) {
            $imoveis[] = $this->cadastro($car, $demonstrativo, $ccir, $cafir);
        }

        // O mesmo detentor pode ter várias fazendas. Só o UUID liga uma parcela ao seu detalhe.
        $parcelas = [];
        foreach ($sigef['parcelas'] ?? [] as $parcela) {
            if (! is_array($parcela)) {
                continue;
            }
            $codigo = $this->codigo($parcela);
            $detentor = $parcela['detentor']['nome'] ?? $parcela['detentor'] ?? null;
            $parcelas[$codigo ?? count($parcelas)] = [
                'codigo' => $codigo,
                'nome' => $parcela['nome'] ?? null,
                'titulares' => is_string($detentor) && preg_match('/\pL/u', $detentor) ? [$detentor] : [],
                'area' => $parcela['area_ha'] ?? null,
                'sigef' => 'Certificada',
            ];
        }
        if ($detalhe) {
            $codigo = $this->codigo($detalhe);
            $titulares = array_column($detalhe['detentores'] ?? [], 'nome');
            $parcelas[$codigo ?? count($parcelas)] = array_filter([
                'codigo' => $codigo,
                'nome' => $detalhe['denominacao'] ?? null,
                'titulares' => $titulares,
                'municipio' => $detalhe['municipio'] ?? null,
                'uf' => $detalhe['uf'] ?? null,
                'area' => $detalhe['area'] ?? null,
                'sigef' => $detalhe['situacao_parcela'] ?? null,
                'registro' => $detalhe['registro_situacao'] ?? null,
                'detalhada' => true,
            ], filled(...)) + ($parcelas[$codigo] ?? []);
        }

        return [
            'imoveis' => array_merge($imoveis, array_values($parcelas)),
            'mais_paginas' => (bool) ($sigef['tem_mais_paginas'] ?? false),
        ];
    }

    private function divergem(?string $a, ?string $b): bool
    {
        $limpar = fn (string $id) => preg_replace('/[^A-Z0-9]/', '', strtoupper($id));

        return filled($a) && filled($b) && $limpar($a) !== $limpar($b);
    }

    private function codigo(array $parcela): ?string
    {
        $codigo = $parcela['codigo_parcela'] ?? '';

        return is_string($codigo) && Str::isUuid($codigo) ? strtolower($codigo) : null;
    }

    private function cadastro(array $car, array $demonstrativo, array $ccir, array $cafir): array
    {
        $ambiental = $car['dados'] ?? [];
        $demonstrado = $demonstrativo['dados'] ?? [];
        $rural = $ccir['dados'] ?? [];
        $fiscal = $cafir['dados'] ?? [];
        $titulares = array_column($rural['titulares'] ?? [], 'nome');
        $municipio = $ambiental['municipio'] ?? $demonstrado['municipio'] ?? $fiscal['endereco']['municipio'] ?? null;

        return [
            'nome' => $rural['denominacao_imovel'] ?? $fiscal['nome_imovel'] ?? null,
            'titulares' => $titulares ?: array_values(array_filter([$fiscal['titular']['nome'] ?? null])),
            'municipio' => $municipio,
            'uf' => $ambiental['uf'] ?? $demonstrado['uf'] ?? $fiscal['endereco']['uf'] ?? null,
            'area' => $ambiental['area'] ?? $demonstrado['area'] ?? $rural['area_total_ha'] ?? $fiscal['area'] ?? null,
            'car' => $ambiental['status_cadastro'] ?? $demonstrado['situacao'] ?? null,
            'cafir' => $fiscal['situacao_cadastral'] ?? null,
            'geometria' => $this->geometria($car['geometria'] ?? null),
            'sem_sobreposicao' => $this->semSobreposicao($demonstrado),
            'ccir' => $ccir ? [
                'numero' => $ccir['identificadores']['numero_ccir'] ?? null,
                'situacao' => $rural['situacao_ccir'] ?? null,
                'pagamento' => $rural['situacao_pagamento'] ?? null,
                'sede' => implode('/', array_filter([$rural['municipio_sede'] ?? null, $rural['uf'] ?? null])),
            ] : null,
        ];
    }

    private function semSobreposicao(array $dados): bool
    {
        foreach (['outros_imoveis', 'terra_indigena', 'unidade_conservacao', 'assentamento'] as $tipo) {
            $area = $dados['sobreposicao_'.$tipo] ?? null;
            if (! is_numeric($area) || (float) $area !== 0.0) {
                return false;
            }
        }

        return true;
    }

    /** Apenas contornos do CAR, dentro do mesmo limite aplicado pelo provider. */
    private function geometria(mixed $geo): ?array
    {
        if (! is_array($geo) || ! in_array($geo['type'] ?? '', ['Polygon', 'MultiPolygon'], true)) {
            return null;
        }
        $coordenadas = $geo['coordinates'] ?? null;
        if (! is_array($coordenadas) || ! array_is_list($coordenadas) || ! $coordenadas) {
            return null;
        }
        $limite = (int) config('consultas.providers.sicar_wfs.max_vertices', 5000);
        foreach ($geo['type'] === 'Polygon' ? [$coordenadas] : $coordenadas as $poligono) {
            if (! is_array($poligono) || ! $poligono || ! array_is_list($poligono)) {
                return null;
            }
            foreach ($poligono as $anel) {
                if (! is_array($anel) || ! array_is_list($anel) || count($anel) < 4 || $anel[0] !== end($anel)) {
                    return null;
                }
                foreach ($anel as $xy) {
                    if (--$limite < 0 || ! is_array($xy) || ! array_is_list($xy) || count($xy) !== 2
                        || ! is_numeric($xy[0]) || ! is_numeric($xy[1]) || abs($xy[0]) > 180 || abs($xy[1]) > 90) {
                        return null;
                    }
                }
            }
        }

        return Arr::only($geo, ['type', 'coordinates']);
    }
}

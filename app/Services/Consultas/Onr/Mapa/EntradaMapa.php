<?php

namespace App\Services\Consultas\Onr\Mapa;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class EntradaMapa
{
    private function __construct(public readonly array $dados) {}

    public static function validar(array $entrada, CatalogoCamadas $catalogo): self
    {
        $dados = Validator::make($entrada, [
            'modo' => ['required', Rule::in(['ponto', 'area', 'identificador'])],
            'camadas' => ['required', 'array', 'min:1', 'max:'.(int) config('onr_mapa.max_camadas', 6)],
            'camadas.*' => ['required', 'string', 'max:50'],
            'latitude' => ['required_if:modo,ponto', 'nullable', 'numeric', 'between:-34,6'],
            'longitude' => ['required_if:modo,ponto', 'nullable', 'numeric', 'between:-74,-34'],
            'raio_metros' => ['nullable', 'integer', 'min:0', 'max:'.(int) config('onr_mapa.raio_max_metros', 500)],
            'area' => ['required_if:modo,area', 'nullable', 'array:xmin,ymin,xmax,ymax'],
            'area.xmin' => ['required_if:modo,area', 'numeric', 'between:-74,-34'],
            'area.xmax' => ['required_if:modo,area', 'numeric', 'between:-74,-34'],
            'area.ymin' => ['required_if:modo,area', 'numeric', 'between:-34,6'],
            'area.ymax' => ['required_if:modo,area', 'numeric', 'between:-34,6'],
            'identificador' => ['required_if:modo,identificador', 'nullable', 'array:tipo,valor'],
            'identificador.tipo' => ['required_if:modo,identificador', Rule::in(['cnm', 'matricula', 'parcela_sigef', 'ccir', 'certificado_snci'])],
            'identificador.valor' => ['required_if:modo,identificador', 'string', 'min:1', 'max:100', 'regex:/^[\pL\pN .\/\-]+$/u'],
            'filtros' => ['nullable', 'array:uf,ibge,cns'],
            'filtros.uf' => ['nullable', 'string', 'regex:/^[A-Z]{2}$/D'],
            'filtros.ibge' => ['nullable', 'string', 'regex:/^\d{7}$/D'],
            'filtros.cns' => ['nullable', 'string', 'regex:/^\d{6}$/D'],
        ])->validate();

        try {
            $camadas = $catalogo->selecionar($dados['camadas']);
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['camadas' => $e->getMessage()]);
        }
        foreach ($camadas as $camada) {
            if (! ($camada['capacidades'][$dados['modo']] ?? false)) {
                throw ValidationException::withMessages(['modo' => 'Esta operação ainda não está homologada para todas as camadas selecionadas.']);
            }
        }

        $saida = ['modo' => $dados['modo'], 'camadas' => array_column($camadas, 'chave'), 'filtros' => []];
        foreach (['uf', 'ibge', 'cns'] as $campo) {
            $valor = $dados['filtros'][$campo] ?? null;
            if ($valor === null || $valor === '') {
                continue;
            }
            foreach ($camadas as $camada) {
                if (! isset($camada['filtros'][$campo])) {
                    throw ValidationException::withMessages(['filtros.'.$campo => 'Este filtro não é suportado por todas as camadas selecionadas.']);
                }
            }
            $saida['filtros'][$campo] = $valor;
        }

        if ($dados['modo'] === 'ponto') {
            $saida += ['latitude' => (float) $dados['latitude'], 'longitude' => (float) $dados['longitude'],
                'raio_metros' => (int) ($dados['raio_metros'] ?? 50)];
        } elseif ($dados['modo'] === 'area') {
            $area = [];
            foreach (['xmin', 'ymin', 'xmax', 'ymax'] as $campo) {
                $area[$campo] = (float) $dados['area'][$campo];
            }
            $altura = ($area['ymax'] - $area['ymin']) * 111.32;
            $largura = ($area['xmax'] - $area['xmin']) * 111.32 * cos(deg2rad(($area['ymax'] + $area['ymin']) / 2));
            if ($altura <= 0 || $largura <= 0 || $altura * $largura > (float) config('onr_mapa.area_max_km2', 25)) {
                throw ValidationException::withMessages(['area' => 'Selecione uma área menor e com limites ordenados.']);
            }
            $saida['area'] = $area;
        } else {
            $identificador = $dados['identificador'];
            foreach ($camadas as $camada) {
                if (! isset($camada['identificadores'][$identificador['tipo']])) {
                    throw ValidationException::withMessages(['identificador' => 'Identificador não suportado nesta camada.']);
                }
            }
            if ($identificador['tipo'] === 'matricula' && empty($saida['filtros']['cns'])) {
                throw ValidationException::withMessages(['filtros.cns' => 'Informe o CNS do cartório para buscar matrícula.']);
            }
            $saida['identificador'] = ['tipo' => $identificador['tipo'], 'valor' => trim($identificador['valor'])];
        }

        return new self($saida);
    }

    public function parametrosArcGis(array $camada, int $offset): array
    {
        $condicoes = $camada['chave'] === 'rib' ? ['nivel_acesso = 1'] : ['1=1'];
        foreach ($this->dados['filtros'] as $tipo => $valor) {
            $condicoes[] = $camada['filtros'][$tipo]." = '".str_replace("'", "''", $valor)."'";
        }
        $params = [
            'f' => 'json', 'outFields' => implode(',', $camada['campos']), 'returnGeometry' => 'true',
            'outSR' => 4326, 'orderByFields' => $camada['id'].' ASC',
            'resultOffset' => $offset,
            'resultRecordCount' => min(200, max(1, (int) config('onr_mapa.por_pagina', 50)), $camada['maximo']),
        ];
        if ($this->dados['modo'] === 'identificador') {
            $identificador = $this->dados['identificador'];
            $condicoes[] = $camada['identificadores'][$identificador['tipo']]." = '".str_replace("'", "''", $identificador['valor'])."'";
        } else {
            $params += ['inSR' => 4326, 'spatialRel' => 'esriSpatialRelIntersects'];
            if ($this->dados['modo'] === 'ponto') {
                $params += ['geometryType' => 'esriGeometryPoint',
                    'geometry' => json_encode(['x' => $this->dados['longitude'], 'y' => $this->dados['latitude'], 'spatialReference' => ['wkid' => 4326]], JSON_THROW_ON_ERROR)];
                // Polígonos: pertencimento exato, sem buffer. Pontos: proximidade publicada.
                if ($camada['tipo'] === 'ponto' && $this->dados['raio_metros'] > 0) {
                    $params += ['distance' => $this->dados['raio_metros'], 'units' => 'esriSRUnit_Meter'];
                }
            } else {
                $params += ['geometryType' => 'esriGeometryEnvelope',
                    'geometry' => json_encode([...$this->dados['area'], 'spatialReference' => ['wkid' => 4326]], JSON_THROW_ON_ERROR)];
            }
        }
        $params['where'] = implode(' AND ', $condicoes);

        return $params;
    }
}

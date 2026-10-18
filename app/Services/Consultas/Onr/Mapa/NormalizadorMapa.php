<?php

namespace App\Services\Consultas\Onr\Mapa;

final class NormalizadorMapa
{
    public function __construct(private GeometriaMapa $geometria) {}

    public function normalizar(array $camada, array $raw, EntradaMapa $entrada): array
    {
        $saida = [];
        foreach ($raw['features'] as $feicao) {
            $a = $feicao['attributes'];
            $id = $camada['chave'].':'.$a[$camada['id']];
            if (isset($saida[$id])) {
                continue;
            }
            $g = $this->geometria->converter(is_array($feicao['geometry'] ?? null) ? $feicao['geometry'] : null,
                is_array($raw['spatialReference'] ?? null) ? $raw['spatialReference'] : null, $camada['tipo']);
            $referencias = [];
            foreach ($camada['referencias'] as $tipo => $campo) {
                $literal = $this->texto($a[$campo] ?? null);
                if ($literal !== '') {
                    $referencias[] = ['tipo' => $tipo, 'valor_literal' => $literal, 'qualidade' => 'publicado_na_camada'];
                }
            }
            $relacao = 'geometria_nao_validada';
            $distancia = null;
            if ($entrada->dados['modo'] === 'identificador') {
                $relacao = 'identificador_exato';
            } elseif ($g !== null && $entrada->dados['modo'] === 'area') {
                $relacao = $this->geometria->intersectaArea($g, $entrada->dados['area']) ? 'intersecao_area' : 'sem_relacao_validada';
            } elseif ($g !== null) {
                $ponto = [$entrada->dados['longitude'], $entrada->dados['latitude']];
                if ($g['type'] === 'Point') {
                    $distancia = $this->geometria->distancia($ponto, $g['coordinates']);
                    $relacao = $distancia <= $entrada->dados['raio_metros'] ? 'proximidade_ponto' : 'sem_relacao_validada';
                } else {
                    $estado = $this->geometria->relacaoPonto($ponto, $g);
                    $relacao = match ($estado) {
                        2 => 'ponto_na_fronteira',
                        1 => $camada['chave'] === 'competencia' ? 'competencia_territorial' : 'perimetro_contem_ponto',
                        default => 'sem_relacao_validada',
                    };
                }
            }
            $avisos = [];
            if ($g === null) {
                $avisos[] = 'Geometria ausente, inválida ou com CRS não reconhecido.';
            }
            if ($relacao === 'sem_relacao_validada') {
                $avisos[] = 'A geometria devolvida não confirma relação com a localização pesquisada.';
            }
            if ($camada['tipo'] === 'ponto') {
                $avisos[] = 'Ponto publicado não representa o perímetro do imóvel.';
            }
            if ($camada['chave'] === 'competencia') {
                $avisos[] = 'Circunscrição publicada não comprova matrícula ou cartório histórico.';
            }
            $cnm = $this->texto($a[$camada['referencias']['cnm'] ?? ''] ?? null);
            $cnmCompacto = preg_match('/^\d{6}\.\d\.\d{7}-\d{2}$/D', $cnm) ? str_replace(['.', '-'], '', $cnm) : $cnm;
            $cnmLido = preg_match('/^(\d{6})(\d)(\d{7})(\d{2})$/D', $cnmCompacto, $m)
                ? ['cns' => $m[1], 'livro' => $m[2], 'numero' => $m[3], 'autenticidade_verificada' => false] : null;
            $saida[$id] = [
                'id' => $id, 'origem_institucional' => 'ONR', 'executor' => 'onr_mapa',
                'camada' => $camada['chave'], 'feicao_id' => (string) $a[$camada['id']],
                'referencias' => $referencias, 'cnm_lido' => $cnmLido,
                'sem_referencia_registral' => array_intersect(array_column($referencias, 'tipo'), ['matricula', 'cnm', 'matriculas_literal']) === [],
                'relacao_espacial' => $relacao, 'distancia_metros' => $distancia,
                'geometria' => $g, 'geometria_validada' => $g !== null,
                'nome_imovel' => $this->texto($a['nome_imovel'] ?? $a['nome_area'] ?? $a['nome_imove'] ?? null),
                'local_imovel' => ['municipio' => $this->texto($a['cidade'] ?? $a['municipio_'] ?? null),
                    'uf' => $this->texto($a['uf'] ?? $a['uf_id'] ?? $a['uf_municip'] ?? null)],
                'cartorio_publicado' => $this->texto($a['cartorio'] ?? null),
                'data_feicao' => $this->texto($a['data_aprov'] ?? null), 'consultado_em' => now()->toIso8601String(),
                'avisos' => $avisos, 'detalhe' => 'detalhe_requer_acesso', 'pode_emitir_automaticamente' => false,
            ];
        }

        return array_values($saida);
    }

    private function texto(mixed $valor): string
    {
        return is_scalar($valor) ? mb_substr(trim(strip_tags((string) $valor)), 0, 500) : '';
    }
}

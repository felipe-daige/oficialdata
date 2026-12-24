<?php

namespace App\Services\Consultas\Geo;

use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Providers\SicarWfsProvider;
use InvalidArgumentException;

final class ConsultaMapaRural
{
    private const LIMITE_FEICOES = 50;

    public const TEMAS = [
        'embargos' => 'Embargo',
        'autos' => 'Auto de infração',
        'ucs' => 'Unidade de conservação',
        'terras_indigenas' => 'Terra indígena',
        'prodes' => 'Desmatamento (PRODES)',
        'cars' => 'CAR sobreposto',
    ];

    public function consultar(string $entrada): RespostaProvider
    {
        $car = SicarWfsProvider::normalizarCar($entrada);
        if ($car === null) {
            return new RespostaProvider('fatal', 422, [], 'Informe um número de CAR no formato do SICAR.', billable: false, price: 0.0);
        }

        $orcamento = new OrcamentoGeo(
            (int) config('consultas.providers.geo_publico.mapa_max_chamadas', 40),
            (float) config('consultas.providers.geo_publico.mapa_max_segundos', 75),
        );
        $camadas = config('camadas_geo');
        $sicar = $camadas['sicar_'.strtolower(substr($car, 0, 2))];

        try {
            $feicoes = (new LeitorWfs($sicar, $orcamento))->porValor('cod_imovel', $car);
            if ($feicoes === []) {
                return $this->resposta('nao_encontrado', 'O SICAR não encontrou este CAR', [], $orcamento, true);
            }
            $feicao = $feicoes[0];
            if (count($feicoes) !== 1 || SicarWfsProvider::normalizarCar((string) ($feicao['properties']['cod_imovel'] ?? '')) !== $car) {
                throw new OrigemIndisponivel('SICAR');
            }

            $poligono = new Poligono((array) ($feicao['geometry'] ?? []));
            $area = $poligono->areaHa();
            if ($area <= 0) {
                throw new InvalidArgumentException('Polígono sem área.');
            }
        } catch (OrigemIndisponivel|InvalidArgumentException|\TypeError) {
            return $this->resposta('indeterminado', 'O SICAR não respondeu; tente de novo mais tarde', [], $orcamento, false);
        }

        try {
            $simplificado = $poligono->simplificado(verificarPrazo: $orcamento->verificarPrazo(...));
        } catch (LimiteGeoAtingido) {
            return $this->resposta('indeterminado', 'O limite de tempo foi atingido antes dos cruzamentos do mapa.', [], $orcamento, true);
        } catch (InvalidArgumentException) {
            return $this->resposta('indeterminado', 'O polígono do SICAR excede o limite de simplificação da consulta.', [], $orcamento, true);
        }

        $areaSicar = is_numeric($feicao['properties']['area'] ?? null) ? (float) $feicao['properties']['area'] : null;
        $diferenca = $areaSicar > 0 ? 100 * abs($area - $areaSicar) / $areaSicar : null;
        $imovel = [
            'car' => $car,
            'area_calculada_ha' => round($area, 4),
            'area_sicar_ha' => $areaSicar,
            'diferenca_percentual' => $diferenca === null ? null : round($diferenca, 2),
            'aviso_area' => $diferenca > 5 ? 'A área estimada pelo polígono difere mais de 5% da área informada pelo SICAR.' : null,
            'geometria' => $simplificado->geoJson(),
        ];

        $grade = $poligono->amostras(24);
        $prodes = array_filter($camadas, fn ($c) => $c['servidor'] === 'terrabrasilis'
            && Poligono::caixasTocam($c['bbox'], $poligono->bbox()));
        $fontes = [
            'embargos' => [$camadas['ibama_embargos'], $camadas['icmbio_embargos']],
            'autos' => [$camadas['ibama_autos']],
            'ucs' => [$camadas['icmbio_ucs']],
            'prodes' => array_values($prodes),
            'cars' => [$sicar],
            // A amostragem do WMS pode usar até 25 chamadas. As outras camadas têm prioridade.
            'terras_indigenas' => [$camadas['funai_tis']],
        ];
        $temas = [];
        foreach ($fontes as $tema => $camadasDoTema) {
            $temas[$tema] = $this->consultarTema($tema, $camadasDoTema, $car, $poligono, $simplificado, $area, $grade, $orcamento);
        }

        $parcial = (bool) array_filter($temas, fn ($tema) => $tema['faltantes'] !== []);
        $achou = array_sum(array_column($temas, 'total')) > 0;
        $status = $parcial && ! $achou ? 'indeterminado' : 'sucesso';
        $mensagem = match (true) {
            $parcial && $achou => 'Foram encontrados registros nas bases consultadas. A consulta é parcial e pode haver mais.',
            $parcial => 'Consulta parcial. As bases consultadas não retornaram registros e há temas pendentes.',
            default => 'Consulta concluída nas camadas públicas selecionadas.',
        };

        return $this->resposta($status, $mensagem, compact('imovel', 'temas', 'parcial'), $orcamento, true);
    }

    private function consultarTema(
        string $tema,
        array $camadas,
        string $car,
        Poligono $poligono,
        Poligono $simplificado,
        float $area,
        array $grade,
        OrcamentoGeo $orcamento,
    ): array {
        $feicoes = $faltantes = $cobertura = $anos = $recortes = [];
        $total = $semGeometria = $semData2008 = 0;
        if ($tema === 'prodes' && $camadas === []) {
            $faltantes[] = 'não consultado: imóvel fora da cobertura publicada pelo INPE';
        }
        foreach ($camadas as $camada) {
            try {
                $registros = $this->lerCamada($camada, $tema, $simplificado, $poligono, $orcamento);
                foreach ($registros as $feicao) {
                    $orcamento->verificarPrazo();
                    $registro = $this->ocorrencia($tema, $camada, $feicao, $car, $poligono, $grade, $orcamento);
                    if ($registro === null) {
                        continue;
                    }
                    [$dados, $geometria, $indices] = $registro;
                    $estimativa = $this->estimativa($indices, $grade, $area);
                    if ($tema !== 'autos') {
                        $dados += $estimativa;
                        $cobertura += $indices;
                    }
                    $total++;
                    if ($tema === 'prodes') {
                        $ano = $dados['ano'];
                        $anos[$ano] = ($anos[$ano] ?? []) + $indices;
                        foreach (['2008' => '2008-07-22', '2020' => '2020-12-31'] as $chave => $corte) {
                            $depois = $dados['data_imagem'] === null ? $ano > (int) $chave : $dados['data_imagem'] > $corte;
                            if ($depois) {
                                $recortes[$chave] = ($recortes[$chave] ?? []) + $indices;
                            }
                        }
                        if ($ano === 2008 && $dados['data_imagem'] === null) {
                            $semData2008++;
                        }
                    }
                    if (count($feicoes) < self::LIMITE_FEICOES) {
                        try {
                            $dados['geometria'] = $geometria instanceof Poligono
                                ? $geometria->simplificado(200, $orcamento->verificarPrazo(...))->geoJson()
                                : $geometria;
                        } catch (InvalidArgumentException) {
                            $dados['geometria'] = null;
                            $semGeometria++;
                        }
                        $feicoes[] = $dados;
                    }
                }
            } catch (LimiteGeoAtingido $e) {
                $faltantes[] = 'não consultado: '.$camada['rotulo'].' ('.$e->getMessage().')';
            } catch (OrigemIndisponivel) {
                $faltantes[] = 'não consultado: '.$camada['orgao'].' fora do ar ('.$camada['rotulo'].')';
            } catch (InvalidArgumentException|\TypeError) {
                $faltantes[] = 'não consultado: geometria ou atributos inválidos em '.$camada['rotulo'];
            }
        }

        ksort($anos);
        $resultado = [
            'total' => $total,
            'omitidas' => $total - count($feicoes),
            'geometrias_omitidas' => $semGeometria,
            'feicoes' => $feicoes,
            'faltantes' => $faltantes,
        ];
        if ($tema !== 'autos') {
            $resultado += $this->estimativa($cobertura, $grade, $area);
        }
        if ($tema === 'prodes') {
            $resultado['anos'] = array_map(fn ($pontos) => $this->estimativa($pontos, $grade, $area), $anos);
            $resultado['recortes'] = array_map(fn ($pontos) => $this->estimativa($pontos, $grade, $area), $recortes);
            $resultado['feicoes_2008_sem_data'] = $semData2008;
            $resultado['camadas_selecionadas'] = array_column($camadas, 'rotulo');
        }

        return $resultado;
    }

    private function lerCamada(array $camada, string $tema, Poligono $simples, Poligono $original, OrcamentoGeo $orcamento): array
    {
        // A busca espacial não precisa dos documentos de embargados ou infratores.
        if (isset($camada['documento'])) {
            $camada['campos'] = array_values(array_diff($camada['campos'], [$camada['documento']]));
        }

        return match ($camada['tipo']) {
            'arcgis' => $tema === 'autos'
                ? (new LeitorArcGis($camada, $orcamento))->porBbox($original->bbox())
                : (new LeitorArcGis($camada, $orcamento))->porPoligono($simples),
            'wfs' => (new LeitorWfs($camada, $orcamento))->porPoligono($simples),
            'wms_ponto' => (new LeitorWmsPonto($camada, $orcamento))->porPoligono($original),
        };
    }

    private function ocorrencia(string $tema, array $camada, array $feicao, string $car, Poligono $imovel, array $grade, OrcamentoGeo $orcamento): ?array
    {
        $arcgis = $camada['tipo'] === 'arcgis';
        $p = $feicao[$arcgis ? 'attributes' : 'properties'];
        $dados = DadosMapaRural::daFeicao($tema, $camada['orgao'], $p);
        if ($tema === 'cars' && SicarWfsProvider::normalizarCar((string) ($dados['codigo'] ?? '')) === $car) {
            return null;
        }
        $g = (array) ($feicao['geometry'] ?? []);
        if ($tema === 'autos') {
            if (! is_numeric($g['x'] ?? null) || ! is_numeric($g['y'] ?? null)) {
                throw new InvalidArgumentException('Ponto ausente.');
            }
            $ponto = [(float) $g['x'], (float) $g['y']];
            Poligono::validarPonto(...$ponto);

            return $imovel->contem(...$ponto) ? [$dados, ['type' => 'Point', 'coordinates' => $ponto], []] : null;
        }

        $geometria = $arcgis ? Poligono::deArcGis((array) ($g['rings'] ?? [])) : new Poligono($g);
        $indices = $geometria->amostrasCobertas($grade);
        if ($indices === [] && ! $imovel->toca($geometria, $orcamento->verificarPrazo(...))) {
            return null;
        }

        return [$dados, $geometria, $indices];
    }

    private function estimativa(array $cobertura, array $grade, float $area): array
    {
        $fracao = $grade === [] ? null : count($cobertura) / count($grade);

        return [
            'area_estimativa_ha' => $fracao === null ? null : round($area * $fracao, 4),
            'percentual_estimativa' => $fracao === null ? null : round(100 * $fracao, 2),
        ];
    }

    private function resposta(string $status, string $mensagem, array $dados, OrcamentoGeo $orcamento, bool $origemRespondeu): RespostaProvider
    {
        $raw = [
            'header' => ['billable' => false, 'price' => 0.0, 'requested_at' => now()->toIso8601String()],
            'data' => [$dados + ['medicao' => $orcamento->medicao()]],
            'code_message' => $mensagem,
        ];

        return new RespostaProvider($status, 200, $raw, $mensagem, billable: false, price: 0.0, origemRespondeu: $origemRespondeu);
    }
}

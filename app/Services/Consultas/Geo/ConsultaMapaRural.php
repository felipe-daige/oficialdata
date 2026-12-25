<?php

namespace App\Services\Consultas\Geo;

use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Providers\SicarWfsProvider;
use App\Support\Cnpj;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class ConsultaMapaRural
{
    private const LIMITE_FEICOES = 50;

    /** Glebas do imóvel buscadas por ponto na API do Monitor, e operações detalhadas. */
    private const LIMITE_PONTOS_CREDITO = 15;

    private const LIMITE_OPERACOES_CREDITO = 10;

    private const LIMITE_PESSOAS = 30;

    /** Ordem de exibição. A ordem de consulta fica em `consultar()` (a Funai por grade, por último). */
    public const TEMAS = [
        'embargos' => 'Embargo',
        'autos' => 'Auto de infração',
        'sigef' => 'Parcela certificada no SIGEF',
        'credito' => 'Crédito rural com recurso público',
        'ucs' => 'Unidade de conservação',
        'terras_indigenas' => 'Terra indígena',
        'assentamentos' => 'Assentamento do Incra',
        'quilombolas' => 'Território quilombola',
        'prodes' => 'Desmatamento (PRODES)',
        'supressao' => 'Autorização de supressão de vegetação',
        'cars' => 'CAR sobreposto',
    ];

    /** Embargos e autos que caíram no imóvel, com o documento inteiro só durante a consulta. */
    private array $vinculos = [];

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
        $uf = strtolower(substr($car, 0, 2));
        $sicar = $camadas['sicar_'.$uf];
        $copia = $camadas['car_ibama_'.$uf] ?? null;

        $lido = $this->poligonoDoCar($car, $sicar, $copia, $orcamento);
        if (is_string($lido)) {
            return match ($lido) {
                'nao_encontrado' => $this->resposta('nao_encontrado', 'O SICAR não encontrou este CAR', [], $orcamento, true),
                'fora_da_copia' => $this->resposta('indeterminado', 'O SICAR está fora do ar e a cópia do CAR no Ibama não tem este código; tente de novo mais tarde', [], $orcamento, false),
                default => $this->resposta('indeterminado', 'O SICAR não respondeu; tente de novo mais tarde', [], $orcamento, false),
            };
        }
        [$propriedades, $poligono, $fontePoligono, $camadaCars] = $lido;
        $area = $poligono->areaHa();

        try {
            $simplificado = $poligono->simplificado(verificarPrazo: $orcamento->verificarPrazo(...));
        } catch (LimiteGeoAtingido) {
            return $this->resposta('indeterminado', 'O limite de tempo foi atingido antes dos cruzamentos do mapa.', [], $orcamento, true);
        } catch (InvalidArgumentException) {
            return $this->resposta('indeterminado', 'O polígono do SICAR excede o limite de simplificação da consulta.', [], $orcamento, true);
        }

        $informada = $propriedades['area'] ?? $propriedades['num_area_imovel'] ?? null;
        $areaSicar = is_numeric($informada) ? (float) $informada : null;
        $diferenca = $areaSicar > 0 ? 100 * abs($area - $areaSicar) / $areaSicar : null;
        $grade = $poligono->amostras(24);
        $municipio = trim((string) ($propriedades['municipio'] ?? $propriedades['nom_municipio'] ?? ''));
        $imovel = [
            'car' => $car,
            'situacao_car' => $propriedades['status_imovel'] ?? $propriedades['ind_status_imovel'] ?? null,
            // Nome do município que o SICAR (ou a cópia do Ibama) publica, na grafia do IBGE quando bate (25/12/2026).
            'municipio' => $municipio === '' ? null : (\App\Support\MunicipiosIbge::canonico(substr($car, 0, 2), $municipio) ?? $municipio),
            'resolucao_estimativa_ha' => $grade === [] ? null : $area / count($grade),
            'area_calculada_ha' => round($area, 4),
            'area_sicar_ha' => $areaSicar,
            'diferenca_percentual' => $diferenca === null ? null : round($diferenca, 2),
            'aviso_area' => $diferenca > 5 ? 'A área estimada pelo polígono difere mais de 5% da área informada no CAR.' : null,
            'fonte_poligono' => $fontePoligono,
            'geometria' => $simplificado->geoJson(),
        ];

        $prodes = array_filter($camadas, fn ($c) => $c['servidor'] === 'terrabrasilis'
            && Poligono::caixasTocam($c['bbox'], $poligono->bbox()));
        $fontes = [
            'embargos' => [$camadas['ibama_embargos'], $camadas['icmbio_embargos']],
            'autos' => [$camadas['ibama_autos']],
            'sigef' => [$camadas['incra_sigef']],
            // CNUC primeiro (as três esferas); a camada federal do ICMBio só soma UC que falte nele.
            'ucs' => [$camadas['mma_cnuc'], $camadas['icmbio_ucs']],
            'assentamentos' => [$camadas['incra_assentamentos']],
            'quilombolas' => [$camadas['incra_quilombolas']],
            'prodes' => array_values($prodes),
            'supressao' => [$camadas['ibama_supressao']],
            'cars' => [$camadaCars],
            'credito' => [$camadas['mapbiomas_credito']],
            // A amostragem do WMS pode usar até 25 chamadas. As outras camadas têm prioridade.
            'terras_indigenas' => [$camadas['funai_tis']],
        ];
        $temas = [];
        $this->vinculos = [];
        foreach ($fontes as $tema => $camadasDoTema) {
            $temas[$tema] = $tema === 'credito'
                ? $this->consultarCredito($camadasDoTema[0], $car, $poligono, $simplificado, $area, $grade, $orcamento)
                : $this->consultarTema($tema, $camadasDoTema, $car, $poligono, $simplificado, $area, $grade, $orcamento);
            // Quilombolas: o Censo 2022 do IBGE só entra quando a cópia do Incra não responde.
            if ($tema === 'quilombolas' && $temas[$tema]['faltantes'] !== [] && $temas[$tema]['total'] === 0) {
                $reserva = $this->consultarTema($tema, [$camadas['ibge_quilombolas']], $car, $poligono, $simplificado, $area, $grade, $orcamento);
                if ($reserva['faltantes'] === []) {
                    $temas[$tema] = $reserva + ['reserva' => 'Incra fora do ar: territórios do Censo 2022 do IBGE'];
                }
            }
        }
        $temas = array_merge(array_intersect_key(self::TEMAS, $temas), $temas);

        $parcial = (bool) array_filter($temas, fn ($tema) => $tema['faltantes'] !== []);
        $achou = array_sum(array_column($temas, 'total')) > 0;
        $status = $parcial && ! $achou ? 'indeterminado' : 'sucesso';
        $mensagem = match (true) {
            $parcial && $achou => 'Foram encontrados registros nas bases consultadas. A consulta é parcial e pode haver mais.',
            $parcial => 'Consulta parcial. As bases consultadas não retornaram registros e há temas pendentes.',
            default => 'Consulta concluída nas camadas públicas selecionadas.',
        };

        $pessoas = $this->pessoas($temas);

        return $this->resposta($status, $mensagem, compact('imovel', 'temas', 'pessoas', 'parcial'), $orcamento, true);
    }

    /**
     * Polígono vigente do CAR: SICAR primeiro; se ele não responder, a cópia do Ibama (PAMGIA).
     * SICAR respondendo sem o CAR é a palavra final (`nao_encontrado`). A cópia é de meses atrás:
     * CAR ausente nela pode ser só mais novo, então não vira "não encontrado" (`fora_da_copia`).
     * Devolve a string do desfecho quando não há polígono, ou [propriedades, Poligono, fonte,
     * camada dos CARs vizinhos].
     *
     * @return string|array{0: array, 1: Poligono, 2: string, 3: array}
     */
    private function poligonoDoCar(string $car, array $sicar, ?array $copia, OrcamentoGeo $orcamento): string|array
    {
        try {
            $feicoes = (new LeitorWfs($sicar, $orcamento))->porValor('cod_imovel', $car);
            if ($feicoes === []) {
                return 'nao_encontrado';
            }

            return [...$this->unicoDoCar($feicoes, $car, 'properties'), 'SICAR', $sicar];
        } catch (OrigemIndisponivel|InvalidArgumentException|\TypeError) {
            // Segue para a cópia do Ibama.
        }
        if ($copia === null) {
            return 'indeterminado';
        }
        try {
            $feicoes = (new LeitorArcGis($copia, $orcamento))->porValor('cod_imovel', $car);
            if ($feicoes === []) {
                return 'fora_da_copia';
            }
            [$propriedades, $poligono] = $this->unicoDoCar($feicoes, $car, 'attributes', arcgis: true);
            $carga = is_numeric($propriedades['dt_carga'] ?? null) ? gmdate('m/Y', (int) ($propriedades['dt_carga'] / 1000)) : null;

            return [$propriedades, $poligono, 'Ibama, cópia do CAR'.($carga === null ? '' : " de $carga").' (SICAR fora do ar)', $copia];
        } catch (OrigemIndisponivel|InvalidArgumentException|\TypeError) {
            return 'indeterminado';
        }
    }

    /** @return array{0: array, 1: Poligono} */
    private function unicoDoCar(array $feicoes, string $car, string $campo, bool $arcgis = false): array
    {
        $propriedades = (array) ($feicoes[0][$campo] ?? []);
        if (count($feicoes) !== 1 || SicarWfsProvider::normalizarCar((string) ($propriedades['cod_imovel'] ?? '')) !== $car) {
            throw new OrigemIndisponivel('CAR');
        }
        $geometria = (array) ($feicoes[0]['geometry'] ?? []);
        $poligono = $arcgis ? Poligono::deArcGis((array) ($geometria['rings'] ?? [])) : new Poligono($geometria);
        if ($poligono->areaHa() <= 0) {
            throw new InvalidArgumentException('Polígono sem área.');
        }

        return [$propriedades, $poligono];
    }

    /**
     * Crédito rural do Sicor via Monitor do MapBiomas: operações que a busca pelo CAR devolve, mais as
     * glebas que tocam o polígono (WFS por retângulo; cada gleba nova pede um ponto interno à API,
     * que devolve todas as glebas daquele ponto). Uma gleba ligada ao CAR pela busca fica mesmo fora do
     * polígono, marcada. Operações por data, as mais recentes detalhadas primeiro.
     */
    private function consultarCredito(array $camada, string $car, Poligono $poligono, Poligono $simplificado, float $area, array $grade, OrcamentoGeo $orcamento): array
    {
        $leitor = new LeitorCreditoRural($camada, $orcamento);
        $prazo = $orcamento->verificarPrazo(...);
        $parcelas = $faltantes = [];
        $semDetalhe = 0;
        $falhou = function (\Throwable $e) use (&$faltantes, $camada): void {
            $faltantes[] = match (true) {
                $e instanceof LimiteGeoAtingido => 'não consultado: '.$camada['rotulo'].' ('.$e->getMessage().')',
                $e instanceof OrigemIndisponivel => 'não consultado: '.$camada['orgao'].' fora do ar ('.$camada['rotulo'].')',
                default => 'não consultado: geometria ou atributos inválidos em '.$camada['rotulo'],
            };
        };
        $guardar = function (array $parcela, bool $declarado) use (&$parcelas, $poligono, $prazo): void {
            $id = $parcela['id'];
            if (isset($parcelas[$id])) {
                $parcelas[$id]['declarado'] = $parcelas[$id]['declarado'] || $declarado;

                return;
            }
            try {
                $gleba = new Poligono($parcela['geometry']);
            } catch (InvalidArgumentException|\TypeError) {
                return;
            }
            $prazo();
            $toca = self::pontoNoImovel($gleba, $poligono) !== null;
            // Gleba que só encosta na divisa é do vizinho: não entra, a não ser que a busca pelo CAR a traga.
            if ($toca || $declarado) {
                $parcelas[$id] = ['parcela' => $parcela, 'gleba' => $gleba, 'declarado' => $declarado, 'toca' => $toca];
            }
        };
        $conhecida = function (Poligono $gleba) use (&$parcelas): bool {
            $caixa = $gleba->bbox();
            foreach ($parcelas as $item) {
                $outra = $item['gleba']->bbox();
                if (max(array_map(fn ($a, $b) => abs($a - $b), $caixa, $outra)) < 0.0002) {
                    return true;
                }
            }

            return false;
        };

        try {
            foreach ($leitor->porCar($car) as $parcela) {
                $guardar($parcela, true);
            }
            $pontos = 0;
            [$glebas, $noTeto] = $leitor->glebas($simplificado->bbox());
            if ($noTeto) {
                $faltantes[] = 'lista parcial: mais de '.LeitorCreditoRural::MAX_GLEBAS.' glebas financiadas no retângulo do imóvel';
            }
            foreach ($glebas as $gleba) {
                $prazo();
                if ($conhecida($gleba)) {
                    continue;
                }
                // Encostar na divisa não basta: a gleba do vizinho "toca" o CAR por diferença de
                // coordenadas (medido em Jaborandi/BA, 24/12/2026). O ponto pedido à API fica dentro dos dois.
                $ponto = self::pontoNoImovel($gleba, $poligono);
                if ($ponto === null) {
                    continue;
                }
                if ($pontos >= self::LIMITE_PONTOS_CREDITO) {
                    $semDetalhe++;

                    continue;
                }
                $pontos++;
                foreach ($leitor->porPonto(...$ponto) as $parcela) {
                    $guardar($parcela, false);
                }
                if (! $conhecida($gleba)) {
                    $semDetalhe++;
                }
            }
        } catch (LimiteGeoAtingido|OrigemIndisponivel|InvalidArgumentException|\TypeError $e) {
            $falhou($e);
        }

        $operacoes = [];
        foreach ($parcelas as $item) {
            $chave = $item['parcela']['refBacen'].'/'.$item['parcela']['orderNumber'];
            $operacoes[$chave][] = $item;
        }
        uasort($operacoes, fn ($a, $b) => strcmp((string) ($b[0]['parcela']['dtEmissao'] ?? ''), (string) ($a[0]['parcela']['dtEmissao'] ?? '')));

        $detalhes = [];
        try {
            foreach (array_slice($operacoes, 0, self::LIMITE_OPERACOES_CREDITO, true) as $chave => $itens) {
                $detalhes[$chave] = $leitor->operacao((string) $itens[0]['parcela']['refBacen'], $itens[0]['parcela']['orderNumber']);
            }
        } catch (LimiteGeoAtingido|OrigemIndisponivel|InvalidArgumentException|\TypeError $e) {
            $falhou($e);
        }

        $hoje = now('America/Sao_Paulo')->toDateString();
        $feicoes = $cobertura = [];
        $semGeometria = $aVencer = 0;
        $valor = 0.0;
        foreach ($operacoes as $chave => $itens) {
            $noImovel = array_values(array_filter($itens, fn ($i) => $i['toca']));
            $indices = [];
            foreach ($noImovel as $item) {
                $indices += $item['gleba']->amostrasCobertas($grade);
            }
            $cobertura += $indices;
            $dados = DadosMapaRural::credito(
                array_column($itens, 'parcela'), $detalhes[$chave] ?? null,
                in_array(true, array_column($itens, 'declarado'), true), $noImovel !== [], $hoje,
            ) + ($noImovel === [] ? [] : $this->estimativa($indices, $grade, $area));
            $aVencer += $dados['situacao_credito'] === 'a vencer' ? 1 : 0;
            $valor += $dados['valor'] ?? 0.0;
            if (count($feicoes) < self::LIMITE_FEICOES) {
                try {
                    $dados['geometria'] = ($noImovel[0] ?? $itens[0])['gleba']->simplificado(200, $prazo)->geoJson();
                } catch (InvalidArgumentException) {
                    $dados['geometria'] = null;
                    $semGeometria++;
                }
                $feicoes[] = $dados;
            }
        }
        $tocam = count(array_filter($parcelas, fn ($i) => $i['toca']));

        return [
            'total' => count($operacoes),
            'omitidas' => count($operacoes) - count($feicoes),
            'geometrias_omitidas' => $semGeometria,
            'feicoes' => $feicoes,
            'faltantes' => $faltantes,
            'glebas_no_imovel' => $tocam,
            'glebas_sem_detalhe' => $semDetalhe,
            'operacoes_sem_detalhe' => count($operacoes) - count($detalhes),
            'a_vencer' => $aVencer,
            'valor_total' => round($valor, 2),
        ] + $this->estimativa($cobertura, $grade, $area, $tocam > 0);
    }

    /** Ponto dentro da gleba e do imóvel (centro da caixa, depois a grade da gleba); nulo = só encosta. */
    private static function pontoNoImovel(Poligono $gleba, Poligono $imovel): ?array
    {
        [$oeste, $sul, $leste, $norte] = $gleba->bbox();
        foreach ([[($oeste + $leste) / 2, ($sul + $norte) / 2], ...$gleba->amostras(5), ...$gleba->amostras(15)] as $ponto) {
            if ($gleba->contem(...$ponto) && $imovel->contem(...$ponto)) {
                return $ponto;
            }
        }

        return null;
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
        $total = $semGeometria = 0;
        if ($tema === 'prodes' && $camadas === []) {
            $faltantes[] = 'não consultado: imóvel fora da cobertura publicada pelo INPE';
        }
        $vistos = [];
        foreach ($camadas as $camada) {
            try {
                $registros = $this->lerCamada($camada, $tema, $simplificado, $poligono, $orcamento);
                foreach ($registros as $feicao) {
                    $orcamento->verificarPrazo();
                    // A mesma UC no CNUC e na camada federal do ICMBio conta uma vez só.
                    $id = isset($camada['id_unico'])
                        ? ($feicao[$camada['tipo'] === 'arcgis' ? 'attributes' : 'properties'][$camada['id_unico']] ?? null)
                        : null;
                    if ($id !== null && $id !== '') {
                        if (isset($vistos[$id])) {
                            continue;
                        }
                        $vistos[$id] = true;
                    }
                    $registro = $this->ocorrencia($tema, $camada, $feicao, $car, $poligono, $grade, $orcamento);
                    if ($registro === null) {
                        continue;
                    }
                    [$dados, $geometria, $indices, $autuado] = $registro;
                    if ($autuado !== null) {
                        $this->vinculos[] = [$tema, ...$autuado, $dados];
                    }
                    $estimativa = $this->estimativa($indices, $grade, $area);
                    if ($tema !== 'autos') {
                        $dados += $estimativa;
                        $cobertura += $indices;
                    }
                    $total++;
                    if ($tema === 'prodes') {
                        $ano = $dados['ano'];
                        $anos[$ano] = ($anos[$ano] ?? []) + $indices;
                        // O incremento anual cobre o intervalo entre duas imagens.
                        foreach ([2008, 2020] as $marco) {
                            if ($ano > $marco) {
                                $recortes[$marco] = ($recortes[$marco] ?? []) + $indices;
                            }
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
            $resultado += $this->estimativa($cobertura, $grade, $area, $total > 0);
        }
        if ($tema === 'prodes') {
            $resultado['anos'] = array_map(fn ($pontos) => $this->estimativa($pontos, $grade, $area), $anos);
            $resultado['recortes'] = array_map(fn ($pontos) => $this->estimativa($pontos, $grade, $area), $recortes);
            $resultado['camadas_selecionadas'] = array_column($camadas, 'rotulo');
        }

        return $resultado;
    }

    private function lerCamada(array $camada, string $tema, Poligono $simples, Poligono $original, OrcamentoGeo $orcamento): array
    {
        // Desde 24/12/2026 a busca espacial pede o documento de embargados e infratores: a seção
        // de pessoas do imóvel agrupa por ele. O CPF sai mascarado em DadosMapaRural::pessoa().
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
        $autuado = in_array($tema, ['embargos', 'autos'], true) ? DadosMapaRural::autuado($tema, $p) : null;
        if ($tema === 'cars' && SicarWfsProvider::normalizarCar((string) ($dados['codigo'] ?? '')) === $car) {
            return null;
        }
        if ($tema === 'supressao') {
            $dados['do_proprio_car'] = SicarWfsProvider::normalizarCar((string) ($dados['car_autorizacao'] ?? '')) === $car;
        }
        $g = (array) ($feicao['geometry'] ?? []);
        if ($tema === 'autos') {
            if (! is_numeric($g['x'] ?? null) || ! is_numeric($g['y'] ?? null)) {
                throw new InvalidArgumentException('Ponto ausente.');
            }
            $ponto = [(float) $g['x'], (float) $g['y']];
            Poligono::validarPonto(...$ponto);

            return $imovel->contem(...$ponto) ? [$dados, ['type' => 'Point', 'coordinates' => $ponto], [], $autuado] : null;
        }

        $geometria = $arcgis ? Poligono::deArcGis((array) ($g['rings'] ?? [])) : new Poligono($g);
        $indices = $geometria->amostrasCobertas($grade);
        if ($indices === [] && ! $imovel->toca($geometria, $orcamento->verificarPrazo(...))) {
            return null;
        }

        return [$dados, $geometria, $indices, $autuado];
    }

    /**
     * Uma linha por pessoa: CNPJ agrupa pela raiz, CPF pelo número inteiro e, sem documento
     * válido, pelo nome. O CPF inteiro só existe como chave deste agrupamento e sai da lista.
     */
    private function pessoas(array $temas): array
    {
        $grupos = [];
        $semIdentificacao = 0;
        foreach ($this->vinculos as [$tema, $nome, $documento, $dados]) {
            $pj = strlen((string) $documento) === 14;
            $chave = match (true) {
                $pj => 'PJ'.substr($documento, 0, 8),
                $documento !== null => 'PF'.$documento,
                $nome !== null => 'NOME'.Str::upper(Str::ascii($nome)),
                default => null,
            };
            if ($chave === null) {
                $semIdentificacao++;

                continue;
            }
            $pessoa = DadosMapaRural::pessoa($nome, $documento);
            $grupo = $grupos[$chave] ?? [
                'nomes' => [], 'tipo' => $pessoa['tipo'],
                'documento' => $pj ? substr(Cnpj::formatar($documento), 0, 10) : $pessoa['documento'],
                'estabelecimentos' => [], 'embargos' => 0, 'autos' => 0, 'mais_recente' => null, 'valor_autos' => null,
            ];
            if ($nome !== null) {
                $grupo['nomes'][$nome] = ($grupo['nomes'][$nome] ?? 0) + 1;
            }
            if ($pj) {
                $grupo['estabelecimentos'][$pessoa['documento']] = true;
            }
            $grupo[$tema]++;
            $grupo['mais_recente'] = max($grupo['mais_recente'], $dados['data']);
            // Auto cancelado continua contado, mas não soma valor devido.
            if ($tema === 'autos' && is_numeric($dados['valor']) && $dados['situacao'] !== 'Cancelado') {
                $grupo['valor_autos'] = round(($grupo['valor_autos'] ?? 0) + (float) $dados['valor'], 2);
            }
            $grupos[$chave] = $grupo;
        }

        $lista = array_map(function (array $g) {
            // O nome mais frequente representa o grupo; no empate, o primeiro lido.
            arsort($g['nomes']);
            $estabelecimentos = array_keys($g['estabelecimentos']);
            sort($estabelecimentos);

            $nome = array_key_first($g['nomes']);

            // Chave de array numérica volta como int: o nome sai sempre como texto.
            return ['nome' => $nome === null ? null : (string) $nome, 'tipo' => $g['tipo'], 'documento' => $g['documento'],
                'estabelecimentos' => $estabelecimentos] + $g;
        }, array_values($grupos));
        usort($lista, fn ($a, $b) => [$b['embargos'] + $b['autos'], $b['mais_recente']] <=> [$a['embargos'] + $a['autos'], $a['mais_recente']]
            ?: strcmp((string) $a['nome'], (string) $b['nome']));
        $lista = array_map(fn ($pessoa) => array_diff_key($pessoa, ['nomes' => true]), $lista);

        $this->vinculos = [];

        return [
            'total' => count($lista),
            'lista' => array_slice($lista, 0, self::LIMITE_PESSOAS),
            'omitidas' => max(0, count($lista) - self::LIMITE_PESSOAS),
            'sem_identificacao' => $semIdentificacao,
            'faltantes' => [...$temas['embargos']['faltantes'], ...$temas['autos']['faltantes']],
        ];
    }

    private function estimativa(array $cobertura, array $grade, float $area, bool $temFeicao = true): array
    {
        $abaixoResolucao = $temFeicao && $grade !== [] && $cobertura === [];
        $fracao = $grade === [] || $abaixoResolucao ? null : count($cobertura) / count($grade);

        return [
            'abaixo_resolucao' => $abaixoResolucao,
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

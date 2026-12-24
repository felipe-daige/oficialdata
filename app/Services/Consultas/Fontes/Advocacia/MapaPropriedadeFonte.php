<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteComprovanteFicha;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\FonteDadosInfoSimples;
use App\Services\Consultas\Geo\ConsultaMapaRural;

final class MapaPropriedadeFonte extends FonteDadosInfoSimples implements FonteComprovanteFicha, FonteSemComprovanteDaOrigem
{
    public function chave(): string
    {
        return 'mapa_propriedade';
    }

    public function slug(): string
    {
        return 'ambiental/mapa';
    }

    public function provider(): string
    {
        return 'geo_publico';
    }

    public function pronta(): bool
    {
        return $this->validadaParaPublico();
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.mapa_propriedade', 4.90);
    }

    public function params(array $alvo): array
    {
        return ['car' => trim((string) ($alvo['car'] ?? ''))];
    }

    public function aplicavelPara(array $alvo): bool
    {
        return $this->params($alvo)['car'] !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'O mapa exige o número de inscrição do imóvel no Cadastro Ambiental Rural.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if (! in_array($status, ['sucesso', 'indeterminado', 'nao_encontrado'], true)) {
            return parent::normalizar($raw, $status);
        }

        return $this->blocoFiltrado($this->mapearSucesso($raw['data'][0] ?? []) + [
            'status_consulta' => strtoupper($status),
            'consultado_em' => $raw['header']['requested_at'] ?? null,
            'mensagem' => $this->mensagem($raw),
        ]);
    }

    protected function mapearSucesso(array $data): array
    {
        if (! isset($data['imovel'])) {
            return ['medicao' => $data['medicao'] ?? null];
        }

        return [
            'identificadores' => ['car' => $data['imovel']['car']],
            'imovel' => $data['imovel'],
            'temas' => $data['temas'],
            'resumo' => $this->resumo($data['temas'], $data['imovel']['resolucao_estimativa_ha'] ?? null),
            'parcial' => $data['parcial'],
            'medicao' => $data['medicao'],
        ];
    }

    public function colunasComprovante(): array
    {
        return [];
    }

    public function fichasComprovante(array $bloco): array
    {
        $imovel = $bloco['imovel'] ?? null;
        if ($imovel === null) {
            return [[
                'titulo' => 'Mapa da propriedade rural',
                'meta' => $bloco['mensagem'] ?? null,
                'itens' => [],
                'listas' => [],
            ]];
        }
        $sicar = $imovel['area_sicar_ha'];
        $resolucao = $imovel['resolucao_estimativa_ha'] ?? null;
        $itens = [
            ['rotulo' => 'Número do CAR', 'valor' => $imovel['car'], 'mono' => true],
            ['rotulo' => 'Área do polígono', 'valor' => $this->area($imovel['area_calculada_ha'])],
            ['rotulo' => 'Área informada pelo SICAR', 'valor' => $sicar === null ? 'Não informada' : number_format($sicar, 4, ',', '.').' ha'],
        ];
        if ($imovel['aviso_area'] !== null) {
            $itens[] = ['rotulo' => 'Diferença de área', 'valor' => number_format($imovel['diferenca_percentual'], 2, ',', '.').'%', 'nota' => $imovel['aviso_area']];
        }
        foreach ($bloco['resumo'] as $rotulo => $valor) {
            $itens[] = compact('rotulo', 'valor');
        }
        $secoes = [['titulo' => 'Resumo do imóvel', 'meta' => $bloco['mensagem'] ?? null, 'itens' => $itens, 'listas' => []]];
        foreach (ConsultaMapaRural::TEMAS as $tema => $titulo) {
            $dados = $bloco['temas'][$tema];
            $linhas = $dados['faltantes'];
            if ($tema === 'prodes') {
                if ($dados['camadas_selecionadas'] !== []) {
                    $linhas[] = 'Camadas selecionadas: '.implode(', ', $dados['camadas_selecionadas']);
                }
                foreach ($dados['anos'] as $ano => $anoDados) {
                    $linhas[] = $ano.': '.$this->areaDaEstimativa($anoDados, $resolucao);
                }
            }
            foreach ($dados['feicoes'] as $feicao) {
                $linhas[] = $this->linhaDaFeicao($feicao, $resolucao);
            }
            if ($dados['omitidas'] > 0) {
                $linhas[] = $dados['omitidas'].' ocorrência(s) adicional(is) contabilizada(s) no resumo.';
            }
            if ($dados['geometrias_omitidas'] > 0) {
                $linhas[] = $dados['geometrias_omitidas'].' geometria(s) excederam o limite de redução.';
            }
            $secoes[] = [
                'titulo' => $titulo,
                'meta' => $dados['total'].' ocorrência(s) nas bases que responderam',
                'itens' => [],
                'listas' => [['titulo' => 'Ocorrências e cobertura', 'linhas' => $linhas]],
            ];
        }

        return $secoes;
    }

    private function linhaDaFeicao(array $feicao, ?float $resolucao): string
    {
        $partes = [(string) $feicao['orgao']];
        foreach ([
            'nome' => 'Nome', 'numero' => 'Número', 'serie' => 'Série', 'codigo' => 'CAR', 'data' => 'Data',
            'processo' => 'Processo', 'situacao' => 'Situação', 'situacao_desmatamento' => 'Situação do desmatamento',
            'infracao' => 'Infração', 'ato_criacao' => 'Ato de criação',
            'categoria' => 'Categoria', 'grupo' => 'Grupo', 'etnia' => 'Etnia', 'fase' => 'Fase', 'modalidade' => 'Modalidade',
            'ano' => 'Ano', 'classe' => 'Classe',
        ] as $campo => $rotulo) {
            $valor = $feicao[$campo] ?? null;
            if ($valor !== null && $valor !== '') {
                $partes[] = "$rotulo: $valor";
            }
        }
        if (is_numeric($feicao['valor'] ?? null)) {
            $partes[] = 'Valor: R$ '.number_format((float) $feicao['valor'], 2, ',', '.');
        }
        if (isset($feicao['area_informada'])) {
            $partes[] = 'Área informada: '.$feicao['area_informada'].(is_numeric($feicao['area_informada']) ? ' ha' : '');
        }
        if (isset($feicao['area_informada_km2'])) {
            $partes[] = 'Área publicada da feição: '.$feicao['area_informada_km2'].' km²';
        }
        if (array_key_exists('area_estimativa_ha', $feicao)) {
            $partes[] = 'No imóvel: '.$this->areaDaEstimativa($feicao, $resolucao);
        }
        if (($feicao['percentual_estimativa'] ?? 0) > 0) {
            $partes[] = number_format($feicao['percentual_estimativa'], 2, ',', '.').'% do imóvel (estimativa)';
        }

        return implode(' · ', $partes);
    }

    private function resumo(array $temas, ?float $resolucao): array
    {
        $resumo = [];
        foreach (ConsultaMapaRural::TEMAS as $tema => $rotulo) {
            $dados = $temas[$tema];
            if ($tema === 'prodes') {
                foreach ([
                    2008 => 'Desmatamento após 22/07/2008 (PRODES 2009 em diante)',
                    2020 => 'Desmatamento após 31/12/2020 (PRODES 2021 em diante)',
                ] as $ano => $legenda) {
                    $texto = isset($dados['recortes'][$ano])
                        ? $this->areaDaEstimativa($dados['recortes'][$ano], $resolucao)
                        : 'não';
                    $resumo[$legenda] = $this->comCobertura($texto, isset($dados['recortes'][$ano]), $dados);
                }

                continue;
            }

            $total = $dados['total'];
            $texto = match (true) {
                $tema === 'cars' && ! empty($dados['abaixo_resolucao']) => $total.' ('.$this->areaDaEstimativa($dados, $resolucao).')',
                $tema === 'cars' => (string) $total,
                $total === 0 => 'não',
                $tema === 'autos' => "sim ($total)",
                default => "sim ($total, ".$this->areaDaEstimativa($dados, $resolucao).')',
            };
            $resumo[$rotulo] = $this->comCobertura($texto, $total > 0, $dados);
        }

        return $resumo;
    }

    private function comCobertura(string $texto, bool $temRegistro, array $dados): string
    {
        if ($dados['faltantes'] === []) {
            return $texto;
        }

        $faltantes = implode(' · ', $dados['faltantes']);

        return $temRegistro ? $texto.' · '.$faltantes : $faltantes;
    }

    private function areaDaEstimativa(array $dados, ?float $resolucao): string
    {
        if (! empty($dados['abaixo_resolucao']) && $resolucao !== null && $resolucao > 0) {
            $casas = max(4, 1 - (int) floor(log10($resolucao)));

            return 'abaixo da resolução da estimativa (cerca de '.number_format($resolucao, $casas, ',', '.').' ha)';
        }

        return $this->area($dados['area_estimativa_ha']);
    }

    private function area(?float $ha): string
    {
        return match (true) {
            $ha === null => 'estimativa indisponível',
            $ha <= 0 => 'estimativa abaixo da resolução da grade',
            default => number_format($ha, 4, ',', '.').' ha (estimativa)',
        };
    }
}

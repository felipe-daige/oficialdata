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
            'pessoas' => $data['pessoas'] ?? null,
            'resumo' => $this->resumo($data['temas'], $data['pessoas'] ?? null, $data['imovel']['resolucao_estimativa_ha'] ?? null),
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
            ...(empty($imovel['municipio']) ? [] : [['rotulo' => 'Município', 'valor' => $imovel['municipio'].'/'.substr((string) $imovel['car'], 0, 2)]]),
            ['rotulo' => 'Área do polígono', 'valor' => $this->area($imovel['area_calculada_ha'])],
            ['rotulo' => 'Área informada no CAR', 'valor' => $sicar === null ? 'Não informada' : number_format($sicar, 4, ',', '.').' ha'],
            ['rotulo' => 'Polígono lido de', 'valor' => $imovel['fonte_poligono'] ?? 'SICAR'],
        ];
        if ($imovel['aviso_area'] !== null) {
            $itens[] = ['rotulo' => 'Diferença de área', 'valor' => number_format($imovel['diferenca_percentual'], 2, ',', '.').'%', 'nota' => $imovel['aviso_area']];
        }
        foreach ($bloco['resumo'] as $rotulo => $valor) {
            $itens[] = compact('rotulo', 'valor');
        }
        $secoes = [['titulo' => 'Resumo do imóvel', 'meta' => $bloco['mensagem'] ?? null, 'itens' => $itens, 'listas' => []]];
        if (isset($bloco['pessoas'])) {
            $secoes[] = $this->secaoPessoas($bloco['pessoas']);
        }
        foreach (ConsultaMapaRural::TEMAS as $tema => $titulo) {
            // Resultado gravado antes de um tema existir não tem a chave: a ficha mostra o que há.
            $dados = $bloco['temas'][$tema] ?? null;
            if ($dados === null) {
                continue;
            }
            $linhas = $dados['faltantes'];
            if (isset($dados['reserva'])) {
                $linhas[] = $dados['reserva'];
            }
            if ($tema === 'prodes') {
                if ($dados['camadas_selecionadas'] !== []) {
                    $linhas[] = 'Camadas selecionadas: '.implode(', ', $dados['camadas_selecionadas']);
                }
                foreach ($dados['anos'] as $ano => $anoDados) {
                    $linhas[] = $ano.': '.$this->areaDaEstimativa($anoDados, $resolucao);
                }
            }
            if ($tema === 'credito') {
                $linhas[] = 'Fonte: Sicor, do Banco Central, pelo Monitor do Crédito Rural do MapBiomas (CC BY 4.0). Só operações desde 2019 com recurso público, equalização de juros ou Proagro que publicaram a gleba. Ausência aqui não prova que não há crédito ou garantia: confira a matrícula.';
            }
            foreach ($dados['feicoes'] as $feicao) {
                $linhas[] = $this->linhaDaFeicao($tema, $feicao, $resolucao);
            }
            if (($dados['glebas_sem_detalhe'] ?? 0) > 0) {
                $linhas[] = $dados['glebas_sem_detalhe'].' gleba(s) financiada(s) tocam o imóvel e não foram ligadas a uma operação (limite da consulta).';
            }
            if (($dados['operacoes_sem_detalhe'] ?? 0) > 0) {
                $linhas[] = $dados['operacoes_sem_detalhe'].' operação(ões) mais antigas sem valor e banco (limite da consulta).';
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

    private function secaoPessoas(array $pessoas): array
    {
        $linhas = $pessoas['faltantes'];
        foreach ($pessoas['lista'] as $pessoa) {
            $linhas[] = $this->linhaDaPessoa($pessoa);
        }
        if ($pessoas['omitidas'] > 0) {
            $linhas[] = $pessoas['omitidas'].' pessoa(s) adicional(is) contada(s) no resumo.';
        }
        if ($pessoas['sem_identificacao'] > 0) {
            $linhas[] = $pessoas['sem_identificacao'].' registro(s) sem nome nem documento publicado pelo órgão.';
        }
        if (in_array('PF', array_column($pessoas['lista'], 'tipo'), true)) {
            $linhas[] = 'O CPF aparece só com os seis dígitos do meio, para proteger o dado de terceiros.';
        }

        return [
            'titulo' => 'Pessoas com embargo ou auto dentro do imóvel',
            'meta' => $pessoas['total'].' pessoa(s) nas bases que responderam',
            'itens' => [],
            'listas' => [['titulo' => 'Pessoas', 'linhas' => $linhas]],
        ];
    }

    private function linhaDaPessoa(array $pessoa): string
    {
        $estabelecimentos = array_map(
            fn ($cnpj) => $cnpj.(substr($cnpj, 11, 4) === '0001' ? ' (matriz)' : ' (filial)'),
            $pessoa['estabelecimentos'],
        );
        $varios = count($estabelecimentos) > 1;
        $campos = [
            'Nome' => $pessoa['nome'] ?? 'não publicado pelo órgão',
            match ($pessoa['tipo']) {
                'PJ' => $varios ? 'CNPJ raiz' : 'CNPJ',
                'PF' => 'CPF',
                default => 'Documento',
            } => match (true) {
                $pessoa['tipo'] === 'PJ' && ! $varios => $estabelecimentos[0],
                $pessoa['tipo'] !== null => $pessoa['documento'],
                default => 'não publicado ou inválido',
            },
            'Estabelecimentos' => $varios ? implode(', ', $estabelecimentos) : null,
            'Embargos' => (string) $pessoa['embargos'],
            'Autos' => (string) $pessoa['autos'],
            'Mais recente' => $pessoa['mais_recente'] === null ? null : implode('/', array_reverse(explode('-', $pessoa['mais_recente']))),
            'Valor dos autos' => $pessoa['valor_autos'] === null ? null : 'R$ '.number_format($pessoa['valor_autos'], 2, ',', '.'),
        ];

        // Linha em campos "Rótulo: valor": a tela monta a grade a partir dela.
        $partes = [];
        foreach ($campos as $rotulo => $valor) {
            if ($valor !== null) {
                $partes[] = "$rotulo: ".str_replace(' · ', ' - ', $valor);
            }
        }

        return implode(' · ', $partes);
    }

    private function linhaDaFeicao(string $tema, array $feicao, ?float $resolucao): string
    {
        $partes = [(string) $feicao['orgao']];
        if (isset($feicao['pessoa'])) {
            $partes[] = ($tema === 'autos' ? 'Autuado' : 'Embargado').': '
                .implode(', ', array_filter([$feicao['pessoa']['nome'], $feicao['pessoa']['documento']]));
        }
        foreach ([
            'nome' => 'Nome', 'numero' => 'Número', 'serie' => 'Série', 'codigo' => 'CAR', 'data' => 'Data',
            'codigo_parcela' => 'Parcela', 'status' => 'Status', 'matricula' => 'Matrícula', 'cns' => 'CNS do cartório',
            'transcricao' => 'Transcrição', 'data_registro' => 'Registro', 'codigo_incra' => 'Código Incra (SNCR)',
            'natureza' => 'Natureza', 'codigo_sipra' => 'Código SIPRA', 'familias' => 'Famílias', 'municipio' => 'Município',
            'data_obtencao' => 'Obtenção', 'data_titulacao' => 'Titulação',
            'emissor' => 'Emissor', 'empreendimento' => 'Empreendimento', 'atividade' => 'Atividade',
            'validade_inicio' => 'Válida de', 'validade_fim' => 'Válida até', 'car_autorizacao' => 'CAR da autorização',
            'processo' => 'Processo', 'situacao' => 'Situação', 'situacao_desmatamento' => 'Situação do desmatamento',
            'infracao' => 'Infração', 'ato_criacao' => 'Ato de criação', 'esfera' => 'Esfera', 'gestor' => 'Gestor',
            'categoria' => 'Categoria', 'grupo' => 'Grupo', 'etnia' => 'Etnia', 'fase' => 'Fase', 'modalidade' => 'Modalidade',
            'ano' => 'Ano', 'classe' => 'Classe',
            'referencia_bacen' => 'Referência Bacen', 'data_emissao' => 'Emissão', 'vencimento' => 'Vencimento',
            'situacao_credito' => 'Situação',
            'banco' => 'Banco', 'segmento' => 'Segmento', 'fonte_recurso' => 'Fonte do recurso',
            'area_financiada' => 'Área financiada (ha)', 'juros' => 'Juros (% a.a.)', 'cedula' => 'Cédula',
            'cars_declarados' => 'CARs declarados', 'sncr' => 'SNCR', 'cib' => 'CIB',
            'alertas' => 'Alertas de desmatamento na gleba no período',
        ] as $campo => $rotulo) {
            $valor = $feicao[$campo] ?? null;
            if ($valor !== null && $valor !== '') {
                $partes[] = "$rotulo: $valor";
            }
        }
        if ($tema === 'credito' && empty($feicao['gleba_no_imovel'])) {
            $partes[] = 'Gleba fora do polígono deste CAR; o Monitor liga a operação a este CAR';
        }
        if ($tema === 'credito' && empty($feicao['detalhado'])) {
            $partes[] = 'Valor e banco não buscados (limite da consulta)';
        }
        if (isset($feicao['do_proprio_car'])) {
            $partes[] = 'Do próprio CAR: '.($feicao['do_proprio_car'] ? 'sim' : 'não');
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

    private function resumo(array $temas, ?array $pessoas, ?float $resolucao): array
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
                // Não casa polígono de autorização com ano de desmate: só avisa que existe.
                if (($temas['supressao']['total'] ?? 0) > 0 && isset($dados['recortes'][2008])) {
                    $resumo['Desmatamento após 22/07/2008 (PRODES 2009 em diante)'] .= ' · há autorização de supressão registrada no imóvel; confira as datas';
                }

                continue;
            }

            $total = $dados['total'];
            $texto = match (true) {
                $tema === 'sigef' && $total === 0 => 'nenhuma parcela certificada tocando o imóvel',
                $tema === 'sigef' => $this->resumoSigef($dados),
                $tema === 'credito' && $total === 0 && ($dados['glebas_sem_detalhe'] ?? 0) > 0 => $dados['glebas_sem_detalhe'].' gleba(s) financiada(s) no imóvel sem operação ligada',
                $tema === 'credito' && $total === 0 => 'nenhuma operação com recurso público publicada desde 2019',
                $tema === 'credito' => $this->resumoCredito($dados),
                $tema === 'ucs' && $total > 0 => "sim ($total, ".$this->areaDaEstimativa($dados, $resolucao).$this->detalheUcs($dados).')',
                $tema === 'supressao' && $total > 0 => "sim ($total".$this->detalheSupressao($dados).')',
                $tema === 'cars' && ! empty($dados['abaixo_resolucao']) => $total.' ('.$this->areaDaEstimativa($dados, $resolucao).')',
                $tema === 'cars' => (string) $total,
                $total === 0 => 'não',
                $tema === 'autos' => "sim ($total)",
                default => "sim ($total, ".$this->areaDaEstimativa($dados, $resolucao).')',
            };
            $resumo[$rotulo] = $this->comCobertura($texto, $total > 0, $dados);
            if ($tema === 'autos' && $pessoas !== null) {
                $resumo['Pessoas com embargo ou auto no imóvel'] = $this->resumoPessoas($pessoas);
            }
        }

        return $resumo;
    }

    private function resumoSigef(array $dados): string
    {
        $matriculas = array_values(array_unique(array_filter(array_column($dados['feicoes'], 'matricula'))));
        $cns = array_values(array_unique(array_filter(array_column($dados['feicoes'], 'cns'))));
        $partes = [$dados['total'].' parcela(s)'];
        if ($matriculas !== []) {
            $partes[] = (count($matriculas) > 1 ? 'matrículas ' : 'matrícula ').$this->lista($matriculas);
        }
        if ($cns !== []) {
            $partes[] = 'CNS '.$this->lista($cns);
        }

        return 'sim ('.implode('; ', $partes).')';
    }

    private function resumoCredito(array $dados): string
    {
        $bancos = array_values(array_unique(array_filter(array_column($dados['feicoes'], 'banco'))));
        $partes = [$dados['total'].' operação(ões)'];
        if ($dados['a_vencer'] > 0) {
            $partes[] = $dados['a_vencer'].' a vencer';
        }
        if ($dados['valor_total'] > 0) {
            $partes[] = 'R$ '.number_format($dados['valor_total'], 2, ',', '.').($dados['operacoes_sem_detalhe'] > 0 ? ' nas detalhadas' : '');
        }
        if ($bancos !== []) {
            $partes[] = $this->lista(array_slice($bancos, 0, 3));
        }

        return 'sim ('.implode('; ', $partes).')';
    }

    private function detalheUcs(array $dados): string
    {
        $esferas = array_values(array_unique(array_filter(array_map(
            fn ($f) => isset($f['esfera']) ? mb_strtolower((string) $f['esfera']) : null,
            $dados['feicoes'],
        ))));
        $integral = array_filter($dados['feicoes'], fn ($f) => str_contains(mb_strtolower((string) ($f['grupo'] ?? '')), 'integral')
            || strtoupper((string) ($f['grupo'] ?? '')) === 'PI');

        return ($esferas === [] ? '' : '; '.$this->lista($esferas)).($integral === [] ? '' : '; proteção integral');
    }

    private function detalheSupressao(array $dados): string
    {
        $proprias = count(array_filter($dados['feicoes'], fn ($f) => ! empty($f['do_proprio_car'])));

        return $proprias > 0 ? "; $proprias do próprio CAR" : '';
    }

    private function lista(array $itens): string
    {
        return count($itens) > 1 ? implode(', ', array_slice($itens, 0, -1)).' e '.end($itens) : (string) ($itens[0] ?? '');
    }

    private function resumoPessoas(array $pessoas): string
    {
        $sem = $pessoas['sem_identificacao'] > 0 ? $pessoas['sem_identificacao'].' registro(s) sem nome nem documento' : null;
        $texto = match (true) {
            $pessoas['total'] > 0 => $pessoas['total'].($sem === null ? '' : " (mais $sem)"),
            $sem !== null => "nenhuma identificada ($sem)",
            default => 'nenhuma',
        };

        // Base faltante nunca vira "nenhuma": sem registro, a linha diz o que não foi consultado.
        return $this->comCobertura($texto, $pessoas['total'] > 0 || $sem !== null, $pessoas);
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

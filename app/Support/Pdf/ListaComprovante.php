<?php

namespace App\Support\Pdf;

use App\Services\Investigacao\CreditoEstudio;
use App\Support\TextoOficial;

/** A largura das colunas é comum a todas as partes da lista, inclusive a última. */
final class ListaComprovante
{
    private const PROCESSO = ['processo' => 'Processo', 'classe' => 'Classe', 'papel' => 'Parte', 'situacao' => 'Situação', 'distribuicao' => 'Distribuído'];

    private const IMOVEL = ['matricula' => 'Matrícula', 'tipo' => 'Imóvel', 'papel' => 'Papel', 'restricoes' => 'Restrições'];

    private const VEICULO = ['placa' => 'Placa', 'marca_modelo' => 'Marca e Modelo', 'ano' => 'Ano', 'restricoes' => 'Restrições', 'valor_fipe' => 'Valor FIPE'];

    private const PROTESTO = ['cidade' => 'Município', 'uf' => 'UF', 'data_protesto' => 'Data do Protesto', 'valor_protestado' => 'Valor Protestado'];

    private const SOCIEDADE = ['cnpj' => 'CNPJ', 'razao_social' => 'Empresa', 'qualificacao' => 'Vínculo', 'situacao_cadastral' => 'Situação', 'data_entrada' => 'Entrada'];

    private const DIVIDA = ['inscricao' => 'Inscrição', 'natureza' => 'Natureza', 'situacao' => 'Situação', 'inscrita_em' => 'Inscrita em', 'valor' => 'Valor'];

    private const CREDITO = ['credor' => 'Credor', 'debito' => 'Débito em', 'inclusao' => 'Incluído em', 'base' => 'Base', 'valor' => 'Valor'];

    /** Com $limite, numera e destaca a lista inteira, mas só monta as linhas impressas. */
    public static function de(string $chave, array $registros, array $colunas, ?int $limite = null): array
    {
        if (! $registros) {
            return [];
        }
        $tipo = match (true) {
            CreditoEstudio::ehFonte($chave) => 'credito',
            ResultadoFonte::processual($chave, $registros[0]) => 'processo',
            $chave === 'pesquisa_previa_bens' => 'imovel',
            ResultadoFonte::veicular($chave) && isset($registros[0]['placa']) => 'veiculo',
            str_contains($chave, 'protesto') || isset($registros[0]['data_protesto']) => 'protesto',
            $chave === 'participacao_societaria' => 'sociedade',
            $chave === 'pgfn_devedores' && isset($registros[0]['inscricao']) => 'divida',
            default => 'lista',
        };
        $principais = match ($tipo) {
            'processo' => self::PROCESSO,
            'imovel' => self::IMOVEL,
            'veiculo' => self::VEICULO,
            'protesto' => self::PROTESTO,
            'sociedade' => self::SOCIEDADE,
            'divida' => self::DIVIDA,
            'credito' => self::CREDITO,
            default => $colunas,
        };
        $detalhes = match ($tipo) {
            'processo' => ['assunto' => 'Assunto', 'foro' => 'Foro', 'vara' => 'Vara', 'valor_acao' => 'Valor da Causa', 'parte_consultada' => 'Parte Consultada', 'partes' => 'Partes'],
            'imovel' => ['descricao' => 'Descrição', 'situacao' => 'Situação', 'percentual' => 'Participação'],
            'veiculo' => ['cor' => 'Cor', 'chassi' => 'Chassi', 'municipio' => 'Município', 'uf' => 'UF', 'renajud' => 'Renajud', 'multas' => 'Multas'],
            'sociedade' => ['nome_fantasia' => 'Nome Fantasia', 'ficha' => 'Ficha Cadastral', 'endereco' => 'Endereço', 'socios' => 'Sócios', 'saida_detectada_em' => 'Saída Detectada'],
            default => [],
        };
        if (! $principais) {
            // Sem contrato de colunas, só campos de negócio reconhecidos. Nunca despejar o JSON.
            $principais = ['nome' => 'Nome', 'descricao' => 'Descrição', 'numero' => 'Número', 'documento' => 'Documento',
                'situacao' => 'Situação', 'data' => 'Data', 'valor' => 'Valor', 'endereco' => 'Endereço', 'email' => 'E-mail', 'ip' => 'IP'];
        }
        $detalhes += array_diff_key($colunas, $principais, array_flip(['cartorio', 'tribunal', 'cns']));
        $grupos = [];
        $tamanhos = [];
        $atencao = [];
        foreach ($registros as $r) {
            $grupo = self::grupo($r, $tipo);
            $r = match ($tipo) {
                'processo' => [
                    'processo' => $r['processo'] ?? $r['numero_cnj'] ?? $r['cnj'] ?? $r['numero'] ?? '',
                    'papel' => ResultadoFonte::papel($r),
                    'situacao' => $r['situacao'] ?? $r['status'] ?? '',
                    'distribuicao' => $r['distribuicao'] ?? $r['data_distribuicao'] ?? $r['data'] ?? '',
                    'valor_acao' => $r['valor_acao'] ?? $r['valor_causa'] ?? null,
                ] + $r,
                'imovel' => $r + ['papel' => $r['vinculo'] ?? '', 'tipo' => $r['tipo_imovel'] ?? '', 'restricoes' => $r['onus'] ?? ''],
                'veiculo' => [
                    'restricoes' => ResultadoFonte::renajud($r) && empty(ResultadoFonte::restricoes(['restricoes' => $r['restricoes'] ?? null]))
                        ? 'Renajud' : ($r['restricoes'] ?? null),
                ] + $r + ['marca_modelo' => $r['modelo'] ?? '', 'valor_fipe' => $r['fipe'] ?? null],
                'protesto' => $r + ['data_protesto' => $r['data'] ?? '', 'valor_protestado' => $r['valor'] ?? null],
                'divida' => $r + ['inscrita_em' => $r['data_inscricao'] ?? '', 'valor' => $r['total'] ?? null],
                default => $r,
            };
            $partes = [];
            if ($tipo === 'processo' && ! empty($r['partes'])) {
                $polos = self::partes($r['partes']);
                if ($polos && max(array_map('count', $polos)) > 2) {
                    $partes = $polos;
                    unset($r['partes']);
                } else {
                    $r['partes'] = [];
                    foreach ($polos as $polo => $nomes) {
                        $r['partes'][] = $polo.', '.implode(', ', $nomes);
                    }
                }
            }
            $valores = [];
            foreach ($principais + $detalhes as $campo => $rotulo) {
                $valor = TextoComprovante::valor($campo, $r[$campo] ?? '');
                if ($valor !== '') {
                    $valores[$campo] = $valor;
                    $tamanhos[$campo] = max($tamanhos[$campo] ?? 0, mb_strlen($valor));
                }
            }
            $aviso = self::aviso($r);
            $peso = self::atencao($r, $tipo, $grupo);
            $ordem = $tipo === 'processo' ? TextoComprovante::ordemData($r['distribuicao']) : '';
            $grupos[$grupo][] = compact('valores', 'aviso', 'peso', 'ordem', 'partes');
        }

        if ($tipo === 'credito') {
            $tamanhos += array_fill_keys(array_keys($principais), 0);
        }
        $colunas = self::colunas(array_intersect_key($principais, $tamanhos), $tamanhos);
        $legendas = array_diff_key($principais + $detalhes, $colunas);
        $n = 0;
        $linhas = [];
        foreach ($grupos as $grupo => $registrosGrupo) {
            if ($tipo === 'processo') {
                usort($registrosGrupo, fn ($a, $b) => $b['ordem'] <=> $a['ordem']);
            }
            foreach ($registrosGrupo as $r) {
                $n++;
                if ($r['peso']) {
                    $atencao[] = $r['peso'] + ['n' => $n];
                }
                if ($limite !== null && $n > $limite) {
                    continue;
                }
                $celulas = $extra = [];
                foreach ($colunas as $campo => $coluna) {
                    $valor = $r['valores'][$campo] ?? '';
                    if ($valor !== '' && self::detalhar($coluna, $valor)) {
                        $extra[$coluna['rotulo']] = $valor;
                        $valor = '';
                    }
                    $celulas[$campo] = $valor;
                }
                foreach ($legendas as $campo => $rotulo) {
                    if (isset($r['valores'][$campo])) {
                        $extra[$rotulo] = $r['valores'][$campo];
                    }
                }
                $linhas[] = [
                    'n' => $n, 'grupo' => $grupo, 'celulas' => $celulas, 'extra' => $extra,
                    'aviso' => $r['aviso'], 'partes' => $r['partes'],
                ];
            }
        }
        usort($atencao, fn ($a, $b) => $b['valor'] <=> $a['valor']);

        return compact('tipo', 'colunas', 'linhas', 'atencao') + ['grupos' => array_map('count', $grupos)];
    }

    /** @return array<string, list<string>> Aceita tanto as partes estruturadas como a linha do e-SAJ. */
    private static function partes(array|string $partes): array
    {
        $polos = [];
        if (is_string($partes)) {
            $partes = preg_split('/;\s*/u', $partes);
        }
        foreach ($partes as $chave => $entrada) {
            $polo = is_string($chave) ? $chave : 'Parte';
            $entradas = is_array($entrada) && array_is_list($entrada) ? $entrada : [$entrada];
            foreach ($entradas as $parte) {
                if (is_array($parte)) {
                    $papel = $parte['polo'] ?? $parte['papel'] ?? $parte['tipo'] ?? $polo;
                    $nome = TextoOficial::nomeEntidade($parte['nome'] ?? $parte['nome_parte'] ?? null, $parte['documento'] ?? $parte['cnpj'] ?? $parte['cpf'] ?? null);
                    $doc = TextoComprovante::valor('documento', $parte['documento'] ?? $parte['cpf_cnpj'] ?? '');
                    $texto = implode(', ', array_filter([$nome, $doc]));
                } else {
                    $par = explode(':', (string) $parte, 2);
                    $papel = count($par) === 2 ? trim($par[0]) : $polo;
                    $texto = TextoComprovante::nome(end($par));
                }
                if ($texto !== '') {
                    $polos[TextoComprovante::nome($papel)][] = $texto;
                }
            }
        }

        return $polos;
    }

    private static function grupo(array $r, string $tipo): string
    {
        if ($tipo === 'sociedade') {
            return $r['grupo'] ?? '';
        }
        if (filled($r['cartorio'] ?? null) || filled($r['cns'] ?? null)) {
            return implode(', ', array_filter([$r['cidade'] ?? $r['municipio'] ?? '', $r['uf'] ?? '',
                TextoComprovante::nome($r['cartorio'] ?? ''), empty($r['cns']) ? '' : 'CNS '.$r['cns']]));
        }

        return (string) ($r['tribunal'] ?? '');
    }

    private static function aviso(array $r): string
    {
        return implode('. ', array_filter([
            $r['ressalva'] ?? $r['aviso'] ?? null,
            ! empty($r['acervo_incompleto']) ? 'Cartório com acervo incompleto' : '',
            ! empty($r['indisponivel']) ? 'Atenção, serventia indisponível na busca' : '',
            ! empty($r['possivel_homonimo']) ? 'Possível homônimo. Confira as partes do processo.' : '',
        ]));
    }

    private static function atencao(array $r, string $tipo, string $grupo): ?array
    {
        if ($tipo === 'processo' && ResultadoFonte::ativo($r) && ResultadoFonte::reu($r)) {
            return [
                'id' => $r['processo'],
                'descricao' => implode(', ', array_filter([$grupo, $r['vara'] ?? '', $r['classe'] ?? ''])),
                'motivo' => 'Parte Ré',
                'valor' => TextoComprovante::centavos($r['valor_acao']),
            ];
        }
        if ($tipo === 'imovel' || $tipo === 'veiculo') {
            $motivo = ResultadoFonte::restricoes($r);
            if ($motivo) {
                return [
                    'id' => $r['matricula'] ?? $r['placa'] ?? '',
                    'descricao' => $r['marca_modelo'] ?? $grupo,
                    'motivo' => $motivo,
                    'valor' => TextoComprovante::centavos($r['valor_fipe'] ?? null),
                ];
            }
        }

        return null;
    }

    private static function colunas(array $rotulos, array $tamanhos): array
    {
        $colunas = [];
        $disponivel = 682 - 44; // Nº, inclusive para quatro algarismos.
        foreach ($rotulos as $campo => $rotulo) {
            $tipo = match (true) {
                in_array($campo, ['papel', 'qualificacao'], true) => 'papel',
                in_array($campo, ['situacao', 'situacao_cadastral', 'restricoes'], true) => 'selo',
                preg_match('/^(valor|total$|fipe|capital_social)/', $campo) === 1 => 'dinheiro',
                preg_match('/^(cpf|cnpj|documento|matricula|processo$|chassi|placa|inscricao|numero|ip$|codigo|cns)/', $campo) === 1 => 'codigo',
                preg_match('/^(data|distribuicao|inscrita_em|debito$|inclusao$)/', $campo) === 1 => 'data',
                default => 'texto',
            };
            $largura = match ($tipo) {
                'dinheiro', 'codigo' => (int) ceil(7.2 * $tamanhos[$campo]) + 18,
                'data' => 96,
                'papel', 'selo' => min(174, $tamanhos[$campo] * 7 + 36),
                default => match ($campo) {
                    'uf' => 44,
                    'ano' => 96,
                    default => min(132, $tamanhos[$campo] * 7 + 16),
                },
            };
            $largura = max($largura, min(130, mb_strlen($rotulo) * 7 + 16));
            if (($campo === 'ip' && $tamanhos[$campo] > 15) || ($largura > 402 && count($rotulos) > 1)) {
                continue;
            }
            $colunas[$campo] = compact('tipo', 'rotulo', 'largura');
        }
        // Identificadores e montantes conservam a largura. A data desce primeiro.
        while (count($colunas) > 1 && (count($colunas) > 5 || array_sum(array_column($colunas, 'largura')) > $disponivel)) {
            $datas = array_filter($colunas, fn ($c) => $c['tipo'] === 'data');
            $secundarias = array_filter($colunas, fn ($c) => ! in_array($c['tipo'], ['codigo', 'dinheiro'], true));
            $campo = array_key_last($datas ?: $secundarias ?: $colunas);
            unset($colunas[$campo]);
        }
        if ($colunas !== []) {
            $alvo = array_key_first(array_filter($colunas, fn ($c) => $c['tipo'] === 'texto')) ?? array_key_first($colunas);
            $colunas[$alvo]['largura'] += $disponivel - array_sum(array_column($colunas, 'largura'));
        }

        return $colunas;
    }

    private static function detalhar(array $coluna, string $valor): bool
    {
        $largura = $coluna['largura'] - 16;
        if (in_array($coluna['tipo'], ['selo', 'papel'], true)) {
            return mb_strlen($valor) * 7 + 16 > $largura;
        }
        if (in_array($coluna['tipo'], ['codigo', 'dinheiro', 'data'], true)) {
            return mb_strlen($valor) * 7.2 > $largura;
        }

        $maior = max(array_map('mb_strlen', explode(' ', $valor)));

        return mb_strlen($valor) * 7 > 2 * $largura || $maior * 8 > $largura || str_contains($valor, '@') && mb_strlen($valor) * 8 > $largura;
    }
}

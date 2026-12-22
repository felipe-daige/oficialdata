<?php

namespace App\Services\Investigacao;

use App\Models\ConsultaResultado;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Cartorio\ResolvedorEnderecoImovel;
use App\Services\Consultas\ResultadoDetalhePresenter;
use App\Support\DataBr;
use App\Support\Dinheiro;
use App\Support\NomeFonte;

/** Projeção dos blocos já entregues no lote. Não lê outras consultas da ficha. */
final class FamiliasLoteEstudio
{
    private const DIVIDAS = ['protestos', 'pgfn_devedores', 'pge_sp_divida_ativa'];

    private const BENS = ['pesquisa_previa_bens', 'participacao_societaria', 'historico_veicular'];

    public function __construct(
        private readonly FichaPessoa $ficha,
        private readonly ResultadoDetalhePresenter $detalhe,
        private readonly ResolvedorEnderecoImovel $serventias,
    ) {}

    /** @param  iterable<ConsultaResultado>  $resultados */
    public function ler(int $conta, iterable $resultados): array
    {
        $certidoes = $dividas = $imoveis = $empresas = $veiculos = $vazias = [];
        $enderecos = [];
        foreach ($resultados as $resultado) {
            foreach ($this->respostas($conta, $resultado) as [$origem, $bloco, $previa, $indicador, $ausente, $incerta]) {
                $fonte = $origem['fonte'];
                if ($indicador) {
                    if ($ausente) {
                        $vazias[] = $origem + ['familia' => 'certidoes'];
                    } else {
                        $certidoes[] = $origem + $this->certidao($bloco, $indicador, $previa, $incerta);
                    }

                    continue;
                }
                if ($incerta) {
                    continue;
                }
                $nada = $bloco['nada_consta'] ?? ($ausente || $previa['resumo'] === 'Consulta negativa'
                    || (($bloco['total_registros'] ?? null) === 0 && $previa['resumo'] !== 'Consulta positiva'));
                if (in_array($fonte, self::DIVIDAS, true)) {
                    $linhas = $this->dividas($origem, $bloco);
                    if (! $linhas && $nada) {
                        $dividas[] = $origem + ['nada' => true];
                    }
                    array_push($dividas, ...$linhas);

                    continue;
                }
                if ($nada && empty($bloco['provisorio']) && empty($bloco['cobertura']['retries_pendentes']) && empty($bloco['cobertura']['leitura_parcial'])) {
                    $vazias[] = $origem + ['familia' => 'bens'];
                }
                foreach ($this->linhas($bloco['imoveis'] ?? []) as $imovel) {
                    if (isset($imovel['matricula']) || isset($imovel['cartorio'])) {
                        $imoveis[] = $this->imovel($imovel, $enderecos);
                    }
                }
                foreach (['participacoes', 'encerradas'] as $grupo) {
                    foreach ($this->linhas($bloco[$grupo] ?? []) as $empresa) {
                        $empresas[] = [
                            'razao_social' => $empresa['razao_social'] ?? null, 'cnpj' => $empresa['cnpj'] ?? null,
                            'cargo' => $empresa['qualificacao_descricao'] ?? $empresa['cargo'] ?? $empresa['qualificacao'] ?? null,
                            'participacao' => $empresa['participacao'] ?? $empresa['percentual_participacao'] ?? null,
                            'situacao' => $empresa['situacao_cadastral'] ?? $empresa['situacao'] ?? null,
                            'encerrada' => $grupo === 'encerradas', 'indicio' => ($bloco['confianca'] ?? '') === 'INDICIO',
                        ];
                    }
                }
                if ($fonte === 'historico_veicular') {
                    foreach ($this->linhas($bloco['registros'] ?? []) as $veiculo) {
                        $campos = array_intersect_key($veiculo, array_flip(['placa', 'chassi', 'marca_modelo', 'ano', 'municipio', 'uf']));
                        if ($campos) {
                            $veiculos[] = $campos;
                        }
                    }
                }
            }
        }

        $bens = compact('imoveis', 'empresas', 'veiculos') + [
            'veiculos_manutencao' => CatalogoFontesAvulsas::emManutencao('historico_veicular'),
        ];
        $estados = array_count_values(array_column($certidoes, 'estado'));
        $abertas = array_filter($dividas, fn ($d) => empty($d['nada']));
        $valores = array_filter(array_column($abertas, 'valor'), fn ($v) => $v !== null);
        $resumo = [
            'certidoes' => count($certidoes), 'negativas' => $estados['negativa'] ?? 0,
            'positivas' => $estados['positiva'] ?? 0, 'indeterminadas' => $estados['indeterminada'] ?? 0,
            'dividas' => count($abertas), 'credores' => count(array_unique(array_filter(array_column($abertas, 'credor')))),
            'total_aberto' => $valores ? array_sum(array_map(fn ($v) => (int) round($v * 100), $valores)) / 100 : null,
            'imoveis' => count($imoveis), 'empresas' => count($empresas), 'veiculos' => count($veiculos),
            'sem_resultados' => $vazias,
        ];

        return compact('certidoes', 'dividas', 'bens', 'resumo');
    }

    private function respostas(int $conta, ConsultaResultado $resultado): iterable
    {
        $dados = (array) $resultado->resultado_dados;
        $fontes = array_intersect_key($dados, array_flip([...self::DIVIDAS, ...self::BENS]));
        $documentos = preg_grep('/^(cnd|certidao_|crf_fgts|ceat_trt|cetesb_cnd|svma_certidao_ambiental|pge_sp_cndt)/', array_keys($dados));
        if (! $documentos && ! $fontes) {
            return;
        }

        // A ficha filtra as respostas em andamento e gera a URL autenticada do comprovante.
        $previas = array_column($this->ficha->previasConsulta($conta, $resultado), null, 'chave');
        $indicadores = $documentos ? array_column($this->detalhe->certidoes($resultado), null, 'chave') : [];
        foreach (array_merge($documentos, array_keys($fontes)) as $fonte) {
            $bloco = $dados[$fonte];
            $meta = $dados['_fontes_meta'][$fonte] ?? [];
            if (! is_array($bloco) || ! $bloco) {
                continue;
            }
            $status = mb_strtoupper((string) ($bloco['status_consulta'] ?? $bloco['status'] ?? ''));
            if (isset($dados['_fontes_erro'][$fonte]) || isset($dados['_fontes_excluidas'][$fonte])
                || in_array($status, ['EM_EMISSAO', 'EM ANDAMENTO', 'NAO_CONSULTADA', 'AUTORIZACAO_PENDENTE'], true)) {
                continue;
            }
            $previa = $previas[$fonte] ?? null;
            $incerta = $status === 'INDETERMINADO' || mb_strtoupper((string) ($meta['status'] ?? '')) === 'INDETERMINADO';
            if (! $previa && ! ($incerta && $resultado->isSucesso() && empty($meta['status']))) {
                continue;
            }
            $nome = NomeFonte::de($fonte);
            $data = $meta['em'] ?? $bloco['consultado_em'] ?? null;
            $data = is_string($data) && $data !== '' ? $data : $resultado->consultado_em?->toIso8601String();
            $origem = compact('fonte', 'nome', 'data');
            $ausente = in_array($status, ['NAO_ENCONTRADO', 'NAO_ENCONTRADA', 'NADA_ENCONTRADO', 'SEM_RESULTADOS'], true);
            $documento = in_array($fonte, $documentos, true);
            if ($documento && ! isset($indicadores[$fonte])) {
                continue; // A via direta pode ter sido substituída pela comercial no presenter.
            }
            $indicador = $documento ? $indicadores[$fonte] : null;
            yield [$origem, $bloco, $previa, $indicador, $ausente, $incerta];
        }
    }

    /** Só campos simples da fonte podem ir para uma célula. */
    private function linhas(mixed $lista): iterable
    {
        foreach ((array) $lista as $linha) {
            if (is_array($linha) && ($campos = array_filter($linha, 'is_scalar'))) {
                yield $campos;
            }
        }
    }

    private function certidao(array $bloco, array $indicador, ?array $previa, bool $incerta): array
    {
        $estado = match ($incerta ? null : $indicador['estado']) {
            'regular' => 'negativa',
            'atencao' => 'positiva',
            default => 'indeterminada',
        };
        $linha = (array) ($bloco['processos'][0] ?? $bloco['registros'][0] ?? []);
        $bloco = array_filter($bloco, 'is_scalar');
        $linha = array_filter($linha, 'is_scalar');
        $positiva = $estado === 'positiva';

        return [
            'estado' => $estado,
            'validade' => DataBr::formatar($bloco['data_validade'] ?? null),
            'comprovante_url' => $previa['comprovante'] ?? null,
            'motivo' => $positiva ? ($bloco['motivo'] ?? $bloco['mensagem'] ?? null) : null,
            'processo' => $positiva ? ($bloco['processo'] ?? $bloco['numero_processo'] ?? $linha['processo'] ?? $linha['numero_cnj'] ?? null) : null,
            'valor' => $positiva ? $this->reais($bloco['valor'] ?? $linha['valor'] ?? $linha['valor_causa'] ?? null) : null,
        ];
    }

    private function dividas(array $origem, array $bloco): array
    {
        $linhas = [];
        $fonte = $origem['fonte'];
        $orgao = match ($fonte) {
            'pgfn_devedores' => 'PGFN',
            'pge_sp_divida_ativa' => 'PGE-SP',
            default => null,
        };
        // Na PGFN cada natureza agrupa inscrições. Não somar subtotais nem inscrições suspensas.
        foreach ((array) ($bloco['registros'] ?? $bloco['protestos'] ?? []) as $grupo) {
            if (! is_array($grupo) || ! $grupo) {
                continue;
            }
            $itens = $grupo['debitos'] ?? [$grupo];
            $grupo = array_filter($grupo, 'is_scalar');
            foreach ($this->linhas($itens) as $r) {
                $linhas[] = $origem + [
                    'credor' => $r['cartorio'] ?? $r['credor'] ?? $orgao,
                    'origem' => $r['origem'] ?? $r['receita'] ?? $grupo['descricao'] ?? null,
                    'valor' => $this->reais($r['valor_protestado'] ?? $r['valor_divida'] ?? $r['normalizado_valor_atualizado']
                        ?? $r['normalizad_valor_atualizado'] ?? $r['valor_atualizado'] ?? $r['valor'] ?? $r['total'] ?? null),
                    'desde' => DataBr::formatar($r['data_protesto'] ?? $r['data_inscricao'] ?? $r['desde'] ?? null),
                    'cidade' => $r['cidade'] ?? $r['municipio'] ?? null, 'uf' => $r['uf'] ?? null,
                ];
            }
        }

        return $linhas;
    }

    private function reais(mixed $valor): ?float
    {
        if (is_numeric($valor)) {
            return round((float) $valor, 2);
        }
        if (is_string($valor) && preg_match('/^(?:R\$\s*)?(?:\d{1,3}(?:\.\d{3})+|\d+),\d{2}$/uD', trim($valor))) {
            return Dinheiro::deBrl($valor);
        }

        return null;
    }

    private function imovel(array $i, array &$enderecos): array
    {
        $cidade = $i['cidade'] ?? $i['municipio'] ?? null;
        $uf = $i['uf'] ?? null;
        $matricula = $i['matricula'] ?? null;
        $numero = $i['cartorio_numero'] ?? $i['numero_cartorio'] ?? null;
        $pedido = ['uf' => $uf, 'municipio' => $cidade, 'cartorio' => $numero !== null ? (string) $numero : null];
        // O CNS identifica a serventia. O número de ordem do portal não se deduz do nome.
        if (! empty($i['cns'])) {
            $alvo = ['imovel_cns' => $i['cns'], 'imovel_uf' => $uf, 'imovel_municipio' => $cidade];
            $endereco = $enderecos[json_encode($alvo)] ??= $this->serventias->resolver($alvo, 'matricula');
            if (isset($endereco['imovel_cartorio'])) {
                $pedido = ['uf' => $endereco['imovel_uf'], 'municipio' => $endereco['imovel_municipio'], 'cartorio' => $endereco['imovel_cartorio']];
            }
        }

        return compact('matricula', 'cidade', 'uf', 'pedido') + ['cartorio' => $i['cartorio'] ?? null];
    }
}

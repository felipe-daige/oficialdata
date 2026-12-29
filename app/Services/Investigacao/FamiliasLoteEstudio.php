<?php

namespace App\Services\Investigacao;

use App\Models\ConsultaResultado;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Cartorio\ResolvedorEnderecoImovel;
use App\Services\Consultas\ResultadoDetalhePresenter;
use App\Services\Rfb\NomeCanonico;
use App\Services\Rfb\ParticipacaoSocietaria;
use App\Support\Bem;
use App\Support\DataBr;
use App\Support\Dinheiro;
use App\Support\Documento;
use App\Support\NomeFonte;
use App\Support\Parentesco;

/** Projeção dos blocos já entregues no lote. Não lê outras consultas da ficha. */
final class FamiliasLoteEstudio
{
    private const DIVIDAS = ['protestos', 'pgfn_devedores', 'pge_sp_divida_ativa'];

    private const BENS = ['pesquisa_previa_bens', 'participacao_societaria', 'historico_veicular'];

    private const VINCULOS = ['cadastro', 'participacao_societaria', 'vinculos_societarios', 'investigativa_cpf'];

    private const CREDITO = ['credito_score_pf', 'credito_score_pj', 'renda_presumida', 'cadastro_pf', 'obito'];

    public function __construct(
        private readonly FichaPessoa $ficha,
        private readonly ResultadoDetalhePresenter $detalhe,
        private readonly ResolvedorEnderecoImovel $serventias,
    ) {}

    /** @param  iterable<ConsultaResultado>  $resultados */
    public function ler(int $conta, iterable $resultados, bool $individual): array
    {
        $certidoes = $dividas = $imoveis = $empresas = $veiculos = $vazias = [];
        $enderecos = $fontesVinculos = [];
        $alvo = null;
        $credito = ['score' => null, 'negativacoes' => null, 'renda' => null, 'cpf_situacao' => null, 'obito' => null];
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
                if (in_array($fonte, self::CREDITO, true)) {
                    if ($individual) {
                        $this->credito($credito, $vazias, $origem, $bloco, $incerta);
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
                if (in_array($fonte, self::VINCULOS, true) && $individual) {
                    $alvo = $resultado;
                    $fontesVinculos[$fonte] = $bloco;
                    if ($nada || ($fonte === 'investigativa_cpf' && ($bloco['parentes'] ?? null) === [])) {
                        $vazias[] = $origem + ['familia' => 'vinculos'];
                    }
                }
                if (! in_array($fonte, self::BENS, true)) {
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

        $vinculos = $this->vinculos($alvo, $fontesVinculos);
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
            'socios' => count($vinculos['socios']), 'empresas_vinculos' => count($vinculos['empresas']),
            'parentes' => count($vinculos['parentes']), 'pistas' => count($vinculos['pistas']),
            'sem_resultados' => $vazias,
        ];

        return compact('certidoes', 'dividas', 'bens', 'vinculos', 'credito', 'resumo');
    }

    private function respostas(int $conta, ConsultaResultado $resultado): iterable
    {
        $dados = (array) $resultado->resultado_dados;
        // CadastroFonte grava o CNPJ na raiz. Aplicar à projeção os mesmos filtros da ficha.
        if (array_key_exists('qsa', $dados) || isset($dados['razao_social'])) {
            $dados['cadastro'] = array_intersect_key($dados, array_flip([
                'razao_social', 'situacao_cadastral', 'data_inicio_atividade', 'capital_social', 'endereco', 'qsa',
            ]));
            $resultado = clone $resultado;
            $resultado->resultado_dados = $dados;
        }
        $fontes = array_intersect_key($dados, array_flip([...self::DIVIDAS, ...self::BENS, ...self::VINCULOS, ...self::CREDITO]));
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
                || in_array($status, ['PENDENTE', 'PROCESSANDO', 'EM_EMISSAO', 'EM ANDAMENTO', 'NAO_CONSULTADA', 'AUTORIZACAO_PENDENTE'], true)) {
                continue;
            }
            $previa = $previas[$fonte] ?? null;
            $incerta = $status === 'INDETERMINADO' || mb_strtoupper((string) ($meta['status'] ?? '')) === 'INDETERMINADO';
            $scoreRecebido = $incerta && in_array($fonte, ['credito_score_pf', 'credito_score_pj'], true)
                && is_numeric($bloco['score'] ?? null) && ($meta['status'] ?? '') === 'indeterminado';
            if (! $previa && ! $scoreRecebido && ! ($incerta && $resultado->isSucesso() && empty($meta['status']))) {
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

    private function credito(array &$credito, array &$vazias, array $origem, array $bloco, bool $incerta): void
    {
        $fonte = $origem['fonte'];
        $campos = array_filter($bloco, 'is_scalar');
        if (in_array($fonte, ['credito_score_pf', 'credito_score_pj'], true)) {
            // O veredito e o total são das negativações. Até uma negativa pode trazer score.
            $negativacoes = $this->negativacoes($bloco);
            if ($negativacoes) {
                $credito['negativacoes'] = $origem + $negativacoes;
            }
            if (is_numeric($campos['score'] ?? null)) {
                $minimo = $campos['score_minimo'] ?? $bloco['escala']['minimo'] ?? null;
                $maximo = $campos['score_maximo'] ?? $bloco['escala']['maximo'] ?? null;
                $credito['score'] = $origem + [
                    'valor' => (int) $campos['score'], 'faixa' => $campos['score_faixa'] ?? null,
                    'escala' => is_numeric($minimo) && is_numeric($maximo) && $maximo > $minimo
                        ? ['minimo' => (int) $minimo, 'maximo' => (int) $maximo] : null,
                ];

                return;
            }
            if ($negativacoes && ! $negativacoes['nada']) {
                return; // Sem score, mas com negativação: nunca é "Nada Consta".
            }
        } elseif ($fonte === 'renda_presumida') {
            $faixa = $campos['renda_presumida'] ?? null;
            $classe = $campos['classe_economica'] ?? null;
            if ($classe === 'X') {
                $classe = null;
            }
            if (filled($faixa) || filled($classe)) {
                $credito['renda'] = $origem + compact('faixa', 'classe');

                return;
            }
        } elseif ($fonte === 'cadastro_pf') {
            if (filled($campos['situacao_cadastral'] ?? null)) {
                $credito['cpf_situacao'] = $origem + ['situacao' => $campos['situacao_cadastral']];
            }

            return;
        } elseif ($fonte === 'obito') {
            if (is_bool($campos['consta_obito'] ?? null)) {
                $credito['obito'] = $origem + [
                    'consta' => $campos['consta_obito'], 'situacao' => $campos['situacao_origem'] ?? null,
                    'data_obito' => DataBr::formatar($campos['data_obito'] ?? null),
                ];
            }

            return;
        }
        if (! $incerta) {
            $vazias[] = $origem + ['familia' => 'credito'];
        }
    }

    /** Débitos que o bureau informou. `null` quando ele respondeu sem dizer se há negativação. */
    private function negativacoes(array $bloco): ?array
    {
        $registros = [];
        foreach ($this->linhas($bloco['registros'] ?? []) as $r) {
            $registros[] = [
                // O bureau antepõe o código da praça ao credor: "MG-PSA/PONTUAL MMC LTDA".
                'credor' => preg_replace('#^[A-Z]{2}-[A-Z]{2,4}/(?=\S)#', '', trim((string) ($r['informante'] ?? ''))) ?: null,
                'valor' => $this->reais($r['valor'] ?? null),
                'debito' => $r['data_debito'] ?? null, 'inclusao' => $r['data_disponibilizacao'] ?? null,
                'base' => $r['praca'] ?? null, 'uf' => $r['uf'] ?? null,
            ];
        }
        $total = max((int) ($bloco['total_registros'] ?? 0), count($registros));
        $protestos = (int) ($bloco['protestos_informados'] ?? 0);
        $nada = $total === 0 && $protestos === 0;
        if ($nada && (! isset($bloco['total_registros']) || mb_strtolower((string) ($bloco['status'] ?? '')) !== 'negativa')) {
            return null;
        }
        usort($registros, fn ($a, $b) => ($b['valor'] ?? 0) <=> ($a['valor'] ?? 0));

        return ['nada' => $nada, 'total' => $total, 'valor' => $this->reais($bloco['valor_total'] ?? null),
            'protestos' => $protestos, 'registros' => $registros];
    }

    private function vinculos(?ConsultaResultado $alvo, array $fontes): array
    {
        $empresa = null;
        $socios = $empresas = $parentes = $pistas = [];
        if (! $alvo) {
            return compact('empresa', 'socios', 'empresas', 'parentes', 'pistas') + ['tipo_pessoa' => null];
        }
        $documento = Documento::normalizar($alvo->alvo_documento ?: $alvo->alvoContexto()['documento']
            ?: $alvo->participante?->documento ?: $alvo->cliente?->documento);
        $tipo = Documento::ehCnpj($documento) ? 'PJ' : (Documento::ehCpf($documento) ? 'PF' : null);
        $cadastro = $fontes['cadastro'] ?? [];
        if ($tipo === 'PJ' && $cadastro) {
            $dados = array_filter($cadastro, 'is_scalar');
            $endereco = array_filter((array) ($cadastro['endereco'] ?? []), 'is_scalar');
            $empresa = [
                'razao_social' => $dados['razao_social'] ?? null, 'situacao' => $dados['situacao_cadastral'] ?? null,
                'abertura' => DataBr::formatar($dados['data_inicio_atividade'] ?? null),
                'capital' => $this->reais($dados['capital_social'] ?? null),
                'cidade' => $endereco['municipio'] ?? null, 'uf' => $endereco['uf'] ?? null,
            ];
            if (! array_filter($empresa, 'filled')) {
                $empresa = null;
            }
            foreach ($this->linhas($cadastro['qsa'] ?? []) as $linha) {
                $this->socio($socios, $linha, 'cadastro');
            }
        }
        if ($tipo === 'PF') {
            foreach ($this->linhas($fontes['investigativa_cpf']['parentes'] ?? []) as $pessoa) {
                if (filled($pessoa['nome'] ?? null) || filled($pessoa['cpf'] ?? null)) {
                    $parentes[] = [
                        'nome' => $pessoa['nome'] ?? null, 'documento' => $pessoa['cpf'] ?? null,
                        'parentesco' => Parentesco::rotulo($pessoa['parentesco'] ?? null),
                    ];
                }
            }
        }
        $rede = $fontes['vinculos_societarios']['relacionamentos'] ?? [];
        $this->relacionamentos($rede, $tipo, $documento, $socios, $empresas);
        foreach ((array) ($fontes['participacao_societaria']['participacoes'] ?? []) as $participacao) {
            if (is_array($participacao)) {
                $this->outraEmpresa($empresas, $participacao, $socios, $documento);
            }
        }
        foreach ($empresas as $outra) {
            if (count($outra['socios']) >= 2 && Documento::ehCnpj($outra['cnpj']) && Documento::valido($outra['cnpj']) && $outra['razao_social']) {
                $pistas[] = ['socios' => $outra['socios'], 'empresa' => $outra['razao_social'], 'cnpj' => $outra['cnpj']];
            }
        }

        return compact('empresa', 'parentes', 'pistas') + [
            'tipo_pessoa' => $tipo, 'socios' => array_values($socios), 'empresas' => array_values($empresas),
        ];
    }

    private function relacionamentos(mixed $rede, ?string $tipo, string $documento, array &$socios, array &$empresas): void
    {
        // O grafo achatado guarda o nível, mas perdeu a aresta com o pai.
        // Não atribuir uma coligada ao último sócio da lista.
        foreach ((array) $rede as $no) {
            if (! is_array($no) || ($no['ativo'] ?? null) === false || ! is_string($no['documento'] ?? null)) {
                continue;
            }
            $nivel = $no['nivel'] ?? null;
            $doc = Documento::normalizar($no['documento']);
            if ($tipo === 'PJ' && $nivel === 1 && Documento::ehCpf($doc)) {
                $cargo = collect((array) ($no['historicos'] ?? []))->firstWhere('ativo', true)['cargo'] ?? null;
                if (is_string($cargo) && Bem::vinculoPorQualificacao($cargo) === Bem::VINCULO_SOCIO) {
                    $this->socio($socios, array_filter($no + ['cargo' => $cargo], 'is_scalar'), 'vinculos_societarios');
                }
            } elseif (Documento::ehCnpj($doc) && ! $this->mesmaEmpresa($doc, $documento) && ($nivel === 1 || ($tipo === 'PJ' && $nivel === 2))) {
                $empresas[$doc] = [
                    'cnpj' => $doc, 'razao_social' => is_string($no['nome'] ?? null) ? $no['nome'] : null,
                    'situacao' => ($no['baixada'] ?? null) === true ? 'Baixada' : null,
                    'fonte' => 'vinculos_societarios', 'socios' => [],
                ];
            }
        }
    }

    private function socio(array &$socios, array $linha, string $fonte): void
    {
        $nome = $linha['nome'] ?? null;
        $documento = $linha['cpf_cnpj'] ?? $linha['documento'] ?? null;
        if (blank($nome) && blank($documento)) {
            return;
        }
        $chave = $this->chaveSocio($linha) ?? 'linha-'.count($socios);
        $socios[$chave] ??= compact('nome', 'documento', 'fonte') + [
            'cargo' => $linha['qualificacao'] ?? $linha['cargo'] ?? null,
            'participacao' => $linha['participacao'] ?? $linha['percentual_participacao'] ?? null,
        ];
    }

    private function chaveSocio(array $socio): ?string
    {
        $doc = (string) ($socio['cpf_cnpj'] ?? $socio['documento'] ?? '');
        if ($mascara = ParticipacaoSocietaria::normalizarMascara($doc)) {
            // Mesma chave da busca da Receita. A máscara isolada não identifica uma pessoa.
            $nome = NomeCanonico::normalizar((string) ($socio['nome'] ?? ''));

            return $nome !== '' ? $mascara.'|'.$nome : null;
        }

        return Documento::valido($doc) ? Documento::normalizar($doc) : null;
    }

    private function mesmaEmpresa(string $doc, string $alvo): bool
    {
        // Matriz e filial têm a mesma raiz. Não contam como outra empresa.
        return Documento::ehCnpj($alvo) && substr($alvo, 0, 8) === substr($doc, 0, 8);
    }

    private function outraEmpresa(array &$empresas, array $participacao, array $socios, string $alvo): void
    {
        $linha = array_filter($participacao, 'is_scalar');
        $cnpj = $linha['cnpj'] ?? null;
        $nome = $linha['razao_social'] ?? null;
        $doc = Documento::normalizar($cnpj);
        if (($doc === '' && blank($nome)) || $this->mesmaEmpresa($doc, $alvo)) {
            return;
        }
        $chave = Documento::ehCnpj($doc) ? $doc : 'linha-'.count($empresas);
        $anterior = $empresas[$chave] ?? [];
        $comuns = $anterior['socios'] ?? [];
        foreach ($this->linhas($participacao['socios'] ?? []) as $socio) {
            $socioDoAlvo = $socios[$this->chaveSocio($socio)] ?? null;
            // O QSA também inclui quem apenas administra a sociedade.
            if (filled($socioDoAlvo['nome'] ?? null)
                && Bem::vinculoPorQualificacao($socioDoAlvo['cargo']) !== Bem::VINCULO_ADMINISTRADOR
                && Bem::vinculoPorQualificacao($socio['qualificacao'] ?? null) !== Bem::VINCULO_ADMINISTRADOR) {
                $comuns[] = $socioDoAlvo['nome'];
            }
        }
        $empresas[$chave] = [
            'cnpj' => $cnpj, 'razao_social' => $nome ?? $anterior['razao_social'] ?? null,
            'situacao' => $linha['situacao_cadastral'] ?? $linha['situacao'] ?? $anterior['situacao'] ?? null,
            'fonte' => 'participacao_societaria', 'socios' => array_values(array_unique($comuns)),
        ];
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

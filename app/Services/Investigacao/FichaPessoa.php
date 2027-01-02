<?php

namespace App\Services\Investigacao;

use App\Models\ConsultaResultado;
use App\Models\Pessoa;
use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\ResultadoDetalhePresenter;
use App\Services\Investigacao\Cruzamento\CruzamentoFontesService;
use App\Support\DataBr;
use App\Support\Dinheiro;
use App\Support\Documento;
use App\Support\EstadoFonteConsulta;
use App\Support\FonteSensivel;
use App\Support\Mapas\EnderecoTexto;
use App\Support\NomeFonte;
use App\Support\Parentesco;
use App\Support\Pdf\TextoComprovante;
use App\Support\Uf;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Ficha de PF a partir do acervo da conta. Não consulta provedores nem altera snapshots. */
class FichaPessoa
{
    /** Fontes fora de venda. A falha antiga não aparece, porque não há como tentar de novo. A resposta guardada continua. */
    private const RETIRADAS = ['sefaz_sp_cadin'];

    private const ORIGENS = [
        'cadastro_pf' => 'Receita Federal',
        'investigativa_cpf' => 'Fonte privada',
        'renda_presumida' => 'Renda presumida · bureau de crédito',
        'obito' => 'Óbito (histórico)',
        'obito_parentescos' => 'Óbito e parentesco (histórico)',
    ];

    private const IDENTIDADE = [
        'cadastro_pf' => ['nome' => 'Nome', 'nome_civil' => 'Nome civil', 'nome_social' => 'Nome social',
            'data_nascimento' => 'Nascimento', 'nome_mae' => 'Mãe', 'nome_pai' => 'Pai', 'uf' => 'UF',
            'data_inscricao' => 'Inscrição no CPF'],
        'investigativa_cpf' => ['nome' => 'Nome', 'nascimento' => 'Nascimento', 'mae' => 'Mãe', 'pai' => 'Pai',
            'sexo' => 'Sexo', 'estado_civil' => 'Estado civil', 'profissao' => 'Profissão',
            'escolaridade' => 'Escolaridade', 'nacionalidade' => 'Nacionalidade', 'pis' => 'PIS',
            'titulo_eleitoral' => 'Título eleitoral'],
    ];

    private const CAMPOS_ESTUDIO = self::IDENTIDADE + [
        'cadastro_quod' => ['nome' => 'Nome', 'data_nascimento' => 'Nascimento'],
        'renda_presumida' => ['profissao' => 'Profissão', 'fonte_renda' => 'Fonte de renda'],
    ];

    /** O PDF recebe os blocos guardados. A ficha do Estúdio recebe só os cruzamentos aproveitáveis. */
    public function paraDocumento(int $userId, string $documento, bool $comIndicadores = false, bool $comBlocos = false, bool $comCruzamentos = false): array
    {
        $documento = Documento::normalizar($documento) ?? '';
        $resultados = $this->resultadosDoDocumento($userId, $documento)->get();

        return $this->lerResultados($userId, $documento, $resultados, $comIndicadores, $comBlocos, $comCruzamentos);
    }

    private function resultadosDoDocumento(int $userId, string $documento): \Illuminate\Database\Eloquent\Builder
    {
        $pessoa = Pessoa::where('user_id', $userId)->where('documento', $documento)->value('id');

        return ConsultaResultado::with('lote:id,user_id,fontes_selecionadas')
            ->whereHas('lote', fn ($q) => $q->where('user_id', $userId))
            ->where(function ($q) use ($pessoa, $documento) {
                $q->where(fn ($orfaos) => $orfaos->orfaos()
                    ->whereRaw(Documento::sqlChave('alvo_documento').' = ?', [$documento]))
                    ->when($pessoa, fn ($w) => $w->orWhere('pessoa_id', $pessoa));
            })
            ->orderByDesc('consultado_em')->orderByDesc('id');
    }

    /** Completa a leitura do pedido com respostas existentes para as bases que ficaram desmarcadas. */
    public function creditoAnterior(int $conta, string $documento, int $lote, array $fontes): iterable
    {
        if ($fontes === []) {
            return [];
        }

        return $this->resultadosDoDocumento($conta, $documento)
            ->where('consulta_lote_id', '<', $lote)->where('status', 'sucesso')
            ->whereRaw('jsonb_exists_any(resultado_dados, array(select jsonb_array_elements_text(?::jsonb)))', [json_encode($fontes)])
            ->cursor()->map(function (ConsultaResultado $r) use ($fontes) {
                $dados = array_intersect_key($r->resultado_dados, array_flip($fontes));
                foreach (['_fontes_meta', '_fontes_erro', '_fontes_excluidas'] as $campo) {
                    $dados[$campo] = array_intersect_key((array) ($r->resultado_dados[$campo] ?? []), array_flip($fontes));
                }

                return $r->setAttribute('resultado_dados', $dados);
            });
    }

    /** Leitura do comprovante no pedido, incluindo bases já compradas antes dele. */
    public function creditoDoResultado(ConsultaResultado $resultado, string $documento): array
    {
        $documento = Documento::normalizar($documento);
        $lote = $resultado->lote;
        $linhas = $documento ? $this->resultadosDoDocumento($lote->user_id, $documento)
            ->where('consulta_lote_id', $lote->id)->get() : collect();
        if (! $linhas->contains('id', $resultado->id)) {
            $linhas->push($resultado);
        }

        $fontes = array_merge((array) $lote->fontes_selecionadas, ...$linhas->map(fn ($linha) => array_keys((array) $linha->resultado_dados))->all());
        $anteriores = $documento ? $this->creditoAnterior($lote->user_id, $documento, $lote->id,
            array_values(array_diff(CreditoReunido::FONTES, $fontes))) : [];

        return $this->creditoReunido((function () use ($linhas, $anteriores) {
            yield from $linhas;
            yield from $anteriores;
        })());
    }

    private function lerResultados(int $userId, string $documento, iterable $resultados, bool $comIndicadores, bool $comBlocos, bool $comCruzamentos): array
    {

        $presenter = $comIndicadores ? app(ResultadoDetalhePresenter::class) : null;
        $fontes = [];
        $historico = [];
        $evidencias = [];
        $empresa = null;
        $paraCruzar = [];
        foreach ($resultados as $resultado) {
            $dados = (array) ($resultado->resultado_dados ?? []);
            // A prévia do Estúdio precisa do cadastro local mais recente sem abrir o grafo.
            // O cadastro de CNPJ fica na raiz do resultado, não no bloco cadastro_pf.
            if ($comIndicadores && strlen($documento) === 14 && $empresa === null && $resultado->isSucesso()
                && (array_key_exists('razao_social', $dados) || array_key_exists('qsa', $dados))) {
                $empresa = [
                    'nome' => $this->texto($dados['razao_social'] ?? null),
                    'situacao' => $this->texto($dados['situacao_cadastral'] ?? null),
                ];
            }
            $chaves = $this->chaves($resultado);
            $indicadores = [];
            if ($presenter) {
                foreach ($presenter->blocos($resultado, $chaves, somenteClassificacao: true) as $card) {
                    $indicadores[$card['chave']] = EstadoFonteConsulta::resultado($card);
                }
            }
            foreach ($this->respostas($userId, $resultado, $documento) as $linha) {
                $chave = $linha['chave'];
                $estado = $linha['estado'];
                $bloco = is_array($dados[$chave] ?? null) ? $dados[$chave] : [];
                if ($comCruzamentos && $estado === 'Consultado'
                    && FonteSensivel::visivelNoEstudio($chave)
                    && in_array($chave, ['investigativa_cpf', 'cadastro_quod', 'titular_telefone'], true)
                    && ! in_array(mb_strtoupper((string) ($dados['_fontes_meta'][$chave]['status'] ?? '')), ['INDETERMINADO', 'INDETERMINADA'], true)) {
                    if ($chave === 'titular_telefone') {
                        // A pessoa consultada é o número. O nome e o endereço retornados podem ser de terceiros.
                        $telefone = preg_replace('/\D/', '', (string) ($bloco['telefone'] ?? ''));
                        if ($telefone !== '') {
                            $paraCruzar[$chave.$telefone] ??= ['chave' => $chave, 'resultado' => ['telefone' => $telefone]];
                        }
                    } else {
                        $cpf = Documento::normalizar($this->texto($bloco['cpf'] ?? null));
                        if ($bloco && (! $cpf || $cpf === $documento)) {
                            $paraCruzar[$chave] ??= ['chave' => $chave, 'resultado' => $bloco];
                        }
                    }
                }
                $resposta = Arr::except($linha, ['bloco', 'resultado_id']);
                if ($presenter) {
                    $direta = CaminhoDiretoResolver::CAMINHOS_DIRETOS[$chave] ?? null;
                    $indicador = $indicadores[$chave] ?? $indicadores[$direta] ?? null;
                    // Uma falha do lote pode deixar um bloco antigo com aparência de sucesso.
                    $incompleta = in_array($estado, ['Consulta em andamento', 'Consulta indisponível'], true);
                    if (! $indicador || ($incompleta && $indicador['estado'] !== 'atencao')) {
                        $indicador = EstadoFonteConsulta::resultado([
                            'status_consulta' => match ($estado) {
                                'Consulta em andamento' => 'EM_EMISSAO',
                                'Consulta indisponível' => 'INDISPONIVEL',
                                'Consultado' => 'SUCESSO',
                                default => null,
                            },
                            'badge' => ['label' => $estado === 'Consultado' ? null : $estado],
                        ]);
                    }
                    if (array_key_exists('divida', $linha) && $linha['divida'] === null) {
                        $indicador = EstadoFonteConsulta::resultado(['status_consulta' => 'INDETERMINADO']);
                    } elseif (isset($linha['resumo'])) {
                        $indicador['label'] = $linha['resumo'];
                    }
                    $resposta['indicador'] = $indicador;
                }
                $historico[] = $comBlocos ? $resposta + Arr::only($linha, ['bloco', 'resultado_id']) : $resposta;
                // Preserva a última resposta concluída em caso de falha na reconsulta.
                if ($comIndicadores && strlen($documento) === 11 && $estado === 'Consultado'
                    && isset(self::CAMPOS_ESTUDIO[$chave]) && ! isset($evidencias[$chave])) {
                    $retornado = Documento::normalizar($this->texto($bloco['cpf'] ?? null));
                    if ($retornado === '' || $retornado === $documento) {
                        $evidencias[$chave] = [
                            'dados' => $bloco,
                            'fonte' => [
                                'chave' => $chave,
                                'origem' => match ($chave) {
                                    'cadastro_quod' => 'Quod',
                                    'renda_presumida' => 'Renda Presumida',
                                    default => $resposta['origem'],
                                },
                                'consultado_em' => $resposta['consultado_em'],
                                'detalhes_url' => $resposta['detalhes_url'],
                            ],
                        ];
                    }
                }
                if (isset(self::ORIGENS[$chave]) && ! isset($fontes[$chave])) {
                    // A origem manda o grau como código (`MAE`, `IRMA(O)`) e a ficha o imprimia
                    // cru no lugar de "Mãe" — a mesma régua do quadro e do comprovante.
                    if (is_array($bloco['parentes'] ?? null)) {
                        $bloco['parentes'] = array_map(fn ($parente) => is_array($parente)
                            ? ['parentesco' => Parentesco::rotulo($this->texto($parente['parentesco'] ?? null))] + $parente
                            : $parente, $bloco['parentes']);
                    }
                    $fontes[$chave] = $resposta + ['dados' => $bloco];
                }
            }
        }
        foreach (['cadastro_pf', 'investigativa_cpf', 'renda_presumida'] as $chave) {
            $fontes[$chave] ??= ['chave' => $chave, 'origem' => self::ORIGENS[$chave],
                'estado' => 'Não consultado', 'consultado_em' => null, 'dados' => []];
        }

        $identidade = [];
        foreach (self::IDENTIDADE as $chave => $campos) {
            $fonte = $fontes[$chave];
            $itens = [];
            if ($fonte['estado'] === 'Consultado') {
                foreach ($campos as $campo => $label) {
                    $valor = $this->texto($fonte['dados'][$campo] ?? null);
                    if ($valor !== null) {
                        $itens[] = ['label' => $label, 'valor' => $label === 'Nascimento'
                            ? (DataBr::formatar($valor) ?? $valor) : $valor];
                    }
                }
            }
            $identidade[] = ['itens' => $itens] + $fonte;
        }

        $cpf = $fontes['cadastro_pf'];
        $investigativa = $fontes['investigativa_cpf'];
        $cpf['situacao'] = $cpf['estado'] === 'Consultado'
            ? $this->situacao($cpf['dados']['situacao_cadastral'] ?? $cpf['dados']['status'] ?? null) : null;
        $identificacao = collect($identidade)->first(fn ($fonte) => $fonte['itens'] !== []) ?? [];
        $nome = collect($identificacao['itens'] ?? [])->firstWhere('label', 'Nome')['valor'] ?? null;
        $fonteNascimento = collect($identidade)->first(fn ($fonte) => collect($fonte['itens'])->contains('label', 'Nascimento'));
        $nascimento = collect($fonteNascimento['itens'] ?? [])->firstWhere('label', 'Nascimento')['valor'] ?? null;
        $idade = null;
        if ($nascimento !== null) {
            try {
                $data = Carbon::createFromFormat('!d/m/Y', $nascimento);
                if ($data && $data->format('d/m/Y') === $nascimento && $data->lte(now())) {
                    $idade = (int) $data->diffInYears(now());
                }
            } catch (\Throwable) {
                // Data incompleta/malformada continua legível na fonte; não inventa idade.
            }
        }

        $cruzamentos = $comCruzamentos ? app(CruzamentoFontesService::class)->cruzar($paraCruzar) : null;
        if ($cruzamentos !== null) {
            $cruzamentos['multi'] = array_values(array_filter($cruzamentos['multi'], fn ($item) => $item['ocorrencias'] > 1));
            $cruzamentos['identidade'] = array_values(array_filter($cruzamentos['identidade'],
                fn ($item) => $item['divergencia'] || count($item['valores'][0]['fontes']) > 1));
        }

        return [
            'documento' => Documento::formatar($documento),
            'situacao' => strlen($documento) === 14 ? ($empresa['situacao'] ?? null) : $cpf['situacao'],
            'resumo' => ['nome' => $empresa['nome'] ?? $nome, 'idade' => $idade, 'idade_origem' => $fonteNascimento['origem'] ?? null,
                'idade_consultado_em' => $fonteNascimento['consultado_em'] ?? null,
                'origem' => $identificacao['origem'] ?? null,
                'consultado_em' => $identificacao['consultado_em'] ?? null],
            'identidade' => $identidade,
            'campos_estudio' => $this->camposEstudio($evidencias),
            'localizacao' => $this->localizacao([$cpf, $investigativa]),
            'cpf' => $cpf,
            'cpf_investigativo' => $investigativa,
            'renda' => $fontes['renda_presumida'],
            'obitos' => array_values(array_filter($fontes, fn ($fonte) => $fonte['estado'] === 'Consultado'
                && (($fonte['dados']['consta_obito'] ?? null) === true || ($fonte['dados']['falecido'] ?? null) === true))),
            'historico' => $historico,
        ] + ($cruzamentos === null ? [] : ['cruzamentos' => $cruzamentos]) + (FonteSensivel::liberada('serasa') ? $this->creditoReunido($resultados) : []);
    }

    /** @param iterable<ConsultaResultado> $resultados do mesmo alvo */
    public function creditoReunido(iterable $resultados): array
    {
        $fontes = [];
        $ordem = [];
        foreach ($resultados as $resultado) {
            $dados = (array) $resultado->resultado_dados;
            foreach (CreditoReunido::FONTES as $chave) {
                $bloco = $dados[$chave] ?? null;
                $erro = isset($dados['_fontes_erro'][$chave]) || isset($dados['_fontes_excluidas'][$chave]);
                if (! is_array($bloco) && ! $erro) {
                    continue;
                }
                $meta = $dados['_fontes_meta'][$chave] ?? [];
                $data = $this->texto($meta['em'] ?? null) ?? $resultado->consultado_em?->toIso8601String();
                $instante = $data !== null ? strtotime($data) : false;
                $posicao = [$instante === false ? ($resultado->consultado_em?->getTimestamp() ?? 0) : $instante, $resultado->id];
                if (isset($ordem[$chave]) && $posicao <= $ordem[$chave]) {
                    continue;
                }
                $estado = mb_strtoupper($this->texto($meta['status'] ?? null) ?? '');
                if ($erro || in_array($estado, ['FATAL', 'RETRY', 'ERRO_PARTICIPANTE', 'NAO_APLICAVEL', 'INDISPONIVEL', 'NAO_CONSULTADO'], true)) {
                    $bloco = ['status_consulta' => 'INDISPONIVEL'];
                } elseif (in_array($estado, ['INDETERMINADO', 'INDETERMINADA'], true)) {
                    $bloco['status_consulta'] = $estado;
                }
                $ordem[$chave] = $posicao;
                $fontes[$chave] = ['bloco' => $bloco, 'data' => $data];
            }
        }
        if (! isset($fontes['serasa']) && ! isset($fontes['quod_restritivo_acoes'])) {
            return [];
        }

        return ['credito_reunido' => CreditoReunido::montar($fontes)];
    }

    /**
     * As linhas de histórico de um resultado, uma por fonte, com o bloco guardado. Sem indicador.
     *
     * @return list<array<string, mixed>>
     */
    public function respostas(int $userId, ConsultaResultado $resultado, string $documento): array
    {
        $dados = (array) ($resultado->resultado_dados ?? []);
        $linhas = [];
        foreach ($this->chaves($resultado) as $chave) {
            $bloco = is_array($dados[$chave] ?? null) ? $dados[$chave] : [];
            $meta = (array) ($dados['_fontes_meta'][$chave] ?? []);
            $fonteCredito = CreditoEstudio::ehFonte($chave);
            $estado = $this->estado($resultado, $bloco, $meta, $fonteCredito);
            $consultado = $estado === 'Consultado';
            if (! $consultado && in_array($chave, self::RETIRADAS, true)) {
                continue;
            }
            $credito = $consultado && $fonteCredito ? CreditoEstudio::ler($bloco) : null;
            $fonteDivida = DividaEstudio::ehFonte($chave);
            $divida = $consultado && $fonteDivida && ! in_array(mb_strtoupper((string) ($meta['status'] ?? '')), ['INDETERMINADO', 'INDETERMINADA'], true)
                ? DividaEstudio::ler($chave, $bloco) : null;
            $resumo = $credito['destaque'] ?? ($divida !== null ? $this->resumoDivida($chave, $divida) : null);
            $extras = $resumo !== null ? ['resumo' => $resumo] : [];
            if ($fonteCredito) {
                $extras += ['credito' => $credito, 'apoio' => $credito['apoio'] ?? null];
            }
            if ($consultado && $fonteDivida) {
                $extras += ['divida' => $divida, 'apoio' => $this->apoioDivida($chave, $divida, $bloco)];
            }
            if ($consultado && ($sancao = SancaoEstudio::ler($chave, $bloco)) !== null) {
                $extras += ['sancao' => $sancao];
            }
            $linhas[] = [
                'chave' => $chave,
                'titulo' => NomeFonte::de($chave) ?? $chave,
                'origem' => self::ORIGENS[$chave] ?? NomeFonte::de($chave) ?? $chave,
                'estado' => $estado,
                'resultado_rotulo' => $consultado ? ($resumo ?? $this->resultadoRotulo($chave, $bloco)) : null,
                'cpf_consultado' => Documento::formatar($resultado->alvo_documento
                    ?: ($dados['_alvo_contexto']['documento'] ?? $documento)),
                'cpf_retornado' => ($retornado = $this->texto($bloco['cpf'] ?? null)) !== null
                    ? Documento::formatar($retornado) : null,
                'situacao_publicada' => $chave === 'cadastro_pf' && $estado === 'Consultado'
                    ? $this->texto($bloco['situacao_cadastral'] ?? null) : null,
                'consultado_em' => $this->dataHora($meta['em'] ?? null, $resultado),
                'data_resposta' => $this->texto($bloco['consulta_em'] ?? null),
                'detalhes_url' => route('app.consulta.lote.show', ['id' => $resultado->consulta_lote_id])
                    .'?fonte='.rawurlencode($chave),
                'comprovante_url' => $this->comprovanteUrl($userId, $resultado, $chave, $bloco),
                'comprovante_estado' => ! empty($bloco['comprovante_excluido_em'])
                    ? 'Comprovante excluído do acervo' : null,
                // O cadastro do CNPJ fica na raiz do resultado, junto dos blocos das outras fontes.
                'bloco' => $bloco ?: ($chave === 'cadastro' ? $dados : []),
                'resultado_id' => $resultado->id,
            ] + $extras;
        }

        return $linhas;
    }

    /** As fontes que este resultado respondeu ou que o lote pediu. */
    private function chaves(ConsultaResultado $resultado): array
    {
        $dados = (array) ($resultado->resultado_dados ?? []);

        return array_values(array_filter(array_unique(array_merge(
            (array) ($resultado->lote?->fontes_selecionadas ?? []),
            array_keys((array) ($dados['_fontes_meta'] ?? [])),
            array_values(array_filter(array_keys($dados), fn ($chave) => isset(self::ORIGENS[$chave])
                || in_array($chave, ['cadastro_quod', 'quod_restritivo_acoes', 'protestos', 'pgfn_devedores'], true)
                || (is_string($chave) && CreditoEstudio::ehFonte($chave)))),
        )), fn ($chave) => is_string($chave) && ! str_starts_with($chave, '_')
            && FonteSensivel::visivelNoEstudio($chave)));
    }

    private function camposEstudio(array $evidencias): array
    {
        $campos = [];
        foreach (self::CAMPOS_ESTUDIO as $chave => $mapa) {
            if (! isset($evidencias[$chave])) {
                continue;
            }
            foreach ($mapa as $campo => $label) {
                $valor = $this->texto($evidencias[$chave]['dados'][$campo] ?? null);
                if ($valor === null) {
                    continue;
                }
                if (in_array($label, ['Nascimento', 'Inscrição no CPF'], true)) {
                    $valor = DataBr::formatar($valor) ?? $valor;
                }
                $normalizado = Str::lower(Str::ascii(Str::squish($valor)));
                if (in_array(rtrim($normalizado, '.'), ['sem descricao', 'nao informado', 'nao informada', 'sem informacao', '-', ''], true)) {
                    continue;
                }
                $id = $label.'|'.$normalizado;
                $campos[$id] ??= ['label' => $label, 'valor' => $valor, 'fontes' => []];
                $campos[$id]['fontes'][] = $evidencias[$chave]['fonte'];
            }
        }

        return array_values($campos);
    }

    /** Pistas territoriais dos endereços já arquivados; não representam naturalidade. */
    private function localizacao(array $fontes): array
    {
        $localidades = [];
        foreach ($fontes as $fonte) {
            if ($fonte['estado'] !== 'Consultado') {
                continue;
            }
            foreach ((array) ($fonte['dados']['enderecos'] ?? []) as $endereco) {
                $partes = is_string($endereco) ? EnderecoTexto::partes($endereco)
                    : (is_array($endereco) ? $endereco : null);
                $uf = $this->texto($partes['uf'] ?? null);
                if (! Uf::valida($uf)) {
                    continue;
                }
                $localidades[] = [
                    'uf' => Uf::normalizar($uf),
                    'uf_nome' => Uf::nome($uf),
                    'municipio' => $this->texto($partes['municipio'] ?? $partes['cidade'] ?? null),
                    'endereco' => is_string($endereco) ? $endereco : null,
                    'origem' => $fonte['origem'],
                    'consultado_em' => $fonte['consultado_em'],
                ];
            }
        }

        return $localidades;
    }

    /**
     * Projeção das duas listas do Estúdio (consulta_resultados as r). O subselect correlacionado
     * é avaliado só na página pedida. Telefones, endereços e títulos ficam no banco.
     * Até um bloco sem status pode ser válido. Distinguir o bloco sem campos de interesse do vazio.
     */
    private const CAMPOS_PREVIA = <<<'SQL'
        (select jsonb_object_agg(chave, jsonb_build_object(
            'status', bloco->'status', 'status_consulta', bloco->'status_consulta',
            'situacao_cadastral', case when chave in ('cadastro', 'cadastro_pf')
                then coalesce(bloco->'situacao_cadastral', bloco->'situacaoCadastral', bloco->'situacao_cnpj') end,
            'renda_presumida', case when chave = 'renda_presumida' then bloco->'renda_presumida' end,
            '_status_fonte', r.resultado_dados->'_fontes_meta'->chave->'status',
            '_protestos', case when chave = 'protestos' then
                case jsonb_typeof(bloco->'protestos')
                    when 'array' then jsonb_array_length(bloco->'protestos')
                    when 'object' then (select count(*) from jsonb_object_keys(bloco->'protestos'))
                    else 0 end end,
            '_contatos', case when chave = 'cadastro_quod' then (
                select jsonb_object_agg(tipo, total) from (
                    select lower(item->>'tipo') tipo, count(*) total
                    from jsonb_array_elements(case jsonb_typeof(bloco->'registros')
                        when 'array' then bloco->'registros'
                        when 'object' then jsonb_path_query_array(bloco->'registros', '$.*')
                        else '[]'::jsonb end) item
                    where lower(item->>'tipo') in ('endereço', 'endereco', 'telefone')
                    group by 1
                ) contagens
            ) end
        SQL;

    private const FIM_PREVIA = <<<'SQL'
        ))
        from jsonb_each(case when jsonb_typeof(r.resultado_dados) = 'object'
            then r.resultado_dados else '{}'::jsonb end) fonte(chave, bloco)
        where left(chave, 1) <> '_' and jsonb_typeof(bloco) in ('object', 'array')
            and bloco not in ('{}'::jsonb, '[]'::jsonb)) as previas_estudio
        SQL;

    /** O que o selo de resultado precisa além da prévia: contagem, valor e situação, nunca o conteúdo da resposta. */
    private const CAMPOS_SELO = <<<'SQL'
        , 'nada_consta', bloco->'nada_consta', 'provisorio', bloco->'provisorio',
          'total', case when chave in ('credito_score_pf', 'credito_score_pj', 'serasa') then
              coalesce(bloco->'total_registros', bloco->'total',
                  case when jsonb_typeof(bloco->'registros') = 'array'
                      then to_jsonb(nullif(jsonb_array_length(bloco->'registros'), 0)) end)
              else coalesce(bloco->'total_registros', bloco->'total_processos', bloco->'total_encontrado',
                  case when jsonb_typeof(bloco->'registros') = 'array' then to_jsonb(jsonb_array_length(bloco->'registros')) end) end,
          'validade', coalesce(bloco->'data_validade', bloco->'validade', bloco->'validade_data'),
          'valor_total', coalesce(bloco->'valor_total', bloco->'total_divida'),
          'score', case when chave in ('credito_score_pf', 'credito_score_pj', 'serasa') then bloco->'score' end,
          'protestos_informados', case when chave in ('credito_score_pf', 'credito_score_pj', 'serasa') then bloco->'protestos_informados' end,
          'cheques_sem_fundo', case when chave = 'serasa' then bloco->'cheques_sem_fundo' end,
          'em', r.resultado_dados->'_fontes_meta'->chave->'em'
        SQL;

    // O Histórico e a Nova Consulta mostram também o comprovante.
    public const PREVIAS_ESTUDIO = self::CAMPOS_PREVIA.self::CAMPOS_SELO.<<<'SQL'
        , 'comprovante', bloco->'comprovante', 'comprovante_arquivo', bloco->'comprovante_arquivo',
          'comprovante_excluido_em', bloco->'comprovante_excluido_em'
        SQL.self::FIM_PREVIA;

    // Casos mostra também o início da lista de cada fonte. Só a Quod precisa
    // comparar datas de todos os contatos para escolher o endereço mais recente.
    public const PREVIAS_CASOS = self::CAMPOS_PREVIA.self::CAMPOS_SELO.<<<'SQL'
        , 'linha', case when chave not in ('credito_score_pf', 'credito_score_pj', 'serasa')
          then coalesce(case when chave = 'qsa' then bloco->0 end,
              bloco->'registros'->0, bloco->'participacoes'->0, bloco->'encerradas'->0,
              bloco->'protestos'->0, bloco->'imoveis'->0, bloco->'processos'->0) end,
          'registros', case when chave = 'cadastro_quod' then bloco->'registros' end,
          'enderecos', bloco->'enderecos'->0, 'telefone', bloco->'telefones'->0, 'email', bloco->'emails'->0,
          'parente', bloco->'parentes'->0, 'nome', coalesce(bloco->'nome', bloco->'titular_nome'),
          'situacao', bloco->'situacao'
        SQL.self::FIM_PREVIA;

    /** O chamador delimita os lotes visíveis da conta antes de montar a lista. */
    public function previasConsulta(int $userId, ConsultaResultado $resultado, bool $paraCasos = false): array
    {
        $projetado = array_key_exists('previas_estudio', $resultado->getAttributes());
        $dados = $projetado
            ? json_decode($resultado->previas_estudio ?? '{}', true, flags: JSON_THROW_ON_ERROR)
            : (array) $resultado->resultado_dados;
        $previas = [];
        foreach ($dados as $chave => $bloco) {
            if (! is_string($chave) || str_starts_with($chave, '_') || ! is_array($bloco) || ! $bloco
                || ! FonteSensivel::visivelNoEstudio($chave)) {
                continue;
            }
            $meta = $projetado ? ['status' => $bloco['_status_fonte']] : (array) ($dados['_fontes_meta'][$chave] ?? []);
            $fonteCredito = CreditoEstudio::ehFonte($chave);
            if ($this->estado($resultado, $bloco, $meta, $fonteCredito) !== 'Consultado') {
                continue;
            }
            $credito = $fonteCredito ? CreditoEstudio::ler($bloco) : null;
            $divida = $this->previaDivida($chave, $bloco);
            $resumo = $credito['destaque'] ?? $divida ?? $this->resultadoRotulo($chave, $bloco);
            $apoio = $credito['apoio'] ?? null;
            if ($chave === 'cadastro_quod') {
                $contatos = $projetado ? ($bloco['_contatos'] ?? [])
                    : collect($bloco['registros'] ?? [])->countBy(fn ($linha) => mb_strtolower($linha['tipo'] ?? ''));
                $enderecos = $contatos['endereço'] ?? $contatos['endereco'] ?? 0;
                $telefones = $contatos['telefone'] ?? 0;
                if ($enderecos || $telefones) {
                    $resumo = implode(' e ', array_filter([
                        $enderecos ? $enderecos.($enderecos === 1 ? ' endereço' : ' endereços') : null,
                        $telefones ? $telefones.($telefones === 1 ? ' telefone' : ' telefones') : null,
                    ]));
                }
            }
            $alerta = $chave === 'protestos' && $divida !== null;
            if ($paraCasos) {
                // Só para leitura interna. A lista escolhe uma resposta por fonte
                // antes de formatar o achado e dispensa URLs e acesso a arquivos.
                $previas[] = compact('chave', 'bloco', 'resumo', 'apoio');

                continue;
            }
            // O conteúdo da resposta fica no banco: aqui só entram contagem, valor e situação.
            $achado = $projetado ? app(AchadoEstudio::class)->daFonte($chave, $bloco + array_fill_keys(
                ['linha', 'registros', 'enderecos', 'telefone', 'email', 'parente', 'nome', 'situacao'], null), $resumo, $resultado) : null;
            $previas[] = [
                'alerta' => $alerta,
                'selo' => $achado ? SeloResultado::daFonte($achado) : null,
                'chave' => $chave, 'resumo' => $resumo, 'apoio' => $apoio,
                'data' => $resultado->consultado_em?->toIso8601String(),
                'detalhes' => route('app.consulta.lote.show', ['id' => $resultado->consulta_lote_id]).'?fonte='.rawurlencode($chave),
                'comprovante' => $this->comprovanteUrl($userId, $resultado, $chave, $bloco),
            ];
        }

        return $previas;
    }

    private function estado(ConsultaResultado $resultado, array $bloco, array $meta, bool $fonteCredito): string
    {
        $statusMeta = mb_strtoupper((string) ($meta['status'] ?? ''));
        $temScore = $fonteCredito && is_numeric($bloco['score'] ?? null);
        $sucessoDaFonte = $statusMeta === 'SUCESSO' || ($bloco['status_consulta'] ?? null) === 'SUCESSO'
            || ($statusMeta === 'INDETERMINADO' && $temScore);
        if ((! $sucessoDaFonte && $resultado->isPendente())
            || in_array($bloco['status_consulta'] ?? null, ['PENDENTE', 'PROCESSANDO'], true)) {
            return 'Consulta em andamento';
        }
        if ((! $sucessoDaFonte && ! $resultado->isSucesso())
            || in_array($statusMeta, ['ERRO', 'ERRO_PARTICIPANTE', 'TIMEOUT', 'INDISPONIVEL', 'FATAL', 'RETRY'], true)
            || in_array(mb_strtoupper((string) ($bloco['status_consulta'] ?? '')), ['ERRO', 'TIMEOUT', 'INDISPONIVEL'], true)
            || (mb_strtoupper((string) ($bloco['status_consulta'] ?? '')) === 'INDETERMINADO'
                && ! $temScore)
            || in_array(mb_strtoupper((string) ($bloco['status'] ?? '')), ['INDISPONIVEL', 'INDISPONÍVEL', 'ERRO'], true)) {
            return 'Consulta indisponível';
        }

        return $bloco === [] ? 'Sem informação' : 'Consultado';
    }

    private function resumoDivida(string $chave, array $divida): ?string
    {
        if ($divida['nada']) {
            return null;
        }
        if ($divida['valor'] !== null) {
            return 'R$ '.number_format($divida['valor'], 2, ',', '.');
        }

        $total = max($divida['total'], count($divida['registros']));

        return $chave === 'protestos'
            ? ($total > 0 ? DossieCaso::quantos($total, 'Protesto', 'Protestos') : null)
            : 'Dívida Ativa';
    }

    private function apoioDivida(string $chave, ?array $divida, array $bloco): ?string
    {
        if ($divida === null || $divida['nada'] || ($total = max($divida['total'], count($divida['registros']))) === 0) {
            return null;
        }
        if ($chave !== 'protestos') {
            return DossieCaso::quantos($total, 'Inscrição', 'Inscrições');
        }

        $cartorios = count((array) ($bloco['cartorios'] ?? []))
            ?: count(array_filter(array_column(DividaEstudio::porCredor($divida['registros']), 'credor')));

        return DossieCaso::quantos($total, 'Protesto', 'Protestos')
            .($cartorios ? ' em '.DossieCaso::quantos($cartorios, 'Cartório', 'Cartórios') : '');
    }

    private function previaDivida(string $chave, array $bloco): ?string
    {
        if ($chave === 'protestos') {
            $total = max((int) ($bloco['total_registros'] ?? $bloco['total'] ?? 0),
                (int) ($bloco['_protestos'] ?? count((array) ($bloco['protestos'] ?? []))));

            if ($total === 0) {
                return null;
            }
            $valor = Dinheiro::lerReais($bloco['valor_total'] ?? null);

            return $valor !== null ? 'R$ '.number_format($valor, 2, ',', '.') : DossieCaso::quantos($total, 'Protesto', 'Protestos');
        }
        if ($chave !== 'pgfn_devedores') {
            return null;
        }

        $valor = $bloco['total_divida'] ?? $bloco['valor_total'] ?? null;
        $temRegistro = ! empty($bloco['registros']) || ($bloco['total_registros'] ?? $bloco['total'] ?? 0) > 0
            || in_array(mb_strtoupper((string) ($bloco['status'] ?? '')), ['POSITIVA', 'POSITIVO'], true);

        $centavos = is_scalar($valor) ? TextoComprovante::centavos($valor) : null;

        return $temRegistro ? ($centavos === null ? 'Dívida Ativa' : 'R$ '.number_format($centavos / 100, 2, ',', '.')) : null;
    }

    private function resultadoRotulo(string $chave, array $bloco): ?string
    {
        if ($chave === 'cadastro_pf') {
            $situacao = $this->situacao($bloco['situacao_cadastral'] ?? $bloco['status'] ?? null);

            return $situacao !== null ? 'CPF '.mb_strtolower($situacao)
                : ($this->texto($bloco['situacao_cadastral'] ?? null) ?? 'Situação do CPF não informada');
        }
        if (in_array($chave, ['investigativa_cpf', 'cadastro_quod'], true)) {
            return null;
        }
        if ($chave === 'renda_presumida') {
            $renda = $this->texto($bloco['renda_presumida'] ?? null);

            return $renda !== null ? 'Renda presumida: '.$renda : 'Renda presumida não informada';
        }

        return match (mb_strtoupper(trim((string) ($bloco['status'] ?? '')))) {
            'POSITIVA', 'POSITIVO' => 'Consulta positiva',
            'NEGATIVA', 'NEGATIVO' => 'Consulta negativa',
            default => null,
        };
    }

    private function comprovanteUrl(int $userId, ConsultaResultado $resultado, string $chave, array $bloco): ?string
    {
        if (! empty($bloco['comprovante_excluido_em'])) {
            return null;
        }
        $path = $bloco['comprovante_arquivo'] ?? null;
        $local = is_string($path) && str_starts_with($path, 'comprovantes/'.$userId.'/')
            && ! str_contains($path, '..') && Storage::disk('local')->exists($path);
        $original = $bloco['comprovante'] ?? null;
        $remoto = is_string($original) && filter_var($original, FILTER_VALIDATE_URL)
            && in_array(parse_url($original, PHP_URL_SCHEME), ['http', 'https'], true);

        return $local || $remoto || ($bloco !== [] && in_array($chave, ['serasa', 'quod_restritivo_acoes'], true) && FonteSensivel::liberada('serasa'))
            ? route('app.consulta.comprovante', ['resultado' => $resultado->id, 'fonte' => $chave, 'preview' => 1])
            : null;
    }

    private function dataHora(?string $em, ConsultaResultado $resultado): ?string
    {
        try {
            $data = $em ? Carbon::parse($em) : $resultado->consultado_em;

            return $data ? $data->copy()->timezone('America/Sao_Paulo')->format('d/m/Y H:i').' (Brasília)' : null;
        } catch (\Throwable) {
            return $resultado->consultado_em?->copy()->timezone('America/Sao_Paulo')->format('d/m/Y H:i');
        }
    }

    private function texto(mixed $valor): ?string
    {
        if (! is_scalar($valor)) {
            return null;
        }
        $texto = trim((string) $valor);

        return $texto === '' || in_array(mb_strtoupper(rtrim($texto, '.')), ['SEM INFORMAÇÃO', 'SEM INFORMACAO'], true)
            ? null : $texto;
    }

    private function situacao(mixed $valor): ?string
    {
        $valor = $this->texto($valor);

        return match (mb_strtoupper($valor ?? '')) {
            'CANCELADA', 'CANCELADO' => 'Cancelado',
            'SUSPENSA', 'SUSPENSO' => 'Suspenso',
            'REGULAR' => 'Regular',
            'IRREGULAR' => 'Irregular',
            'NULA', 'NULO' => 'Nulo',
            'TITULAR FALECIDO' => 'Titular falecido',
            'PENDENTE DE REGULARIZAÇÃO', 'PENDENTE DE REGULARIZACAO' => 'Pendente de regularização',
            default => null,
        };
    }
}

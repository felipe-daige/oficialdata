<?php

namespace App\Services\Investigacao;

use App\Models\ConsultaResultado;
use App\Support\CertidaoBadge;
use App\Support\DataBr;
use App\Support\Documento;
use App\Support\FonteSemVeredito;
use App\Support\Mapas\EnderecoTexto;
use App\Support\NomeFonte;
use App\Support\Parentesco;
use App\Support\Uf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/** Ficha de PF a partir do acervo da conta. Não consulta provedores nem altera snapshots. */
class FichaPessoa
{
    private const ORIGENS = [
        'cadastro_pf' => 'Receita Federal',
        'investigativa_cpf' => 'Fonte privada',
        'renda_presumida' => 'Sollos · bureau de crédito',
        'obito' => 'Direct Data · óbito (histórico)',
        'obito_parentescos' => 'Direct Data · óbito e parentesco (histórico)',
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

    public function paraDocumento(int $userId, string $documento): array
    {
        $documento = Documento::normalizar($documento) ?? '';
        $resultados = ConsultaResultado::with('lote:id,user_id,fontes_selecionadas')
            ->whereHas('lote', fn ($q) => $q->where('user_id', $userId))
            ->where(function ($q) use ($userId, $documento) {
                $q->whereHas('cliente', fn ($alvo) => $alvo->where('user_id', $userId)
                    ->whereRaw(Documento::sqlChave('documento').' = ?', [$documento]))
                    ->orWhereHas('participante', fn ($alvo) => $alvo->where('user_id', $userId)
                        ->whereRaw(Documento::sqlChave('documento').' = ?', [$documento]))
                    ->orWhere(fn ($orfaos) => $orfaos->orfaos()
                        ->whereRaw(Documento::sqlChave('alvo_documento').' = ?', [$documento]));
            })
            ->orderByDesc('consultado_em')->orderByDesc('id')->get();

        $fontes = [];
        $historico = [];
        foreach ($resultados as $resultado) {
            $dados = (array) ($resultado->resultado_dados ?? []);
            $chaves = array_unique(array_merge(
                (array) ($resultado->lote?->fontes_selecionadas ?? []),
                array_keys((array) ($dados['_fontes_meta'] ?? [])),
                array_values(array_filter(array_keys($dados), fn ($chave) => isset(self::ORIGENS[$chave]) || $chave === 'cadastro_quod')),
            ));
            foreach ($chaves as $chave) {
                if (! is_string($chave) || str_starts_with($chave, '_')) {
                    continue;
                }
                $bloco = is_array($dados[$chave] ?? null) ? $dados[$chave] : [];
                $meta = (array) ($dados['_fontes_meta'][$chave] ?? []);
                $estado = $this->estado($resultado, $bloco, $meta);
                $resposta = [
                    'chave' => $chave,
                    'titulo' => NomeFonte::de($chave) ?? $chave,
                    'origem' => self::ORIGENS[$chave] ?? NomeFonte::de($chave) ?? $chave,
                    'estado' => $estado,
                    'resultado_rotulo' => $estado === 'Consultado' ? $this->resultadoRotulo($chave, $bloco) : null,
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
                ];
                $historico[] = $resposta + ['indicador' => $this->indicador($chave, $bloco, $estado, $resposta['resultado_rotulo'])];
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

        return [
            'documento' => Documento::formatar($documento),
            'resumo' => ['nome' => $nome, 'idade' => $idade, 'idade_origem' => $fonteNascimento['origem'] ?? null,
                'idade_consultado_em' => $fonteNascimento['consultado_em'] ?? null,
                'origem' => $identificacao['origem'] ?? null,
                'consultado_em' => $identificacao['consultado_em'] ?? null],
            'identidade' => $identidade,
            'localizacao' => $this->localizacao([$cpf, $investigativa]),
            'cpf' => $cpf,
            'cpf_investigativo' => $investigativa,
            'renda' => $fontes['renda_presumida'],
            'obitos' => array_values(array_filter($fontes, fn ($fonte) => $fonte['estado'] === 'Consultado'
                && (($fonte['dados']['consta_obito'] ?? null) === true || ($fonte['dados']['falecido'] ?? null) === true))),
            'historico' => $historico,
        ];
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

    /** O chamador delimita os lotes visíveis da conta antes de montar a lista. */
    public function previasConsulta(int $userId, ConsultaResultado $resultado): array
    {
        $dados = (array) $resultado->resultado_dados;
        $previas = [];
        foreach ($dados as $chave => $bloco) {
            if (! is_string($chave) || str_starts_with($chave, '_') || ! is_array($bloco) || ! $bloco) {
                continue;
            }
            $meta = (array) ($dados['_fontes_meta'][$chave] ?? []);
            if ($this->estado($resultado, $bloco, $meta) !== 'Consultado') {
                continue;
            }
            $resumo = $this->resultadoRotulo($chave, $bloco);
            if ($chave === 'cadastro_quod') {
                $contatos = collect($bloco['registros'] ?? [])->countBy(fn ($linha) => mb_strtolower($linha['tipo'] ?? ''));
                $enderecos = $contatos['endereço'] ?? $contatos['endereco'] ?? 0;
                $telefones = $contatos['telefone'] ?? 0;
                if ($enderecos || $telefones) {
                    $resumo = implode(' e ', array_filter([
                        $enderecos ? $enderecos.($enderecos === 1 ? ' endereço' : ' endereços') : null,
                        $telefones ? $telefones.($telefones === 1 ? ' telefone' : ' telefones') : null,
                    ]));
                }
            }
            $alerta = false;
            if ($chave === 'protestos' && is_array($bloco['protestos'] ?? null) && count($bloco['protestos']) > 0) {
                $alerta = true;
                $total = count($bloco['protestos']);
                $resumo = $total.($total === 1 ? ' protesto encontrado' : ' protestos encontrados');
            }
            $previas[] = [
                'alerta' => $alerta,
                'chave' => $chave, 'resumo' => $resumo,
                'data' => $resultado->consultado_em?->toIso8601String(),
                'detalhes' => route('app.consulta.lote.show', ['id' => $resultado->consulta_lote_id]).'?fonte='.rawurlencode($chave),
                'comprovante' => $this->comprovanteUrl($userId, $resultado, $chave, $bloco),
            ];
        }

        return $previas;
    }

    private function estado(ConsultaResultado $resultado, array $bloco, array $meta): string
    {
        $sucessoDaFonte = mb_strtoupper((string) ($meta['status'] ?? '')) === 'SUCESSO'
            || ($bloco['status_consulta'] ?? null) === 'SUCESSO';
        if ((! $sucessoDaFonte && $resultado->isPendente())
            || in_array($bloco['status_consulta'] ?? null, ['PENDENTE', 'PROCESSANDO'], true)) {
            return 'Consulta em andamento';
        }
        if ((! $sucessoDaFonte && ! $resultado->isSucesso())
            || in_array(mb_strtoupper((string) ($meta['status'] ?? '')), ['ERRO', 'ERRO_PARTICIPANTE', 'TIMEOUT', 'INDISPONIVEL', 'FATAL', 'RETRY'], true)
            || in_array(mb_strtoupper((string) ($bloco['status_consulta'] ?? '')), ['ERRO', 'TIMEOUT', 'INDISPONIVEL', 'INDETERMINADO'], true)
            || in_array(mb_strtoupper((string) ($bloco['status'] ?? '')), ['INDISPONIVEL', 'INDISPONÍVEL', 'ERRO'], true)) {
            return 'Consulta indisponível';
        }

        return $bloco === [] ? 'Sem informação' : 'Consultado';
    }

    /** O estado da execução e o significado do resultado são independentes. */
    private function indicador(string $chave, array $bloco, string $estado, ?string $rotulo): array
    {
        if ($estado !== 'Consultado') {
            return ['texto' => $estado, 'tipo' => $estado === 'Sem informação' ? 'neutro' : 'atencao'];
        }

        $status = mb_strtoupper($this->texto($bloco['status'] ?? null) ?? '');
        if (! empty($bloco['provisorio'])) {
            return ['texto' => 'Resultado provisório', 'tipo' => 'atencao'];
        }
        if (in_array($status, ['INDETERMINADO', 'INDETERMINADA', 'EM ANDAMENTO'], true)) {
            return ['texto' => $status === 'EM ANDAMENTO' ? 'Em andamento' : 'Inconclusiva', 'tipo' => 'atencao'];
        }
        if ($chave === 'cadastro_pf') {
            $situacao = $this->situacao($bloco['situacao_cadastral'] ?? $status);

            return ['texto' => $rotulo, 'tipo' => match ($situacao) {
                'Regular' => 'regular',
                null => 'neutro',
                default => 'atencao',
            }];
        }
        if (str_starts_with($chave, 'cnd')) {
            $certidao = CertidaoBadge::classificar($bloco, true);

            $tipo = match ($certidao['hex']) {
                CertidaoBadge::HEX_REGULAR => 'regular',
                CertidaoBadge::HEX_IRREGULAR => 'alerta',
                CertidaoBadge::HEX_INDETERMINADO => 'atencao',
                default => 'neutro',
            };
            $texto = match (true) {
                $tipo === 'regular' && str_contains($status, 'POSITIVA') && str_contains($status, 'NEGATIVA') => 'Positiva com efeitos de negativa',
                $tipo === 'regular' && $status === 'NEGATIVA' => 'Certidão negativa',
                $tipo === 'alerta' && $status === 'POSITIVA' => 'Certidão positiva',
                $tipo === 'neutro' => $rotulo ?? 'Concluída',
                default => $certidao['label'],
            };

            return ['texto' => $texto, 'tipo' => $tipo];
        }

        $positivo = match ($status) {
            'POSITIVA', 'POSITIVO' => true,
            'NEGATIVA', 'NEGATIVO' => false,
            default => null,
        };
        if ($positivo !== null) {
            $passivo = match ($chave) {
                'protestos', 'cenprot_sp_protestos' => ['Com protestos', 'Sem protestos'],
                'pgfn_devedores' => ['Consta na PGFN', 'Não consta na PGFN'],
                'cadin_nacional' => ['Consta no CADIN', 'Não consta no CADIN'],
                default => null,
            };
            if ($passivo) {
                return ['texto' => $passivo[$positivo ? 0 : 1], 'tipo' => $positivo ? 'alerta' : 'regular'];
            }
            if ($chave !== 'renda_presumida' && (FonteSemVeredito::inclui($chave) || $chave === 'pesquisa_previa_bens')) {
                return ['texto' => $positivo ? 'Dados encontrados' : 'Nada encontrado', 'tipo' => $positivo ? 'info' : 'neutro'];
            }
        }

        if ($chave === 'renda_presumida' && ! $this->texto($bloco['renda_presumida'] ?? null)) {
            return ['texto' => 'Renda não informada', 'tipo' => 'neutro'];
        }

        return ['texto' => $rotulo ?? 'Concluída', 'tipo' => $positivo === false ? 'neutro' : 'info'];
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

        return $local || $remoto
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

<?php

namespace App\Services\Investigacao;

use App\Models\BemEncontrado;
use App\Models\ConsultaResultado;
use App\Models\MatriculaLeitura;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Cartorio\LeituraMatricula;
use App\Services\Cartorio\LeituraMatriculaService;
use App\Services\Consultas\Cartorio\ServentiaPorCns;
use App\Services\Consultas\Fontes\Advocacia\CibImovelFonte;
use App\Services\Consultas\Providers\SicarWfsProvider;
use App\Services\Patrimonio\PatrimonioService;
use App\Support\AccountContext;
use App\Support\Bem;
use App\Support\Consultas\CidadesImovel;
use App\Support\Documento;
use App\Support\MunicipiosIbge;
use App\Support\TextoOficial;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ImovelEstudio
{
    private const LEITURA = 'matricula_explicada';

    private const DECLARACAO = 'identificadores_usuario';

    private const MATRICULA = ['registradores_matricula', 'registradores_matricula_direta'];

    private const IPTU = ['cnd_imovel_municipal', 'situacao_fiscal_imovel'];

    /** Camadas da Prefeitura de São Paulo que pedem só a inscrição do IPTU (SQL). */
    private const RISCOS = ['geosampa_desapropriacao', 'geosampa_tombamento', 'geosampa_areas_contaminadas', 'geosampa_geotecnico', 'geosampa_melhoramento_viario'];

    private const CAMPOS = [
        'cib' => 'CIB', 'codigo_incra' => 'Código do Incra', 'inscricao_iptu' => 'Inscrição do IPTU', 'car' => 'CAR',
    ];

    private const ROTULOS = [
        'confirmado' => 'Confirmado na Matrícula', 'falta' => 'Falta Confirmar', 'foi' => 'Já Foi Dono',
    ];

    public function __construct(private CatalogoFontesAvulsas $catalogo, private ServentiaPorCns $serventias) {}

    public function daLeitura(?ConsultaResultado $resultado, array $dados): array
    {
        $i = (array) ($dados['imovel'] ?? []);
        $arquivo = $resultado ? LeituraMatriculaService::documentoDoResultado($resultado) : null;
        $bloco = $arquivo ? $resultado->getDado($arquivo['fonte'], []) : [];
        $contexto = (array) $resultado?->getDado('_alvo_contexto', []);
        $municipio = data_get($bloco, 'dados.municipio') ?? $contexto['imovel_municipio'] ?? null;
        $uf = data_get($bloco, 'dados.uf') ?? $contexto['imovel_uf'] ?? null;
        $cidade = implode('/', array_filter([$municipio, $uf]));
        $matricula = $i['matricula'] ?? data_get($bloco, 'identificadores.matricula') ?? $contexto['imovel_matricula'] ?? null;
        $tipo = self::tipo($i['tipo'] ?? null);
        $titulo = $i['descricao'] ?? ($matricula ? 'Matrícula '.$matricula : 'Imóvel');

        return [
            'bem_id' => null, 'tipo' => $tipo, 'titulo' => $titulo, 'matricula' => $matricula,
            'cartorio' => $i['cartorio'] ?? data_get($bloco, 'dados.cartorio') ?? $contexto['imovel_cartorio'] ?? null,
            'area' => $i['area'] ?? data_get($bloco, 'dados.area'), 'endereco' => $i['endereco'] ?? null,
            'cidade' => $cidade ?: null,
            'municipio' => $municipio, 'uf' => $uf,
            'cns' => data_get($bloco, 'identificadores.cns') ?? data_get($bloco, 'dados.cns'),
            'cartorio_numero' => $contexto['imovel_cartorio'] ?? null,
        ];
    }

    public function gravar(int $conta, string $doc, array $imovel, MatriculaLeitura $leitura, ?ConsultaResultado $resultado, string $situacao, ?array $parte): void
    {
        if (blank($imovel['matricula'])) {
            return;
        }

        $matricula = (string) $imovel['matricula'];
        $cns = $imovel['cns'];
        $chaveLocal = self::localRegistro($imovel);
        $local = $cns ?: ($chaveLocal ? hash('sha256', $chaveLocal) : 'leitura-'.$leitura->id);
        $id = PatrimonioService::identificadorMatricula($local, $cns ? $matricula : self::normalizar($matricula));
        $bens = BemEncontrado::doUsuario($conta)->where('alvo_documento', $doc)->where('tipo', Bem::TIPO_IMOVEL_MATRICULADO);
        $existente = (clone $bens)->where('identificador', $id)->first()
            ?? ($chaveLocal ? $bens->get()->first(fn (BemEncontrado $b) => self::mesmoRegistro($imovel, $this->dados($b))) : null);
        $alvo = $existente?->alvo_tipo ?? BemEncontrado::ALVO_PARTICIPANTE;
        $chave = PatrimonioService::chaveBem($conta, $alvo, $doc, Bem::TIPO_IMOVEL_MATRICULADO, $existente?->identificador ?? $id);
        PatrimonioService::travarBem($chave);
        $bem = BemEncontrado::where($chave)->lockForUpdate()->first() ?? new BemEncontrado($chave);
        $detalhes = $bem->detalhes ?? [];
        $anterior = $detalhes[self::LEITURA] ?? [];
        $emitido = LeituraMatricula::data(data_get($leitura->leitura, 'documento.emitido_em'));
        $ordem = $emitido?->toDateString() ?? '';
        $ordemAnterior = $anterior['emitido_em'] ?? '';
        if ([$ordem, $leitura->id] < [$ordemAnterior, $anterior['leitura_id'] ?? 0]
            || ($situacao === 'falta' && ($anterior['situacao'] ?? null) === 'confirmado')) {
            return;
        }
        $onus = data_get($leitura->leitura, 'onus_vigentes');
        $detalhes[self::LEITURA] = $imovel + [
            'resultado_id' => $resultado?->id, 'leitura_id' => $leitura->id, 'parte' => $parte,
            'situacao' => $situacao, 'divida' => MatriculaExplicada::divida((array) $onus),
            'onus_conhecidos' => is_array($onus), 'onus' => array_column((array) $onus, 'tipo'),
            'emitido_em' => $ordem,
        ];
        $detalhes += ['matricula' => $matricula, 'cartorio' => $imovel['cartorio'], 'cns' => $cns];
        $bem->fill([
            'descricao' => Str::limit($imovel['titulo'], 250, ''),
            'municipio' => $imovel['municipio'] ?? $bem->municipio, 'uf' => $imovel['uf'] ?? $bem->uf,
            'vinculo' => match ($situacao) {
                'confirmado' => Bem::VINCULO_PROPRIETARIO,
                'foi' => Bem::VINCULO_EX_PROPRIETARIO,
                default => $bem->vinculo ?? Bem::VINCULO_INDETERMINADO,
            },
            'confianca' => $situacao === 'confirmado' ? Bem::CONFIANCA_CONFIRMADO : ($bem->confianca ?? Bem::CONFIANCA_INDICIO),
            'fonte' => $bem->fonte ?? self::LEITURA, 'detalhes' => $detalhes,
            'consulta_lote_id' => $bem->consulta_lote_id ?? $resultado?->consulta_lote_id,
            'consultado_em' => $emitido ?? $resultado?->consultado_em ?? $leitura->created_at,
        ])->save();
    }

    public function fichaNova(int $conta, int $pessoa, int $leitura): bool
    {
        return DB::table('pessoa_origens')->where([
            'user_id' => $conta, 'pessoa_id' => $pessoa, 'tipo' => 'matricula_ficha', 'referencia' => (string) $leitura,
        ])->exists();
    }

    public function bemDaLeitura(int $conta, int $leitura, array $pessoas): ?int
    {
        return BemEncontrado::doUsuario($conta)->where('detalhes->'.self::LEITURA.'->leitura_id', $leitura)
            ->whereIn('alvo_documento', DB::table('pessoas')->where('user_id', $conta)->whereIn('id', array_filter($pessoas))->select('documento'))
            ->orderBy('id')->value('id');
    }

    public function localizar(int $conta, int $id): BemEncontrado
    {
        return BemEncontrado::doUsuario($conta)->whereIn('tipo', Bem::TIPOS_IMOVEL)->findOrFail($id);
    }

    public function salvar(AccountContext $conta, int $id, string $campo, string $valor): array
    {
        abort_if($conta->isReadOnly(), 403);
        $valor = trim($valor);
        $normalizado = match ($campo) {
            'cib' => preg_match('/^[A-Za-z0-9 .-]+[0-9]$/D', $valor) ? CibImovelFonte::cibDe(['cib' => $valor]) : null,
            'car' => SicarWfsProvider::normalizarCar($valor),
            'codigo_incra' => preg_match('/^[0-9. -]+$/D', $valor) && strlen($numero = preg_replace('/\D/', '', $valor)) === 13 ? $numero : null,
            'inscricao_iptu' => preg_match('/^[A-Za-z0-9][A-Za-z0-9 .\/-]{0,59}$/D', $valor) && preg_match('/\d/', $valor) ? $valor : null,
            default => null,
        };
        if ($normalizado === null) {
            throw ValidationException::withMessages(['valor' => 'Confira o formato de '.(self::CAMPOS[$campo] ?? 'identificador').'.']);
        }

        $bem = DB::transaction(function () use ($conta, $id, $campo, $normalizado) {
            $bem = BemEncontrado::doUsuario($conta->owner()->id)->whereIn('tipo', Bem::TIPOS_IMOVEL)->lockForUpdate()->findOrFail($id);
            $detalhes = $bem->detalhes ?? [];
            $detalhes[self::DECLARACAO][$campo] = $normalizado;
            $bem->update(['detalhes' => $detalhes]);

            return $bem;
        });

        return $this->pagina($conta, $bem);
    }

    public function cartoes(int $conta, string $doc): array
    {
        return BemEncontrado::doUsuario($conta)->where('alvo_documento', $doc)->whereIn('tipo', Bem::TIPOS_IMOVEL)
            ->latest('consultado_em')->get()->map(fn ($b) => $this->cartao($b))->all();
    }

    public function cartao(BemEncontrado $bem): array
    {
        $i = $this->dados($bem);
        $situacao = $i['situacao'];
        $uniao = $bem->tipo === Bem::TIPO_IMOVEL_UNIAO;
        // A lista não espera a rede: o cartório ainda não traduzido chega com a página do imóvel.
        $atalho = $this->campos($i, rede: false);
        $iptu = self::semMatricula($bem, $i);
        $fonte = $uniao || $iptu ? null : $this->executavel(self::MATRICULA, $atalho, $bem->alvo_documento);
        $apto = $fonte !== null && $this->faltante($fonte, $atalho) === null;

        return [
            'bem_id' => $bem->id, 'desenho' => match (true) {
                $situacao === 'foi' => 'vendida',
                ($situacao === 'falta' && ! $uniao) || $i['tipo'] === 'outro' => 'pista',
                default => $i['tipo'],
            },
            'situacao' => $situacao, 'titulo' => $i['titulo'], 'endereco' => $i['endereco'],
            'linhas' => isset($i['partes']) ? $this->fatos($i) : array_slice($this->fatos($i), 0, 3),
            'uniao' => $uniao, 'achar' => $iptu,
            'atalho' => $apto && $situacao === 'falta' ? ['titulo' => 'Consultar Matrícula', 'chave' => $fonte, 'campos' => $this->camposDaFonte($fonte, $atalho)] : null,
        ];
    }

    public function pagina(AccountContext $conta, BemEncontrado $bem): array
    {
        $usuario = $conta->owner()->id;
        $i = $this->dados($bem);
        $pessoa = DB::table('pessoas')->where(['user_id' => $usuario, 'documento' => $bem->alvo_documento])->first(['id', 'nome']);
        $campos = $this->campos($i);
        $rural = $i['tipo'] === 'rural';
        $uniao = $bem->tipo === Bem::TIPO_IMOVEL_UNIAO;
        $iptu = self::semMatricula($bem, $i);
        $linhas = [
            ...match (true) {
                $uniao => [],
                $iptu => [['matricula', 'matricula', 'Achar Matrícula', 'Busca nos Cartórios do Estado', ['pesquisa_previa_bens']]],
                default => [['matricula', 'matricula', 'Matrícula Explicada', 'Titulares, Ônus e Histórico', self::MATRICULA]],
            },
            ...($rural ? [
                ['mapa', 'mapa', 'Mapa da Propriedade', 'Área no Mapa e Crédito Rural', ['mapa_propriedade']],
                ['car', 'car', 'Cadastro Ambiental Rural', 'Situação do CAR e Áreas de Preservação', ['car_imovel']],
                ['ccir', 'ccir', 'CCIR', 'Certificado de Cadastro de Imóvel Rural', ['sncr_ccir']],
                ['sigef', 'sigef', 'Parcelas no Sigef', 'Limites da Terra Certificados pelo Incra', ['sigef_parcelas']],
            ] : [
                ['iptu', 'iptu', 'IPTU', 'Situação Fiscal do Imóvel', self::IPTU],
                ['cib', 'cib', 'Cadastro na Receita', 'Cadastro Imobiliário Brasileiro', ['cib_imovel']],
            ]),
            ...($rural ? [['demonstrativo', 'car', 'Demonstrativo do CAR', 'Reserva Legal e Preservação Permanente', ['car_demonstrativo']]] : []),
            ...(! $rural && self::emSaoPaulo($i) ? [['riscos', 'mapa', 'Riscos do Terreno', 'Contaminação, Obras e Mais', self::RISCOS]] : []),
            ...($uniao || $iptu ? [] : [['certidao', 'certidoes', 'Certidão Oficial', 'Direto do Cartório', ['registradores_certidao']]]),
        ];
        $ofertas = collect($this->catalogo->gruposPorChave($usuario, array_values(array_unique(array_merge(...array_column($linhas, 4))))))
            ->flatMap(fn ($g) => $g['fontes'])->keyBy('chave')->all();
        $consultas = [];
        foreach ($linhas as [$chave, $icone, $titulo, $apoio, $fontes]) {
            // Os riscos são um pedido só: entram as camadas que respondem agora e ainda não foram consultadas.
            $executaveis = $chave !== 'riscos' ? [] : array_values(array_filter($fontes, fn ($f) => $this->executavel([$f], $campos, $bem->alvo_documento, $ofertas) !== null
                && $this->resultadoPronto($usuario, $bem, $i, $chave, [$f], $campos) === null));
            $fonte = $chave === 'riscos' ? ($executaveis[0] ?? null) : $this->executavel($fontes, $campos, $bem->alvo_documento, $ofertas);
            $cidadeEmPreparo = $chave === 'iptu' && empty($campos['imovel_prefeitura']);
            $abrir = match (true) {
                $chave === 'matricula' => $iptu ? $this->buscaPronta($usuario, $bem, $i) : $this->matriculaPronta($conta, $i),
                $executaveis !== [] => null,
                default => $this->resultadoPronto($usuario, $bem, $i, $chave, $fontes, $campos),
            };
            $falta = $fonte ? $this->faltante($fonte, $campos) : null;
            $estado = match (true) {
                $abrir !== null => 'pronta',
                $cidadeEmPreparo || $fonte === null => 'preparo',
                $falta !== null => 'falta',
                default => 'consultar',
            };
            $selo = match ($estado) {
                'pronta' => 'Pronta',
                'preparo' => $cidadeEmPreparo ? 'Cidade em Preparação' : 'Em Preparação',
                'falta' => 'Falta '.$falta['rotulo'],
                default => $this->preco($ofertas[$fonte] ?? [], max(1, count($executaveis))),
            };
            if (filled($abrir['data'] ?? null)) {
                $apoio .= ', de '.$abrir['data'];
            }
            $consultas[] = compact('chave', 'icone', 'titulo', 'apoio', 'estado', 'selo') + [
                'campos' => (object) $this->camposDaFonte($fonte, $campos),
                'falta' => $estado === 'falta' ? $falta : null, 'abrir' => $abrir['href'] ?? null,
                'fontes' => $executaveis ?: ($fonte === null ? [] : [$fonte]),
            ];
        }
        $porChave = array_column($consultas, 'estado', 'chave');
        $onus = $i['onus'] ?? [];
        $resumo = match (true) {
            $uniao => 'Imóvel da União',
            $i['situacao'] !== 'confirmado' => self::ROTULOS[$i['situacao']],
            $onus !== [] => implode(', ', array_map(fn ($tipo) => LeituraMatricula::TIPOS_ONUS[$tipo] ?? 'Ônus', array_unique($onus))),
            $i['onus_conhecidos'] ?? false => LeituraMatricula::SEM_ONUS,
            default => 'Ônus a Conferir',
        };
        $situacao = [
            ['rotulo' => 'Situação', 'valor' => $resumo, 'tom' => $resumo === LeituraMatricula::SEM_ONUS ? 'ok' : 'at'],
            $rural ? $this->estadoConsulta('CCIR', $porChave['ccir']) : ['rotulo' => 'Dívida Registrada', 'valor' => $i['divida'] ?? null, 'tom' => ''],
            $rural ? $this->estadoConsulta('CAR', $porChave['car']) : $this->estadoConsulta('IPTU', $porChave['iptu']),
            ['rotulo' => 'Última Conferência', 'valor' => $this->data($i['emitido_em'] ?? null) ?? $bem->consultado_em?->format('d/m/Y'), 'tom' => ''],
        ];

        return [
            'id' => $bem->id, 'tipo' => $i['tipo'], 'titulo' => $i['titulo'], 'fatos' => $this->fatos($i),
            'situacao' => $situacao, 'consultas' => $consultas, 'feitas' => count(array_filter($porChave, fn ($estado) => $estado === 'pronta')),
            'donos' => $this->donos($usuario, $bem, $i),
            'pessoa' => ['id' => $pessoa?->id, 'nome' => $pessoa?->nome],
        ];
    }

    private function donos(int $conta, BemEncontrado $bem, array $i): array
    {
        if (blank($i['matricula'])) {
            return [];
        }
        $possiveis = BemEncontrado::doUsuario($conta)->where('tipo', Bem::TIPO_IMOVEL_MATRICULADO)
            ->where('detalhes->'.self::LEITURA.'->situacao', 'confirmado')
            ->where(fn ($q) => $q->where('identificador', $bem->identificador)
                ->orWhereRaw("regexp_replace(lower(detalhes->'matricula_explicada'->>'matricula'), '[^a-z0-9]', '', 'g') = ?", [self::normalizar($i['matricula'])]))
            ->get()->filter(fn ($outro) => $outro->id === $bem->id || self::mesmoRegistro($i, $this->dados($outro)))
            ->sortByDesc(fn ($b) => [(string) data_get($b->detalhes, self::LEITURA.'.emitido_em'), (int) data_get($b->detalhes, self::LEITURA.'.leitura_id')]);
        $maisRecente = data_get($possiveis->first()?->detalhes, self::LEITURA.'.leitura_id');
        $possiveis = $possiveis->filter(fn ($b) => data_get($b->detalhes, self::LEITURA.'.leitura_id') === $maisRecente)->unique('alvo_documento');
        $pessoas = DB::table('pessoas')->where('user_id', $conta)->whereIn('documento', $possiveis->pluck('alvo_documento'))
            ->get(['id', 'nome', 'documento'])->keyBy('documento');

        return $possiveis->map(function (BemEncontrado $b) use ($pessoas) {
            $p = $pessoas->get($b->alvo_documento);
            $nome = $p?->nome ?: Documento::formatar($b->alvo_documento);
            $parte = data_get($b->detalhes, self::LEITURA.'.parte.texto') ?? 'A Conferir';

            return ['nome' => $nome, 'iniciais' => MatriculaExplicada::iniciais($nome), 'parte' => $parte, 'pessoa_id' => $p?->id];
        })->values()->all();
    }

    private function matriculaPronta(AccountContext $conta, array $i): ?array
    {
        if (! LeituraMatriculaService::liberadoPara($conta->actor()) || blank($i['matricula'])) {
            return null;
        }

        $usuario = $conta->owner()->id;
        $resultados = ConsultaResultado::whereHas('lote', fn ($q) => $q->where('user_id', $usuario))
            ->where('status', ConsultaResultado::STATUS_SUCESSO)
            ->where(function ($q) {
                foreach ([...self::MATRICULA, 'registradores_certidao'] as $fonte) {
                    $q->orWhereNotNull('resultado_dados->'.$fonte);
                }
            })->orderByRaw('consultado_em desc nulls last')->orderByDesc('id')->cursor();

        foreach ($resultados as $resultado) {
            if (($i['resultado_id'] ?? null) !== $resultado->id && ! self::mesmoRegistro($i, $this->daLeitura($resultado, []))) {
                continue;
            }
            $arquivo = LeituraMatriculaService::documentoDoResultado($resultado);
            if (! $arquivo || isset($resultado->resultado_dados['_fontes_erro'][$arquivo['fonte']])
                || ! str_starts_with($arquivo['path'], 'comprovantes/'.$usuario.'/')) {
                continue;
            }
            $leitura = LeituraMatriculaService::leituraDoArquivo($conta->account()->id, $arquivo['path']);
            if ($leitura?->concluida()) {
                return [
                    'href' => '#matricula/'.$resultado->id,
                    'data' => $this->data(data_get($leitura->leitura, 'documento.emitido_em')) ?? $resultado->consultado_em?->format('d/m/Y'),
                ];
            }
        }

        return null;
    }

    /** A busca no cartório é por pessoa e estado: a que já foi feita serve a todos os imóveis dela ali. */
    private function buscaPronta(int $conta, BemEncontrado $bem, array $i): ?array
    {
        $resultado = ConsultaResultado::where('status', ConsultaResultado::STATUS_SUCESSO)
            ->whereHas('lote', fn ($q) => $q->where('user_id', $conta))
            ->where('alvo_documento', $bem->alvo_documento)->whereNotNull('resultado_dados->pesquisa_previa_bens')
            ->orderByRaw('consultado_em desc nulls last')->orderByDesc('id')->get()
            ->first(function (ConsultaResultado $r) use ($i) {
                $bloco = (array) $r->getDado('pesquisa_previa_bens', []);

                return ! isset($r->resultado_dados['_fontes_erro']['pesquisa_previa_bens'])
                    && in_array($bloco['status_consulta'] ?? null, ['SUCESSO', 'NAO_ENCONTRADO'], true)
                    && self::iguais($bloco['uf'] ?? data_get($bloco, 'dados.uf') ?? data_get($r->resultado_dados, '_alvo_contexto.uf'), $i['uf']);
            });

        return $resultado === null ? null : ['href' => '#consulta/'.$resultado->consulta_lote_id.'/pesquisa_previa_bens', 'data' => $resultado->consultado_em?->format('d/m/Y')];
    }

    private function resultadoPronto(int $conta, BemEncontrado $bem, array $i, string $chave, array $fontes, array $campos): ?array
    {
        $identificador = match ($chave) {
            'mapa', 'car', 'demonstrativo' => 'car',
            'riscos' => 'sql',
            'certidao' => 'imovel_matricula',
            'ccir' => 'codigo_imovel',
            'cib' => 'cib',
            'iptu' => 'inscricao_imobiliaria',
            'sigef' => 'parcela_codigo',
        };
        if (blank($campos[$identificador] ?? null) && ($chave !== 'sigef' || blank($i['matricula']) || blank($i['cns'] ?? null))) {
            return null;
        }
        $resultados = ConsultaResultado::where('status', ConsultaResultado::STATUS_SUCESSO)
            ->whereHas('lote', fn ($q) => $q->where('user_id', $conta))
            ->where(function ($q) use ($fontes) {
                foreach ($fontes as $fonte) {
                    $q->orWhereNotNull('resultado_dados->'.$fonte);
                }
            })->orderByRaw('consultado_em desc nulls last')->orderByDesc('id')->cursor();

        foreach ($resultados as $resultado) {
            foreach ($fontes as $fonte) {
                $bloco = (array) $resultado->getDado($fonte, []);
                if ($bloco === [] || isset($resultado->resultado_dados['_fontes_erro'][$fonte])
                    || ! in_array(strtoupper((string) ($bloco['status_consulta'] ?? 'SUCESSO')), ['SUCESSO', 'OK'], true)
                    || in_array(strtoupper((string) ($bloco['status'] ?? '')), ['INDISPONIVEL', 'INDETERMINADO', 'ERRO'], true)
                    || ! empty($bloco['sem_resultado'])) {
                    continue;
                }
                $ids = (array) ($bloco['identificadores'] ?? []);
                $contexto = (array) $resultado->getDado('_alvo_contexto', []);
                $valor = $ids[$identificador] ?? $contexto[$identificador] ?? null;
                $confere = self::iguais($valor, $campos[$identificador] ?? null);
                if ($chave === 'iptu') {
                    $cidade = $ids['imovel_prefeitura'] ?? $contexto['imovel_prefeitura'] ?? null;
                    $confere = $confere && (self::iguais($cidade, $campos['imovel_prefeitura'] ?? null)
                        || ($cidade === null && self::iguais(data_get($bloco, 'dados.municipio'), $bem->municipio)
                            && self::iguais(data_get($bloco, 'dados.uf'), $bem->uf)));
                }
                // Matrícula de mesmo número existe em outro cartório: só vale com o cartório e a cidade iguais.
                if ($chave === 'certidao') {
                    $confere = $confere && collect(['imovel_cartorio', 'imovel_municipio', 'imovel_uf'])
                        ->every(fn ($c) => self::iguais($contexto[$c] ?? null, $campos[$c] ?? null));
                }
                if ($chave === 'sigef') {
                    $confere = collect($bloco['parcelas'] ?? [])->contains(fn ($p) => self::iguais($p['codigo_parcela'] ?? null, $campos['parcela_codigo'] ?? null)
                        || (self::iguais($p['matricula'] ?? null, $i['matricula']) && self::iguais($p['cns'] ?? null, $i['cns'] ?? null)));
                }
                if ($confere) {
                    return ['href' => '#consulta/'.$resultado->consulta_lote_id.'/'.$fonte, 'data' => $resultado->consultado_em?->format('d/m/Y')];
                }
            }
        }

        return null;
    }

    private function executavel(array $fontes, array $campos, string $doc, ?array $ofertas = null): ?string
    {
        foreach ($fontes as $chave) {
            $fonte = $this->catalogo->fonteDe($chave);
            if ($fonte?->pronta() && ! CatalogoFontesAvulsas::emManutencao($chave)
                && $this->catalogo->aceitaTipo($chave, Documento::ehCpf($doc) ? 'PF' : 'PJ')
                && ($ofertas === null || ($ofertas[$chave]['selecionavel'] ?? false))
                && (! in_array($chave, self::IPTU, true) || $fonte->foraDeCobertura($campos) === null)) {
                return $chave;
            }
        }

        return null;
    }

    private function camposDaFonte(?string $fonte, array $campos): array
    {
        return $fonte === null ? [] : array_intersect_key($campos, array_flip($this->catalogo->requisitosAlvoDe($fonte)));
    }

    private function faltante(string $fonte, array $campos): ?array
    {
        $declarados = ['inscricao_imobiliaria' => 'inscricao_iptu', 'sql' => 'inscricao_iptu', 'codigo_imovel' => 'codigo_incra'];
        foreach ($this->catalogo->requisitosAlvoDe($fonte) as $requisito) {
            if (blank($campos[$requisito] ?? null)) {
                $campo = $declarados[$requisito] ?? $requisito;

                return ['campo' => $campo, 'rotulo' => self::CAMPOS[$campo] ?? Str::title(config('advocacia.rotulos_campos.'.$campo, str_replace('_', ' ', $campo)))];
            }
        }

        return null;
    }

    private function preco(array $oferta, int $quantas = 1): string
    {
        if (! ($oferta['cota']['cheia'] ?? true)) {
            return 'Usa Sua Cota';
        }
        if (($oferta['preco_sob_consulta'] ?? false) || ! isset($oferta['preco'])) {
            return 'Sob Consulta';
        }
        $valor = 'R$ '.number_format($oferta['preco'] * $quantas, 2, ',', '.');

        return ($oferta['preco_a_partir_de'] ?? false) ? 'A Partir de '.$valor : $valor;
    }

    private function dados(BemEncontrado $bem): array
    {
        $detalhes = $bem->detalhes ?? [];
        $registro = $bem->registro() ?? [];
        $i = (array) ($detalhes[self::LEITURA] ?? []);
        $doRip = $bem->tipo === Bem::TIPO_IMOVEL_UNIAO && blank($bem->municipio)
            ? MunicipiosIbge::doRip($detalhes['numero_rip'] ?? $detalhes['rip'] ?? $bem->identificador) : null;
        $municipio = $bem->municipio ?? $i['municipio'] ?? $doRip[0] ?? null;
        $uf = $bem->uf ?? $i['uf'] ?? $doRip[1] ?? null;
        $i += [
            'tipo' => $bem->classificacao()['zona'] === 'rural' || $bem->tipo === Bem::TIPO_IMOVEL_RURAL ? 'rural' : self::tipo($detalhes['tipo_imovel'] ?? null),
            'matricula' => $registro['matricula'] ?? data_get($detalhes, 'numero_matricula'), 'cartorio' => $registro['cartorio'] ?? null, 'cns' => $registro['cns'] ?? null,
            'cartorio_numero' => $registro['cartorio_numero'] ?? null, 'situacao' => 'falta',
            'titulo' => $bem->descricao ?? $bem->titulo(), 'endereco' => $detalhes['endereco'] ?? null,
            'area' => $bem->medidaFormatada() ?? $detalhes['area'] ?? null,
            'municipio' => $municipio, 'uf' => $uf, 'cidade' => implode('/', array_filter([$municipio, $uf])) ?: null,
        ];
        // O endereço já é a segunda linha do cartão: no título ele sairia repetido.
        if (self::semMatricula($bem, $i)) {
            $i['partes'] = array_map(TextoOficial::nomeProprio(...), (array) ($detalhes['endereco_partes'] ?? []));
            $i['endereco'] = $i['partes']['logradouro'] ?? TextoOficial::nomeProprio((string) $i['endereco']);
            $i['titulo'] = match (true) {
                $i['tipo'] !== 'apartamento' => 'Imóvel no IPTU',
                filled($i['partes']['unidade'] ?? null) => 'Apartamento '.$i['partes']['unidade'],
                default => 'Apartamento no IPTU',
            };
        }
        // O registro da União vem "RUA,NÚMERO,BAIRRO".
        if ($bem->tipo === Bem::TIPO_IMOVEL_UNIAO && count($uniao = array_map('trim', explode(',', (string) $i['endereco']))) === 3 && $uniao[0] !== '') {
            $i['titulo'] = 'Imóvel da União';
            $i['partes'] = ['bairro' => TextoOficial::nomeProprio($uniao[2])];
            $i['endereco'] = TextoOficial::nomeProprio($uniao[0]).($uniao[1] === '' ? '' : ', '.$uniao[1]);
        }
        $i['municipio'] ??= $municipio;
        $i['uf'] ??= $uf;
        $i['cidade'] ??= implode('/', array_filter([$i['municipio'], $i['uf']])) ?: null;
        $i['cns'] ??= $registro['cns'] ?? null;
        if ($i['tipo'] === 'outro' && $bem->classificacao()['zona'] === 'rural') {
            $i['tipo'] = 'rural';
        }
        $i['cartorio_numero'] ??= $registro['cartorio_numero'] ?? self::numeroCartorio($i['cartorio']);
        $d = (array) ($detalhes[self::DECLARACAO] ?? []);

        return $i + [
            'car' => $d['car'] ?? $detalhes['car'] ?? null, 'cib' => $d['cib'] ?? $detalhes['cib'] ?? null,
            'codigo_incra' => $d['codigo_incra'] ?? $detalhes['codigo_imovel'] ?? $detalhes['codigo_imovel_rural'] ?? null,
            'inscricao_iptu' => $d['inscricao_iptu'] ?? $detalhes['inscricao_imobiliaria'] ?? $detalhes['inscricao_iptu'] ?? null,
            'parcela_codigo' => $detalhes['codigo_parcela'] ?? ($bem->fonte === 'sigef_parcelas' ? $bem->identificador : null),
        ];
    }

    /** O cadastro do IPTU não traz a matrícula: o passo é achá-la no cartório, não ler uma que não se conhece. */
    private static function semMatricula(BemEncontrado $bem, array $i): bool
    {
        return $bem->tipo === Bem::TIPO_IMOVEL_IPTU && blank($i['matricula']);
    }

    private static function emSaoPaulo(array $i): bool
    {
        return self::normalizar($i['municipio'] ?? '') === self::normalizar('São Paulo') && $i['uf'] === 'SP';
    }

    private function campos(array $i, bool $rede = true): array
    {
        $prefeitura = collect(CidadesImovel::opcoes())->first(fn ($o) => self::iguais(strtok($o['label'], '('), $i['cidade']));
        $numero = $i['cartorio_numero'] ?? self::numeroCartorio($i['cartorio']);
        // O pedido vai à cidade do cartório, que pode ser outra. O código dele (CNS) diz as duas coisas.
        $cns = str_pad((string) preg_replace('/\D/', '', (string) ($i['cns'] ?? '')), 6, '0', STR_PAD_LEFT);
        $serventia = $i['situacao'] === 'falta' && $cns !== '000000' ? $this->serventias->resolver($cns, $rede) : null;
        $numero = $serventia['cartorio'] ?? $numero;

        return array_filter([
            'imovel_matricula' => $i['matricula'], 'imovel_cartorio' => $numero,
            'imovel_municipio' => $serventia['cidade'] ?? $i['municipio'], 'imovel_uf' => $serventia['uf'] ?? $i['uf'],
            'sql' => self::emSaoPaulo($i) ? $i['inscricao_iptu'] : null,
            'imovel_prefeitura' => $prefeitura['valor'] ?? null, 'inscricao_imobiliaria' => $i['inscricao_iptu'],
            'car' => $i['car'], 'cib' => $i['cib'], 'codigo_imovel' => $i['codigo_incra'],
            'uf' => $i['uf'], 'uf_sede' => $i['uf'], 'municipio_sede' => $i['municipio'],
            'parcela_codigo' => $i['parcela_codigo'],
        ], fn ($valor) => filled($valor));
    }

    private function fatos(array $i): array
    {
        $partes = $i['partes'] ?? null;
        $local = $partes !== null ? ['Endereço' => $i['endereco'], 'Complemento' => $partes['complemento'] ?? null, 'Bairro' => $partes['bairro'] ?? null,
            'Cidade' => $i['cidade'], 'CEP' => $partes['cep'] ?? null] : ($i['tipo'] === 'apartamento' && filled($i['endereco']) ? ['Endereço' => $i['endereco']] : ['Cidade' => $i['cidade']]);
        $adicional = $i['tipo'] === 'rural' ? ['CAR' => $i['car']] : ['Inscrição do IPTU' => $i['inscricao_iptu']];
        $valores = $local + ['Área' => $i['area'], 'Matrícula' => $i['matricula']] + $adicional + ['Cartório' => $i['cartorio']];
        $fatos = [];
        foreach ($valores as $rotulo => $valor) {
            if (filled($valor)) {
                $fatos[] = compact('rotulo', 'valor');
            }
        }

        return $fatos;
    }

    private function estadoConsulta(string $rotulo, string $estado): array
    {
        return ['rotulo' => $rotulo, 'valor' => $estado === 'pronta' ? 'Consultado' : 'Não Consultado', 'tom' => $estado === 'pronta' ? 'ok' : ''];
    }

    private function data(?string $data): ?string
    {
        return LeituraMatricula::data($data)?->format('d/m/Y');
    }

    private static function tipo(?string $tipo): string
    {
        $tipo = Str::lower(Str::ascii((string) $tipo));

        return match (true) {
            preg_match('/\b(apartamento|apartamentos)\b/', $tipo) === 1 => 'apartamento',
            preg_match('/\b(rural|fazenda|sitio|chacara|gleba)\b/', $tipo) === 1 => 'rural',
            preg_match('/\b(casa|sobrado)\b/', $tipo) === 1 => 'casa',
            preg_match('/\b(terreno|lote)\b/', $tipo) === 1 => 'terreno',
            default => 'outro',
        };
    }

    private static function numeroCartorio(?string $cartorio): ?string
    {
        $numero = preg_match('/^\s*0*(\d+)\s*$/', (string) $cartorio, $m) === 1 ? $m[1] : ServentiaPorCns::ordinalDoNome($cartorio);

        return $numero === null ? null : (string) $numero;
    }

    private static function localRegistro(array $i): ?string
    {
        $cartorio = $i['cartorio_numero'] ?? self::numeroCartorio($i['cartorio']) ?? $i['cartorio'];

        return filled($i['cidade']) && filled($cartorio) ? self::normalizar($i['cidade']).':'.self::normalizar($cartorio) : null;
    }

    private static function mesmoRegistro(array $a, array $b): bool
    {
        if (! self::iguais($a['matricula'], $b['matricula'])
            || (filled($a['cidade']) && filled($b['cidade']) && ! self::iguais($a['cidade'], $b['cidade']))) {
            return false;
        }
        if (filled($a['cns'] ?? null) && filled($b['cns'] ?? null)) {
            return self::iguais($a['cns'], $b['cns']);
        }
        $local = self::localRegistro($a);

        return $local !== null && $local === self::localRegistro($b);
    }

    private static function iguais(mixed $a, mixed $b): bool
    {
        return filled($a) && filled($b) && self::normalizar((string) $a) === self::normalizar((string) $b);
    }

    private static function normalizar(string $valor): string
    {
        return preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii($valor)));
    }
}

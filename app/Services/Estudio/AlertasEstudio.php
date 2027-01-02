<?php

namespace App\Services\Estudio;

use App\Models\Alerta;
use App\Models\Certidao;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\MonitoramentoConsulta;
use App\Models\Participante;
use App\Models\Processo;
use App\Services\AlertaCentralService;
use App\Services\Monitoramento\Estudio\CarteiraEstudio;
use App\Services\Monitoramento\PolosProcesso;
use App\Support\AccountContext;
use App\Support\Alertas\CatalogoAlertas;
use App\Support\Documento;
use App\Support\Monitoramento\TribunalCnj;
use App\Support\NomeFonte;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AlertasEstudio
{
    public const BASE = '/app/investigacao/estudio';

    public const CONTAGENS = ['tudo' => 0, 'processos' => 0, 'certidoes' => 0, 'monitoramento' => 0, 'pessoas' => 0, 'conta' => 0];

    private const PREFIXO_RENOVACAO = 'certidao_renovacao_';

    private const TITULOS = [
        'oab_intimacao' => 'Intimação no DJEN',
        'franquia_esgotando' => 'Franquia Chegando ao Limite',
        'franquia_esgotada' => 'Franquia Esgotada',
        'monitoramento_certidao_vencendo' => 'Certidão Vencendo',
    ];

    public function __construct(private AlertaCentralService $central, private PolosProcesso $polos) {}

    private function familia(string $tipo): ?string
    {
        $classe = CatalogoAlertas::TIPOS[$tipo]['classe'] ?? null;

        return match (true) {
            in_array($classe, ['notas_fiscais', 'pis_cofins', 'importacao', 'fornecedores'], true) => null,
            $classe === 'processos', $tipo === 'oab_intimacao' => 'processos',
            $classe === 'compliance', $tipo === 'certidao_renovada', $tipo === 'monitoramento_certidao_vencendo',
            str_starts_with($tipo, self::PREFIXO_RENOVACAO) => 'certidoes',
            $classe === 'conta', $tipo === 'franquia_esgotando' => 'conta',
            $classe === 'rede' => 'pessoas',
            default => 'monitoramento',
        };
    }

    private function tipos(?string $familia): array
    {
        $tipos = array_unique([...array_keys(CatalogoAlertas::TIPOS), ...array_keys(self::TITULOS)]);

        return array_values(array_filter($tipos, fn ($tipo) => $this->familia($tipo) === $familia));
    }

    private function base(int $conta, AccountContext $contexto, string $status = 'ativo'): Builder
    {
        return Alerta::doUsuario($conta)->where('status', $status)
            ->whereNotIn('tipo', $this->tipos(null))
            ->when(! $contexto->permits('processos'), fn ($q) => $q->whereNotIn('tipo', $this->tipos('processos')));
    }

    private function filtrarFamilia(Builder $query, ?string $familia): Builder
    {
        return match ($familia) {
            null, 'tudo' => $query,
            'certidoes' => $query->where(fn ($q) => $q->whereIn('tipo', $this->tipos('certidoes'))
                ->orWhereRaw('starts_with(tipo, ?)', [self::PREFIXO_RENOVACAO])),
            'monitoramento' => $query->whereNotIn('tipo', array_merge(...array_map(
                $this->tipos(...), ['processos', 'certidoes', 'conta', 'pessoas'],
            )))->whereRaw('not starts_with(tipo, ?)', [self::PREFIXO_RENOVACAO]),
            default => $query->whereIn('tipo', $this->tipos($familia)),
        };
    }

    private function buscar(Builder $query, ?string $busca, AccountContext $contexto): Builder
    {
        $busca = trim((string) $busca);
        if ($busca === '') {
            return $query;
        }

        $termo = '%'.addcslashes($busca, '\\%_').'%';
        $titulos = array_replace(CatalogoAlertas::mapaTipoLabel(), self::TITULOS);
        $tipos = array_keys(array_filter($titulos, fn ($titulo) => mb_stripos($titulo, $busca) !== false));

        return $query->where(function ($q) use ($termo, $tipos, $contexto, $busca) {
            $q->where('titulo', 'ilike', $termo)->orWhere('descricao', 'ilike', $termo)
                ->orWhere('tipo', 'ilike', $termo)->orWhereIn('tipo', $tipos)
                ->orWhereRaw("concat_ws(' ', detalhes->>'razao_social', detalhes->>'alvo_nome', detalhes->>'certidao_nome',
                    detalhes->>'certidao_tipo', detalhes->>'valida_ate', detalhes->>'documento_alvo', detalhes->>'documento_citado') ilike ?", [$termo])
                ->orWhereHas('cliente', fn ($c) => $c->whereColumn('clientes.user_id', 'alertas.user_id')
                    ->whereRaw("concat_ws(' ', nome, razao_social, nome_fantasia, documento) ilike ?", [$termo]))
                ->orWhereHas('participante', fn ($p) => $p->whereColumn('participantes.user_id', 'alertas.user_id')
                    ->whereRaw("concat_ws(' ', razao_social, nome_fantasia, documento) ilike ?", [$termo]))
                ->orWhereExists(fn ($p) => $p->selectRaw('1')->from('pessoas')
                    ->whereColumn('pessoas.user_id', 'alertas.user_id')->where('nome', 'ilike', $termo)
                    ->whereRaw("documento in (alertas.detalhes->>'documento', alertas.detalhes->>'documento_citado', alertas.detalhes->>'documento_alvo')"));
            if ($contexto->permits('processos')) {
                $q->orWhereExists(fn ($p) => $p->selectRaw('1')->from('processos')
                    ->whereColumn('processos.user_id', 'alertas.user_id')->whereNull('excluido_em')->whereNull('arquivado_em')
                    ->whereRaw("processos.id::text = alertas.detalhes->>'processo_id'")
                    ->whereRaw("concat_ws(' ', numero_cnj, numero_formatado, tribunal, polos::text) ilike ?", [$termo]));
            }
            if (mb_stripos('Sua Conta', $busca) !== false) {
                $q->orWhereIn('tipo', $this->tipos('conta'));
            }
        });
    }

    public function contagens(int $conta, AccountContext $contexto, ?string $busca = null): array
    {
        return $this->contar($this->buscar($this->base($conta, $contexto), $busca, $contexto));
    }

    private function contar(Builder $query): array
    {
        $contagens = self::CONTAGENS;
        foreach ((clone $query)->groupBy('tipo')->selectRaw('tipo, count(*) as total')->pluck('total', 'tipo') as $tipo => $total) {
            $contagens[$this->familia($tipo)] += (int) $total;
            $contagens['tudo'] += (int) $total;
        }

        return $contagens;
    }

    public function listar(int $conta, AccountContext $contexto, array $filtros): array
    {
        $query = $this->buscar($this->base($conta, $contexto), $filtros['q'] ?? null, $contexto);
        $contagens = $this->contar($query);
        $pagina = $this->filtrarFamilia($query, $filtros['familia'] ?? null)
            ->orderByRaw('created_at desc nulls last')->orderByDesc('id')->paginate(20, ['*'], 'pagina', $filtros['pagina'] ?? 1);
        $alertas = $pagina->getCollection();
        $alvos = $this->alvos($conta, $alertas);
        $alvos['gaveta'] = CarteiraEstudio::permitido();
        $agora = CarbonImmutable::now('UTC');
        $hoje = $agora->setTimezone('America/Sao_Paulo')->startOfDay();

        return [
            'rows' => $alertas->map(fn (Alerta $alerta) => $this->linha($alerta, $alvos, $agora, $hoje))->all(),
            'total' => $pagina->total(),
            'page' => $pagina->currentPage(),
            'pages' => $pagina->lastPage(),
            'contagens' => $contagens,
        ];
    }

    public function alterar(int $conta, AccountContext $contexto, array $dados, bool $desfazer = false): array
    {
        return DB::transaction(function () use ($conta, $contexto, $dados, $desfazer) {
            $busca = $dados['q'] ?? null;
            $query = $this->base($conta, $contexto, $desfazer ? 'visto' : 'ativo');
            if ($dados['tudo'] ?? false) {
                $query = $this->filtrarFamilia($this->buscar($query, $busca, $contexto), $dados['familia'] ?? null);
            } else {
                $query->whereKey($dados['ids']);
            }

            $ids = $query->orderBy('id')->lockForUpdate()->pluck('id')->all();
            foreach (array_chunk($ids, 1000) as $lote) {
                $this->central->marcarStatusEmLote($lote, $conta, $desfazer ? 'ativo' : 'visto', actorUserId: $contexto->actor()->id);
            }

            return ['ids' => $ids, 'contagens' => $this->contagens($conta, $contexto, $busca)];
        });
    }

    private function alvos(int $conta, Collection $alertas): array
    {
        $ids = fn (string $chave) => $alertas->map(fn (Alerta $a) => $a->detalhes[$chave] ?? null)
            ->filter(fn ($id) => filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false);
        $processos = Processo::where('user_id', $conta)->whereNull('excluido_em')
            ->whereKey($ids('processo_id')->all())->get(['id', 'tribunal', 'numero_cnj', 'numero_formatado', 'polos'])->keyBy('id');
        $oabs = DB::table('oab_processos as vinculo')->join('oabs_monitoradas as oab', 'oab.id', '=', 'vinculo.oab_monitorada_id')
            ->where('oab.user_id', $conta)->whereIn('vinculo.processo_id', $processos->keys())
            ->orderBy('oab.uf')->orderBy('oab.numero')
            ->get(['vinculo.processo_id', 'oab.numero', 'oab.complemento', 'oab.uf'])->groupBy('processo_id');
        $ciclos = MonitoramentoConsulta::where('user_id', $conta)->whereKey($ids('monitoramento_consulta_id')->all())
            ->get(['id', 'cliente_id', 'participante_id', 'consulta_lote_id', 'proxima_validade'])->keyBy('id');
        $lotes = ConsultaLote::where('user_id', $conta)->whereKey($ids('consulta_lote_id')->merge($ciclos->pluck('consulta_lote_id'))->filter()->all())
            ->pluck('id')->flip();
        $certidoes = Certidao::where('user_id', $conta)->whereKey($ids('certidao_id')->all())
            ->get(['id', 'cliente_id', 'participante_id', 'alvo_documento'])->keyBy('id');
        $clientes = Cliente::where('user_id', $conta)
            ->whereKey($alertas->pluck('cliente_id')->merge($ciclos->pluck('cliente_id'))->merge($certidoes->pluck('cliente_id'))->filter()->all())
            ->get(['id', 'tipo_pessoa', 'documento', 'nome', 'razao_social', 'nome_fantasia'])->keyBy('id');
        $participantes = Participante::where('user_id', $conta)
            ->whereKey($alertas->pluck('participante_id')->merge($ciclos->pluck('participante_id'))->merge($certidoes->pluck('participante_id'))->filter()->all())
            ->get(['id', 'documento', 'razao_social', 'nome_fantasia'])->keyBy('id');
        $documentos = $alertas->flatMap(fn (Alerta $a) => array_values(array_intersect_key((array) $a->detalhes, array_flip(['documento', 'documento_alvo', 'documento_citado']))))
            ->merge($clientes->pluck('documento'))->merge($participantes->pluck('documento'))->merge($certidoes->pluck('alvo_documento'))
            ->filter(fn ($doc) => is_string($doc))->map(Documento::normalizar(...))->filter()->unique();
        $pessoas = DB::table('pessoas')->where('user_id', $conta)->whereIn('documento', $documentos)
            ->get(['id', 'documento', 'nome'])->keyBy('documento');

        return compact('processos', 'oabs', 'ciclos', 'lotes', 'certidoes', 'clientes', 'participantes', 'pessoas');
    }

    private function linha(Alerta $alerta, array $alvos, CarbonImmutable $agora, CarbonImmutable $hoje): array
    {
        $tipo = $alerta->tipo;
        $familia = $this->familia($tipo);
        $quando = $alerta->created_at?->toImmutable()->utc() ?? CarbonImmutable::createFromTimestampUTC(0);
        $titulo = self::TITULOS[$tipo] ?? $this->titulo($tipo, $alerta->titulo);
        [$apoio, $acao] = $this->contextoDaLinha($alerta, $familia, $alvos);
        $grupo = match (true) {
            $quando >= $hoje => 'hoje',
            $quando >= $hoje->subDays(6) => 'semana',
            $quando >= $hoje->subDays(29) => 'mes',
            default => 'antes',
        };
        $icone = match ($familia) {
            'processos' => $tipo === 'oab_intimacao' ? 'processo' : 'trilha',
            'certidoes' => 'certificate',
            'conta' => 'wallet',
            'pessoas' => 'rede',
            default => 'olho',
        };

        return [
            'id' => $alerta->id,
            'tipo' => $tipo,
            'familia' => $familia,
            'titulo' => $this->texto($titulo),
            'apoio' => $this->texto($apoio),
            'quando' => $quando->toIso8601String(),
            'grupo' => $grupo,
            'novo' => $quando >= $agora->subHours(24) && $quando <= $agora,
            'icone' => $icone,
            'acao' => $acao,
        ];
    }

    private function titulo(string $tipo, string $original): string
    {
        $texto = CatalogoAlertas::TIPOS[$tipo]['label'] ?? $original;

        return preg_replace_callback('/\p{L}+/u', fn ($palavra) => mb_strtoupper($palavra[0]) === $palavra[0]
            ? $palavra[0] : mb_convert_case($palavra[0], MB_CASE_TITLE_SIMPLE), $texto) ?? $texto;
    }

    private function contextoDaLinha(Alerta $alerta, string $familia, array $alvos): array
    {
        $d = (array) $alerta->detalhes;
        if ($familia === 'processos') {
            $processo = $alvos['processos']->get($d['processo_id'] ?? 0);
            preg_match('/\bOAB\s+\d+[A-Z]?\/[A-Z]{2}\b/i', $alerta->descricao, $oab);
            $partes = $processo ? collect($this->polos->legiveis($processo))->whereNotNull('polo')
                ->groupBy('polo')->map(fn ($polo) => $polo->first()['nome'])->implode(' × ') : '';
            $tribunal = $processo?->tribunal ?: ($d['tribunal'] ?? Processo::tribunalDoNumero($processo?->numero_cnj));
            $inscricoes = $alvos['oabs']->get($processo?->id)?->map(fn ($item) => 'OAB '.$item->numero.$item->complemento.'/'.$item->uf)->implode(', ');
            $apoio = $this->juntar([
                $partes ?: ($processo?->numero_formatado ?: ($d['numero_cnj'] ?? null)),
                is_string($tribunal) ? TribunalCnj::sigla($tribunal) : null,
                $d['oab'] ?? $oab[0] ?? $inscricoes,
            ]);

            $acao = $processo ? $this->acao('Ver Trilha', '/app/processos/studio#trilha/'.$processo->id) : null;
            if ($processo && $alvos['gaveta']) {
                $acao['processo'] = (int) $processo->id;
            }

            return [$apoio ?: $alerta->titulo, $acao];
        }

        if ($familia === 'conta' || $alerta->tipo === 'franquia_esgotada') {
            $saldo = in_array($alerta->tipo, ['saldo_baixo', 'monitoramento_pausado_saldo'], true);

            return ['Sua Conta', $saldo ? $this->acao('Ver Saldo', self::BASE.'#conta/saldo') : $this->acao('Ver Conta', self::BASE.'#conta')];
        }

        $ciclo = $alvos['ciclos']->get($d['monitoramento_consulta_id'] ?? 0);
        $certidao = $alvos['certidoes']->get($d['certidao_id'] ?? 0);
        $cliente = $alvos['clientes']->get($alerta->cliente_id ?? $ciclo?->cliente_id ?? $certidao?->cliente_id ?? 0);
        $participante = $alvos['participantes']->get($alerta->participante_id ?? $ciclo?->participante_id ?? $certidao?->participante_id ?? 0);
        $documento = $d['documento_citado'] ?? $cliente?->documento ?? $participante?->documento ?? $certidao?->alvo_documento ?? $d['documento'] ?? '';
        $pessoa = $alvos['pessoas']->get(Documento::normalizar(is_string($documento) ? $documento : ''));
        $nome = $d['alvo_nome'] ?? $d['razao_social'] ?? $pessoa?->nome ?? $cliente?->nomeExibicao() ?? $participante?->razao_social ?? $participante?->nome_fantasia;
        $citadoEm = $d['documento_alvo'] ?? '';
        $origem = is_string($citadoEm) ? $alvos['pessoas']->get(Documento::normalizar($citadoEm)) : null;
        $fonte = $d['certidao_nome'] ?? (is_string($d['certidao_tipo'] ?? null) ? NomeFonte::de($d['certidao_tipo']) : null);
        $validade = $d['valida_ate'] ?? ($familia === 'certidoes' ? $ciclo?->proxima_validade?->format('d/m/Y') : null);
        $apoio = $this->juntar([$nome, $origem?->nome, $fonte, $validade]);
        $lote = $d['consulta_lote_id'] ?? $ciclo?->consulta_lote_id;
        $renovar = in_array($alerta->tipo, ['certidao_vencendo', 'monitoramento_certidao_vencendo', 'certidao_renovacao_pausada'], true);

        $acao = match (true) {
            isset($d['consulta_lote_id']) => $alvos['lotes']->has($lote) ? $this->acao('Ver Resultado', self::BASE.'#resultado/'.$lote) : null,
            isset($d['monitoramento_consulta_id']) && ! $ciclo, isset($d['certidao_id']) && ! $certidao,
            $alerta->cliente_id && ! $cliente, $alerta->participante_id && ! $participante => null,
            $renovar && ($pessoa || $cliente || $participante || $certidao) => $this->acao('Renovar', self::BASE.($pessoa ? '#perfil/'.$pessoa->id : '#consultas'))
                + $this->renovacao($d['certidao_tipo'] ?? null, $pessoa, $documento, $nome),
            $lote !== null => $alvos['lotes']->has($lote) ? $this->acao('Ver Resultado', self::BASE.'#resultado/'.$lote) : null,
            $pessoa !== null => $this->acao('Abrir Ficha', self::BASE.'#perfil/'.$pessoa->id),
            default => null,
        };

        return [$apoio ?: $alerta->descricao, $acao];
    }

    /** O que a gaveta de consulta precisa para abrir na fonte e na pessoa. Sem a fonte gravada, ela abre em Certidões. */
    private function renovacao(mixed $fonte, ?object $pessoa, mixed $documento, ?string $nome): array
    {
        $documento = Documento::normalizar(is_string($documento) ? $documento : '');
        // Certidão de cartório é pedida pela matrícula: só a pessoa não basta.
        if (in_array($fonte, config('certidoes.alvo_proprio'), true) || ! in_array(strlen($documento), [11, 14], true)) {
            return [];
        }

        return ['consulta' => ['pessoaId' => $pessoa?->id, 'documento' => $documento, 'nome' => $nome]
            + (is_string($fonte) && $fonte !== '' ? ['fonte' => $fonte] : ['familia' => 'certidoes'])];
    }

    private function juntar(array $partes): string
    {
        return implode(', ', array_filter($partes, fn ($parte) => is_string($parte) && trim($parte) !== ''));
    }

    private function texto(string $texto): string
    {
        return trim(preg_replace('/\s*[—·]\s*/u', ', ', $texto) ?? $texto);
    }

    private function acao(string $rotulo, string $href): array
    {
        return compact('rotulo', 'href');
    }
}

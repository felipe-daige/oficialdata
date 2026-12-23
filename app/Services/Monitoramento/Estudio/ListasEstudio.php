<?php

namespace App\Services\Monitoramento\Estudio;

use App\Models\ProcessoPasta;
use App\Models\VigilanciaParte;
use App\Support\AccountContext;
use App\Support\Monitoramento\TribunalCnj;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Contagens e filtros pertencem à carteira, não ao conjunto de cartões abertos no navegador. */
class ListasEstudio
{
    public function __construct(private CarteiraEstudio $carteira, private AtosEstudio $atos) {}

    private function vinculos(int $conta): \Illuminate\Database\Query\Builder
    {
        return DB::table('processo_pasta_itens as i')
            ->join('processo_pastas as p', 'p.id', 'i.pasta_id')->where('p.user_id', $conta);
    }

    public function pastas(int $conta): Collection
    {
        $totais = DB::table('processo_pasta_itens')
            ->whereIn('processo_id', $this->carteira->visiveis($conta)->select('id'))
            ->groupBy('pasta_id')->selectRaw('pasta_id, count(*) as quantidade');

        return ProcessoPasta::where('user_id', $conta)->leftJoinSub($totais, 't', 't.pasta_id', 'processo_pastas.id')
            ->orderBy('nome')->orderBy('id')->toBase()
            ->selectRaw('id, nome as name, cor as color, coalesce(t.quantidade, 0) as total')->get();
    }

    private function universo(int $conta, array $filtros): Builder
    {
        $pasta = (int) ($filtros['pasta'] ?? -1);
        $q = $this->carteira->visiveis($conta);
        if ($pasta >= 0) {
            $vinculos = $this->vinculos($conta)->select('i.processo_id');
            if ($pasta === 0) {
                $q->whereNotIn('processos.id', $vinculos);
            } else {
                $q->whereIn('processos.id', $vinculos->where('i.pasta_id', $pasta));
            }
        }
        if ($fora = $filtros['fora'] ?? null) {
            $q->whereNotIn('processos.id', $this->vinculos($conta)->where('i.pasta_id', $fora)->select('i.processo_id'));
        }
        if (! empty($filtros['favoritos'])) {
            $q->whereIn('processos.id', DB::table('processo_estudio_marcas')
                ->where('alvo', 'processo')->where('favorito', true)->select('processo_id'));
        }

        return $q;
    }

    private function rotulo(array $fonte): string
    {
        return $fonte['type'] === 'OAB'
            ? 'OAB '.$fonte['name']
            : $fonte['type'].' · '.$fonte['name'].' · '.$fonte['coverage'];
    }

    /** Apenas as chaves de cadastro que pertencem à conta, inclusive se o vínculo estiver inconsistente. */
    private function referencias(int $conta): \Illuminate\Database\Query\Builder
    {
        return $this->carteira->visiveis($conta)
            ->leftJoin('clientes as c', fn ($j) => $j->on('c.id', 'processos.cliente_id')->on('c.user_id', 'processos.user_id'))
            ->leftJoin('participantes as p', fn ($j) => $j->on('p.id', 'processos.participante_id')->on('p.user_id', 'processos.user_id'))
            ->select(['processos.id', 'processos.tribunal', 'processos.numero_cnj', 'processos.grau', 'c.id as cliente_id', 'p.id as participante_id'])
            ->toBase();
    }

    /** Na primeira página só o filtro de tipo é visível. Os nomes ficam para o painel de filtros. */
    private function tipos(int $conta): array
    {
        $origens = $this->carteira->origens($conta);
        $tipos = [];
        $linhas = $this->referencias($conta)
            ->selectRaw("processos.extras->>'correspondencia' as correspondencia")
            ->selectRaw('octet_length(case when p.id is null then c.documento else p.documento end) as tamanho_documento')
            ->orderByDesc('processos.ultima_vez_visto_em')->orderByDesc('processos.id')->lazy(400);
        foreach ($linhas as $p) {
            [$chaves] = $this->carteira->fontesDoProcesso($p, $origens, (int) $p->tamanho_documento);
            foreach ($chaves as $chave) {
                $tipos[$origens['fontes'][$chave]['type'] ?? $chave] = true;
            }
        }

        return array_keys($tipos);
    }

    /** Nomes, totais e opções de filtro dispensam polos, atos, anotações e compromissos. */
    public function opcoes(int $conta): array
    {
        $origens = $this->carteira->origens($conta);
        $tipos = $porFonte = $tribunais = $clientes = $nomes = [];
        $linhas = $this->carteira->comPartes($conta)
            ->select(['processos.id', 'tribunal', 'numero_cnj', 'grau', 'cliente_id', 'participante_id'])
            ->selectRaw("extras->>'correspondencia' as correspondencia")->orderByDesc('ultima_vez_visto_em')
            ->orderByDesc('processos.id')->lazy(400);
        foreach ($linhas as $p) {
            $doc = ($p->participante ?? $p->cliente)?->documento;
            [$chaves] = $this->carteira->fontesDoProcesso($p, $origens, strlen($doc ?? ''));
            foreach ($chaves as $chave) {
                $fonte = $origens['fontes'][$chave] ?? null;
                $tipos[$fonte['type'] ?? $chave] = true;
                if ($fonte) {
                    $porFonte[$chave] = ($porFonte[$chave] ?? 0) + 1;
                }
                $nomes[$chave] = true;
            }
            $segmento = $p->tribunal ?: \App\Models\Processo::tribunalDoNumero($p->numero_cnj);
            $tribunais[TribunalCnj::sigla($segmento ?: 'Tribunal não informado')] = true;
            $clientes[$p->nomeDaParte() ?: 'Sem cliente vinculado'] = true;
        }

        return [
            'types' => array_keys($tipos), 'origin' => array_map('strval', array_keys($nomes)), 'court' => array_keys($tribunais),
            'client' => array_map('strval', array_keys($clientes)),
            'sources' => collect($origens['fontes'])->map(fn ($f) => $this->carteira->fonteVisivel($f) + ['total' => $porFonte[$f['key']] ?? 0])->values(),
        ];
    }

    public function fontes(int $conta, string $tipo, int $pagina): array
    {
        $oabs = $this->carteira->oabs($conta);
        $partes = $this->carteira->vigilancias($conta);
        $inscricoes = $tipo === 'oab';
        $consulta = $inscricoes ? $oabs : $partes;
        $estados = (clone $consulta)->toBase()->select('status')->selectRaw('count(*) as total')
            ->groupBy('status')->pluck('total', 'status');
        $total = $estados->sum();
        $ativas = $estados->get('ativa', 0);
        $encerradas = $inscricoes ? 0 : $estados->get(VigilanciaParte::STATUS_CANCELADA, 0);
        $itens = $consulta->orderBy('id')->forPage($pagina, 25)->get();

        return [
            'groups' => [
                'oab' => $inscricoes ? $total : $oabs->count(),
                'people' => $inscricoes ? $partes->count() : $total,
            ],
            'counts' => ['active' => $ativas, 'paused' => $total - $ativas - $encerradas, 'ended' => $encerradas],
            'sources' => $inscricoes ? $this->inscricoes($conta, $itens) : $this->vigilancias($conta, $itens),
            'total' => $total, 'pages' => max(1, (int) ceil($total / 25)),
        ];
    }

    /** Uma agregação para todas as inscrições da página, inclusive se uma OAB tiver milhares de processos. */
    private function inscricoes(int $conta, Collection $itens): Collection
    {
        if ($itens->isEmpty()) {
            return collect();
        }
        $totais = DB::table('oab_processos')->whereIn('oab_monitorada_id', $itens->pluck('id'))
            ->whereIn('processo_id', $this->carteira->visiveis($conta)->select('id'))
            ->groupBy('oab_monitorada_id')->selectRaw('oab_monitorada_id, count(*) as total')
            ->pluck('total', 'oab_monitorada_id');

        return $itens->map(fn ($oab) => $this->carteira->dadosOab($oab) + ['total' => $totais->get($oab->id, 0)]);
    }

    /** Descoberta e vínculo por parte contam uma vez, inclusive na segunda página. */
    private function vigilancias(int $conta, Collection $itens): Collection
    {
        if ($itens->isEmpty()) {
            return collect();
        }
        $origens = $this->carteira->origensDePartes($conta, pagina: $itens);
        $processos = $this->referencias($conta)
            ->where(fn ($q) => $q->whereIntegerInRaw('processos.id', array_keys($origens['porProcesso']))
                ->orWhereIn('c.id', $itens->pluck('cliente_id')->filter())
                ->orWhereIn('p.id', $itens->pluck('participante_id')->filter()))
            ->selectRaw('null as correspondencia')->orderBy('processos.id')->lazy(400);
        $totais = [];
        foreach ($processos as $p) {
            [$chaves] = $this->carteira->fontesDoProcesso($p, $origens, 0);
            foreach ($chaves as $chave) {
                if (is_int($chave)) {
                    $totais[$chave] = ($totais[$chave] ?? 0) + 1;
                }
            }
        }

        return collect($origens['fontes'])->map(fn ($f) => $this->carteira->fonteVisivel($f) + ['total' => $totais[$f['key']] ?? 0])->values();
    }

    /** Busca por identificador compara o documento inteiro, sem consultar o tribunal. */
    private function corresponde(array $c, array $fontes, string $tipo, string $termo): bool
    {
        $valores = match ($tipo) {
            'Parte' => [$c['a'], $c['b'], $c['name'], $c['client'], ...$c['parties']['ativo'], ...$c['parties']['passivo']],
            'OAB' => array_column(array_filter($fontes, fn ($f) => $f['type'] === 'OAB'), 'name'),
            'CPF ou CNPJ' => [$c['doc'], ...array_column($fontes, 'doc')],
            'CNJ' => [$c['cnj']],
        };
        foreach (array_filter($valores) as $valor) {
            $normal = CarteiraEstudio::normalizar($valor);
            if (in_array($tipo, ['CNJ', 'CPF ou CNPJ'], true) ? $normal === $termo : str_contains($normal, $termo)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Considera exclusivamente os nomes legíveis, tal como exibidos depois de
     * remover procuradores. A busca nunca pesquisa no JSON bruto dos polos.
     */
    private function filtrar(AccountContext $ctx, array $f, bool $atos = false): array
    {
        $conta = $ctx->owner()->id;
        $equipe = $this->carteira->equipe($ctx);
        $indice = $this->carteira->origens($conta);
        $pastas = $this->pastas($conta)->pluck('name', 'id');
        $ids = $nomes = $origens = $clientes = $tribunais = [];
        $encontrado = false;
        $termo = CarteiraEstudio::normalizar($f['q'] ?? '');
        $processos = $this->carteira->consulta($conta)
            ->orderByDesc('ultima_vez_visto_em')->orderByDesc('processos.id')->lazy(250);
        foreach ($processos as $p) {
            $c = $this->carteira->formatar($p, $indice);
            $fontes = [];
            $rotulos = $tipos = [];
            foreach ($c['origins'] as $chave) {
                if (is_string($chave)) {
                    $rotulos[] = $tipos[] = $chave;

                    continue;
                }
                $fonte = $indice['fontes'][$chave];
                $fontes[] = $fonte;
                $rotulos[] = $this->rotulo($fonte);
                $tipos[] = $fonte['type'];
            }
            $responsavel = $equipe->get($c['owner']) ?? $equipe->first();
            $estado = ['on' => 'Monitorado', 'paused' => 'Pausado', 'saved' => 'Na carteira'][$c['state']];
            if (isset($f['tipoBusca'])) {
                $tribunais[$c['court']] = true;
                if (! $this->corresponde($c, $fontes, $f['tipoBusca'], $termo)) {
                    continue;
                }
                $encontrado = true;
            } elseif (! $atos && $termo !== '') {
                $diretorios = array_map(fn ($id) => $pastas[$id] ?? '', $c['folders']);
                $texto = implode(' ', [$c['cnj'], $c['name'], $c['type'], $c['unit'], $c['court'],
                    $responsavel, implode(' ', $diretorios) ?: 'Avulsos', ...$rotulos]);
                if (! str_contains(CarteiraEstudio::normalizar($texto), $termo)) {
                    continue;
                }
            }

            if ((isset($f['origem']) && ! in_array($f['origem'], $tipos, true))
                || (isset($f['origin']) && ! in_array($f['origin'], array_map('strval', $c['origins']), true))
                || (isset($f['court']) && $f['court'] !== $c['court'])
                || (isset($f['lawyer']) && $f['lawyer'] !== $responsavel)
                || (isset($f['client']) && $f['client'] !== $c['client'])
                || (isset($f['status']) && $f['status'] !== $estado)) {
                continue;
            }
            $ids[] = $p->id;
            if ($atos && $termo !== '') {
                $nomes[$p->id] = $c['cnj'].$c['name'];
                $origens[$p->id] = implode(' ', $rotulos);
            }
            if (($f['ordem'] ?? '') === 'client') {
                $clientes[$p->id] = CarteiraEstudio::normalizar($c['client']);
            }
        }

        return compact('ids', 'nomes', 'origens', 'termo', 'clientes', 'encontrado', 'tribunais');
    }

    public function filtrosAtos(AccountContext $ctx, array $f): array
    {
        $opcoes = array_filter(array_intersect_key($f, array_flip(['q', 'origin', 'court', 'lawyer', 'client'])),
            static fn ($v) => $v !== null && $v !== '');
        $filtros = $opcoes ? $this->filtrar($ctx, $opcoes, true) : [];
        $filtros['canal'] = $f['channel'] ?? null;
        $filtros['dias'] = ['Hoje' => 0, 'Últimos 7 dias' => 6, 'Últimos 30 dias' => 29][$f['range'] ?? ''] ?? null;

        return $filtros;
    }

    public function carteira(AccountContext $ctx, array $f): array
    {
        $conta = $ctx->owner()->id;
        $n = $f['tamanho'] ?? 20;
        $pagina = $f['pagina'] ?? 1;
        $q = $this->universo($conta, $f);
        $campos = ['q', 'tipoBusca', 'origem', 'origin', 'court', 'lawyer', 'client', 'status'];
        $porCliente = ($f['ordem'] ?? '') === 'client';
        $ativos = array_intersect_key(array_filter($f, static fn ($v) => $v !== null && $v !== ''), array_flip($campos));
        $extra = [];
        if ($ativos || $porCliente) {
            $matches = $this->filtrar($ctx, $f);
            $q->whereIntegerInRaw('processos.id', $matches['ids']);
            if (isset($f['tipoBusca'])) {
                $extra = ['courts' => array_keys($matches['tribunais']), 'found' => $matches['encontrado']];
            }
        }

        if (($f['meta'] ?? true) && ! isset($f['tipoBusca']) && empty($f['seletor'])) {
            $contagem = $this->carteira->visiveis($conta)->selectRaw('count(*) as total, count(*) filter (where monitorado) as ativos')
                ->selectSub($this->universo($conta, ['pasta' => 0])->selectRaw('count(*)'), 'avulsos')->toBase()->first();
            $extra += [
                'portfolio' => ['total' => $contagem->total, 'tracked' => $contagem->ativos, 'loose' => $contagem->avulsos],
                'folders' => $this->pastas($conta), 'types' => $this->tipos($conta),
            ];
        }

        $simples = ! empty($f['seletor']) || isset($f['tipoBusca']);
        $q->select('processos.id');
        if ($simples || $porCliente) {
            $q->orderByDesc('ultima_vez_visto_em')->orderByDesc('processos.id');
        }
        if ($porCliente) {
            $ordenados = $q->toBase()->pluck('processos.id')->sortBy(fn ($id) => $matches['clientes'][$id]);
            $total = $ordenados->count();
            $ids = $ordenados->forPage($pagina, $n)->values()->all();
        } else {
            $total = (clone $q)->count();
            $ordem = $q->toBase();
            if (! $simples && $total > 0) {
                // Une dois conjuntos por ID uma vez. O HAVING preserva só os IDs filtrados,
                // inclusive os que não têm atos, sem uma nova varredura das datas por processo.
                $datas = DB::query()->fromSub($this->atos->datas($conta), 'datas')
                    ->selectRaw('processo_id, null, data, false');
                $lista = $ordem->selectRaw('ultima_vez_visto_em, null::date as data, true as listar')->unionAll($datas);
                $ordem = DB::query()->fromSub($lista, 'lista')->select('id')
                    ->groupBy('id')->havingRaw('bool_or(listar)')
                    ->orderByRaw('max(data) desc nulls last, max(ultima_vez_visto_em) desc, id desc');
            }
            $ids = $total ? $ordem->forPage($pagina, $n)->pluck('id')->all() : [];
        }

        return $extra + [
            'total' => $total, 'pages' => max(1, (int) ceil($total / $n)), 'page' => $pagina,
        ] + $this->carteira->pagina($conta, $ids, empty($f['seletor']));
    }
}

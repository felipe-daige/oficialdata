<?php

namespace App\Services\Monitoramento\Estudio;

use App\Models\AccountMember;
use App\Models\OabMonitorada;
use App\Models\Processo;
use App\Models\VigilanciaParte;
use App\Services\Monitoramento\PolosProcesso;
use App\Support\AccountContext;
use App\Support\Documento;
use App\Support\LogoMiniatura;
use App\Support\LogoTribunal;
use App\Support\Monitoramento\PolosDoCabecalho;
use App\Support\Monitoramento\TextoProcessual;
use App\Support\Monitoramento\TribunalCnj;
use App\Support\Reports\LaudoPessoa;
use App\Support\TextoOficial;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CarteiraEstudio
{
    public const TIPOS = ['prazo', 'audiencia', 'reuniao', 'tarefa'];

    public const FUSO = 'America/Sao_Paulo';

    public function __construct(
        private PolosProcesso $polos,
        private AtosEstudio $atos,
        private AgendaEstudio $agenda,
    ) {}

    public static function permitido(): bool
    {
        if (! app()->bound(AccountContext::class)) {
            return false;
        }
        $ctx = app(AccountContext::class);

        return $ctx->isOwner() && $ctx->actor()->podeAcessarEstudio() && $ctx->actor()->id === auth()->id() && $ctx->permits('processos');
    }

    public function equipe(AccountContext $ctx): Collection
    {
        $dono = $ctx->owner();

        return $ctx->account()->members()->with('user:id,name,sobrenome')->get()
            ->filter(fn (AccountMember $m) => $m->user && $m->permits('processos') && $m->user_id !== $dono->id)
            ->pluck('user')->prepend($dono)
            ->mapWithKeys(fn ($u) => [$u->id => trim($u->name.' '.$u->sobrenome) ?: 'Titular']);
    }

    /** A primeira resposta não inclui pastas, notas, histórico de atos nem conteúdo de compromissos. */
    public function montar(AccountContext $ctx): array
    {
        $conta = $ctx->owner()->id;
        $agora = now(self::FUSO);
        $feed = $this->atos->resumo($conta);
        $agenda = $this->agenda->pagina($conta);
        $visiveis = $this->visiveis($conta);
        $pendente = (clone $visiveis)->join('oab_processos as op', 'op.processo_id', 'processos.id')
            ->join('oabs_monitoradas as o', 'o.id', 'op.oab_monitorada_id')
            ->where('o.user_id', $conta)->where('o.status', 'ativa')
            ->where('processos.monitorado', false)->whereNull('processos.monitoramento_pausado_motivo')
            ->orderByDesc('processos.ultima_vez_visto_em')->orderByDesc('processos.id')->orderBy('o.id')
            ->selectRaw("json_build_object('process', processos.id, 'name', concat('OAB ', o.uf, ' ', o.numero, o.complemento))")->limit(1);
        $favorito = (clone $visiveis)->join('processo_estudio_marcas as m', 'm.processo_id', 'processos.id')
            ->where('m.alvo', 'processo')->where('m.favorito', true)
            ->orderByDesc('processos.ultima_vez_visto_em')->orderByDesc('processos.id')
            ->selectRaw("json_build_object('process', processos.id)")->limit(1);
        $numeros = $visiveis->selectRaw('count(*) as total')->selectSub($pendente, 'pendente')
            ->selectSub($favorito, 'favorito')->toBase()->first();
        $destaque = json_decode($numeros->pendente ?? $numeros->favorito ?? 'null', true);
        $ids = [...$feed['items']->pluck('process'), ...array_column($agenda['tasks'], 'process'), $destaque['process'] ?? null];

        return [
            'today' => $agora->toDateString(), 'now' => $agora->format('H:i'),
            'total' => (int) $numeros->total, 'highlight' => $destaque, 'agenda' => $agenda, 'feed' => $feed,
            'cases' => $this->cabecalhos($conta, $ids), 'team' => $this->integrantes($ctx),
        ];
    }

    public function integrantes(AccountContext $ctx): Collection
    {
        return $this->equipe($ctx)->map(fn ($nome, $id) => ['id' => $id, 'name' => $nome])->values();
    }

    public static function normalizar(?string $valor): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower(\Illuminate\Support\Str::ascii($valor ?? '', 'pt')));
    }

    public function visiveis(int $conta): Builder
    {
        return Processo::where('processos.user_id', $conta)->whereNull('processos.excluido_em');
    }

    private function partes(int $conta): array
    {
        return [
            'cliente' => fn ($q) => $q->where('user_id', $conta)->select('id', 'documento', 'tipo_pessoa', 'nome', 'razao_social', 'nome_fantasia'),
            'participante' => fn ($q) => $q->where('user_id', $conta)->select('id', 'documento', 'razao_social'),
        ];
    }

    /** Apenas os nomes dos cartões desta página. */
    public function cabecalhos(int $conta, array $ids): Collection
    {
        $ids = array_unique(array_filter($ids));
        if (! $ids) {
            return collect();
        }

        return $this->comPartes($conta)->whereKey($ids)
            ->leftJoin('processo_estudio_marcas as marca', fn ($j) => $j
                ->on('marca.processo_id', 'processos.id')->where('marca.alvo', 'processo'))
            ->get(['processos.id', 'numero_cnj', 'numero_formatado', 'tribunal', 'polos', 'classe', 'assunto',
                'cliente_id', 'participante_id', 'pessoa_id', 'marca.responsavel_id', 'monitorado', 'monitoramento_pausado_motivo'])
            ->map(fn (Processo $p) => $this->cabecalho($p, $this->nomesDosPolos($p)));
    }

    private function cabecalho(Processo $p, array $polos): array
    {
        [$a, $b] = $polos;
        $cliente = $p->nomeDaParte();
        $cnj = $p->numero_formatado ?: Processo::formatarNumero($p->numero_cnj) ?: $p->numero_cnj;
        $segmento = $p->tribunal ?: Processo::tribunalDoNumero($p->numero_cnj);

        return [
            'key' => $p->id, 'cnj' => $cnj, 'a' => $a, 'b' => $b,
            'name' => implode(' × ', array_filter([$a, $b])) ?: ($cliente ?: ($p->classe ?: $cnj)),
            'client' => $cliente ?: 'Sem cliente vinculado',
            'court' => TribunalCnj::sigla($segmento ?: 'Tribunal não informado'),
            'type' => $p->classe ?: ($p->assunto ?: 'Classe não informada'),
            'state' => $p->monitorado ? 'on' : ($p->monitoramento_pausado_motivo ? 'paused' : 'saved'),
            'owner' => $p->responsavel_id ?? null,
        ];
    }

    /** Completa só os IDs da página, preservando a ordem obtida pelo filtro. */
    public function pagina(int $conta, array $ids, bool $comUltimos = true, array $pendentes = []): array
    {
        $ids = array_values(array_unique($ids));
        if (! $ids) {
            return ['cases' => [], 'courtLogos' => [], 'sources' => [], 'latest' => []];
        }

        $ultimos = $comUltimos ? $this->atos->ultimos($conta, $ids) : collect();
        $processos = $this->consulta($conta)->whereKey($ids)->get()->keyBy('id');
        $origens = $this->origens($conta, $processos);
        $carteira = collect($ids)->filter(fn ($id) => $processos->has($id))->values()
            ->map(function ($id) use ($processos, $origens, $ultimos, $pendentes) {
                $linha = $this->formatar($processos->get($id), $origens);
                unset($linha['doc']);

                return $linha + ['unread' => $ultimos[$id]['unread'] ?? (int) ($pendentes[$id] ?? 0)];
            });

        return [
            'cases' => $carteira, 'latest' => $ultimos->values(),
            'courtLogos' => $this->logos($carteira->pluck('court')),
            'sources' => collect($origens['fontes'])->map(fn ($f) => $this->fonteVisivel($f))->values(),
        ];
    }

    /** O documento completo só participa da comparação exata feita no servidor. */
    public function fonteVisivel(array $fonte): array
    {
        unset($fonte['doc']);

        return $fonte;
    }

    private function logos(Collection $tribunais): array
    {
        $logos = LogoTribunal::mapaDe($tribunais->uniqueStrict());
        foreach ($logos as $sigla => $marca) {
            $logos[$sigla]['logo'] = '/'.LogoMiniatura::caminho(ltrim($marca['logo'], '/'));
        }

        return $logos;
    }

    public function comPartes(int $conta): Builder
    {
        // A ficha é só das linhas de processo: `partes()` também serve às vigilâncias.
        return $this->visiveis($conta)->with($this->partes($conta) + [
            'pessoa' => fn ($q) => $q->where('user_id', $conta)->select('id', 'user_id', 'documento', 'nome'),
        ]);
    }

    public function consulta(int $conta): Builder
    {
        return $this->comPartes($conta)
            ->leftJoin('processo_estudio_marcas as marca', fn ($j) => $j
                ->on('marca.processo_id', 'processos.id')->where('marca.alvo', 'processo'))
            ->with(['pastas' => fn ($q) => $q->where('user_id', $conta)->orderBy('nome')->select('processo_pastas.id')])
            ->select(['processos.id', 'cliente_id', 'participante_id', 'pessoa_id', 'numero_cnj', 'numero_formatado', 'tribunal', 'grau', 'classe',
                'assunto', 'foro', 'vara', 'valor_acao', 'polos', 'monitorado', 'monitoramento_pausado_motivo', 'possivel_lacuna',
                'marca.favorito', 'marca.responsavel_id'])
            ->selectRaw("extras->>'correspondencia' as correspondencia");
    }

    public function identificar(Processo $p): array
    {
        $polos = $this->nomesDosPolos($p);
        $linha = $this->cabecalho($p, $polos);
        $classe = TextoProcessual::classe($p->classe);
        $assunto = TextoProcessual::assunto($p->assunto);
        $unidade = [TextoProcessual::vara($p->vara, $p->foro), TextoProcessual::comarca($p->foro)];

        return $linha + [
            'hub' => TextoOficial::nomeProprio($p->nomeDaParte()) ?? $polos[2]['ativo'][0] ?? $polos[2]['passivo'][0] ?? $linha['cnj'],
            'parties' => $polos[2], 'degree' => $p->grau,
            'subject' => $classe && $assunto !== $classe ? $assunto : null,
            'shortType' => $classe ?: $assunto,
            'shortUnit' => implode(' · ', array_unique(array_filter($unidade))),
            'unit' => implode(' · ', array_filter([$p->vara, $p->foro])) ?: 'Unidade não informada',
        ];
    }

    public function formatar(Processo $p, array $origens): array
    {
        $doc = $p->pessoa?->documento;
        [$fontes, $vinculos] = $this->fontesDoProcesso($p, $origens, strlen($doc ?? ''));

        return $this->identificar($p) + [
            'doc' => $doc, 'side' => $this->lado($p),
            'value' => $p->valor_acao === null ? null : (float) $p->valor_acao,
            'star' => (bool) $p->favorito, 'gap' => (bool) $p->possivel_lacuna,
            'folders' => $p->relationLoaded('pastas') ? $p->pastas->modelKeys() : [], 'origins' => $fontes, 'linked' => $vinculos,
        ];
    }

    /** @return 'autora'|'cobrada'|null o lado da pessoa vinculada, só quando os polos gravados o dizem */
    private function lado(Processo $p): ?string
    {
        $partes = array_map(fn (array $parte) => $parte['papel'].': '.str_replace([';', ':'], ' ', $parte['nome']), $this->polos->legiveis($p));

        return LaudoPessoa::papel(['classe' => $p->classe, 'partes' => implode('; ', $partes)], $p->nomeDaParte(), (int) $p->grau === 2);
    }

    public function fontesDoProcesso(Processo|\stdClass $p, array $origens, int $tamanhoDocumento): array
    {
        $fontes = $origens['porProcesso'][$p->id] ?? [];
        $segmento = $p->tribunal ?: Processo::tribunalDoNumero($p->numero_cnj);
        $vinculos = [];
        // As referências escalares já limitam as duas partes ao titular nos JOINs.
        $partes = $p instanceof Processo
            ? ['cliente' => $p->cliente?->id, 'participante' => $p->participante?->id]
            : ['cliente' => $p->cliente_id, 'participante' => $p->participante_id];
        foreach ($partes as $tipo => $id) {
            if ($id && $segmento && $p->grau) {
                $vinculos = [...$vinculos, ...($origens['porParte'][$tipo.':'.$id.':'.$segmento.':'.$p->grau] ?? [])];
            }
        }
        $vinculos = array_values(array_diff($vinculos, $fontes));
        $fontes = [...$fontes, ...$vinculos];
        // O cadastro da parte por si só não prova que uma vigilância descobriu o feito.
        if ($p->correspondencia === 'nome') {
            $fontes[] = 'Nome';
        }
        if (! $fontes) {
            $fontes[] = $tamanhoDocumento ? ($tamanhoDocumento === 11 ? 'CPF' : 'CNPJ') : 'CNJ';
        }

        return [array_values(array_unique($fontes)), $vinculos];
    }

    /** @return array{?string, ?string, array{ativo: list<string>, passivo: list<string>}} */
    private function nomesDosPolos(Processo $processo): array
    {
        $principais = [];
        $polos = ['ativo' => [], 'passivo' => []];
        foreach ($this->polos->legiveis($processo) as $parte) {
            // Papéis desconhecidos e linhas que só identificam procuradores não formam quadros.
            $lado = $parte['polo'];
            if ($lado === null) {
                continue;
            }
            $nome = $this->polos->semAdvogados($parte['nome']);
            if ($nome === null) {
                continue;
            }
            // As demais telas mantêm a grafia do tribunal para os dois nomes principais.
            $principais[$lado] ??= $nome;
            [$parteSemPapel] = PolosDoCabecalho::papelNoNome($nome);
            $legivel = TextoOficial::nomeProprio($parteSemPapel);
            $polos[$lado][$legivel] = $legivel;
        }

        return [$principais['ativo'] ?? null, $principais['passivo'] ?? null, array_map('array_values', $polos)];
    }

    public function oabs(int $conta): Builder
    {
        return OabMonitorada::where('user_id', $conta)
            ->select(['id', 'uf', 'numero', 'complemento', 'estados', 'titular_nome', 'status']);
    }

    public function dadosOab(OabMonitorada $oab): array
    {
        $estados = array_values($oab->estados ?: [$oab->uf]);

        return [
            'key' => $oab->id, 'type' => 'OAB', 'name' => $oab->uf.' '.$oab->numero.$oab->complemento,
            'states' => $estados, 'coverage' => 'DJEN · '.implode(', ', $estados),
            'owner' => $oab->titular_nome, 'on' => $oab->status === 'ativa',
        ];
    }

    public function vigilancias(int $conta): Builder
    {
        return VigilanciaParte::where('user_id', $conta)->with($this->partes($conta))
            ->select(['id', 'cliente_id', 'participante_id', 'tribunal', 'grau', 'status']);
    }

    /**
     * IDs persistidos mantêm a origem em qualquer página. OAB usa o próprio ID
     * positivo, vigilância usa o oposto do ID para não colidir com OAB.
     * Sem recorte, o índice serve aos filtros e à contagem das fontes.
     */
    public function origens(int $conta, ?Collection $processos = null): array
    {
        $fontes = $porProcesso = [];
        $ids = $processos?->pluck('id');
        $vinculos = DB::table('oab_processos as op')
            ->join('oabs_monitoradas as o', 'o.id', 'op.oab_monitorada_id')
            ->where('o.user_id', $conta)->when($ids !== null, fn ($q) => $q->whereIn('op.processo_id', $ids))
            ->orderBy('o.id')->get(['op.processo_id', 'op.oab_monitorada_id']);
        $oabs = $this->oabs($conta)
            ->when($ids !== null, fn ($q) => $q->whereKey($vinculos->pluck('oab_monitorada_id')->unique()->all()))
            ->orderBy('id')->get();
        foreach ($oabs as $oab) {
            $fontes[$oab->id] = $this->dadosOab($oab);
        }
        foreach ($vinculos as $item) {
            if (isset($fontes[$item->oab_monitorada_id])) {
                $porProcesso[$item->processo_id][] = $item->oab_monitorada_id;
            }
        }

        $partes = $this->origensDePartes($conta, $processos);
        foreach ($partes['porProcesso'] as $id => $chaves) {
            $porProcesso[$id] = [...($porProcesso[$id] ?? []), ...$chaves];
        }

        return ['fontes' => $fontes + $partes['fontes'], 'porProcesso' => $porProcesso, 'porParte' => $partes['porParte']];
    }

    /** No painel de fontes, só as vigilâncias da página precisam de descobertas. */
    public function origensDePartes(int $conta, ?Collection $processos = null, ?Collection $pagina = null): array
    {
        $fontes = $porProcesso = $porParte = [];
        $ids = $processos?->pluck('id');
        // A estrutura de descobertas por documento é opcional nas instalações antigas.
        $descobertas = collect();
        if (Schema::hasTable('vigilancia_descobertas') && Schema::hasTable('vigilancia_execucoes') && Schema::hasTable('processo_documentos')) {
            $descobertas = DB::table('vigilancia_descobertas as d')
                ->join('vigilancia_execucoes as e', 'e.id', 'd.execucao_id')
                ->join('processo_documentos as p', 'p.id', 'd.processo_documento_id')
                ->where('e.user_id', $conta)->where('p.user_id', $conta)
                ->when($ids !== null, fn ($q) => $q->whereIn('p.processo_id', $ids))
                ->when($pagina !== null, fn ($q) => $q->whereIn('e.vigilancia_id', $pagina->pluck('id')))
                ->orderBy('e.vigilancia_id')->distinct()->get(['p.processo_id', 'e.vigilancia_id']);
        }

        $vigilancias = $pagina ?? $this->vigilancias($conta)->orderBy('id')
            ->when($processos !== null, fn ($q) => $q->where(fn ($w) => $w
                ->whereIn('id', $descobertas->pluck('vigilancia_id'))
                ->orWhereIn('cliente_id', $processos->pluck('cliente_id')->filter())
                ->orWhereIn('participante_id', $processos->pluck('participante_id')->filter())))
            ->get();
        foreach ($vigilancias as $v) {
            $doc = $v->documento();
            $nome = $v->nomeDaParte();
            if (! $nome || $nome === '-' || ($doc && self::normalizar($nome) === self::normalizar($doc))) {
                $nome = 'Nome não informado';
            }
            if ($v->status !== VigilanciaParte::STATUS_CANCELADA) {
                $porParte[$v->chaveParte().':'.$v->tribunal.':'.$v->grau][] = -$v->id;
            }
            $fontes[-$v->id] = [
                'key' => -$v->id, 'type' => $doc ? (strlen($doc) === 11 ? 'CPF' : 'CNPJ') : 'Nome',
                'name' => $nome, 'doc' => $doc,
                'docSuffix' => match (strlen($doc ?? '')) {
                    11 => substr(Documento::formatar($doc), -6),
                    14 => substr(Documento::formatar($doc), -7),
                    default => null,
                },
                'coverage' => TribunalCnj::sigla($v->tribunal).' · '.$v->grau.'º grau', 'owner' => null,
                'on' => $v->status === VigilanciaParte::STATUS_ATIVA,
                'ended' => $v->status === VigilanciaParte::STATUS_CANCELADA,
            ];
        }
        foreach ($descobertas as $d) {
            if (isset($fontes[-$d->vigilancia_id])) {
                $porProcesso[$d->processo_id][] = -$d->vigilancia_id;
            }
        }

        return compact('fontes', 'porProcesso', 'porParte');
    }
}

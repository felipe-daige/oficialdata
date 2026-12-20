<?php

namespace App\Services\Monitoramento\Estudio;

use App\Models\AccountMember;
use App\Models\OabMonitorada;
use App\Models\Processo;
use App\Models\ProcessoPasta;
use App\Models\VigilanciaParte;
use App\Services\Monitoramento\AgendaPrazos;
use App\Services\Monitoramento\PolosProcesso;
use App\Support\AccountContext;
use App\Support\Documento;
use App\Support\LogoMiniatura;
use App\Support\LogoTribunal;
use App\Support\Monitoramento\PolosDoCabecalho;
use App\Support\Monitoramento\TextoProcessual;
use App\Support\Monitoramento\TribunalCnj;
use App\Support\TextoOficial;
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
        private AgendaPrazos $agenda,
    ) {}

    public static function permitido(): bool
    {
        if (! app()->bound(AccountContext::class)) {
            return false;
        }
        $ctx = app(AccountContext::class);

        return $ctx->isOwner() && $ctx->actor()->is_admin && $ctx->actor()->id === auth()->id() && $ctx->permits('processos');
    }

    public function equipe(AccountContext $ctx): Collection
    {
        $dono = $ctx->owner();

        return $ctx->account()->members()->with('user:id,name,sobrenome')->get()
            ->filter(fn (AccountMember $m) => $m->user && $m->permits('processos') && $m->user_id !== $dono->id)
            ->pluck('user')->prepend($dono)
            ->mapWithKeys(fn ($u) => [$u->id => trim($u->name.' '.$u->sobrenome) ?: 'Titular']);
    }

    public function montar(AccountContext $ctx): array
    {
        $conta = $ctx->owner()->id;
        $agora = now(self::FUSO);
        $partes = [
            'cliente' => fn ($q) => $q->where('user_id', $conta)->select('id', 'documento', 'tipo_pessoa', 'nome', 'razao_social', 'nome_fantasia'),
            'participante' => fn ($q) => $q->where('user_id', $conta)->select('id', 'documento', 'razao_social'),
        ];
        $processos = Processo::where('user_id', $conta)->whereNull('excluido_em')
            ->with($partes + ['pastas' => fn ($q) => $q->where('user_id', $conta)->orderBy('nome')->select('processo_pastas.id')])
            ->select(['id', 'cliente_id', 'participante_id', 'numero_cnj', 'numero_formatado', 'tribunal', 'grau', 'classe',
                'assunto', 'foro', 'vara', 'valor_acao', 'polos', 'monitorado', 'monitoramento_pausado_motivo', 'possivel_lacuna'])
            ->selectRaw("extras->>'correspondencia' as correspondencia")
            ->orderByDesc('ultima_vez_visto_em')->orderByDesc('id')->get();

        [$fontes, $origens, $porParte] = $this->origens($conta, $partes);
        $ids = Processo::where('user_id', $conta)->whereNull('excluido_em')->select('id');
        $marcas = DB::table('processo_estudio_marcas')->whereIn('processo_id', $ids)->where('alvo', 'processo')->get()->keyBy('processo_id');
        $ultimos = $this->atos->ultimos($conta);
        $carteira = $processos->map(function (Processo $p) use ($marcas, $origens, $porParte, $ultimos) {
            [$a, $b, $nomes] = $this->nomesDosPolos($p);
            $cliente = $p->nomeDaParte();
            $cnj = $p->numero_formatado ?: Processo::formatarNumero($p->numero_cnj) ?: $p->numero_cnj;
            $doc = ($p->participante ?? $p->cliente)?->documento;
            $fontes = $origens[$p->id] ?? [];
            $segmento = $p->tribunal ?: Processo::tribunalDoNumero($p->numero_cnj);
            $vinculos = [];
            foreach (['cliente' => $p->cliente?->id, 'participante' => $p->participante?->id] as $tipo => $id) {
                if ($id && $segmento && $p->grau) {
                    $vinculos = [...$vinculos, ...($porParte[$tipo.':'.$id.':'.$segmento.':'.$p->grau] ?? [])];
                }
            }
            $vinculos = array_values(array_diff($vinculos, $fontes));
            $fontes = [...$fontes, ...$vinculos];
            // O cadastro da parte por si só não prova que uma vigilância descobriu o feito.
            if ($p->correspondencia === 'nome') {
                $fontes[] = 'Nome';
            }
            if (! $fontes) {
                $fontes[] = $doc ? (strlen($doc) === 11 ? 'CPF' : 'CNPJ') : 'CNJ';
            }

            $classe = TextoProcessual::classe($p->classe);
            $assunto = TextoProcessual::assunto($p->assunto);
            $unidade = [TextoProcessual::vara($p->vara, $p->foro), TextoProcessual::comarca($p->foro)];

            return [
                'key' => $p->id, 'cnj' => $cnj, 'a' => $a, 'b' => $b,
                'name' => implode(' × ', array_filter([$a, $b])) ?: ($cliente ?: ($p->classe ?: $cnj)),
                'client' => $cliente ?: 'Sem cliente vinculado', 'doc' => $doc,
                'hub' => TextoOficial::nomeProprio($cliente) ?? $nomes['ativo'][0] ?? $nomes['passivo'][0] ?? $cnj,
                'parties' => $nomes,
                'degree' => $p->grau,
                'subject' => $classe && $assunto !== $classe ? $assunto : null,
                'shortType' => $classe ?: $assunto,
                'shortUnit' => implode(' · ', array_unique(array_filter($unidade))),
                'court' => TribunalCnj::sigla($segmento ?: 'Tribunal não informado'),
                'type' => $p->classe ?: ($p->assunto ?: 'Classe não informada'),
                'unit' => implode(' · ', array_filter([$p->vara, $p->foro])) ?: 'Unidade não informada',
                'value' => $p->valor_acao === null ? null : (float) $p->valor_acao,
                'star' => $marcas[$p->id]->favorito ?? false, 'owner' => $marcas[$p->id]->responsavel_id ?? null,
                'state' => $p->monitorado ? 'on' : ($p->monitoramento_pausado_motivo ? 'paused' : 'saved'),
                'gap' => (bool) $p->possivel_lacuna, 'folders' => $p->pastas->modelKeys(),
                'origins' => array_values(array_unique($fontes)), 'linked' => $vinculos, 'unread' => $ultimos[$p->id]['unread'] ?? 0,
            ];
        });
        $logos = LogoTribunal::mapaDe($carteira->pluck('court')->uniqueStrict());
        foreach ($logos as $sigla => $marca) {
            $logos[$sigla]['logo'] = '/'.LogoMiniatura::caminho(ltrim($marca['logo'], '/'));
        }

        $anotacoes = DB::table('processo_estudio_anotacoes')->whereIn('processo_id', $ids)->orderBy('id')->get()->map(fn ($n) => [
            'id' => $n->id, 'process' => $n->processo_id, 'ref' => $n->ato, 'text' => $n->texto,
            'pinned' => $n->fixada, 'date' => \Carbon\Carbon::parse($n->updated_at)->tz(self::FUSO)->toDateString(),
        ]);
        $manuais = DB::table('processo_estudio_compromissos')->whereIn('processo_id', $ids)->orderBy('id')->get()->map(fn ($t) => [
            'id' => $t->id, 'process' => $t->processo_id, 'ref' => $t->ato, 'title' => $t->titulo,
            'kind' => array_search($t->tipo, self::TIPOS, true), 'date' => $t->data, 'time' => substr($t->hora, 0, 5),
            'owner' => $t->responsavel_id, 'details' => $t->observacoes, 'done' => $t->concluido,
        ]);
        $visiveis = array_fill_keys($processos->modelKeys(), true);
        $automaticos = $this->agenda->montar($conta)->filter(fn ($t) => isset($visiveis[$t['processo_id']]))->values()->map(fn ($t, $i) => [
            'id' => -1 - $i, 'process' => $t['processo_id'], 'auto' => true, 'title' => $t['acao'],
            'kind' => $t['tipo'] === AgendaPrazos::TIPO_PRAZO ? 0 : 1, 'date' => $t['data']->toDateString(),
            'time' => '', 'details' => $t['detalhe'], 'done' => false,
        ]);

        $caixa = $this->atos->pagina($conta);
        // A Visão geral mostra até cinco pendências, mesmo quando as mais recentes já foram lidas.
        $faltam = min(5, $ultimos->sum('unread')) > $caixa['items']->where('read', false)->count();

        return [
            'today' => $agora->toDateString(), 'now' => $agora->format('H:i'),
            'team' => $this->equipe($ctx)->map(fn ($nome, $id) => ['id' => $id, 'name' => $nome])->values(),
            'cases' => $carteira, 'sources' => $fontes, 'courtLogos' => $logos,
            'folders' => ProcessoPasta::where('user_id', $conta)->orderBy('nome')->get(['id', 'nome as name', 'cor as color']),
            'notes' => $anotacoes, 'tasks' => $manuais->concat($automaticos),
            'latest' => $ultimos->values(), 'feed' => $caixa,
            'unread' => $faltam ? $this->atos->pagina($conta, filtro: 'pendentes')['items']->take(5) : [],
        ];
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

    /** Referências explícitas da carteira de cada OAB e do ledger de descobertas por parte. */
    private function origens(int $conta, array $partes): array
    {
        $fontes = $porOab = $porVigilancia = $origens = $porParte = [];
        foreach (OabMonitorada::where('user_id', $conta)->orderBy('id')->get(['id', 'uf', 'numero', 'complemento', 'estados', 'titular_nome', 'status']) as $oab) {
            $porOab[$oab->id] = count($fontes);
            $estados = array_values($oab->estados ?: [$oab->uf]);
            $fontes[] = [
                'type' => 'OAB', 'name' => $oab->uf.' '.$oab->numero.$oab->complemento,
                'states' => $estados, 'coverage' => 'DJEN · '.implode(', ', $estados),
                'owner' => $oab->titular_nome, 'on' => $oab->status === 'ativa',
            ];
        }
        foreach (DB::table('oab_processos')->whereIn('oab_monitorada_id', array_keys($porOab))->get(['oab_monitorada_id', 'processo_id']) as $item) {
            $origens[$item->processo_id][] = $porOab[$item->oab_monitorada_id];
        }

        foreach (VigilanciaParte::where('user_id', $conta)->with($partes)->orderBy('id')->get(['id', 'cliente_id', 'participante_id', 'tribunal', 'grau', 'status']) as $v) {
            $doc = $v->documento();
            $porVigilancia[$v->id] = count($fontes);
            if ($v->status !== VigilanciaParte::STATUS_CANCELADA) {
                $porParte[$v->chaveParte().':'.$v->tribunal.':'.$v->grau][] = count($fontes);
            }
            $fontes[] = [
                'type' => $doc ? (strlen($doc) === 11 ? 'CPF' : 'CNPJ') : 'Nome',
                'name' => $v->nomeDaParte(), 'doc' => $doc,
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
        // A estrutura da descoberta por documento é opcional nas instalações anteriores.
        if (! $porVigilancia || ! Schema::hasTable('vigilancia_descobertas')
            || ! Schema::hasTable('vigilancia_execucoes') || ! Schema::hasTable('processo_documentos')) {
            return [$fontes, $origens, $porParte];
        }

        $descobertas = DB::table('vigilancia_descobertas as d')
            ->join('vigilancia_execucoes as e', 'e.id', 'd.execucao_id')
            ->join('processo_documentos as p', 'p.id', 'd.processo_documento_id')
            ->where('e.user_id', $conta)->where('p.user_id', $conta)
            ->distinct()->get(['p.processo_id', 'e.vigilancia_id']);
        foreach ($descobertas as $d) {
            if (isset($porVigilancia[$d->vigilancia_id])) {
                $origens[$d->processo_id][] = $porVigilancia[$d->vigilancia_id];
            }
        }

        return [$fontes, $origens, $porParte];
    }
}

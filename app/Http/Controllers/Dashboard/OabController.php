<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Jobs\BackfillOabDjenJob;
use App\Jobs\BuscarCarteiraOabJob;
use App\Models\DjenComunicacao;
use App\Models\OabMonitorada;
use App\Services\Djen\CarteiraTribunalOab;
use App\Services\Djen\ProgressoOab;
use App\Services\Djen\VarreduraOab;
use App\Support\MonitoramentoOab;
use App\Support\Oab;
use App\Support\TitularesOab;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Monitoramento por OAB — docs/produtos/monitoramento-processos/djen-monitoramento-por-oab.md §F3. */
class OabController extends Controller
{
    use RespondeAjax;

    public function __construct(private CarteiraTribunalOab $carteira, private ProgressoOab $progresso, private \App\Services\Monitoramento\MonitorarProcessoService $monitorar) {}

    public function index(Request $request)
    {
        if (! MonitoramentoOab::liberado()) {
            return $this->vitrineEmBreve($request);
        }

        $oabs = OabMonitorada::where('user_id', Auth::id())->withCount(['processos', 'comunicacoes'])->orderBy('id')->get();

        // Várias OABs (2026-09-30): filtro por TITULAR (`t`), não por inscrição — suplementares do
        // mesmo advogado andam juntas. Titular desconhecido na URL cai em "todas".
        $titulares = TitularesOab::agrupar($oabs);
        $titular = collect($titulares)->firstWhere('chave', (string) $request->query('t'));
        $filtradas = $titular['oabs'] ?? $oabs;
        $ids = $filtradas->pluck('id');

        // A mesma publicação chega uma vez POR OAB citada (unique `oab_monitorada_id, djen_id`): a tela
        // mostra uma linha por `djen_id` e diz no selo quais OABs da conta ela cita.
        $intimacoes = $this->paginar($request, 'pi', self::POR_PAGINA_INTIMACOES,
            DjenComunicacao::whereIn('id', fn ($q) => $q->selectRaw('min(id)')->from('djen_comunicacoes')
                ->whereIn('oab_monitorada_id', $ids)->groupBy('djen_id'))
                ->with('processo')->orderByDesc('data_disponibilizacao')->orderByDesc('id'));
        // Com o scope de arquivado, igual ao `withCount` do cabeçalho: processo excluído pelo usuário
        // (ou cujo cadastro foi excluído) não volta pela carteira da OAB.
        $carteira = $this->paginar($request, 'pc', self::POR_PAGINA_CARTEIRA,
            \App\Models\Processo::where('user_id', Auth::id())
                ->whereIn('id', fn ($q) => $q->select('processo_id')->from('oab_processos')->whereIn('oab_monitorada_id', $ids))
                ->orderByDesc('ultima_vez_visto_em')->orderByDesc('id'));

        // Selo "OAB …" só faz sentido com mais de uma inscrição na conta.
        $rotulos = $oabs->count() > 1 ? $oabs->mapWithKeys(fn ($o) => [$o->id => TitularesOab::rotuloOab($o)]) : collect();
        $selos = fn ($linhas, string $chave) => $rotulos->isEmpty() ? [] : $linhas
            ->groupBy($chave)->map(fn ($g) => $g->pluck('oab_monitorada_id')->unique()->sort()->map(fn ($id) => $rotulos[$id])->values()->all())->all();

        $coberturaPorOab = $oabs->mapWithKeys(fn ($o) => [$o->id => $this->carteira->cobertura(array_values(VarreduraOab::UFS_TJ), $o)])->all();
        $coberturaSelecionada = [];
        foreach ($filtradas as $o) {
            foreach ($o->estados ?? [$o->uf] as $uf) {
                $nivel = $coberturaPorOab[$o->id][$uf] ?? 'intimacoes';
                $peso = ['intimacoes' => 0, 'parcial' => 1, 'completa' => 2];
                if (! isset($coberturaSelecionada[$uf]) || $peso[$nivel] > $peso[$coberturaSelecionada[$uf]]) {
                    $coberturaSelecionada[$uf] = $nivel;
                }
            }
        }

        $data = [
            'oabs' => $oabs,
            'titulares' => $titulares,
            'publicacoesPorTitular' => $this->publicacoesPorTitular($titulares, $oabs->pluck('id')->all()),
            'titularAtual' => $titular['chave'] ?? null,
            // Paginadas no servidor (2026-09-30): as listas tinham teto fixo (100/500) e rolavam sem
            // fim; o teto escondia o resto calado. `pi`/`pc` são independentes, cada lista anda sozinha.
            'intimacoes' => $intimacoes,
            'carteira' => $carteira,
            'oabsPorPublicacao' => $selos(DjenComunicacao::whereIn('oab_monitorada_id', $ids)
                ->whereIn('djen_id', $intimacoes->pluck('djen_id'))->get(['djen_id', 'oab_monitorada_id']), 'djen_id'),
            'oabsPorProcesso' => $selos(\Illuminate\Support\Facades\DB::table('oab_processos')->whereIn('oab_monitorada_id', $ids)
                ->whereIn('processo_id', $carteira->pluck('id'))->get(['processo_id', 'oab_monitorada_id']), 'processo_id'),
            'cobertura' => $coberturaSelecionada,
            'coberturaPorOab' => $coberturaPorOab,
            // O modal de estados mostra os 27 TJs: a cobertura de TODOS, não só dos marcados.
            'coberturaTodas' => $this->carteira->cobertura(array_values(VarreduraOab::UFS_TJ)),
            'regioes' => self::REGIOES,
            // Gratuito: OAB só de alertas, sem carteira nem escolha de tribunais (2026-10-08).
            'somenteAlertas' => app(\App\Services\Entitlements\EntitlementService::class)->oabSomenteAlertas(Auth::user()),
            'processosPorUf' => $this->processosPorUf($ids->all()),
            // Quantos processos de cada OAB estão em acompanhamento COMPLETO: o modal de remover diz
            // para oferecer a opção de também encerrar o acompanhamento dos processos.
            'acompanhados' => \Illuminate\Support\Facades\DB::table('oab_processos')
                ->join('processos', 'processos.id', '=', 'oab_processos.processo_id')
                ->whereIn('oab_processos.oab_monitorada_id', $ids)->where('processos.monitorado', true)
                ->groupBy('oab_processos.oab_monitorada_id')
                ->selectRaw('oab_processos.oab_monitorada_id as oab, count(*) as n')->pluck('n', 'oab')->all(),
            // Cartão de espera por OAB que ainda trabalha (histórico ou carteira) — `x-progresso-card`.
            'progressos' => $oabs->mapWithKeys(fn ($o) => [$o->id => $this->progresso->estado($o)])->all(),
        ];

        $view = 'autenticado.processos.oab';

        return $this->isAjaxRequest($request)
            ? response(view($view, $data)->render())->header('Content-Type', 'text/html')
            : view('autenticado.layouts.app', array_merge(['initialView' => $view], $data));
    }

    private const POR_PAGINA_INTIMACOES = 15;

    private const POR_PAGINA_CARTEIRA = 20;

    /**
     * Página pedida além do fim cai na ÚLTIMA — link velho (a carteira encolheu depois de remover
     * uma OAB) não pode abrir uma lista vazia que parece "nada encontrado".
     */
    private function paginar(Request $request, string $param, int $porPagina, $query): \Illuminate\Pagination\LengthAwarePaginator
    {
        $total = (clone $query)->toBase()->getCountForPagination();
        $ultima = max(1, (int) ceil($total / $porPagina));
        $pagina = min(max(1, (int) $request->query($param, 1)), $ultima);

        return new \Illuminate\Pagination\LengthAwarePaginator(
            $query->forPage($pagina, $porPagina)->get(), $total, $porPagina, $pagina, ['pageName' => $param],
        );
    }

    /**
     * Publicações SEM REPETIR de cada titular e de todas (chave `''`), para o filtro dizer
     * "ANA SOUZA (2)". Somar as OABs contaria duas vezes a publicação que cita duas inscrições do
     * mesmo titular, por isso o `count(distinct djen_id)` agrupa pelo titular.
     *
     * @return array<string, int>
     */
    private function publicacoesPorTitular(array $titulares, array $oabIds): array
    {
        if (count($titulares) < 2) {
            return [];
        }

        $casos = '';
        $bindings = [];
        foreach ($titulares as $g) {
            foreach ($g['oabs'] as $o) {
                $casos .= ' when ? then ?';
                array_push($bindings, $o->id, $g['chave']);
            }
        }

        $contagem = \Illuminate\Support\Facades\DB::table('djen_comunicacoes')->whereIn('oab_monitorada_id', $oabIds)
            ->selectRaw("case oab_monitorada_id{$casos} end as titular, count(distinct djen_id) as n", $bindings)
            ->groupByRaw('1')->pluck('n', 'titular')->map(fn ($n) => (int) $n)->all();
        $contagem[''] = (int) DjenComunicacao::whereIn('oab_monitorada_id', $oabIds)->distinct()->count('djen_id');

        return $contagem;
    }

    /**
     * Quantos processos de cada OAB estão em cada estado — é o que faz o card do modal dizer
     * "12 processos" e justifica a sugestão. Uma query para a tela inteira.
     *
     * @return array<int, array<string, int>>
     */
    private function processosPorUf(array $oabIds): array
    {
        $saida = [];
        \Illuminate\Support\Facades\DB::table('oab_processos')
            ->join('processos', 'processos.id', '=', 'oab_processos.processo_id')
            ->whereIn('oab_processos.oab_monitorada_id', $oabIds)
            // Join cru não passa pelo scope global de `Processo`: processo arquivado/excluído sai.
            ->whereNull('processos.arquivado_em')
            ->selectRaw('oab_processos.oab_monitorada_id as oab, processos.tribunal, count(*) as n')
            ->groupBy('oab_processos.oab_monitorada_id', 'processos.tribunal')
            ->get()
            ->each(function ($l) use (&$saida) {
                if ($uf = VarreduraOab::UFS_TJ[$l->tribunal] ?? null) {
                    $saida[$l->oab][$uf] = ($saida[$l->oab][$uf] ?? 0) + (int) $l->n;
                }
            });

        return $saida;
    }

    /** Os 27 TJs agrupados por região, na ordem em que o modal os desenha. */
    private const REGIOES = [
        'Sudeste' => ['SP' => 'São Paulo', 'RJ' => 'Rio de Janeiro', 'MG' => 'Minas Gerais', 'ES' => 'Espírito Santo'],
        'Sul' => ['PR' => 'Paraná', 'SC' => 'Santa Catarina', 'RS' => 'Rio Grande do Sul'],
        'Centro-Oeste' => ['DF' => 'Distrito Federal', 'GO' => 'Goiás', 'MS' => 'Mato Grosso do Sul', 'MT' => 'Mato Grosso'],
        'Nordeste' => ['BA' => 'Bahia', 'PE' => 'Pernambuco', 'CE' => 'Ceará', 'MA' => 'Maranhão', 'PB' => 'Paraíba',
            'RN' => 'Rio Grande do Norte', 'AL' => 'Alagoas', 'PI' => 'Piauí', 'SE' => 'Sergipe'],
        'Norte' => ['PA' => 'Pará', 'AM' => 'Amazonas', 'RO' => 'Rondônia', 'TO' => 'Tocantins', 'AC' => 'Acre',
            'AP' => 'Amapá', 'RR' => 'Roraima'],
    ];

    public function store(Request $request)
    {
        abort_unless(MonitoramentoOab::liberado(), 403, 'O monitoramento por OAB ainda não está disponível para a sua conta.');

        $oab = Oab::completa((string) $request->input('oab'));
        if ($oab === null) {
            return response()->json(['ok' => false, 'erro' => 'OAB inválida: informe UF, número e, se houver, complemento N/A/B/S.'], 422);
        }

        // Teto por CONTA (capability `oabs_monitoradas`). `Auth::id()` já é o DONO nesta rota —
        // `ResolveAccountContext` troca o ator pelo owner antes do controller em toda `/app/*` que
        // não é rota pessoal, e `/app/oab` não está na lista — então contar por `Auth::id()` é
        // contar pela mesma coluna que `firstOrCreate` grava logo abaixo.
        $teto = app(\App\Services\Entitlements\EntitlementService::class)->oabsMonitoradasInclusas(Auth::user());
        $jaExiste = OabMonitorada::where('user_id', Auth::id())->where('numero', $oab->numero)->where('uf', $oab->uf)->where('complemento', $oab->complemento)->exists();

        if ($teto !== null && ! $jaExiste
            && OabMonitorada::where('user_id', Auth::id())->where('status', 'ativa')->count() >= $teto) {
            // Plano pago no teto: oferece a OAB extra (add-on mensal, 2026-10-08). Gratuito não compra.
            $addons = app(\App\Services\Subscription\AddonService::class);
            $hoje = $addons->precoOabExtraHoje(Auth::user());

            return response()->json([
                'ok' => false,
                'upgrade' => true,
                'extra' => [
                    'disponivel' => $hoje !== null && $teto > 0,
                    'preco' => $addons->precoOabExtraReais(),
                    'hoje' => $hoje,
                ],
                // Teto 0 = o plano não inclui OAB (F8): "até 0 OAB" não é frase de gente.
                'erro' => $teto === 0
                    ? 'Seu plano não inclui monitoramento por OAB. Para usar, assine um plano.'
                    : "Seu plano acompanha até {$teto} OAB".($teto > 1 ? 's' : '').'. Para incluir outra, troque de plano.',
            ], 422);
        }

        $registro = OabMonitorada::firstOrCreate(
            ['user_id' => Auth::id(), 'numero' => $oab->numero, 'uf' => $oab->uf, 'complemento' => $oab->complemento],
            ['estados' => [$oab->uf], 'status' => 'ativa'],
        );

        if ($registro->wasRecentlyCreated) {
            BackfillOabDjenJob::dispatch($registro->id);
            // Gratuito: só os alertas do DJEN. A carteira nos tribunais é dos planos pagos.
            if (! app(\App\Services\Entitlements\EntitlementService::class)->oabSomenteAlertas(Auth::user())) {
                $this->progresso->carteiraPendente($registro);
                BuscarCarteiraOabJob::dispatch($registro->id);
            }
        }

        return response()->json(['ok' => true, 'id' => $registro->id]);
    }

    /** Compra mais uma OAB acima do teto do plano pago: proporcional hoje, mensal na renovação. */
    public function comprarExtra()
    {
        abort_unless(MonitoramentoOab::liberado(), 403, 'O monitoramento por OAB ainda não está disponível para a sua conta.');

        $user = Auth::user();
        $sub = $user->accountOwner()->subscription;
        try {
            app(\App\Services\Subscription\AddonService::class)->definirOabsExtras($user, (int) ($sub?->oabs_extras ?? 0) + 1);
        } catch (\RuntimeException $e) {
            return response()->json(['ok' => false, 'erro' => $e->getMessage()], 422);
        }

        return response()->json([
            'ok' => true,
            'teto' => app(\App\Services\Entitlements\EntitlementService::class)->oabsMonitoradasInclusas($user->fresh()),
        ]);
    }

    public function estados(Request $request, int $id)
    {
        abort_unless(MonitoramentoOab::liberado(), 403, 'O monitoramento por OAB ainda não está disponível para a sua conta.');

        $registro = OabMonitorada::where('user_id', Auth::id())->findOrFail($id);
        if (app(\App\Services\Entitlements\EntitlementService::class)->oabSomenteAlertas(Auth::user())) {
            return response()->json([
                'ok' => false,
                'upgrade' => true,
                'erro' => 'No plano Gratuito a OAB recebe os alertas de intimação. A busca da carteira nos tribunais vem com os planos pagos.',
            ], 422);
        }
        $ufs = array_values(array_intersect(array_map('strtoupper', (array) $request->input('estados', [])), VarreduraOab::UFS_TJ));
        $registro->update(['estados' => $ufs ?: [$registro->uf], 'carteira_tjgo' => null, 'carteira_tjmt' => null]);
        $this->progresso->carteiraPendente($registro);
        BuscarCarteiraOabJob::dispatch($registro->id);

        return response()->json(['ok' => true]);
    }

    /** Uma inscrição aberta na gaveta do Estúdio: os estados e o que cada um entrega. */
    public function detalhe(int $id)
    {
        abort_unless(MonitoramentoOab::liberado(), 403, 'O monitoramento por OAB ainda não está disponível para a sua conta.');
        $oab = OabMonitorada::where('user_id', Auth::id())->withCount(['processos', 'comunicacoes'])->findOrFail($id);

        return response()->json([
            'id' => $oab->id,
            'titular' => $oab->titular_nome,
            'inscricao' => 'OAB/'.$oab->uf.' '.$oab->numero.$oab->complemento,
            'ativa' => $oab->status === 'ativa',
            'estados' => array_values($oab->estados ?: [$oab->uf]),
            'processos' => $oab->processos_count,
            'publicacoes' => $oab->comunicacoes_count,
            'acompanhados' => $oab->processos()->where('processos.monitorado', true)->count(),
            'somente_alertas' => app(\App\Services\Entitlements\EntitlementService::class)->oabSomenteAlertas(Auth::user()),
            'cobertura' => $this->carteira->cobertura(array_values(VarreduraOab::UFS_TJ), $oab),
            'regioes' => self::REGIOES,
        ])->header('Cache-Control', 'private, no-store');
    }

    /** O conteúdo do cartão de espera desta OAB, no formato do `ProgressoCard.atualizar()`. */
    public function progresso(int $id)
    {
        abort_unless(MonitoramentoOab::liberado(), 403, 'O monitoramento por OAB ainda não está disponível para a sua conta.');

        return response()->json($this->progresso->estado(OabMonitorada::where('user_id', Auth::id())->findOrFail($id)));
    }

    public function destroy(Request $request, int $id)
    {
        abort_unless(MonitoramentoOab::liberado(), 403, 'O monitoramento por OAB ainda não está disponível para a sua conta.');

        $request->validate(['parar_processos' => ['sometimes', 'boolean']]);

        \Illuminate\Support\Facades\DB::transaction(function () use ($request, $id) {
            $oab = OabMonitorada::where('user_id', Auth::id())->lockForUpdate()->findOrFail($id);
            if ($request->boolean('parar_processos')) {
                $processos = \App\Models\Processo::comArquivados()
                    ->where('user_id', Auth::id())->where('monitorado', true)
                    ->whereIn('id', fn ($q) => $q->select('processo_id')->from('oab_processos')->where('oab_monitorada_id', $oab->id))
                    ->orderBy('id')->lockForUpdate()->get();
                foreach ($processos as $processo) {
                    $this->monitorar->desativar($processo);
                }
            }
            // Antes de apagar: depois não sobra rótulo nem início para a trilha admin dizer quando acabou.
            app(\App\Services\Monitoramento\RegistroExecucaoMonitoramento::class)->encerramento(
                \App\Services\Monitoramento\RegistroExecucaoMonitoramento::TIPO_OAB, $oab->id, $oab->user_id,
                \App\Services\Monitoramento\RegistroExecucaoMonitoramento::rotuloOab($oab), $oab->created_at,
            );
            $oab->delete();
        });

        return response()->json(['ok' => true]);
    }

    /** Janela fechada: vitrine sem formulário nem ação — a recusa de verdade é o 403 das escritas. */
    private function vitrineEmBreve(Request $request)
    {
        $view = 'autenticado.processos.oab-em-breve';

        return $this->isAjaxRequest($request)
            ? response(view($view)->render())->header('Content-Type', 'text/html')
            : view('autenticado.layouts.app', ['initialView' => $view]);
    }
}

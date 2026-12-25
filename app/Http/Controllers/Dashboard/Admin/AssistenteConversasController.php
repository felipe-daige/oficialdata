<?php

namespace App\Http\Controllers\Dashboard\Admin;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\AssistenteConversa;
use App\Models\User;
use App\Services\Admin\AdminAcaoService;
use App\Support\AccountContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Conversas do assistente (admin): o que cada pessoa pediu e o que a Clara respondeu, com cartões,
 * ferramentas, tokens e custo por turno. Gate: `EnsureAdmin` na rota.
 *
 * 🔴 Diferente do corpus de pedidos (`AssistentePedidosController`), aqui o texto NÃO é mascarado: é a
 * conversa como a pessoa a viu, para auditar resposta errada. Por isso toda abertura de transcrição grava
 * `ver_conversa_assistente` na trilha (`admin_action_logs`). A lista mostra só título e números.
 * Conversa "excluída" pela pessoa (arquivada) continua visível aqui, marcada — arquivar esconde, não apaga.
 */
class AssistenteConversasController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    private const JANELAS = [7, 30, 90];

    /** Payload de cartão maior que isto aparece cortado: é para auditar, não para baixar o acervo. */
    private const PAYLOAD_MAX = 20000;

    public function index(Request $request)
    {
        return $this->renderizar($request, 'autenticado.admin.assistente-conversas.index', $this->dados($request));
    }

    /** Lista e totais da janela, também lidos pela gaveta "Uso da Clara" do Sistema novo. */
    public function dados(Request $request): array
    {
        $dias = in_array((int) $request->query('dias'), self::JANELAS, true) ? (int) $request->query('dias') : 30;
        $busca = trim((string) $request->query('busca', ''));
        // Padrão: só clientes. O piloto nasceu de admin, e conversa de teste da equipe distorce custo e incompletos.
        $equipe = $request->boolean('equipe');
        $desde = now()->subDays($dias);

        // Agregado por conversa, só das que tiveram mensagem na janela.
        $agregado = DB::table('assistente_mensagens')
            ->where('created_at', '>=', $desde)
            ->groupBy('conversa_id')
            ->selectRaw("conversa_id,
                sum(case when papel = 'usuario' then 1 else 0 end) as turnos,
                sum(case when papel = 'assistente' and incompleta then 1 else 0 end) as incompletas,
                sum(case when papel = 'assistente' then coalesce(tokens_entrada, 0) + coalesce(tokens_saida, 0) else 0 end) as tokens,
                sum(custo_reais) as custo,
                sum(case when papel = 'assistente' and custo_reais is null then 1 else 0 end) as sem_medicao,
                max(created_at) as ultima");

        $query = AssistenteConversa::query()
            ->joinSub($agregado, 'a', 'a.conversa_id', '=', 'assistente_conversas.id')
            ->join('users as ator', 'ator.id', '=', 'assistente_conversas.ator_id')
            ->join('users as dono', 'dono.id', '=', 'assistente_conversas.user_id')
            ->when(! $equipe, fn ($q) => $q->where('ator.is_admin', false))
            ->when($busca !== '', function ($q) use ($busca) {
                $termo = '%'.mb_strtolower($busca).'%';
                $q->where(fn ($w) => $w->whereRaw('lower(ator.name) like ?', [$termo])->orWhereRaw('lower(ator.email) like ?', [$termo])
                    ->orWhereRaw('lower(dono.name) like ?', [$termo])->orWhereRaw('lower(dono.email) like ?', [$termo])
                    ->orWhereRaw('lower(assistente_conversas.titulo) like ?', [$termo]));
            });

        $totais = (clone $query)->selectRaw('count(*) as conversas, count(distinct assistente_conversas.ator_id) as pessoas,
            coalesce(sum(a.turnos), 0) as turnos, coalesce(sum(a.incompletas), 0) as incompletas,
            coalesce(sum(a.tokens), 0) as tokens, sum(a.custo) as custo')->first();

        $conversas = $query
            ->select(['assistente_conversas.id', 'assistente_conversas.titulo', 'assistente_conversas.arquivada_em',
                'assistente_conversas.ator_id', 'assistente_conversas.user_id',
                'ator.name as ator_nome', 'ator.email as ator_email', 'dono.name as dono_nome',
                'a.turnos', 'a.incompletas', 'a.tokens', 'a.custo', 'a.sem_medicao', 'a.ultima'])
            ->orderByDesc('a.ultima')->paginate(25)->withQueryString();

        $turnos = (int) ($totais->turnos ?? 0);

        return [
            'dias' => $dias,
            'janelas' => self::JANELAS,
            'busca' => $busca,
            'equipe' => $equipe,
            'conversas' => $conversas,
            'totais' => [
                'conversas' => (int) ($totais->conversas ?? 0),
                'pessoas' => (int) ($totais->pessoas ?? 0),
                'turnos' => $turnos,
                'incompletas' => (int) ($totais->incompletas ?? 0),
                'pct_incompletas' => $turnos > 0 ? (int) round(((int) $totais->incompletas) / $turnos * 100) : 0,
                'tokens' => (int) ($totais->tokens ?? 0),
                'custo' => $totais->custo !== null ? (float) $totais->custo : null,
            ],
        ];
    }

    public function show(Request $request, int $conversa, AdminAcaoService $acoes)
    {
        return $this->renderizar($request, 'autenticado.admin.assistente-conversas.show', $this->abrir($conversa, $acoes));
    }

    /**
     * Abre a transcrição e GRAVA a leitura na trilha. Único caminho de abertura: a tela antiga e a
     * gaveta `?conversa=` do Sistema novo passam por aqui, então a auditoria é sempre a mesma.
     */
    public function abrir(int $conversa, AdminAcaoService $acoes): array
    {
        $c = AssistenteConversa::findOrFail($conversa);
        $ator = User::find($c->ator_id);
        $dono = User::find($c->user_id);
        $mensagens = $c->mensagens()->orderBy('id')->get();

        $admin = app()->bound(AccountContext::class) ? app(AccountContext::class)->actor() : Auth::user();
        $acoes->registrar($admin, $ator, 'ver_conversa_assistente', 'Leitura da conversa do assistente no painel admin',
            ['conversa_id' => $c->id, 'dono_id' => $c->user_id]);

        $assistente = $mensagens->where('papel', 'assistente');

        return [
            'conversa' => $c,
            'ator' => $ator,
            'dono' => $dono,
            'mensagens' => $mensagens,
            'payloadMax' => self::PAYLOAD_MAX,
            'resumo' => [
                'turnos' => $mensagens->where('papel', 'usuario')->count(),
                'incompletas' => $assistente->where('incompleta', true)->count(),
                'tokens' => (int) $assistente->sum(fn ($m) => (int) $m->tokens_entrada + (int) $m->tokens_saida),
                'custo' => $assistente->whereNotNull('custo_reais')->isEmpty() ? null : (float) $assistente->sum('custo_reais'),
                'sem_medicao' => $assistente->whereNull('custo_reais')->count(),
            ],
        ];
    }

    private function renderizar(Request $request, string $view, array $data)
    {
        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }
}

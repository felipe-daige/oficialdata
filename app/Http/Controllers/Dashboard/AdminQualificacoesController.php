<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\TrialQualificacao;
use App\Models\User;
use App\Services\Comercial\BonusQualificacaoRecusado;
use App\Services\Comercial\BonusQualificacaoService;
use App\Support\HoraBr;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Console admin — pedidos de trial do Comercial. O operador analisa o formulário e aprova
 * sete dias de benefícios, sem saldo, ou nega o pedido.
 * Gate: `EnsureAdmin` na rota. Spec: docs/produtos/bonus-qualificacao.md.
 */
class AdminQualificacoesController extends Controller
{
    use RespondeAjax;

    /** 🔴 View PARCIAL envolvida pelo layout autenticado — ver AdminAtendimentoAssistidoController. */
    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    private const VIEW = 'autenticado.admin.qualificacoes.index';

    private const FILTROS = ['pendentes', 'respondido', 'reuniao', 'whatsapp', 'concluido', 'negado', 'todos'];

    public function __construct(private BonusQualificacaoService $bonus) {}

    public function index(Request $request)
    {
        $status = in_array($request->query('status'), self::FILTROS, true) ? $request->query('status') : 'pendentes';

        $query = TrialQualificacao::with('user:id,name,sobrenome,email,telefone,empresa,cnpj,cpf,persona,objetivo_inicial,volume_consultas_mes');
        match ($status) {
            'pendentes' => $query->whereIn('status', [TrialQualificacao::RESPONDIDO, ...TrialQualificacao::EM_ATENDIMENTO]),
            'todos' => null,
            default => $query->where('status', $status),
        };
        if (filled($request->query('q'))) {
            $busca = '%'.addcslashes((string) $request->query('q'), '%_\\').'%';
            $query->whereHas('user', fn ($q) => $q->where('name', 'ilike', $busca)->orWhere('empresa', 'ilike', $busca)->orWhere('email', 'ilike', $busca));
        }

        // Quem decide e quer decidir este mês primeiro; depois o mais antigo.
        $linhas = $query->orderByRaw("CASE WHEN respostas->>'decisor' = 'eu' AND respostas->>'prazo_decisao' = 'este_mes' THEN 0 ELSE 1 END")
            ->orderBy('created_at')
            ->orderBy('id')->paginate(20)->withQueryString();

        $data = [
            'linhas' => $linhas,
            'selecionada' => $request->integer('pedido') > 0 ? TrialQualificacao::with('user')->findOrFail($request->integer('pedido')) : null,
            'status' => $status,
            'filtros' => self::FILTROS,
            'pendentes' => TrialQualificacao::whereIn('status', [TrialQualificacao::RESPONDIDO, ...TrialQualificacao::EM_ATENDIMENTO])->count(),
            'perguntas' => (array) config('bonus_qualificacao.perguntas'),
            'legado' => (array) config('bonus_qualificacao.legado_disponibilidade'),
            'teto' => (float) config('bonus_qualificacao.teto_atendimento'),
            'duplicados' => fn (TrialQualificacao $q) => $this->duplicados($q->user),
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view(self::VIEW, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => self::VIEW], $data));
    }

    public function triar(Request $request, TrialQualificacao $qualificacao)
    {
        $dados = $request->validate([
            'status' => ['required', Rule::in([TrialQualificacao::REUNIAO, TrialQualificacao::WHATSAPP, TrialQualificacao::NEGADO])],
            'observacao' => ['nullable', 'string', 'max:1000'],
            // datetime-local do navegador do admin, em horário de Brasília
            'reuniao_em' => ['nullable', 'date_format:Y-m-d\TH:i'],
        ]);
        $reuniaoEm = filled($dados['reuniao_em'] ?? null)
            ? CarbonImmutable::createFromFormat('Y-m-d\TH:i', $dados['reuniao_em'], HoraBr::FUSO)->utc()
            : null;

        try {
            $this->bonus->triar($qualificacao, $request->user(), $dados['status'], $dados['observacao'] ?? null, $reuniaoEm);
        } catch (BonusQualificacaoRecusado $e) {
            return back()->withErrors(['bonus' => $e->getMessage()]);
        }

        return back()->with('status', 'Triagem registrada.');
    }

    public function concluir(Request $request, TrialQualificacao $qualificacao)
    {
        $teto = (float) config('bonus_qualificacao.teto_atendimento');
        $dados = $request->validate([
            'valor' => ['sometimes', 'numeric', 'in:0'],
            'observacao' => ['nullable', 'string', 'max:1000'],
            'tipo' => ['sometimes', 'string', \Illuminate\Validation\Rule::in(array_keys(\App\Support\TrialOferta::concessiveis()))],
        ]);
        $tipo = (string) ($dados['tipo'] ?? \App\Support\TrialOferta::MANUAL_COMERCIAL);

        try {
            $liberado = $this->bonus->concluir($qualificacao, $request->user(), (float) ($dados['valor'] ?? 0), $dados['observacao'] ?? null, $tipo);
        } catch (BonusQualificacaoRecusado $e) {
            return back()->withErrors(['bonus' => $e->getMessage()]);
        }

        return back()->with('status', 'Trial do '.\App\Support\TrialOferta::planoNomeDe($tipo).' aprovado por '.\App\Support\TrialOferta::diasDe($tipo).' dias, sem bônus de saldo.');
    }

    /** Outros cadastros com o mesmo telefone, CPF ou documento. Só informa — nunca bloqueia. */
    private function duplicados(?User $u): Collection
    {
        $chaves = $u === null ? [] : array_filter([
            'telefone' => $u->telefone,
            'cpf' => $u->cpf,
            'cnpj' => $u->cnpj,
        ], fn ($v) => filled($v));

        if ($chaves === []) {
            return collect();
        }

        return User::where('id', '!=', $u->id)
            ->where(function ($q) use ($chaves) {
                foreach ($chaves as $coluna => $valor) {
                    $q->orWhere($coluna, $valor);
                }
            })
            ->limit(10)
            ->get(['id', 'name', 'email', 'trial_used']);
    }
}

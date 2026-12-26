<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Admin\AdminAcaoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AdminUsuarioAcaoController extends Controller
{
    public function __construct(private AdminAcaoService $acoes) {}

    /**
     * Para onde a ação volta depois de aplicada. A ficha do cliente do admin novo
     * (/app/admin/clientes/{dono}) abre o formulário numa gaveta e espera voltar para ela, também
     * quando a ação é de um membro da equipe; de qualquer outro lugar segue a ficha antiga do usuário.
     */
    private function voltar(int $id): RedirectResponse
    {
        $anterior = url()->previous();

        return str_starts_with($anterior, url('/app/admin/clientes').'/')
            ? redirect($anterior)
            : redirect("/app/admin/usuarios/{$id}");
    }

    public function creditar(Request $request, int $id)
    {
        $dados = $request->validate([
            'valor' => ['required', 'numeric', 'not_in:0'],
            'motivo' => ['required', 'string', 'min:3', 'max:500'],
            'operacao' => ['sometimes', 'in:creditar,debitar'],
        ]);
        $alvo = User::findOrFail($id);

        // A gaveta Debitar da ficha nova manda o valor positivo e operacao=debitar; sem operacao
        // (ficha antiga) o sinal do valor decide, como sempre.
        $reais = round((float) $dados['valor'], 2);
        if (($dados['operacao'] ?? null) === 'debitar') {
            $reais = -abs($reais);
        }

        try {
            $this->acoes->creditar($request->user(), $alvo, $reais, $dados['motivo']);
        } catch (\RuntimeException|\InvalidArgumentException $e) {
            return back()->withErrors(['valor' => $e->getMessage()]);
        }

        return back()->with('status', 'Saldo ajustado.');
    }

    public function bloquear(Request $request, int $id)
    {
        $dados = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:500']]);
        $alvo = User::findOrFail($id);

        try {
            $alvo->bloqueado_em
                ? $this->acoes->desbloquear($request->user(), $alvo, $dados['motivo'])
                : $this->acoes->bloquear($request->user(), $alvo, $dados['motivo']);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['motivo' => $e->getMessage()]);
        }

        return $this->voltar($id)->with('status', 'Status de acesso atualizado.');
    }

    public function exigirCelular(Request $request, int $id)
    {
        $dados = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:500']]);
        $alvo = User::findOrFail($id);
        $this->acoes->definirExigeCelular($request->user(), $alvo, $alvo->exige_celular_em === null, $dados['motivo']);

        return $this->voltar($id)->with('status', 'Exigência de celular atualizada.');
    }

    public function suspeita(Request $request, int $id)
    {
        $dados = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:500']]);
        $alvo = User::findOrFail($id);

        try {
            $this->acoes->definirSuspeita($request->user(), $alvo, $alvo->suspeita_em === null, $dados['motivo']);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['motivo' => $e->getMessage()]);
        }

        return $this->voltar($id)->with('status', 'Marca de suspeita atualizada.');
    }

    public function confirmarCelular(Request $request, int $id)
    {
        $dados = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:500']]);
        $this->acoes->confirmarCelularManual($request->user(), User::findOrFail($id), $dados['motivo']);

        return $this->voltar($id)->with('status', 'Celular marcado como confirmado.');
    }

    public function admin(Request $request, int $id)
    {
        $dados = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:500']]);
        $alvo = User::findOrFail($id);

        try {
            $this->acoes->definirAdmin($request->user(), $alvo, ! $alvo->is_admin, $dados['motivo']);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['motivo' => $e->getMessage()]);
        }

        return $this->voltar($id)->with('status', 'Permissão de admin atualizada.');
    }

    public function marketing(Request $request, int $id)
    {
        $dados = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:500']]);
        $alvo = User::findOrFail($id);

        try {
            $this->acoes->definirMarketing($request->user(), $alvo, ! $alvo->ehMarketing(), $dados['motivo']);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['motivo' => $e->getMessage()]);
        }

        return $this->voltar($id)->with('status', 'Perfil de marketing atualizado.');
    }

    /**
     * Liberar/retirar o acesso à API pública desta conta — o gate de maturidade do produto
     * (`App\Support\AcessoApi`). Enquanto `api.liberacao_manual` estiver ligado, é por aqui que
     * um cliente entra, um por vez.
     */
    public function acessoApi(Request $request, int $id)
    {
        $dados = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:500']]);
        $alvo = User::findOrFail($id);
        $liberado = $alvo->ownedAccount()->first()?->api_liberada_em !== null;

        try {
            $this->acoes->definirAcessoApi($request->user(), $alvo, ! $liberado, $dados['motivo']);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['motivo' => $e->getMessage()]);
        }

        return $this->voltar($id)->with(
            'status',
            $liberado ? 'Acesso à API retirado. Os tokens da conta ficam dormentes.' : 'Acesso à API liberado para esta conta.',
        );
    }

    /** Liberar/retirar a Clara para esta conta (lista de piloto antes da abertura geral). */
    public function acessoAssistente(Request $request, int $id)
    {
        $dados = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:500']]);
        $alvo = User::findOrFail($id);
        $liberado = $alvo->ownedAccount()->first()?->assistente_liberado_em !== null;

        try {
            $this->acoes->definirAcessoAssistente($request->user(), $alvo, ! $liberado, $dados['motivo']);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['motivo' => $e->getMessage()]);
        }

        return $this->voltar($id)->with('status',
            $liberado ? 'Clara retirada desta conta. As conversas ficam guardadas.' : 'Clara liberada para esta conta.');
    }

    /**
     * As fontes SENSÍVEIS liberadas para esta conta (`App\Support\FonteSensivel`).
     *
     * O formulário envia o estado FINAL das caixas, não um delta: caixa desmarcada revoga no mesmo
     * ato. Por isso `fontes` é `nullable` — o navegador não envia checkbox desmarcado, e uma lista
     * ausente significa "nenhuma", que é a revogação total.
     *
     * ⚠️ Não confundir com o preço: quem negocia cobrança por fonte é o acordo personalizado. Aqui
     * é só acesso, e ele não depende de plano nenhum.
     */
    public function fontesSensiveis(Request $request, int $id)
    {
        $dados = $request->validate([
            'motivo' => ['required', 'string', 'min:3', 'max:500'],
            'fontes' => ['nullable', 'array'],
            'fontes.*' => ['string', 'max:100'],
        ]);
        $alvo = User::findOrFail($id);

        try {
            $this->acoes->definirFontesSensiveis($request->user(), $alvo, $dados['fontes'] ?? [], $dados['motivo']);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['motivo' => $e->getMessage()]);
        }

        return $this->voltar($id)->with(
            'status',
            'Fontes sensíveis atualizadas para esta conta.',
        );
    }

    public function assinatura(Request $request, int $id)
    {
        $alvo = User::with('subscription')->findOrFail($id);

        $dados = $request->validate([
            'subscription_plan_id' => ['nullable', 'integer', 'exists:subscription_plans,id'],
            'status' => ['required_with:subscription_plan_id', 'in:'.implode(',', AdminAcaoService::STATUS_ASSINATURA)],
            'ciclo' => ['required_with:subscription_plan_id', 'in:mensal,anual'],
            'iniciada_em' => ['nullable', 'date'],
            'renova_em' => ['nullable', 'date'],
            'duracao_meses' => ['nullable', 'integer', 'min:1', 'max:120'],
            'mensalidade_reais' => ['nullable', 'numeric', 'min:0', 'max:9999999.99'],
            'termina_em' => ['nullable', 'date'],
            'condicoes' => ['sometimes', 'array'],
            'proximo_grant_em' => ['nullable', 'date'],
            'ultimo_grant_em' => ['nullable', 'date'],
            // Digitados em R$ no modal — convertidos pra unidade do ledger abaixo.
            'creditos_inclusos_saldo' => ['nullable', 'numeric', 'min:0'],
            'limite_consumo_automatico' => ['nullable', 'numeric', 'min:0'],
            'assentos_extras' => ['nullable', 'numeric', 'min:0', 'multiple_of:1'],
            'motivo' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $plano = isset($dados['subscription_plan_id'])
            ? SubscriptionPlan::find((int) $dados['subscription_plan_id'])
            : null;

        try {
            $this->acoes->atualizarAssinatura($request->user(), $alvo, $plano, $dados, $dados['motivo']);
        } catch (\RuntimeException|\InvalidArgumentException $e) {
            return back()->withErrors(['subscription_plan_id' => $e->getMessage()]);
        }

        return back()->with('status', 'Assinatura/plano atualizado.');
    }

    public function trial(Request $request, int $id)
    {
        $dados = $request->validate([
            'trial_used' => ['nullable', 'boolean'],
            'trial_started_at' => ['nullable', 'date'],
            'trial_expires_at' => ['nullable', 'date'],
            'trial_credits_granted' => ['nullable', 'numeric', 'min:0'],
            'trial_credits_remaining' => ['nullable', 'numeric', 'min:0'],
            'trial_credits_expired' => ['nullable', 'numeric', 'min:0'],
            'trial_source' => ['nullable', 'string', 'max:80'],
            'motivo' => ['required', 'string', 'min:3', 'max:500'],
        ]);
        $alvo = User::findOrFail($id);

        try {
            $this->acoes->atualizarTrial($request->user(), $alvo, $dados, $dados['motivo']);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['trial' => $e->getMessage()])->withInput();
        }

        return $this->voltar($id)->with('status', 'Trial atualizado.');
    }

    public function impersonar(Request $request, int $id)
    {
        $dados = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:500']]);
        $alvo = User::findOrFail($id);
        $admin = $request->user();

        if ($alvo->id === $admin->id || $alvo->is_admin || $alvo->bloqueado_em) {
            return back()->withErrors(['motivo' => 'Alvo inválido para impersonação.']);
        }

        $this->acoes->registrar($admin, $alvo, 'impersonar', $dados['motivo']);
        $request->session()->put('impersonator_id', $admin->id);
        Auth::login($alvo);
        $request->session()->regenerate();

        return redirect(\App\Support\AccountContext::rotaInicialParaUsuario($alvo));
    }

    public function auditoria(Request $request)
    {
        $view = 'autenticado.admin.auditoria';
        $data = ['logs' => $this->logsAuditoria(), 'tab' => 'auditoria'];

        if ($request->ajax() || $request->wantsJson()) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view('autenticado.layouts.app', array_merge(['initialView' => $view], $data));
    }

    /** Trilha completa, 30 por página: a tela antiga e a gaveta "Auditoria" do Sistema novo leem daqui. */
    public function logsAuditoria(): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return \App\Models\AdminActionLog::with(['admin', 'alvo'])
            ->orderByDesc('created_at')->paginate(30);
    }

    public function impersonarSair(Request $request)
    {
        $adminId = $request->session()->pull('impersonator_id');
        if (! $adminId) {
            return redirect(\App\Support\AccountContext::rotaInicialParaUsuario($request->user()));
        }

        $alvoId = Auth::id();
        $admin = User::find($adminId);

        if ($admin) {
            Auth::login($admin);
            $request->session()->regenerate();
            $this->acoes->registrar($admin, User::find($alvoId), 'impersonar_sair', 'fim da impersonação');

            return redirect("/app/admin/usuarios/{$alvoId}");
        }

        return redirect(\App\Support\AccountContext::rotaInicialParaUsuario($request->user()));
    }
}

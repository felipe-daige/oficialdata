<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\AccountSubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Support\Consultas\AcordoComercial;
use Illuminate\Http\Request;

/**
 * Console dos ACORDOS personalizados — quem tem condição negociada, qual, e até quando.
 *
 * O acordo já era editável desde 2026-08, mas só de dentro da ficha de UM usuário
 * (`/app/admin/usuarios/{id}`): não havia lugar que respondesse "quais contas têm acordo hoje e
 * qual vence primeiro". Sem essa lista, uma concessão de cortesia só reaparecia quando alguém
 * abrisse a ficha certa por acaso — e concessão esquecida é fatura nossa.
 *
 * 🔴 **A escrita continua sendo UMA só.** O formulário desta tela posta no mesmo
 * `AdminUsuarioAcaoController::assinatura` da ficha do usuário, que valida pelo
 * `AcordoComercial::validar()` e registra em `admin_action_logs`. Um segundo caminho de escrita
 * para a mesma coluna divergiria na primeira regra nova — que é justamente como a navegação do
 * admin virou duas listas em 2026-09-03.
 */
class AdminAcordosController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    public function index(Request $request)
    {
        $plano = SubscriptionPlan::where('codigo', SubscriptionPlan::CODIGO_PERSONALIZADO)->first();

        $acordos = $plano === null ? collect() : AccountSubscription::query()
            ->with('user')
            ->where('subscription_plan_id', $plano->id)
            ->get()
            // Ordena pelo que exige atenção antes: o que está de pé e vence primeiro no topo,
            // encerrado no fim. `termina_em` nulo é acordo sem prazo — vai depois dos datados.
            ->sortBy(fn (AccountSubscription $s) => [
                $s->vigente() ? 0 : 1,
                $s->acordo_personalizado['termina_em'] ?? '9999',
            ])->values();

        $view = 'autenticado.admin.acordos';
        $data = [
            'acordos' => $acordos,
            'planoPersonalizado' => $plano,
            'assentosPorDono' => $this->assentosPorDono($acordos->pluck('user_id')->all()),
            'contas' => $this->donosDisponiveis($acordos->pluck('user_id')->all()),
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    public function edit(Request $request, int $id)
    {
        $alvo = User::with('subscription.plan')->findOrFail($id);
        $plano = SubscriptionPlan::where('codigo', SubscriptionPlan::CODIGO_PERSONALIZADO)->first();

        if ($plano === null) {
            return redirect()->route('app.admin.acordos.index')
                ->withErrors(['plano' => 'O plano Personalizado não existe no catálogo. Rode o seeder PlanoPersonalizadoSeeder.']);
        }

        // O acordo mora na assinatura do DONO da conta — membro herda, nunca negocia. Editar pelo
        // membro escreveria numa assinatura que ninguém lê.
        $dono = $alvo->accountOwner();
        if ($dono->id !== $alvo->id) {
            return redirect()->route('app.admin.acordos.edit', $dono->id)
                ->with('status', 'O acordo é da conta responsável ('.$dono->email.'); membro herda as condições.');
        }

        $assinatura = $alvo->subscription;
        $acordo = $assinatura?->plan?->codigo === SubscriptionPlan::CODIGO_PERSONALIZADO
            ? ($assinatura->acordo_personalizado ?? [])
            : [];

        // Prévia do modelo; só o formulário validado grava e registra a concessão.
        if ($request->filled('oferta')) {
            $chave = (string) $request->query('oferta');
            abort_unless(is_array(config('ofertas.'.$chave)), 422, 'Oferta desconhecida.');
            $condicoes = AcordoComercial::condicoesDaOferta($chave);
            $acordo = array_replace($acordo, $condicoes, [
                'mensalidade_centavos' => (int) round(config('ofertas.'.$chave.'.mensalidade') * 100),
                'beneficios' => array_replace($acordo['beneficios'] ?? [], $condicoes['beneficios']),
                'fontes' => array_replace($acordo['fontes'] ?? [], $condicoes['fontes']),
            ]);
        }

        $view = 'autenticado.admin.acordos-editar';
        $data = [
            'alvo' => $alvo,
            'planoPersonalizado' => $plano,
            'assinatura' => $assinatura,
            'acordoPersonalizado' => $acordo,
            'assentos' => $this->assentosPorDono([$alvo->id])[$alvo->id] ?? ['usados' => 1, 'inclusos' => 1],
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    /**
     * Assentos ocupados e inclusos por conta.
     *
     * 🔴 Quem conta é o `AccountService`, nunca esta tela. Ocupado é membro **+ convite em aberto**
     * (o convite já reserva a vaga), e o dono JÁ TEM linha em `account_members` — somar 1 a ele
     * inflava o número em um assento, que foi o primeiro desenho desta tela. Incluso é o plano do
     * acordo (com `beneficios.assentos` já aplicado por `planFor`) mais os extras cobrados.
     *
     * @param  list<int>  $donos
     * @return array<int, array{usados: int, inclusos: int}>
     */
    private function assentosPorDono(array $donos): array
    {
        if ($donos === []) {
            return [];
        }

        $contas = app(AccountService::class);

        return Account::query()
            ->whereIn('owner_user_id', $donos)
            ->with('owner.subscription.plan')
            ->get()
            ->mapWithKeys(fn (Account $c) => [$c->owner_user_id => [
                'usados' => $contas->seatsUsed($c),
                'inclusos' => $contas->seatsIncluded($c),
            ]])
            ->all();
    }

    /**
     * Donos de conta que ainda NÃO têm acordo, para o seletor de concessão nova.
     *
     * @param  list<int>  $jaTem
     * @return \Illuminate\Support\Collection<int, User>
     */
    private function donosDisponiveis(array $jaTem): \Illuminate\Support\Collection
    {
        return User::query()
            ->whereIn('id', Account::query()->pluck('owner_user_id'))
            ->whereNotIn('id', $jaTem)
            ->orderBy('email')
            ->get(['id', 'name', 'sobrenome', 'email', 'empresa']);
    }

    /** Rótulo do acordo, com o fallback que a lista mostra quando ninguém o nomeou. */
    public static function rotuloDe(AccountSubscription $assinatura): string
    {
        return AcordoComercial::rotulo($assinatura->acordo_personalizado) ?? 'Sem nome';
    }
}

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

    public function dadosEditor(Request $request, User $alvo): array
    {
        $alvo->loadMissing('subscription.plan');
        $plano = SubscriptionPlan::where('codigo', SubscriptionPlan::CODIGO_PERSONALIZADO)->first();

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

        return [
            'alvo' => $alvo,
            'planoPersonalizado' => $plano,
            'assinatura' => $assinatura,
            'acordoPersonalizado' => $acordo,
            'assentos' => $this->assentosPorDono([$alvo->id])[$alvo->id] ?? ['usados' => 1, 'inclusos' => 1],
        ];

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

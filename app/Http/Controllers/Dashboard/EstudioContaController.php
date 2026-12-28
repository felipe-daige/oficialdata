<?php

namespace App\Http\Controllers\Dashboard;

use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\MercadoPagoPayment;
use App\Models\RecargaAutomatica;
use App\Models\SaldoTransacao;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Entitlements\EntitlementService;
use App\Services\Pagamentos\CarteiraCartoes;
use App\Services\PricingCatalogService;
use App\Support\AccountContext;
use App\Support\Consultas\FranquiaConsumo;
use App\Support\Documento;
use App\Support\Planos\NomePlano;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EstudioContaController
{
    public function perfil(Request $request, AccountContext $context): JsonResponse
    {
        abort_unless(EstudioController::liberado(), 403);
        $user = $request->user();
        $membros = $context->account()->members()->with('user:id,name,sobrenome')
            ->orderByRaw("papel = 'owner' desc")->orderBy('id')->limit(4)->get();
        $aparelhos = null;
        if (config('session.driver') === 'database') {
            $aparelhos = $this->sessoes($request)
                ->where('last_activity', '>=', now()->subMinutes(config('session.lifetime'))->timestamp)
                ->latest('last_activity')->get(['id', 'user_agent', 'last_activity'])
                ->map(fn ($sessao) => [
                    'atual' => $sessao->id === $request->session()->getId(),
                    'navegador' => $sessao->user_agent,
                    'atividade' => $sessao->last_activity,
                ]);
        }

        return response()->json([
            'name' => $user->name, 'sobrenome' => $user->sobrenome,
            'desde' => $user->created_at?->format('d/m/Y'),
            'cpf' => $user->cpf, 'telefone' => \App\Support\TelefoneBr::formatar($user->telefone),
            'celular_confirmado' => (bool) $user->telefone_verificado_em,
            'email' => $user->email, 'verificado' => $user->hasVerifiedEmail(),
            'empresa' => $user->empresa, 'cnpj' => Documento::formatar($user->cnpj),
            'whatsapp' => $user->whatsapp_avisos,
            'aparelhos' => $aparelhos,
            'plano' => NomePlano::de($user), 'saldo' => $user->credits,
            'cota' => FranquiaConsumo::paraUsuario($user->id)['consultas'],
            'total' => $context->account()->members()->count(),
            'equipe' => $membros->map(fn ($m) => [
                'nome' => trim($m->user->name.' '.$m->user->sobrenome),
                'papel' => match ($m->papel) {
                    'owner' => 'Titular', 'admin' => 'Gestor', 'leitura' => 'Leitura', default => 'Operador',
                },
            ]),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function saldo(Request $request, PricingCatalogService $precos, CatalogoFontesAvulsas $catalogo): JsonResponse
    {
        abort_unless(EstudioController::liberado(), 403);
        $user = $request->user();
        $filtro = $request->validate(['mostrar' => ['nullable', 'in:entradas,saidas']])['mostrar'] ?? null;
        $extrato = SaldoTransacao::where('user_id', $user->id)
            ->when($filtro, fn ($query) => $query->where('amount', $filtro === 'entradas' ? '>' : '<', 0))
            ->latest()->orderByDesc('id')->limit(5)->get();
        $recarga = RecargaAutomatica::where('user_id', $user->id)->whereIn('status', [
            RecargaAutomatica::STATUS_ATIVA, RecargaAutomatica::STATUS_PENDENTE, RecargaAutomatica::STATUS_INADIMPLENTE,
        ])->first();
        $plano = app(EntitlementService::class)->planFor($user);

        return response()->json([
            'saldo' => $user->credits,
            'plano' => NomePlano::de($user, $plano),
            'mensalidade' => $plano->preco_mensal_centavos / 100,
            'cota' => FranquiaConsumo::paraUsuario($user->id)['consultas'],
            'minimo' => $precos->minimoPara($user),
            'documento' => ! $user->cpf && ! $user->cnpj,
            'cartao' => app(CarteiraCartoes::class)->ativo($user)?->rotulo(),
            'recarga' => $recarga?->only('status', 'valor', 'limite_creditos'),
            'extrato' => $extrato->map(fn ($t) => $this->transacao($t, $catalogo)),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function transacao(SaldoTransacao $t, CatalogoFontesAvulsas $catalogo): array
    {
        $origem = in_array($t->source_type, [ConsultaLote::class, CertidaoPedido::class, MercadoPagoPayment::class], true)
            ? $t->source()->where('user_id', $t->user_id)->first() : null;
        $fonte = match (true) {
            $origem instanceof ConsultaLote && count($origem->fontes_selecionadas ?? []) === 1 => $origem->fontes_selecionadas[0],
            $origem instanceof CertidaoPedido => $origem->fonte,
            default => null,
        };
        $marca = is_string($fonte) ? $catalogo->marcaOrgao($fonte) : [];
        $logo = \App\Support\LogoMiniatura::caminho($marca['logo'] ?? null);
        $pix = $t->type === 'purchase' && $origem instanceof MercadoPagoPayment && $origem->payment_method === 'pix';

        return [
            'data' => $t->created_at?->format('d/m/Y'),
            'valor' => $t->amount,
            'descricao' => $pix ? 'Depósito por Pix' : $t->description,
            'pix' => $pix,
            'logo' => $logo ? '/'.ltrim($logo, '/') : null,
            'orgao' => $marca['nome'] ?? null,
        ];
    }

    public function sairDosOutros(Request $request): JsonResponse
    {
        abort_unless(EstudioController::liberado(), 403);
        abort_unless(config('session.driver') === 'database', 404);
        $request->validate(['current_password' => ['required', 'current_password']]);
        $user = $request->user();
        // Invalida também os cookies de login persistente dos outros navegadores.
        $user->setRememberToken(\Illuminate\Support\Str::random(60));
        $user->save();
        $this->sessoes($request)->where('id', '<>', $request->session()->getId())->delete();

        return response()->json(['success' => true]);
    }

    private function sessoes(Request $request): \Illuminate\Database\Query\Builder
    {
        return DB::connection(config('session.connection'))->table(config('session.table'))
            ->where('user_id', $request->user()->id);
    }
}

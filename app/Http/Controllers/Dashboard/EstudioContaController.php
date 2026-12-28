<?php

namespace App\Http\Controllers\Dashboard;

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

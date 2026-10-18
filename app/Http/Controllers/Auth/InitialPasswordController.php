<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AccountMember;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Support\AccountContext;
use App\Support\Api\PortalApi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class InitialPasswordController extends Controller
{
    public function show(Request $request)
    {
        if (! $request->user()->password_change_required) {
            return redirect(PortalApi::entradaAposPendencia($request->session()->pull('url.intended'))
                ?? AccountContext::rotaInicialParaUsuario($request->user()));
        }

        return response()->view('landing_page.layouts.auth', [
            'initialView' => 'auth.senha-inicial',
            'seo' => ['title' => 'Defina sua senha — OficialData', 'robots' => 'noindex,nofollow'],
        ])->header('Cache-Control', 'no-store');
    }

    public function update(Request $request)
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()->uncompromised()],
        ]);

        DB::transaction(function () use ($request) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($user->password_change_required, 403);
            // Revalida sob lock: outra sessão pode ter trocado a credencial desde a validação.
            if (! Hash::check($request->string('current_password')->toString(), $user->password)) {
                throw ValidationException::withMessages(['current_password' => 'A senha atual está incorreta.']);
            }
            if (Hash::check($request->string('password')->toString(), $user->password)) {
                throw ValidationException::withMessages(['password' => 'Escolha uma senha diferente da senha inicial.']);
            }

            $user->forceFill([
                'password' => $request->input('password'),
                'password_change_required' => false,
                'remember_token' => Str::random(60),
            ])->save();
            // A credencial temporária não mantém outras sessões ou links de recuperação vivos.
            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
                    ->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();
            }
            $broker = config('auth.defaults.passwords');
            DB::connection(config("auth.passwords.{$broker}.connection"))
                ->table(config("auth.passwords.{$broker}.table", 'password_reset_tokens'))
                ->where('email', $user->email)->delete();

            $member = AccountMember::with('account')->where('user_id', $user->id)->first();
            if ($member?->account) {
                app(AccountService::class)->log($member->account, $user, 'senha_inicial_alterada', $user);
            }
        });

        $request->session()->regenerate();
        $request->session()->regenerateToken();
        // Só a entrada canônica da API pode continuar após a pendência. Outros destinos,
        // inclusive de POST, continuam descartados em favor da entrada autorizada do ator.
        $url = PortalApi::entradaAposPendencia($request->session()->pull('url.intended'))
            ?? AccountContext::rotaInicialParaUsuario($request->user()->fresh());

        return $request->expectsJson()
            ? response()->json(['success' => true, 'redirect' => $url])
            : redirect($url)->with('status', 'Senha definida com sucesso.');
    }
}

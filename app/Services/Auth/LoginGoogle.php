<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

final class LoginGoogle
{
    private const FLUXO = 'google.fluxo';

    private const VINCULO = 'google.vinculo';

    public static function ativo(): bool
    {
        return config('services.google.ativo')
            && filled(config('services.google.client_id'))
            && filled(config('services.google.client_secret'));
    }

    private function retorno(): string
    {
        return rtrim(config('app.url'), '/').route('login.google.retorno', absolute: false);
    }

    public function iniciar(Request $request): string
    {
        $state = Str::random(64);
        $verificador = Str::random(64);
        $request->session()->forget(self::VINCULO);
        $request->session()->put(self::FLUXO, [
            'state' => $state,
            'verificador' => $verificador,
            'expira' => now()->addMinutes(10)->timestamp,
        ]);

        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => $this->retorno(),
            'response_type' => 'code',
            'scope' => 'openid email',
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verificador, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** @return array{sub: string, email: string}|null */
    public function identificar(Request $request): ?array
    {
        $fluxo = $request->session()->pull(self::FLUXO);
        $state = $request->query('state');
        $codigo = $request->query('code');
        if (! $fluxo || $fluxo['expira'] <= now()->timestamp || ! is_string($state)
            || ! hash_equals($fluxo['state'], $state) || $request->has('error')
            || ! is_string($codigo) || blank($codigo) || strlen($codigo) > 4096) {
            return null;
        }

        // Só usamos o perfil obtido pelo servidor, com o token da troca deste código.
        // Nem token nem segredo entram na sessão, no navegador ou nas mensagens de erro.
        try {
            $troca = Http::asForm()->withoutRedirecting()->timeout(10)
                ->post('https://oauth2.googleapis.com/token', [
                    'client_id' => config('services.google.client_id'),
                    'client_secret' => config('services.google.client_secret'),
                    'redirect_uri' => $this->retorno(),
                    'grant_type' => 'authorization_code',
                    'code' => $codigo,
                    'code_verifier' => $fluxo['verificador'],
                ]);
            $token = $troca->json('access_token');
            if (! $troca->ok() || ! is_string($token) || blank($token)) {
                return null;
            }

            $perfil = Http::withToken($token)->withoutRedirecting()->timeout(10)
                ->get('https://openidconnect.googleapis.com/v1/userinfo');
        } catch (ConnectionException) {
            return null;
        }

        $sub = $perfil->json('sub');
        $email = $perfil->json('email');
        if (! $perfil->ok() || $perfil->json('email_verified') !== true
            || ! is_string($sub) || ! preg_match('/\A[\x21-\x7e]{1,255}\z/', $sub)
            || ! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        return ['sub' => $sub, 'email' => mb_strtolower($email)];
    }

    /** O e-mail só localiza o formulário. A senha ou o cadastro completo ainda são obrigatórios. */
    public function proporVinculo(Request $request, array $perfil): void
    {
        $request->session()->put(self::VINCULO, $perfil + [
            'confirmacao' => Str::random(40),
            'expira' => now()->addMinutes(15)->timestamp,
        ]);
    }

    public static function pendente(): ?array
    {
        $pendente = session(self::VINCULO);

        return self::ativo() && $pendente && $pendente['expira'] > now()->timestamp ? $pendente : null;
    }

    public function vincular(Request $request, User $user): void
    {
        $pendente = self::pendente();
        $request->session()->forget([self::FLUXO, self::VINCULO]);
        $confirmacao = $request->input('vincular_google');
        if (! $pendente || ! is_string($confirmacao) || ! hash_equals($pendente['confirmacao'], $confirmacao)
            || $pendente['email'] !== mb_strtolower($user->email) || $user->password_change_required) {
            return;
        }

        // Duas abas ou contas concorrentes nunca substituem um vínculo já feito.
        try {
            User::whereKey($user->id)->where('email', $user->email)->whereNull('google_sub')
                ->whereNull('bloqueado_em')->where('password_change_required', false)
                ->update(['google_sub' => $pendente['sub']]);
        } catch (UniqueConstraintViolationException) {
            // O login por senha continua válido mesmo que o vínculo já tenha sido usado.
        }
    }
}

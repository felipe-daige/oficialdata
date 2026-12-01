<?php

namespace App\Services\Ficha;

use App\Models\User;
use App\Notifications\Ficha\LinkEntrarFichaNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Entrada na Ficha pelo link no e-mail, sem senha (Felipe, 01/12/2026).
 *
 * O link é assinado, vence em 30 minutos e vale uma vez: o nonce mora no cache e sai na primeira
 * leitura. Só conta nascida na Ficha, ativa e que não seja admin recebe link; a tela responde igual
 * para qualquer e-mail, para não dizer quem tem conta.
 */
class LoginFicha
{
    public const MINUTOS = 30;

    public function pedir(string $email): void
    {
        $email = mb_strtolower(trim($email));
        // Freio por e-mail, além do por IP da rota: ninguém enche a caixa de outra pessoa.
        if (! RateLimiter::attempt('ficha-entrar:'.sha1($email), 3, fn () => true, 600)) {
            return;
        }

        $user = User::whereRaw('lower(email) = ?', [$email])->first();
        if (! $this->podeEntrar($user)) {
            return;
        }

        $nonce = Str::random(40);
        Cache::put('ficha-entrar:'.$nonce, $user->id, now()->addMinutes(self::MINUTOS));
        $url = URL::temporarySignedRoute('ficha.entrar.link', now()->addMinutes(self::MINUTOS), ['nonce' => $nonce]);
        $user->notify(new LinkEntrarFichaNotification($url));
    }

    /** Consome o nonce (uso único) e devolve quem pode entrar, ou null. */
    public function consumir(string $nonce): ?User
    {
        $id = Cache::pull('ficha-entrar:'.$nonce);
        $user = $id === null ? null : User::find($id);

        return $this->podeEntrar($user) ? $user : null;
    }

    public function podeEntrar(?User $user): bool
    {
        return $user !== null && $user->origem_cadastro === CompradorFicha::ORIGEM && $user->bloqueado_em === null && ! $user->is_admin;
    }
}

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
 * O link é assinado, vence em 30 minutos e vale uma vez. Abrir o link só mostra o botão (antivírus
 * de e-mail abre links sozinho); o uso é marcado no clique, com `Cache::add`, que é atômico. Só conta nascida na Ficha, ativa e que não seja admin recebe link; a tela responde igual
 * para qualquer e-mail, para não dizer quem tem conta.
 */
class LoginFicha
{
    public const MINUTOS = 30;

    /** Prefixo do nonce, distinto do freio por e-mail (`ficha-entrar:<sha1>`). */
    private const CHAVE = 'ficha-entrar-nonce:';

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
        Cache::put(self::CHAVE.$nonce, $user->id, now()->addMinutes(self::MINUTOS));
        $url = URL::temporarySignedRoute('ficha.entrar.link', now()->addMinutes(self::MINUTOS), ['nonce' => $nonce]);
        $user->notify(new LinkEntrarFichaNotification($url));
    }

    /** Quem o link vai entrar, sem gastá-lo. */
    public function quem(string $nonce): ?User
    {
        $id = Cache::get(self::CHAVE.$nonce);
        $user = $id === null ? null : User::find($id);

        return $this->podeEntrar($user) ? $user : null;
    }

    /** Gasta o link (uma vez só, mesmo com dois cliques simultâneos) e devolve quem pode entrar. */
    public function consumir(string $nonce): ?User
    {
        $user = $this->quem($nonce);
        if ($user === null || ! Cache::add(self::CHAVE.'usado:'.$nonce, 1, now()->addMinutes(self::MINUTOS))) {
            return null;
        }
        Cache::forget(self::CHAVE.$nonce);

        return $user;
    }

    public function podeEntrar(?User $user): bool
    {
        return $user !== null && $user->origem_cadastro === CompradorFicha::ORIGEM && $user->bloqueado_em === null && ! $user->is_admin;
    }
}

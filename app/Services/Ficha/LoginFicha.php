<?php

namespace App\Services\Ficha;

use App\Models\User;
use App\Notifications\Ficha\LinkEntrarFichaNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Entrada na Ficha com e-mail e senha (Felipe, 03/12/2026; antes era só o link no e-mail).
 *
 * A senha só vale com o e-mail confirmado: sem isso, quem criasse conta com o e-mail de outra pessoa
 * receberia os pedidos que ela fizesse depois sem conta. O e-mail se confirma por um link de uso
 * único: `confirmar` (depois de criar a conta) ou `senha` (criar ou trocar a senha, também para quem
 * comprou sem conta). O link é assinado, vence em 30 minutos e vale uma vez; abrir só mostra a tela
 * (antivírus de e-mail abre links sozinho) e o uso é marcado no clique, com `Cache::add`, atômico.
 */
class LoginFicha
{
    public const MINUTOS = 30;

    public const CONFIRMAR = 'confirmar';

    public const SENHA = 'senha';

    /** Tentativas erradas por e-mail antes do freio de 10 minutos. */
    public const TENTATIVAS = 5;

    /** Prefixo do nonce, distinto do freio por e-mail (`ficha-entrar:<sha1>`). */
    private const CHAVE = 'ficha-entrar-nonce:';

    /**
     * @return User|string a conta, ou `freio`, `confirmar` (senha certa, e-mail sem confirmar) ou `errado`
     */
    public function tentar(string $email, string $senha, ?string $destino = null): User|string
    {
        $email = mb_strtolower(trim($email));
        $freio = 'ficha-login:'.sha1($email);
        if (RateLimiter::tooManyAttempts($freio, self::TENTATIVAS)) {
            return 'freio';
        }

        $user = $this->conta($email);
        // Sem conta, confere contra um hash qualquer: a resposta demora o mesmo e não diz quem é cliente.
        $certa = Hash::check($senha, $user !== null ? (string) $user->password : Hash::make(Str::random(16)));
        if ($user === null || ! $certa) {
            RateLimiter::hit($freio, 600);

            return 'errado';
        }
        RateLimiter::clear($freio);
        if ($user->email_verified_at === null) {
            $this->enviar($user, self::CONFIRMAR, $destino);

            return 'confirmar';
        }

        return $user;
    }

    /** Esqueci a senha: só conta da Ficha ativa recebe; quem pede não sabe se havia conta. */
    public function pedirSenha(string $email, ?string $destino = null): void
    {
        $user = $this->conta(mb_strtolower(trim($email)));
        if ($user !== null) {
            $this->enviar($user, self::SENHA, $destino);
        }
    }

    /**
     * Manda o link do tipo pedido, com freio por e-mail: ninguém enche a caixa de outra pessoa. `$destino` é a tela em que
     * a pessoa estava (caminho nosso, posto pela sessão): vai com o link, para ela continuar dali também em outro aparelho.
     */
    public function enviar(User $user, string $tipo, ?string $destino = null): bool
    {
        if (! RateLimiter::attempt('ficha-entrar:'.sha1(mb_strtolower($user->email)), 3, fn () => true, 600)) {
            return false;
        }

        $nonce = Str::random(40);
        Cache::put(self::CHAVE.$nonce, ['id' => $user->id, 'tipo' => $tipo, 'destino' => $destino], now()->addMinutes(self::MINUTOS));
        $rota = $tipo === self::SENHA ? 'ficha.senha.link' : 'ficha.entrar.link';
        $url = URL::temporarySignedRoute($rota, now()->addMinutes(self::MINUTOS), ['nonce' => $nonce]);
        $user->notify(new LinkEntrarFichaNotification($url, $tipo));

        return true;
    }

    /** De quem é o link, sem gastá-lo. Link de um tipo não serve para o outro. */
    public function quem(string $nonce, string $tipo): ?User
    {
        $dados = Cache::get(self::CHAVE.$nonce);
        if (! is_array($dados) || ($dados['tipo'] ?? null) !== $tipo) {
            return null;
        }
        $user = User::find($dados['id'] ?? null);

        return $this->podeEntrar($user) ? $user : null;
    }

    /** A tela em que a pessoa estava quando pediu o link. Ler antes de `consumir`, que apaga o link. */
    public function destino(string $nonce): ?string
    {
        $destino = data_get(Cache::get(self::CHAVE.$nonce), 'destino');

        return is_string($destino) && str_starts_with($destino, '/app/') ? $destino : null;
    }

    /**
     * Gasta o link (uma vez só, mesmo com dois cliques simultâneos) e devolve a conta. Abrir o link
     * prova que a pessoa lê aquele e-mail: o e-mail fica confirmado aqui.
     */
    public function consumir(string $nonce, string $tipo): ?User
    {
        $user = $this->quem($nonce, $tipo);
        if ($user === null || ! Cache::add(self::CHAVE.'usado:'.$nonce, 1, now()->addMinutes(self::MINUTOS))) {
            return null;
        }
        Cache::forget(self::CHAVE.$nonce);
        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        return $user;
    }

    /**
     * Admin só entra na instalação independente da Ficha (`APP_PAPEL=ficha`), onde ele é admin DELA. No
     * banco da OficialData, admin é da OficialData e continua sem porta aqui.
     */
    public function podeEntrar(?User $user): bool
    {
        return $user !== null && $user->origem_cadastro === CompradorFicha::ORIGEM && $user->bloqueado_em === null
            && (! $user->is_admin || $this->papelFicha());
    }

    /** Vê os pedidos de todos os clientes. */
    public function admin(?User $user): bool
    {
        return $this->papelFicha() && $this->podeEntrar($user) && (bool) $user->is_admin;
    }

    private function papelFicha(): bool
    {
        return config('app.papel') === 'ficha';
    }

    private function conta(string $email): ?User
    {
        $user = User::whereRaw('lower(email) = ?', [$email])->first();

        return $this->podeEntrar($user) ? $user : null;
    }
}

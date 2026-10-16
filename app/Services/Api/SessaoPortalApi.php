<?php

namespace App\Services\Api;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Passagem de login de uso único. Cookies continuam restritos a cada host. */
final class SessaoPortalApi
{
    public function emitir(User $ator, string $estado, string $sessao, string $destino): string
    {
        $token = Str::random(64);
        Cache::put($this->chave($token), [
            'ator' => $ator->id,
            'estado' => $estado,
            'sessao' => $sessao,
            'destino' => $destino,
            'senha_hash' => hash('sha256', $ator->getAuthPassword()),
        ], now()->addMinute());

        return $token;
    }

    public function consumir(string $token, string $estado): ?array
    {
        return Cache::lock($this->chave($token).':lock', 5)->block(2, function () use ($token, $estado) {
            $dados = Cache::get($this->chave($token));
            if (! is_array($dados) || ! hash_equals($dados['estado'], $estado)) {
                return null;
            }
            Cache::forget($this->chave($token));

            return $dados;
        });
    }

    public function origemAtiva(string $sessao, int $atorId): bool
    {
        if (config('session.driver') !== 'database') {
            return true;
        }

        $linha = DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
            ->where('id', $sessao)
            ->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime', 120))->timestamp)
            ->first(['payload']);
        if ($linha === null || ! is_string($payload = base64_decode($linha->payload, true))) {
            return false;
        }
        try {
            if (config('session.encrypt')) {
                $payload = \Illuminate\Support\Facades\Crypt::decrypt($payload);
            }
            $dados = @unserialize($payload, ['allowed_classes' => false]);
        } catch (\Throwable) {
            return false;
        }

        // ResolveAccountContext pode apresentar o dono ao domínio legado. user_id da linha é
        // metadado; a identidade real do login permanece no payload do guard web.
        return is_array($dados) && (int) ($dados[\Illuminate\Support\Facades\Auth::guard('web')->getName()] ?? 0) === $atorId;
    }

    public function encerrarOrigem(?string $sessao, int $atorId): void
    {
        if ($sessao !== null && config('session.driver') === 'database' && $this->origemAtiva($sessao, $atorId)) {
            DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
                ->where('id', $sessao)->delete();
        }
    }

    private function chave(string $token): string
    {
        return 'portal-api:login:'.hash('sha256', $token);
    }
}

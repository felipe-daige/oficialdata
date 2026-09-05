<?php

namespace App\Services\Consultas;

use App\Models\User;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Support\Cpf;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Guarda, por pouco tempo, a resposta de `/cpf3` comprada antes de o alvo existir.
 *
 * O navegador recebe só um token opaco. A ficha completa continua no servidor e só pode ser
 * reaproveitada pela mesma conta, CPF e aba. Ao executar, o token é ligado a um único lote; o job
 * lê a resposta daqui e passa pelo normalizador/comprovante normal da fonte, sem chamar o bot de
 * novo nem cobrar uma segunda vez.
 */
final class PreconsultaCpfStore
{
    private const TTL_MINUTOS = 120;

    private const TTL_VINCULADO_HORAS = 24;

    /** @param array<string, mixed> $raw */
    public function criar(User $user, string $cpf, string $tabId, array $raw): string
    {
        $token = Str::random(64);

        Cache::put($this->chave($token), [
            'owner_id' => (int) $user->accountOwner()->id,
            'cpf' => Cpf::digitos($cpf),
            'tab_id' => $tabId,
            'lote_id' => null,
            'status' => 'sucesso',
            'http_code' => 200,
            'raw' => $raw,
            'mensagem' => null,
            'billable' => true,
            'price' => null,
        ], now()->addMinutes(self::TTL_MINUTOS));

        return $token;
    }

    /** @return array<string, mixed>|null */
    public function obter(User $user, string $token, string $cpf, string $tabId, ?int $loteId = null): ?array
    {
        if (! $this->tokenValido($token)) {
            return null;
        }

        $entrada = Cache::get($this->chave($token));
        if (! is_array($entrada)
            || (int) ($entrada['owner_id'] ?? 0) !== (int) $user->accountOwner()->id
            || (string) ($entrada['cpf'] ?? '') !== Cpf::digitos($cpf)
            || ! hash_equals((string) ($entrada['tab_id'] ?? ''), $tabId)) {
            return null;
        }

        $vinculado = isset($entrada['lote_id']) ? (int) $entrada['lote_id'] : null;
        if ($vinculado !== null && ($loteId === null || $vinculado !== $loteId)) {
            return null;
        }

        return $entrada;
    }

    public function vincular(User $user, string $token, string $cpf, string $tabId, int $loteId): bool
    {
        if (! $this->tokenValido($token)) {
            return false;
        }

        return (bool) Cache::lock($this->chave($token).':lock', 10)->block(3, function () use (
            $user,
            $token,
            $cpf,
            $tabId,
            $loteId,
        ) {
            $entrada = $this->obter($user, $token, $cpf, $tabId, $loteId);

            // `obter(..., $loteId)` recusa entrada livre, então aceitamos os dois estados de forma
            // explícita: livre para vincular agora, ou já vinculada ao mesmo lote num retry HTTP.
            if ($entrada === null) {
                $livre = Cache::get($this->chave($token));
                if (! is_array($livre)
                    || (int) ($livre['owner_id'] ?? 0) !== (int) $user->accountOwner()->id
                    || (string) ($livre['cpf'] ?? '') !== Cpf::digitos($cpf)
                    || ! hash_equals((string) ($livre['tab_id'] ?? ''), $tabId)
                    || ($livre['lote_id'] ?? null) !== null) {
                    return false;
                }
                $entrada = $livre;
            }

            $entrada['lote_id'] = $loteId;
            Cache::put($this->chave($token), $entrada, now()->addHours(self::TTL_VINCULADO_HORAS));

            return true;
        });
    }

    public function liberar(User $user, string $token, int $loteId): void
    {
        if (! $this->tokenValido($token)) {
            return;
        }

        Cache::lock($this->chave($token).':lock', 10)->block(3, function () use ($user, $token, $loteId) {
            $entrada = Cache::get($this->chave($token));
            if (! is_array($entrada)
                || (int) ($entrada['owner_id'] ?? 0) !== (int) $user->accountOwner()->id
                || (int) ($entrada['lote_id'] ?? 0) !== $loteId) {
                return;
            }

            $entrada['lote_id'] = null;
            Cache::put($this->chave($token), $entrada, now()->addMinutes(self::TTL_MINUTOS));
        });
    }

    public function respostaParaLote(
        int $userId,
        string $token,
        string $cpf,
        string $tabId,
        int $loteId,
    ): ?RespostaProvider {
        $user = User::find($userId);
        if (! $user) {
            return null;
        }

        $entrada = $this->obter($user, $token, $cpf, $tabId, $loteId);
        if ($entrada === null) {
            return null;
        }

        return new RespostaProvider(
            (string) ($entrada['status'] ?? 'sucesso'),
            (int) ($entrada['http_code'] ?? 200),
            (array) ($entrada['raw'] ?? []),
            $entrada['mensagem'] ?? null,
            isset($entrada['billable']) ? (bool) $entrada['billable'] : null,
            isset($entrada['price']) ? (float) $entrada['price'] : null,
        );
    }

    private function chave(string $token): string
    {
        return 'consulta:preconsulta-cpf:'.hash('sha256', $token);
    }

    private function tokenValido(string $token): bool
    {
        return strlen($token) === 64 && ctype_alnum($token);
    }
}

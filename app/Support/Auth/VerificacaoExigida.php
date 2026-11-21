<?php

namespace App\Support\Auth;

use App\Models\User;
use App\Services\Admin\ComercialParametroService;

/**
 * Fonte única de "o que este usuário precisa confirmar antes de usar o /app".
 *
 * Celular: chave global `celular_obrigatorio`, exigência individual (`exige_celular_em`, usada no
 * piloto) ou suspeita. E-mail: só suspeita — fora dela o e-mail segue soft (ver docblock de User).
 * Spec: docs/plataforma/verificacao-celular.md.
 */
final class VerificacaoExigida
{
    /**
     * Prazo anunciado aos usuários antigos para confirmar o WhatsApp (decisão do Felipe em
     * 20/11/2026: 15 dias de aviso, depois a chave `celular_obrigatorio` é ligada à mão).
     * Sobrescrevível por `config('verificacao_celular.prazo')` sem arquivo de config novo.
     */
    public const PRAZO_PADRAO = '2026-12-05';

    public static function prazo(): \Carbon\CarbonImmutable
    {
        return \Carbon\CarbonImmutable::parse((string) config('verificacao_celular.prazo', self::PRAZO_PADRAO), 'America/Sao_Paulo');
    }

    /** Sem celular válido (vazio, fixo, lixo): preencher é obrigatório para todos, já. */
    public static function numero(User $user): bool
    {
        return ! \App\Support\TelefoneBr::ehCelular($user->telefone);
    }

    public static function celular(User $user): bool
    {
        if ($user->telefone_verificado_em !== null) {
            return false;
        }

        return $user->exige_celular_em !== null
            || $user->suspeita_em !== null
            || (int) app(ComercialParametroService::class)->valor('celular_obrigatorio') === 1;
    }

    public static function email(User $user): bool
    {
        return $user->suspeita_em !== null && $user->email_verified_at === null;
    }

    public static function pendente(User $user): bool
    {
        return self::numero($user) || self::celular($user) || self::email($user);
    }
}

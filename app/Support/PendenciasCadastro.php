<?php

namespace App\Support;

use App\Models\User;
use App\Rules\TelefoneBr;

/** Pendências pessoais, calculadas sem flag persistida nem bloqueio de acesso. */
final class PendenciasCadastro
{
    /** @return array<string, string> Campo do perfil => rótulo público. */
    public static function paraUsuario(?User $usuario): array
    {
        if (! $usuario) {
            return [];
        }

        $pendencias = [];
        foreach (['name' => 'Nome', 'sobrenome' => 'Sobrenome'] as $campo => $rotulo) {
            if (blank($usuario->{$campo})) {
                $pendencias[$campo] = $rotulo;
            }
        }

        $telefoneValido = filled($usuario->telefone);
        (new TelefoneBr)->validate('telefone', $usuario->telefone, function () use (&$telefoneValido) {
            $telefoneValido = false;
        });
        if (! $telefoneValido) {
            $pendencias['telefone'] = 'Telefone com DDD';
        }
        if (! Cpf::valido($usuario->cpf)) {
            $pendencias['cpf'] = 'CPF';
        }

        return $pendencias;
    }

    public static function doAtor(): array
    {
        $ator = app()->bound(AccountContext::class) ? app(AccountContext::class)->actor() : auth()->user();

        return self::paraUsuario($ator);
    }
}

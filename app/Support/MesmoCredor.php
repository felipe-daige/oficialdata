<?php

namespace App\Support;

use Illuminate\Support\Str;

final class MesmoCredor
{
    public static function chave(?string $nome): ?string
    {
        $chave = trim(preg_replace('/[^A-Z0-9]+/', ' ', strtoupper(Str::ascii($nome ?? ''))));
        $chave = preg_replace('/\bBCO\b/', 'BANCO', $chave);
        $chave = preg_replace('/(?:^| )(?:S A|SA|LTDA|ME|EPP|EIRELI)$/', '', $chave);

        return in_array($chave, ['BANCO', 'LOJA', 'LOJAS', 'FINANCEIRA'], true) || strlen(preg_replace('/[^A-Z]/', '', $chave)) < 4
            ? null : $chave;
    }

    public static function igual(?string $a, ?string $b): bool
    {
        $chave = self::chave($a);

        return $chave !== null && $chave === self::chave($b);
    }
}

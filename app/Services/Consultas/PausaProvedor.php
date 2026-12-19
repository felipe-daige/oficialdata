<?php

namespace App\Services\Consultas;

use App\Services\Consultas\Dto\RespostaProvider;

final class PausaProvedor
{
    public const MOTIVO = 'Consulta temporariamente indisponível. Nenhuma chamada foi feita.';

    public static function ativa(string $nome): bool
    {
        return config('consultas.provedores_ativos.'.strtolower(trim($nome)), true) === false;
    }

    public static function alguma(): bool
    {
        return in_array(false, config('consultas.provedores_ativos', []), true);
    }

    public static function recusa(): RespostaProvider
    {
        return new RespostaProvider('fatal', 0, [], self::MOTIVO, billable: false, price: 0.0);
    }
}

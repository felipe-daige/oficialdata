<?php

namespace App\Support\Admin;

use Illuminate\Http\RedirectResponse;

final class RedirecionamentoLegado
{
    public static function para(string $rota, array|int|string $parametros = []): RedirectResponse
    {
        session()->reflash();

        return redirect()->route($rota, $parametros);
    }
}

<?php

namespace App\Services\Api;

use App\Models\Account;

/** Compatibilidade com quem consulta o consumo diário. */
class CartorioIsentoHoje
{
    public function valor(Account $conta): float
    {
        return app(TetoCartorioParceiro::class)->liberadoHoje($conta);
    }
}

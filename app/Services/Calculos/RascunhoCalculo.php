<?php

namespace App\Services\Calculos;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Controle de concorrência compartilhado; os motores e os resultados continuam separados. */
class RascunhoCalculo
{
    public static function conferirRevisao(Model $modelo, Request $request): void
    {
        $request->validate(['revisao' => ['required', 'integer', 'min:0']]);
        abort_if((int) $modelo->revisao !== $request->integer('revisao'), 409,
            'Este cálculo foi alterado em outra aba. Reabra-o antes de continuar.');
    }

    public static function concluir(Model $modelo): void
    {
        $modelo->rascunho = null;
        $modelo->revisao = (int) $modelo->revisao + 1;
    }
}

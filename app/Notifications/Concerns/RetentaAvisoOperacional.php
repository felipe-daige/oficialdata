<?php

namespace App\Notifications\Concerns;

/** Usa os jobs por canal já criados pelo Laravel; não cria outra fila ou caixa de avisos. */
trait RetentaAvisoOperacional
{
    public int $tries = 3;

    public function backoff(): array
    {
        return [60, 300];
    }
}

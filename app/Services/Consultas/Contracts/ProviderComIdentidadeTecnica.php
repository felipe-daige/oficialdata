<?php

namespace App\Services\Consultas\Contracts;

/** Identidade opaca de consulta sem documento pessoal, usada só na deduplicação de saúde. */
interface ProviderComIdentidadeTecnica
{
    public function identidadeObservacao(string $slug, array $params): string;
}

<?php

namespace App\Services\Consultas\Contracts;

/** Certidão por documento: não oferece paginação nem movimentações processuais. */
interface FonteCertidaoPorParte extends Fonte
{
    public function paramsParaParte(array $alvo, string $tribunal): array;

    public function vereditoDe(array $bloco): string;

    /** @return list<string> Números CNJ canônicos, sem homônimos. */
    public function processosDe(array $bloco): array;
}

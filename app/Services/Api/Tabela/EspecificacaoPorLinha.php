<?php

namespace App\Services\Api\Tabela;

/** Spec de família que vira uma API por linha de `config/api_tribunais.php`. */
interface EspecificacaoPorLinha
{
    public function comLinha(LinhaApiTribunal $linha): static;
}

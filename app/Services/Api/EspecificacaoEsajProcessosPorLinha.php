<?php

namespace App\Services\Api;

use App\Services\Api\Tabela\EspecificacaoPorLinha;
use App\Services\Api\Tabela\LeLinhaDoTribunal;

/** Processos no e-SAJ de um tribunal e grau, cadastrado em `config/api_tribunais.php`. */
class EspecificacaoEsajProcessosPorLinha extends EspecificacaoEsajProcessos implements EspecificacaoPorLinha
{
    use LeLinhaDoTribunal;

    protected function notasDoTribunal(): array
    {
        return $this->linha()->notas;
    }
}

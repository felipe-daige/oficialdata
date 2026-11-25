<?php

namespace App\Services\Api;

use App\Services\Api\Tabela\EspecificacaoPorLinha;
use App\Services\Api\Tabela\LeLinhaDoTribunal;

/** Processos no PJe de um tribunal e grau, cadastrado em `config/api_tribunais.php`. */
class EspecificacaoPjeProcessosPorLinha extends EspecificacaoPjeProcessos implements EspecificacaoPorLinha
{
    use LeLinhaDoTribunal;

    /** A base deriva `{tribunal}_pje_{grau}_grau`; a linha só vence quando foge do padrão. */
    public function chaveFonte(): ?string
    {
        return $this->linha()->chaveFonte ?? parent::chaveFonte();
    }

    protected function notasDoTribunal(): array
    {
        return $this->linha()->notas;
    }
}

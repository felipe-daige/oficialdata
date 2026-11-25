<?php

namespace App\Services\Api;

use App\Services\Api\Tabela\EspecificacaoPorLinha;
use App\Services\Api\Tabela\LeLinhaDoTribunal;

/** Processos no eproc de um tribunal e grau, cadastrado em `config/api_tribunais.php`. */
class EspecificacaoEprocProcessosPorLinha extends EspecificacaoEprocProcessos implements EspecificacaoPorLinha
{
    use LeLinhaDoTribunal;

    /** A base herda a derivação do e-SAJ; no eproc a chave é `{tribunal}_eproc_{grau}_grau`. */
    public function chaveFonte(): ?string
    {
        return $this->linha()->chaveFonte
            ?? sprintf('%s_eproc_%s_grau', $this->tribunal(), $this->grau() === 2 ? 'segundo' : 'primeiro');
    }

    protected function notasDoTribunal(): array
    {
        return array_merge($this->notasDoEproc(), $this->linha()->notas);
    }
}

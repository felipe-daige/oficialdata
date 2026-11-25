<?php

namespace App\Services\Api;

use App\Services\Api\Tabela\EspecificacaoPorLinha;
use App\Services\Api\Tabela\LeLinhaDoTribunal;
use App\Services\Api\Tabela\LinhaApiTribunal;
use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\FonteRegistry;
use InvalidArgumentException;

/**
 * Acervo de processos que não é família (TRF1, TRF4, TJMT, TJRR): o bloco tem a mesma forma do PJe
 * (medido em 21/11/2026), mas a chave da fonte e o slug não se derivam, e alguns acervos entregam
 * campos diferentes, que a linha declara em `campos`.
 */
class EspecificacaoProcessosAvulsaPorLinha extends EspecificacaoPjeProcessos implements EspecificacaoPorLinha
{
    use LeLinhaDoTribunal {
        comLinha as private comLinhaDaTabela;
    }

    public function comLinha(LinhaApiTribunal $linha): static
    {
        if ($linha->chaveFonte === null || $linha->slug === null) {
            throw new InvalidArgumentException(
                "Linha avulsa de {$linha->tribunal} em config/api_tribunais.php precisa de `chave_fonte` e `slug`."
            );
        }

        return $this->comLinhaDaTabela($linha);
    }

    public function chaveFonte(): ?string
    {
        return $this->linha()->chaveFonte;
    }

    public function nome(): string
    {
        $fonte = app(FonteRegistry::class)->get((string) $this->chaveFonte());
        $graus = $fonte instanceof FonteProcessual ? $fonte->grausAtendidos() : [$this->grau()];

        return count(array_unique($graus)) > 1
            ? sprintf('Processos judiciais: %s (1º e 2º grau)', strtoupper($this->tribunal()))
            : parent::nome();
    }

    public function camposResposta(): array
    {
        return $this->linha()->campos !== [] ? $this->linha()->campos : parent::camposResposta();
    }

    protected function notasDoTribunal(): array
    {
        return $this->linha()->notas;
    }
}

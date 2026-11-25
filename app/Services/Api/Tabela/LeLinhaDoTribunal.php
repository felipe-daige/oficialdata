<?php

namespace App\Services\Api\Tabela;

use LogicException;

/**
 * O que é IGUAL em toda família por linha: identidade do tribunal, porta e os dois overrides.
 *
 * `slug` e `chave_fonte` da linha vencem a derivação da família só quando o acervo foge do padrão
 * (ex.: TRF2 por seção judiciária, `trf2_eproc_es_primeiro_grau`).
 */
trait LeLinhaDoTribunal
{
    private ?LinhaApiTribunal $linha = null;

    public function comLinha(LinhaApiTribunal $linha): static
    {
        $copia = clone $this;
        $copia->linha = $linha;

        return $copia;
    }

    protected function linha(): LinhaApiTribunal
    {
        return $this->linha ?? throw new LogicException(static::class.' usada sem linha de config/api_tribunais.php.');
    }

    public function slug(): string
    {
        return $this->linha()->slug ?? parent::slug();
    }

    public function chaveFonte(): ?string
    {
        return $this->linha()->chaveFonte ?? parent::chaveFonte();
    }

    /** Aberta só com prova registrada; dependendo de sessão humana, só com `sessao_liberada` na linha. */
    public function integravel(): bool
    {
        return $this->linha()->aberta && ($this->linha()->sessao === null || $this->linha()->sessaoLiberada);
    }

    protected function tribunal(): string
    {
        return $this->linha()->tribunal;
    }

    protected function uf(): string
    {
        return $this->linha()->uf;
    }

    protected function estadoPorExtenso(): string
    {
        return $this->linha()->estado;
    }

    protected function grau(): int
    {
        return $this->linha()->grau;
    }

    protected function siteOrgao(): ?string
    {
        return $this->linha()->site;
    }
}

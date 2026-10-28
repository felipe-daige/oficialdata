<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\FonteRegistry;

/**
 * Catalogo cuja disponibilidade e fixada pelo teste: o ambiente de teste so deixa `cadastro`
 * pronta, entao toda outra fonte cairia em `indisponivel` e o gate nao seria exercitado.
 * So `chavesDisponiveis` e trocada; sensivel, requisitos e repasse seguem a regra real.
 */
function catalogoComDisponiveis(array $chaves): CatalogoFontesAvulsas
{
    return new class(app(FonteRegistry::class), $chaves) extends CatalogoFontesAvulsas
    {
        public function __construct(FonteRegistry $registry, private array $fixas)
        {
            parent::__construct($registry);
        }

        public function chavesDisponiveis(?string $tipoPessoa = null, ?int $userId = null): array
        {
            return $this->fixas;
        }
    };
}

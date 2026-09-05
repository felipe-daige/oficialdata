<?php

namespace App\Services\Consultas\Manifesto;

/**
 * Um código que ESTA fonte pode devolver, com a regra de dinheiro junto — é o que a doc da
 * InfoSimples não publica (`contrato-fonte-comercial.md` §"Catálogo de códigos").
 */
final class ManifestoCodigo
{
    public function __construct(
        public readonly int $codigo,
        /** `sucesso` · `nao_encontrado` · `indeterminado` · `erro_participante` · `retry` · `fatal`. */
        public readonly string $classe,
        /** O que o código significa NESTA fonte (o `620` do gov.br ≠ o `620` da Receita). */
        public readonly string $significado,
        /** O valor volta ao saldo do cliente? */
        public readonly bool $estorna,
        /** O motor re-tenta sozinho? */
        public readonly bool $retenta,
    ) {}

    /** @return array<string, mixed> */
    public function paraArray(): array
    {
        return [
            'codigo' => $this->codigo,
            'classe' => $this->classe,
            'significado' => $this->significado,
            'estorna' => $this->estorna,
            'retenta' => $this->retenta,
        ];
    }
}

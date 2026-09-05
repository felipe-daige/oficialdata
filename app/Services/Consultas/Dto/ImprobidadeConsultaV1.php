<?php

namespace App\Services\Consultas\Dto;

final class ImprobidadeConsultaV1
{
    private function __construct(
        public readonly string $documento,
        /** 'F' (CPF) ou 'J' (CNPJ). */
        public readonly string $tipoPessoa,
    ) {}

    public static function de(string $documento, string $tipoPessoa): self
    {
        $doc = preg_replace('/\D/', '', $documento);
        $tipo = in_array($tipoPessoa, ['F', 'J'], true) ? $tipoPessoa : (strlen($doc) === 14 ? 'J' : 'F');

        return new self($doc, $tipo);
    }
}

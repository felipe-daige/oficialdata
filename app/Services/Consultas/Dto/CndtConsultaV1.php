<?php

namespace App\Services\Consultas\Dto;

/**
 * DTO de ENTRADA da fonte `cndt` — o `entradaDto` do manifesto (vira a seção "parâmetros" da doc
 * e o schema de request). A CNDT pede só um documento: CPF (11) ou CNPJ (14).
 */
final class CndtConsultaV1
{
    private function __construct(
        /** Somente dígitos. */
        public readonly string $documento,
        /** `PF` | `PJ`. */
        public readonly string $tipoPessoa,
    ) {}

    /**
     * @param  array{cnpj?:string, cpf?:string, documento?:string, tipo_pessoa?:string}  $alvo
     */
    public static function de(array $alvo): self
    {
        $documento = preg_replace('/\D/', '', (string) ($alvo['cnpj'] ?? $alvo['cpf'] ?? $alvo['documento'] ?? ''));

        $tipo = strtoupper((string) ($alvo['tipo_pessoa'] ?? ''));
        if ($tipo !== 'PF' && $tipo !== 'PJ') {
            $tipo = strlen($documento) === 11 ? 'PF' : 'PJ';
        }

        return new self($documento, $tipo);
    }

    public function documentoValido(): bool
    {
        return strlen($this->documento) === 11 || strlen($this->documento) === 14;
    }
}

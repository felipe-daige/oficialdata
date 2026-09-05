<?php

namespace App\Services\Consultas\Dto;

/**
 * DTO de ENTRADA das fontes de sanção da CGU no ramo `portal_transparencia` — o `entradaDto` do
 * manifesto (vira a seção "parâmetros" da doc). A API pede só um documento.
 */
final class SancaoCguConsultaV1
{
    private function __construct(
        /** Somente dígitos. */
        public readonly string $documento,
        /** `PF` | `PJ`. */
        public readonly string $tipoPessoa,
    ) {}

    /**
     * @param  array{cnpj?:string, cpf?:string, documento?:string, tipo_pessoa?:string}  $params
     */
    public static function de(array $params): self
    {
        $doc = preg_replace('/\D/', '', (string) ($params['cnpj'] ?? $params['cpf'] ?? $params['documento'] ?? ''));

        $tipo = strtoupper((string) ($params['tipo_pessoa'] ?? ''));
        if ($tipo !== 'PF' && $tipo !== 'PJ') {
            $tipo = strlen($doc) === 11 ? 'PF' : 'PJ';
        }

        return new self($doc, $tipo);
    }

    public function documentoValido(): bool
    {
        return strlen($this->documento) === 11 || strlen($this->documento) === 14;
    }
}

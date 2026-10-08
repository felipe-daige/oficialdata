<?php

namespace App\Services\Consultas\Dto;

use App\Support\Documento;

/** Entrada do emissor automático TJTO; nome real obrigatório para a consulta local. */
final readonly class TjtoCertidaoConsultaV1
{
    public function __construct(public string $documento, public string $nome) {}

    public static function de(array $alvo): self
    {
        return new self(
            Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cnpj'] ?? $alvo['cpf'] ?? '')) ?? '',
            trim((string) ($alvo['razao_social'] ?? '')) ?: trim((string) ($alvo['nome'] ?? '')),
        );
    }

    public function tipoPessoa(): string
    {
        return strlen($this->documento) === 11 ? 'PF' : 'PJ';
    }

    public function valida(): bool
    {
        return ctype_digit($this->documento) && Documento::valido($this->documento) && mb_strlen($this->nome) >= 3
            && mb_strlen($this->nome) <= 200;
    }
}

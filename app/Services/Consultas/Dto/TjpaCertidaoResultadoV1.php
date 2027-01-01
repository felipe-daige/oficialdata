<?php

namespace App\Services\Consultas\Dto;

final readonly class TjpaCertidaoResultadoV1
{
    public function __construct(
        public string $status,
        public ?bool $nadaConsta,
        public ?bool $processoEncontrado,
        public ?int $prazoDiasUteis,
        public ?string $mensagem,
        public ?string $codigo = null,
        public ?string $emissao = null,
        public ?string $validade = null,
        public ?string $pdfBase64 = null,
    ) {}

    public static function indisponivel(?string $mensagem): self
    {
        return new self('INDISPONIVEL', null, null, null, $mensagem);
    }

    public function bloco(): array
    {
        return [
            'status' => $this->status,
            'nada_consta' => $this->nadaConsta,
            'processo_encontrado' => $this->processoEncontrado,
            'prazo_dias_uteis' => $this->prazoDiasUteis,
            'mensagem' => $this->mensagem,
            'certidao_codigo' => $this->codigo,
            'emissao_data' => $this->emissao,
            'data_validade' => $this->validade,
            'comprovante_bytes_base64' => $this->pdfBase64,
        ];
    }
}

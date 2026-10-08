<?php

namespace App\Services\Consultas\Dto;

/** Saída versionada: campos não lidos são null; veredito vem do documento oficial. */
final readonly class TjtoCertidaoResultadoV1
{
    public function __construct(
        public ?string $documento,
        public ?int $grau,
        public ?string $tipo,
        public ?string $codigo,
        public ?string $emissao,
        public ?int $validadeDias,
        public ?string $veredito,
    ) {}

    public function paraArray(): array
    {
        return [
            'versao' => 'v1', 'tribunal' => 'TJTO', 'documento_certidao' => $this->documento,
            'grau' => $this->grau, 'tipo' => $this->tipo, 'certidao_codigo' => $this->codigo,
            'emissao_data' => $this->emissao, 'validade_dias' => $this->validadeDias,
            'veredito' => $this->veredito, 'nada_consta' => $this->veredito === null ? null : $this->veredito === 'NEGATIVA',
            'acervos' => ['eproc'], 'fluxo' => 'automatico', 'polo' => 'passivo',
        ];
    }
}

<?php

namespace App\Services\Consultas\PjeCertidoes;

use App\Services\Consultas\Tjrj\CertidaoTjrjDocumento;

/**
 * "Certidão de Ações Trabalhistas" do TRT21 (`apps.trt21.jus.br/certidao-web`), PDF que pesquisa o
 * físico (SAP1/SAP2) e o PJe de 1º e 2º grau. Medido em 2026-09-28: BB "CONSTAM … Total de Ações:
 * 280"; CNPJ da casa "NÃO CONSTAM". Número, emissão, validade (30 dias) e código de autenticidade
 * impressos.
 */
final class CeatTrt21Documento
{
    private function __construct(private string $texto) {}

    public static function dePdf(string $pdf): self
    {
        try {
            $texto = $pdf !== '' ? CertidaoTjrjDocumento::de($pdf)->texto() : '';
        } catch (\Throwable) {
            $texto = '';
        }

        return self::deTexto($texto);
    }

    public static function deTexto(string $texto): self
    {
        return new self((string) preg_replace('/\s+/u', ' ', $texto));
    }

    public function ehCertidao(): bool
    {
        return $this->numero() !== null && str_contains($this->texto, 'CERTIFICA-SE');
    }

    public function veredito(): ?string
    {
        return match (true) {
            (bool) preg_match('/N.{1,2}O CONSTAM/u', $this->texto) => CeatPjeDocumento::NEGATIVA,
            (bool) preg_match('/\bCONSTAM\b/u', $this->texto) => CeatPjeDocumento::POSITIVA,
            default => null,
        };
    }

    public function numero(): ?string
    {
        return preg_match('#Certid.{1,2}o n.{1,2}:\s*(\d+/\d{4})#u', $this->texto, $m) ? $m[1] : null;
    }

    public function codigo(): ?string
    {
        return preg_match('/informando o c.{1,2}digo\s*([0-9A-F]{8,})/u', $this->texto, $m) ? $m[1] : null;
    }

    public function emissao(): ?string
    {
        return preg_match('#Emiss.{1,2}o:\s*(\d{2}/\d{2}/\d{4})#u', $this->texto, $m) ? $m[1] : null;
    }

    public function validade(): ?string
    {
        return preg_match('#V.{1,2}lida at.{1,2}:\s*(\d{2}/\d{2}/\d{4})#u', $this->texto, $m) ? $m[1] : null;
    }

    public function documento(): ?string
    {
        return preg_match('#(?:CPF|CNPJ):\s*([\d./-]{11,18})#u', $this->texto, $m) ? (preg_replace('/\D/', '', $m[1]) ?: null) : null;
    }

    public function totalDeclarado(): ?int
    {
        return preg_match('/Total de A.{1,4}es:\s*(\d+)/u', $this->texto, $m) ? (int) $m[1] : null;
    }

    /** @return list<string> */
    public function processos(): array
    {
        preg_match_all('/\b\d{7}-\d{2}\.\d{4}\.\d\.\d{2}\.\d{4}\b/', $this->texto, $m);

        return array_values(array_unique($m[0]));
    }
}

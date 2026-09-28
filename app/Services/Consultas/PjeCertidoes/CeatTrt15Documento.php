<?php

namespace App\Services\Consultas\PjeCertidoes;

use App\Services\Consultas\Tjrj\CertidaoTjrjDocumento;

/**
 * CEAT do TRT15 (Campinas), sistema próprio `ceat.trt15.jus.br` — PDF que pesquisa os acervos
 * FÍSICO e ELETRÔNICO de 1ª e 2ª instâncias. Medido em 2026-09-28: BB positiva ("foram encontrados
 * os seguintes processos", 164 páginas), CNPJ da casa negativa ("não existe ação tramitando").
 * Validade impressa ("Certidão válida até"), código verificador no formato `6-09430-00002-…`.
 * É o MESMO documento que a revenda arquivava (comprovantes de 2026-09-24).
 */
final class CeatTrt15Documento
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
            (bool) preg_match('/n.{1,2}o existe a.{1,4}o tramitando/u', $this->texto) => CeatPjeDocumento::NEGATIVA,
            (bool) preg_match('/foram encontrados os seguintes processos/u', $this->texto) => CeatPjeDocumento::POSITIVA,
            default => null,
        };
    }

    public function numero(): ?string
    {
        return preg_match('#Certid.{1,2}o N.{1,2}\s*(\d+/\d{4})#u', $this->texto, $m) ? $m[1] : null;
    }

    public function codigo(): ?string
    {
        return preg_match('/verificador:\s*([\d-]{10,})/u', $this->texto, $m) ? $m[1] : null;
    }

    public function validade(): ?string
    {
        return preg_match('#v.{1,2}lida at.{1,2}:\s*(\d{2}/\d{2}/\d{4})#u', $this->texto, $m) ? $m[1] : null;
    }

    public function documento(): ?string
    {
        return preg_match('#termos digitados - (?:CPF|CNPJ):\s*([\d./-]{11,18})#u', $this->texto, $m) ? (preg_replace('/\D/', '', $m[1]) ?: null) : null;
    }

    /** @return list<string> */
    public function processos(): array
    {
        preg_match_all('/\b\d{7}-\d{2}\.\d{4}\.\d\.\d{2}\.\d{4}\b/', $this->texto, $m);

        return array_values(array_unique($m[0]));
    }
}

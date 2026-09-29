<?php

namespace App\Services\Consultas\Trf6;

use App\Support\Documento;

/**
 * Leitura de UMA folha da certidão do TRF6 (Justiça Federal de Minas Gerais) — a do PJe ou a do
 * eproc, que têm redação quase igual e rodapé diferente. Texto do `pdftotext` do nó de RPA.
 *
 * Medido em 2026-09-28 (fixtures em `tests/Fixtures/Trf6/`):
 *
 *   PJe   → "CERTIDÃO JUDICIAL CRIMINAL NEGATIVA 17572688/2026" (a cível sai sem "NEGATIVA") · "Certidão: 17572688" ·
 *           "Código de Validação: 2B5D F575 6E55 …" · "(Sistema Processual PJe e sistemas legados …)"
 *   eproc → "N. 4709117/2026" · "NÚMERO DA CERTIDÃO: 4709117" · "CÓDIGO DE VALIDAÇÃO: 01M3-MM7Q-…" ·
 *           "(Sistema Processual eproc)"
 *
 * Os dois portais só emitem NEGATIVA pela internet — havendo registro, abrem pedido de análise e
 * não há folha. Então o veredito lido aqui é "a folha é a negativa?" e nada além: uma folha sem a
 * frase "NÃO CONSTAM" é ilegível, nunca positiva.
 */
final class CertidaoTrf6Documento
{
    public const PJE = 'pje';

    public const EPROC = 'eproc';

    private function __construct(private string $texto) {}

    public static function deTexto(string $texto): self
    {
        return new self(preg_replace('/[ \t]+/u', ' ', $texto) ?? $texto);
    }

    public function vazio(): bool
    {
        return trim($this->texto) === '';
    }

    /** A frase da negativa, com a quebra de linha que o `pdftotext` põe entre "NÃO" e "CONSTAM". */
    public function negativa(): bool
    {
        return (bool) preg_match('/abaixo indicados,\s*N[ÃA]O\s+CONSTAM\b/iu', $this->texto);
    }

    /** De qual portal é a folha, pelo que ela declara ter consultado. */
    public function sistema(): ?string
    {
        return match (true) {
            (bool) preg_match('/\(Sistema Processual PJe/u', $this->texto) => self::PJE,
            (bool) preg_match('/\(Sistema Processual eproc\)/u', $this->texto) => self::EPROC,
            default => null,
        };
    }

    /** "17572688/2026" (PJe) ou "4709117/2026" (eproc). */
    public function numero(): ?string
    {
        if (preg_match('/CERTID[ÃA]O JUDICIAL[^\n]*?\s(\d{6,}\/\d{4})/u', $this->texto, $m)
            || preg_match('/\bN\.\s*(\d{5,}\/\d{4})/u', $this->texto, $m)) {
            return $m[1];
        }

        return preg_match('/(?:N[ÚU]MERO DA CERTID[ÃA]O|Certid[ãa]o):\s*(\d{5,})/u', $this->texto, $m) ? $m[1] : null;
    }

    public function codigoValidacao(): ?string
    {
        return preg_match('/C[ÓO]DIGO DE VALIDA[ÇC][ÃA]O:\s*([0-9A-Z][0-9A-Z \-]{10,}[0-9A-Z])/iu', $this->texto, $m)
            ? trim(preg_replace('/\s+/', ' ', $m[1]) ?? $m[1])
            : null;
    }

    /** "28/09/2026". */
    public function emissao(): ?string
    {
        return preg_match('/Certid[ãa]o emitida em\s*(\d{2}\/\d{2}\/\d{4})/iu', $this->texto, $m) ? $m[1] : null;
    }

    /** O CPF/CNPJ que a folha cita, só dígitos. */
    public function documento(): ?string
    {
        return preg_match('/\b(?:CPF\/CNPJ|CPF|CNPJ)\s*n\.\s*([\d.\/-]{11,18})/iu', $this->texto, $m)
            ? Documento::normalizar(rtrim($m[1], '.'))
            : null;
    }
}

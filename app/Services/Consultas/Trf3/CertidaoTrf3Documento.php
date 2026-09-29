<?php

namespace App\Services\Consultas\Trf3;

use App\Support\Documento;

/**
 * Leitura da certidão judicial do TRF3 (Justiça Federal da 3ª Região — SP e MS), a partir do texto
 * da página da certidão que o robô imprimiu (`docker/rpa/src/trf3/certidao.js`).
 *
 * Frases medidas em 2026-09-28 (fixtures em `tests/Fixtures/Trf3/`):
 *
 *   "… abaixo indicados, NÃO CONSTAM, até a presente data e hora, PROCESSOS de classes CÍVEIS …"
 *   "… abaixo indicados, CONSTAM, até a presente data e hora, PROCESSOS de classes CÍVEIS …"
 *
 * e, na positiva, um bloco por processo: `N. Registro n. …`, `Classe:`, `Situação:`, `Vara:`,
 * `Juízo:`, `Tipo de Parte:`.
 *
 * 🔴 O veredito sai da frase ancorada em "abaixo indicados,", nunca de um `CONSTAM` solto: a palavra
 * aparece nas duas redações, e só o que vem logo depois da vírgula distingue uma da outra.
 */
final class CertidaoTrf3Documento
{
    public const NEGATIVA = 'NEGATIVA';

    public const POSITIVA = 'POSITIVA';

    private function __construct(private string $texto) {}

    public static function deTexto(string $texto): self
    {
        return new self(preg_replace('/[ \t]+/u', ' ', $texto) ?? $texto);
    }

    public function veredito(): ?string
    {
        if (! preg_match('/abaixo indicados,\s*(N[ÃA]O\s+)?CONSTAM\b/iu', $this->texto, $m)) {
            return null;
        }

        return trim($m[1] ?? '') !== '' ? self::NEGATIVA : self::POSITIVA;
    }

    /** "2026/000006723739". */
    public function numero(): ?string
    {
        return preg_match('/\bN\.\s*(\d{4}\/\d{6,})/u', $this->texto, $m) ? $m[1] : null;
    }

    /** "2ECA2913FE9DFA29" — o que o site de autenticidade pede. */
    public function codigoSeguranca(): ?string
    {
        return preg_match('/c[óo]digo de seguran[çc]a\s+([0-9A-F]{8,})/iu', $this->texto, $m) ? strtoupper($m[1]) : null;
    }

    /** "28/09/2026". */
    public function emissao(): ?string
    {
        return preg_match('/Certid[ãa]o emitida em:?\s*(\d{2}\/\d{2}\/\d{4})/iu', $this->texto, $m) ? $m[1] : null;
    }

    /** "Regional", "Seção Judiciária …" — o recorte que o documento declara. */
    public function abrangencia(): ?string
    {
        return preg_match('/Abrang[êe]ncia\s*-\s*([^\n]+)/iu', $this->texto, $m) ? trim($m[1]) : null;
    }

    /** O CPF/CNPJ que a certidão cita, só dígitos. */
    public function documento(): ?string
    {
        return preg_match('/\b(?:CPF|CNPJ)\s*n[º°o]\.?\s*([\d.\/-]{11,18})/iu', $this->texto, $m)
            ? Documento::normalizar($m[1])
            : null;
    }

    /** O nome que o tribunal resolveu pelo documento. */
    public function nome(): ?string
    {
        return preg_match('/contra:\s*(.+?)\s+ou\s+(?:CPF|CNPJ)\b/isu', $this->texto, $m) ? trim($m[1]) : null;
    }

    /**
     * Um texto por processo, no formato do card: número · classe · situação · juízo · parte.
     *
     * @return list<string>
     */
    public function processos(): array
    {
        preg_match_all(
            '/Registro n\.\s*([\d.\-]+)\s+Classe:\s*([^\n]+?)\s+Situa[çc][ãa]o:\s*([^\n]+?)\s+Vara:\s*[^\n]*?\s+Ju[íi]zo:\s*([^\n]+?)\s+Tipo de Parte:\s*([^\n]+)/iu',
            $this->texto,
            $blocos,
            PREG_SET_ORDER,
        );

        return array_map(
            fn (array $b) => trim($b[1]).' · '.trim($b[2]).' · '.trim($b[3]).' · '.trim($b[4]).' · '.trim($b[5]),
            $blocos,
        );
    }
}

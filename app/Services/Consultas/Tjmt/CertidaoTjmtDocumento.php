<?php

namespace App\Services\Consultas\Tjmt;

/**
 * Texto de uma certidão online do SEC/TJMT → o que ela afirma. Puro: o texto vem do `PdfTexto`.
 *
 * Três redações medidas em 2026-10-15 (docs/provedores/tjmt/certidoes-sec.md):
 * - 1º grau: "CERTIDÃO DE DISTRIBUIÇÃO DE PROCESSOS DE 1º GRAU · Nº: 26743377 · NADA CONSTA nos registros de
 *   PROCESSOS CÍVEIS, EM ANDAMENTO, como RÉU, até a data de … em DESFAVOR de: NOME CPF …";
 * - 2º grau: "Certidão de Distribuição SEGUNDO GRAU · Nº DA CERTIDÃO: 317750/2026 · NADA CONSTA referente a
 *   processos Criminais … Senhor(a) NOME, portador(a) do CPF …";
 * - eleitoral: "… PARA FINS ELEITORAIS …", com "CONSTAM processos" na positiva do 1º grau.
 *
 * 🔴 O 2º grau chegou a emitir com o nome EM BRANCO ("Senhor(a) , portador") — `nome()` devolve vazio
 * e quem confere trata como divergente.
 */
final class CertidaoTjmtDocumento
{
    public const NEGATIVA = 'NEGATIVA';

    public const POSITIVA = 'POSITIVA';

    private string $texto;

    private function __construct(string $texto)
    {
        $this->texto = trim((string) preg_replace('/\s+/u', ' ', $texto));
    }

    public static function doTexto(string $texto): self
    {
        return new self($texto);
    }

    public function grau(): ?int
    {
        if (preg_match('/SEGUNDO\s+GRAU/iu', $this->texto)) {
            return 2;
        }

        return preg_match('/1º\s+GRAU/iu', $this->texto) ? 1 : null;
    }

    public function tipo(): ?string
    {
        if (preg_match('/PARA\s+FINS\s+ELEITORAIS/iu', $this->texto)) {
            return 'eleitoral';
        }

        $civel = (bool) preg_match('/PROCESSOS\s+C[ÍI]VEIS/iu', $this->texto);
        $criminal = (bool) preg_match('/PROCESSOS\s+CRIMINAIS/iu', $this->texto);

        return match (true) {
            $civel && ! $criminal => 'civel',
            $criminal && ! $civel => 'criminal',
            default => null,
        };
    }

    public function veredito(): ?string
    {
        if (preg_match('/\bCONSTAM\s+processos/iu', $this->texto)) {
            return self::POSITIVA;
        }

        return preg_match('/NADA\s+CONSTA/iu', $this->texto) ? self::NEGATIVA : null;
    }

    public function numero(): ?string
    {
        if (preg_match('/Nº\s+DA\s+CERTIDÃO:\s*(\d+\/\d{4})/iu', $this->texto, $m)) {
            return $m[1];
        }

        return preg_match('/Nº:\s*(\d+)/u', $this->texto, $m) ? $m[1] : null;
    }

    public function cpf(): ?string
    {
        return preg_match('/(\d{3})\.(\d{3})\.(\d{3})-(\d{2})/u', $this->texto, $m) ? $m[1].$m[2].$m[3].$m[4] : null;
    }

    public function nome(): string
    {
        foreach ([
            '/DESFAVOR\s+de:\s*(.+?)\s+CPF\s/u',
            '/seja\s+RÉU:\s*(.+?)\s+\d{3}\.\d{3}\.\d{3}-\d{2}/u',
            '/Senhor\(a\)\s*(.*?)\s*,\s*portador/u',
        ] as $padrao) {
            if (preg_match($padrao, $this->texto, $m)) {
                return trim($m[1]);
            }
        }

        return '';
    }

    public function dataReferencia(): ?string
    {
        return preg_match('/até\s+a\s+data\s+de\s+(\d{2}\/\d{2}\/\d{4})/iu', $this->texto, $m) ? $m[1] : null;
    }

    /** @return array{dias: int, uteis: bool}|null */
    public function validade(): ?array
    {
        if (preg_match('/validade\s+de\s+até\s+(\d+)\s*\([^)]*\)\s*dias\s+úteis/iu', $this->texto, $m)) {
            return ['dias' => (int) $m[1], 'uteis' => true];
        }

        return preg_match('/v[aá]lid[oa]\s+por\s+(\d+)\s*\(/iu', $this->texto, $m) ? ['dias' => (int) $m[1], 'uteis' => false] : null;
    }

    public function quantidadeProcessos(): int
    {
        return (int) preg_match_all('/Processo:\s*\d{7}-\d{2}\.\d{4}\./u', $this->texto);
    }
}

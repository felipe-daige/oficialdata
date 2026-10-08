<?php

namespace App\Services\Consultas\Mte;

use App\Support\Documento;

/**
 * Leitura da Certidão de Débitos Trabalhistas que o eProcesso da SIT/MTE emite em
 * `eprocesso.sit.trabalho.gov.br/Certidao/Emitir` (multas da fiscalização do trabalho).
 *
 * Medido em 2026-09-28 sobre PDFs reais (docs/provedores/mte/mte-certidao.md): positiva de CNPJ com
 * anexo de 2 processos, negativa de CNPJ e negativa de CPF. O texto chega pronto do atendente
 * (`pdftotext -layout` no `rpa-1`), porque a imagem de produção não tem `pdftotext`.
 *
 * 🔴 **Veredito exige título E frase de acordo.** O título diz `POSITIVA`/`NEGATIVA`; a frase
 * certifica que "nesta data, CONSTAM" ou "NÃO CONSTAM débitos". Se discordarem, ou se faltar um
 * deles, o resultado é `null`, e quem lê trata como documento ilegível, nunca "nada consta".
 * Um `str_contains('CONSTAM')` casaria as duas frases.
 */
final class CertidaoMteDocumento
{
    public const NEGATIVA = 'NEGATIVA';

    public const POSITIVA = 'POSITIVA';

    private string $texto;

    private function __construct(string $texto)
    {
        $this->texto = trim((string) preg_replace('/\s+/u', ' ', $texto));
    }

    public static function deTexto(string $texto): self
    {
        return new self($texto);
    }

    /** `NEGATIVA` · `POSITIVA`, ou null quando título e frase não foram lidos ou discordam. */
    public function veredito(): ?string
    {
        $titulo = null;
        if (preg_match('/CERTID[ÃA]O DE D[ÉE]BITOS TRABALHISTAS\s+(POSITIVA|NEGATIVA)\b/u', $this->texto, $m)) {
            $titulo = $m[1];
        }

        $frase = match (true) {
            (bool) preg_match('/nesta data,\s*N[ÃA]O\s+CONSTAM\s+d[ée]bitos\b/u', $this->texto) => self::NEGATIVA,
            (bool) preg_match('/nesta data,\s*CONSTAM\s+d[ée]bitos\b/u', $this->texto) => self::POSITIVA,
            default => null,
        };

        return $titulo !== null && $titulo === $frase ? $frase : null;
    }

    /** Código de autenticidade (10 caracteres), conferível em `/Certidao/Validar`. */
    public function codigo(): ?string
    {
        return preg_match('/C[óo]digo:\s*([A-Z0-9]{10})\b/u', $this->texto, $m) ? $m[1] : null;
    }

    /** Data da emissão, `d/m/Y`. */
    public function emissao(): ?string
    {
        return preg_match('/DATA E HORA DA EMISS[ÃA]O:\s*(\d{2}\/\d{2}\/\d{4})/u', $this->texto, $m) ? $m[1] : null;
    }

    /** CPF ou CNPJ certificado, só dígitos. */
    public function documento(): ?string
    {
        if (! preg_match('/INSCRI[ÇC][ÃA]O \(CPF\/CNPJ\):\s*([\d.\/-]+)/u', $this->texto, $m)) {
            return null;
        }

        return Documento::normalizar($m[1]);
    }

    /**
     * Um texto por processo do ANEXO — "processo (tipo) · estabelecimento · situação · capitulação",
     * na ordem do documento. Só a positiva tem anexo.
     *
     * @return list<string>
     */
    public function processos(): array
    {
        if ($this->veredito() !== self::POSITIVA) {
            return [];
        }

        preg_match_all(
            '/ESTABELECIMENTO:\s*([\d.\/-]+)\s+PROCESSO:\s*(.+?)\s+SITUA[ÇC][ÃA]O:\s*(.+?)\s+CAPITULA[ÇC][ÃA]O DA INFRA[ÇC][ÃA]O:\s*(.+?)(?=\s+ESTABELECIMENTO:|\s+P[áa]gina \d+ de \d+|$)/u',
            $this->texto,
            $blocos,
            PREG_SET_ORDER,
        );

        return array_map(
            fn (array $b) => trim($b[2]).' · estabelecimento '.trim($b[1]).' · '.trim($b[3]).' · '.trim($b[4]),
            $blocos,
        );
    }
}

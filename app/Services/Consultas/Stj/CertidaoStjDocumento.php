<?php

namespace App\Services\Consultas\Stj;

use App\Services\Consultas\WebCidadao\CertidaoPdfParser;
use App\Support\Documento;

/**
 * Leitura da "Certidão Judicial de Distribuição" que o STJ emite em
 * `processo.stj.jus.br/processo/certidao/emitir` (processos EM TRÂMITE em nome da parte).
 *
 * Medido em 2026-09-28 sobre PDFs reais — negativa PJ, negativa PF e a positiva da Petrobras
 * (575 processos, 13 páginas). O texto é o MESMO que a revenda entregava: a InfoSimples raspa esta
 * tela por baixo.
 *
 * 🔴 **Veredito é a frase ORDENADA, não palavra solta.** A negativa diz "certifica que NÃO CONSTAM
 * PROCESSOS EM TRÂMITE"; a positiva, "certifica CONSTAR, em nome de: … N processo(s), EM
 * TRÂMITE". Um `str_contains('CONSTA')` casa as duas. E as observações do rodapé falam em
 * "certidão negativa" nas DUAS, então procurar "negativa" no texto inocentaria quem consta.
 * Nenhuma das frases casou → `null`, e quem lê trata como documento ilegível, nunca "nada consta".
 *
 * A extração é a do `CertidaoPdfParser` (PHP puro): a imagem de produção não tem `pdftotext`, e
 * o PDF do STJ sai limpo por ele, acentos inclusive.
 */
final class CertidaoStjDocumento
{
    public const NEGATIVA = 'NEGATIVA';

    public const POSITIVA = 'POSITIVA';

    private string $texto;

    private function __construct(string $texto)
    {
        $this->texto = trim((string) preg_replace('/\s+/u', ' ', $texto));
    }

    public static function dePdf(string $pdf): self
    {
        return new self((new CertidaoPdfParser)->texto($pdf));
    }

    public static function deTexto(string $texto): self
    {
        return new self($texto);
    }

    public function texto(): string
    {
        return $this->texto;
    }

    /** `NEGATIVA` · `POSITIVA`, ou null quando a frase do veredito não foi lida. */
    public function veredito(): ?string
    {
        if (preg_match('/certifica\s+que\s+N[ÃA]O\s+CONSTAM\s+PROCESSOS/iu', $this->texto)) {
            return self::NEGATIVA;
        }

        return preg_match('/certifica\s+CONSTAR\b/iu', $this->texto) ? self::POSITIVA : null;
    }

    /** Processos em trâmite listados; 0 na negativa, null quando a positiva não declara o número. */
    public function quantidadeProcessos(): ?int
    {
        if ($this->veredito() === self::NEGATIVA) {
            return 0;
        }

        return preg_match('/(\d+)\s+processo\(s\)/iu', $this->texto, $m) ? (int) $m[1] : null;
    }

    public function numero(): ?string
    {
        return preg_match('/N[úu]mero da Certid[ãa]o:\s*(\d+)/iu', $this->texto, $m) ? $m[1] : null;
    }

    public function codigoSeguranca(): ?string
    {
        return preg_match('/C[óo]digo de Seguran[çc]a:\s*([0-9A-F]{1,4}(?:\.[0-9A-F]{1,4})+)/iu', $this->texto, $m)
            ? strtoupper($m[1])
            : null;
    }

    /** Data de geração em `d/m/Y`, lida do rodapé ("gerada em 28/09/2026 02:16:29"). */
    public function emissao(): ?string
    {
        return preg_match('/gerada em\s+(\d{2}\/\d{2}\/\d{4})/iu', $this->texto, $m) ? $m[1] : null;
    }

    /** CPF/CNPJ que o STJ certificou, só dígitos. É o que se confere contra o consultado. */
    public function documento(): ?string
    {
        if (! preg_match('/em nome de:.*?\b(?:CNPJ|CPF):\s*([\d.\/-]{11,18})/iu', $this->texto, $m)) {
            return null;
        }

        return Documento::normalizar($m[1]) ?: null;
    }

    /** Nome que o STJ resolveu na Receita — entre "em nome de:" e o rótulo do documento. */
    public function nome(): ?string
    {
        return preg_match('/em nome de:\s*(.+?)\s+(?:CNPJ|CPF):/iu', $this->texto, $m) ? trim($m[1]) : null;
    }
}

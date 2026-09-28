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

    /**
     * Processos listados na positiva, um texto por processo: `REsp 2129227/RJ · registro
     * 2015/0227572-9 · autuado em 18/09/2015`.
     *
     * Medido na positiva da Petrobras (575 declarados, 13 páginas):
     *  - o rodapé de página ("Certidão de número …, gerada em …. Página N de") cai NO MEIO de um
     *    item — entre o registro e o "autuado em", ou entre a classe e o número — e sai antes de
     *    casar. 🔴 O total de páginas quase nunca vem ("Página 4 de 2901825/RJ"): o número depois
     *    do "de" é do PROCESSO seguinte, e só é total quando outro número vem atrás;
     *  - o registro quebra na virada de linha (`2006/0092361- 8`);
     *  - os mais novos vêm sem número nem autuação (`AREsp/SP (2026/0409736-8)`): o STJ registrou
     *    mas ainda não distribuiu;
     *  - os em SEGREDO DE JUSTIÇA entram na contagem e não na lista — ver `segredoDeJustica()`.
     *    Por isso a lista pode ser MENOR que `quantidadeProcessos()`, e isso não é leitura falha.
     *
     * @return list<string>
     */
    public function processos(): array
    {
        if ($this->veredito() !== self::POSITIVA) {
            return [];
        }

        $semRodape = (string) preg_replace(
            '/Certid[ãa]o de n[úu]mero \d+, de c[óo]digo de seguran[çc]a [0-9A-F.]+,\s*gerada em [\d\/]+ [\d:]+\.?\s*(?:P[áa]gina \d+ de(?:\s+\d{1,3}(?=\s+\d))?)?/iu',
            ' ',
            $this->texto,
        );

        preg_match_all(
            '/(?<id>[A-Za-z][A-Za-z\/]*\s+\d+\/[A-Z]{2}|[A-Za-z][A-Za-z\/]*\/[A-Z]{2})\s*\((?<reg>\d{4}\/\d{7}-\s*\d)\)(?:\s*autuad[oa] em\s*(?<data>\d{2}\/\d{2}\/\d{4}))?/u',
            $semRodape,
            $casados,
            PREG_SET_ORDER,
        );

        return array_map(function (array $m): string {
            $linha = preg_replace('/\s+/u', ' ', trim($m['id'])).' · registro '.preg_replace('/\s+/u', '', $m['reg']);

            return ($m['data'] ?? '') !== '' ? $linha.' · autuado em '.$m['data'] : $linha;
        }, $casados);
    }

    /** A certidão declara processos em segredo de justiça, que ela conta mas não lista. */
    public function segredoDeJustica(): bool
    {
        return (bool) preg_match('/processo\(s\) em segredo de justi[çc]a/iu', $this->texto);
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

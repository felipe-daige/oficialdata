<?php

namespace App\Services\Consultas\Mpf;

use App\Support\Documento;

/**
 * Leitura da certidão que a Sala de Atendimento ao Cidadão do MPF emite em
 * `aplicativos.mpf.mp.br/ouvidoria/app/cidadao/certidao` (procedimentos extrajudiciais em
 * tramitação no MPF).
 *
 * Medido em 2026-09-28 sobre PDFs reais — negativa PF e a positiva da Petrobras (5 procedimentos).
 * É o MESMO documento que a revenda entregava (JasperReports `CertidaoNegativa`). O texto chega
 * pronto do robô (`pdftotext -layout` no nó de RPA): a imagem de produção não tem `pdftotext`, e o
 * {@see \App\Services\Consultas\WebCidadao\CertidaoPdfParser} não separa os streams deste PDF.
 *
 * 🔴 **Veredito é a frase ORDENADA, não palavra solta.** As duas dizem "que:" seguido de
 * "NADA CONSTA contra" ou de "CONSTA contra". Um `str_contains('CONSTA')` casa as duas, e a
 * observação "d)" do rodapé fala em "certidão será negativa" nas DUAS. Nenhuma frase casou →
 * `null`, e quem lê trata como documento ilegível, nunca "nada consta".
 */
final class CertidaoMpfDocumento
{
    public const NEGATIVA = 'NEGATIVA';

    public const POSITIVA = 'POSITIVA';

    /** Etiqueta de procedimento do MPF: `1.30.001.000096/2026-59`. */
    private const ETIQUETA = '\d\.\d{2}\.\d{3}\.\d{6}\/\d{4}-\d{2}';

    private string $texto;

    private function __construct(string $texto)
    {
        $this->texto = trim((string) preg_replace('/\s+/u', ' ', $texto));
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
        if (preg_match('/que:\s*NADA\s+CONSTA\s+contra\b/u', $this->texto)) {
            return self::NEGATIVA;
        }

        return preg_match('/que:\s*CONSTA\s+contra\b/u', $this->texto) ? self::POSITIVA : null;
    }

    /**
     * Um texto por procedimento — "etiqueta · localização" (ofício e membro responsável), na ordem
     * do documento. O cabeçalho "Etiqueta Localização" se repete a cada página e é descartado.
     *
     * @return list<string>
     */
    public function procedimentos(): array
    {
        if ($this->veredito() !== self::POSITIVA
            || ! preg_match('/os seguintes registros:\s*(.+?)\s*Observa[çc][õo]es:/u', $this->texto, $m)) {
            return [];
        }

        $trecho = trim((string) preg_replace('/\bEtiqueta\s+Localiza[çc][ãa]o\b/u', ' ', $m[1]));
        $partes = preg_split('/('.self::ETIQUETA.')/u', $trecho, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);

        $itens = [];
        $etiqueta = null;
        foreach ((array) $partes as $parte) {
            $parte = trim((string) preg_replace('/\s+/u', ' ', $parte));

            if (preg_match('/^'.self::ETIQUETA.'$/u', $parte)) {
                if ($etiqueta !== null) {
                    $itens[] = $etiqueta;
                }
                $etiqueta = $parte;

                continue;
            }

            if ($etiqueta !== null && $parte !== '') {
                $itens[] = $etiqueta.' · '.$parte;
                $etiqueta = null;
            }
        }

        if ($etiqueta !== null) {
            $itens[] = $etiqueta;
        }

        return $itens;
    }

    /** Selo digital de segurança — é o código de validação no site do MPF (32 hex). */
    public function selo(): ?string
    {
        return preg_match('/Selo digital de seguran[çc]a:\s*([0-9A-F]{32})\b/iu', $this->texto, $m)
            ? strtoupper($m[1])
            : null;
    }

    /** `dd/mm/aaaa` da emissão. */
    public function emissao(): ?string
    {
        return preg_match('/Emitida gratuitamente pela internet em:\s*(\d{2}\/\d{2}\/\d{4})/iu', $this->texto, $m)
            ? $m[1]
            : null;
    }

    /** Dias de validade que o próprio documento declara ("Válida por 30 dias"). */
    public function validadeDias(): ?int
    {
        return preg_match('/V[áa]lida por\s+(\d{1,3})\s+dias/iu', $this->texto, $m) ? (int) $m[1] : null;
    }

    /** CPF/CNPJ que o MPF certificou, só dígitos. */
    public function documento(): ?string
    {
        if (! preg_match('/\((?:CPF|CNPJ)\s+n[º°o]?\s*([\d.\/-]{11,18})\)/iu', $this->texto, $m)) {
            return null;
        }

        return Documento::normalizar($m[1]) ?: null;
    }

    /** Nome que o MPF resolveu na Receita para o documento — nunca o do nosso cadastro. */
    public function nome(): ?string
    {
        return preg_match('/CONSTA\s+contra\s+(.+?)\s+\((?:CPF|CNPJ)\b/u', $this->texto, $m) ? trim($m[1]) : null;
    }
}

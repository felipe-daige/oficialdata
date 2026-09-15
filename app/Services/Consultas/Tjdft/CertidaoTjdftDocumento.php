<?php

namespace App\Services\Consultas\Tjdft;

use App\Support\Documento;

/**
 * Leitura da certidão judicial que o NUCER/TJDFT entrega em `certidoes.tjdft.jus.br`.
 *
 * Medido em 2026-09-15 sobre SEIS PDFs reais — as 4 naturezas negativas do CNPJ da casa, a cível
 * POSITIVA do BRB (313 páginas) e a de falência do BRB, que é o terceiro veredito.
 *
 * 🔴 **O veredito só existe no PDF.** A API externa devolve `status`, datas, `codigo` e a URL do
 * documento, e mais nada: nem `partes`, nem positiva/negativa. `GET /api/ext/certidoes_codigo_validacao`
 * foi conferido e também não traz — `partes` é campo do lado autenticado (`/api/interno/*`). Por isso
 * esta classe existe, e por isso ela não é opcional.
 *
 * 🔴 **São TRÊS vereditos, não dois**, e é a armadilha do CNDT ([[project-cndt-http-api-stateless]])
 * repetida por outra origem:
 *   - `CERTIDÃO NEGATIVA DE DISTRIBUIÇÃO (…)` — nada consta;
 *   - `CERTIDÃO POSITIVA DE DISTRIBUIÇÃO (…)` — consta, com os processos listados um a um;
 *   - `CERTIDÃO POSITIVA DE DISTRIBUIÇÃO **COM EFEITOS NEGATIVOS** (…)` — consta, sem impedir.
 * Um `str_contains('POSITIVA')` acusa quem está livre; um `str_contains('NEGATIVA')` inocenta quem
 * consta, porque a terceira frase contém as duas palavras. O padrão aqui casa a frase ORDENADA e
 * inteira, e o sufixo é lido em separado.
 *
 * 🔴 **Não reutiliza o `CertidaoPdf` de propósito.** Aquele extrator lê literais `(…)` dos streams
 * FlateDecode e serve os PDFs do CJF; neste aqui ele devolve o PROGRAMA DAS FONTES embutidas
 * (conferido: 4.989 bytes de lixo). O TJDFT escreve o texto em strings HEXADECIMAIS (`<4e4144…> Tj`)
 * e — o detalhe que derruba quem só descomprime — **o título fica num stream NÃO comprimido**.
 * Mexer no `CertidaoPdf` para caber os dois mudaria a saída das fontes do CJF/TRF que já dependem
 * dela; a extração daqui é local e sem dependência nova ([[feedback-dependencia-nova-quebra-prod]]).
 *
 * ⚠️ **Acento nunca entra em padrão.** A fonte é um subset com codificação própria (`0x8d` = ç,
 * `0x8b` = ã, `0x92` = í), então todo byte fora do ASCII imprimível vira `?`: o título chega como
 * `CERTID?O NEGATIVA DE DISTRIBUI??O (A??ES C?VEIS)`. Os textos que decidem — `NEGATIVA`,
 * `POSITIVA`, `COM EFEITOS NEGATIVOS`, `NADA CONSTA`, `CONSTA` — são ASCII puro, e é neles que se
 * ancora. Mesma disciplina do `CertidaoPdf`, por outro motivo.
 */
final class CertidaoTjdftDocumento
{
    public const NEGATIVA = 'NEGATIVA';

    public const POSITIVA = 'POSITIVA';

    public const POSITIVA_EFEITOS_NEGATIVOS = 'POSITIVA_EFEITOS_NEGATIVOS';

    private string $texto;

    private function __construct(string $texto)
    {
        $this->texto = trim((string) preg_replace('/\s+/u', ' ', $texto));
    }

    public static function de(string $pdf): self
    {
        return new self(self::extrair($pdf));
    }

    public function texto(): string
    {
        return $this->texto;
    }

    /**
     * `NEGATIVA` · `POSITIVA` · `POSITIVA_EFEITOS_NEGATIVOS`, ou null quando o título não foi lido.
     *
     * Null é desfecho legítimo e NÃO vira "nada consta": a fonte trata como documento ilegível.
     */
    public function veredito(): ?string
    {
        if (! preg_match($this->padraoTitulo(), $this->texto, $m)) {
            return null;
        }

        if (strtoupper($m[1]) === self::NEGATIVA) {
            return self::NEGATIVA;
        }

        return trim($m[2] ?? '') !== '' ? self::POSITIVA_EFEITOS_NEGATIVOS : self::POSITIVA;
    }

    /**
     * `true` só na NEGATIVA; `false` nos DOIS positivos; `null` quando o título não foi lido.
     *
     * 🔴 Nunca devolve `false` por ausência de frase — a lição do `certidao_tcu` (2026-07-29) e do
     * [[feedback-flag-nada-consta-mente]]: ausência de evidência não é evidência de ocorrência.
     */
    public function nadaConsta(): ?bool
    {
        $veredito = $this->veredito();

        return $veredito === null ? null : $veredito === self::NEGATIVA;
    }

    /**
     * O que o título declara entre parênteses, como o PDF escreve (com `?` no lugar do acento):
     * `A??ES C?VEIS`, `A??ES DE FAL?NCIAS E RECUPERA??ES JUDICIAIS`, `A??ES CRIMINAIS`,
     * `ESPECIAL - A??ES C?VEIS E CRIMINAIS`. É a única conferência de natureza possível.
     */
    public function natureza(): ?string
    {
        return preg_match($this->padraoTitulo(), $this->texto, $m) ? trim($m[3]) : null;
    }

    /** O selo digital de segurança, como impresso: `2026.CTD.` + 5 grupos de 4. */
    public function codigo(): ?string
    {
        return preg_match('/Selo digital de seguran\S*a:\s*([0-9A-Z]{4}(?:\.[0-9A-Z]+){2,8})/u', $this->texto, $m)
            ? $m[1]
            : null;
    }

    /**
     * O selo SEM os pontos — é como a origem o indexa.
     *
     * Medido: `?codigo=2026.CTD.DUAZ…` devolve `[]` e `?codigo=2026CTDDUAZ…` devolve o registro.
     * Guardar a forma conferível evita que a autenticação falhe justamente quando for usada.
     */
    public function codigoConferencia(): ?string
    {
        $codigo = $this->codigo();

        return $codigo === null ? null : str_replace('.', '', $codigo);
    }

    /** Data que o rodapé declara ("Emitida gratuitamente pela internet em: 15/09/2026"). */
    public function emissao(): ?string
    {
        return preg_match('#internet em:\s*(\d{2}/\d{2}/\d{4})#u', $this->texto, $m) ? $m[1] : null;
    }

    /** Dias de validade que o documento declara (o TJDFT imprime 30). */
    public function validadeDias(): ?int
    {
        return preg_match('/V\S*LIDA POR\s*\((\d+)\)|V\S*LIDA POR\s*(\d+)/u', $this->texto, $m)
            ? (int) ($m[1] !== '' ? $m[1] : ($m[2] ?? 0))
            : null;
    }

    /** O CPF/CNPJ impresso na certidão — aqui ele é o que a ORIGEM validou na Receita. */
    public function documento(): ?string
    {
        return preg_match('#\b(\d{2}\.\d{3}\.\d{3}/\d{4}-\d{2}|\d{3}\.\d{3}\.\d{3}-\d{2})\b#u', $this->texto, $m)
            ? Documento::normalizar($m[1])
            : null;
    }

    /** A certidão cobre as duas instâncias? O TJDFT imprime "1ª e 2ª Instâncias" logo sob o título. */
    public function duasInstancias(): bool
    {
        return preg_match('/1\S*\s*e\s*2\S*\s*Inst\S*ncias/u', $this->texto) === 1;
    }

    /**
     * Quantos processos o documento lista.
     *
     * Cada item da positiva termina em `(Res.65 - CNJ)` — a resolução do CNJ que manda numerar
     * assim. É contagem para o card ("consta em N processos"), nunca veredito: quem decide é o
     * título, e uma positiva com zero itens legíveis continua positiva.
     */
    public function quantidadeProcessos(): int
    {
        return preg_match_all('/\(Res\.\s*65\s*-\s*CNJ\)/u', $this->texto);
    }

    /** `CERTID?O (NEGATIVA|POSITIVA) DE DISTRIBUI??O [COM EFEITOS NEGATIVOS] (natureza)`. */
    private function padraoTitulo(): string
    {
        return '/CERTID\S*O\s+(NEGATIVA|POSITIVA)\s+DE\s+DISTRIBUI\S*O\s*(COM\s+EFEITOS\s+NEGATIVOS)?\s*\(([^)]*)\)/u';
    }

    /**
     * Texto do PDF, sem dependência nova.
     *
     * Percorre TODO stream e tenta inflar; o que não inflar é usado cru — é assim que o título
     * entra, porque o gerador do TJDFT deixa aquele stream sem comprimir. De cada stream que
     * contenha operador de texto, lê as strings hex (`<…> Tj`) e as literais (`(…) Tj`).
     */
    private static function extrair(string $pdf): string
    {
        if (! preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $streams)) {
            return '';
        }

        $partes = [];

        foreach ($streams[1] as $bruto) {
            $conteudo = @gzuncompress($bruto);

            if ($conteudo === false) {
                $conteudo = $bruto;
            }

            if (! str_contains($conteudo, 'Tj')) {
                continue;
            }

            if (! preg_match_all('/<([0-9A-Fa-f\s]+)>\s*Tj|\(((?:[^()\\\\]|\\\\.)*)\)\s*Tj/', $conteudo, $achados, PREG_SET_ORDER)) {
                continue;
            }

            foreach ($achados as $achado) {
                $partes[] = ($achado[1] ?? '') !== ''
                    ? self::doHex($achado[1])
                    : ($achado[2] ?? '');
            }
        }

        return implode(' ', $partes);
    }

    /** Hex → texto, com todo byte fora do ASCII imprimível virando `?` (ver docblock da classe). */
    private static function doHex(string $hex): string
    {
        $limpo = (string) preg_replace('/\s+/', '', $hex);

        if (strlen($limpo) % 2 !== 0) {
            $limpo = substr($limpo, 0, -1);
        }

        $bytes = @hex2bin($limpo);

        if ($bytes === false) {
            return '';
        }

        $saida = '';

        for ($i = 0, $n = strlen($bytes); $i < $n; $i++) {
            $codigo = ord($bytes[$i]);
            $saida .= ($codigo >= 32 && $codigo < 127) ? $bytes[$i] : '?';
        }

        return $saida;
    }
}

<?php

namespace App\Services\Consultas\PjeCertidoes;

use App\Services\Consultas\Tjrj\CertidaoTjrjDocumento;

/**
 * A CEAT do sistema LEGADO "feitosTrabalhistas" (JSF/PrimeFaces), que alguns TRTs mantêm ao lado do
 * app do PJe porque ele alcança o acervo FÍSICO. Medido em 2026-09-28: TRT1 (`ceat.trt1.jus.br`, só
 * o físico — SAPWeb) e TRT3 (`certidao.trt3.jus.br`, físico SIAP1/SIAP2 + PJe). O documento é PDF.
 *
 * ⚠️ Lido do texto que o extrator PHP devolve (os workers não têm `pdftotext`): sai ACHATADO, com os
 * blocos fora da ordem visual e, às vezes, acento trocado por `?`. Por isso todo padrão aqui é
 * tolerante a um caractere qualquer no lugar do acento e não depende da ordem das linhas.
 *
 * O veredito é o título `CERTIDÃO POSITIVA` / `CERTIDÃO NEGATIVA` — nunca "consta" solto, que a
 * frase-modelo repete. Processos: os números CNJ na ordem em que aparecem.
 */
final class CeatLegadoDocumento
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
        return (bool) preg_match('/CERTID.{1,2}O ELETR.{1,2}NICA DE A.{1,4}ES TRABALHISTAS/u', $this->texto)
            && $this->codigo() !== null;
    }

    public function veredito(): ?string
    {
        return match (true) {
            (bool) preg_match('/CERTID.{1,2}O NEGATIVA/u', $this->texto) => CeatPjeDocumento::NEGATIVA,
            (bool) preg_match('/CERTID.{1,2}O POSITIVA/u', $this->texto) => CeatPjeDocumento::POSITIVA,
            default => null,
        };
    }

    /** Número da certidão (`225483/2026`) — é o que o tribunal usa para conferir. */
    public function numero(): ?string
    {
        return preg_match('#Certid.{1,2}o n\.\s*(?:[A-Z0-9]{4}\.[A-Z0-9]{4}\s+)?(\d{3,10}/\d{4})#u', $this->texto, $m) ? $m[1] : null;
    }

    /** Código de autenticidade (`4TZA.3BCN`). */
    public function codigo(): ?string
    {
        return preg_match('/\b([A-Z0-9]{4}\.[A-Z0-9]{4})\b/', $this->texto, $m) ? $m[1] : null;
    }

    public function emissao(): ?string
    {
        return preg_match('#Expedi.{1,4}o:\s*(\d{2}/\d{2}/\d{4})#u', $this->texto, $m) ? $m[1] : null;
    }

    public function validade(): ?string
    {
        return preg_match('#V.{1,2}lida at.{1,2}\s*(\d{2}/\d{2}/\d{4})#u', $this->texto, $m) ? $m[1] : null;
    }

    public function trt(): ?int
    {
        return preg_match('/TRABALHO DA (\d{1,2}).{1,2} REGI/u', $this->texto, $m) ? (int) $m[1] : null;
    }

    /** CPF/CNPJ certificado, só dígitos ("inscrito(a) no CNPJ sob o nº 00.000.000/0001-91"). */
    public function documento(): ?string
    {
        return preg_match('#(?:CPF|CNPJ) sob o n.{1,2}\s*([\d./-]{11,18})#u', $this->texto, $m)
            ? (preg_replace('/\D/', '', $m[1]) ?: null)
            : null;
    }

    /** Quantos a certidão DECLARA ("consta(m) 3.989 processo(s)"), ou null. */
    public function totalDeclarado(): ?int
    {
        return preg_match('/consta\(m\):?\s*([\d.]+)\s*processo/u', $this->texto, $m) ? (int) str_replace('.', '', $m[1]) : null;
    }

    /** @return list<string> números CNJ, na ordem, sem repetir — as duas seções juntas */
    public function processos(): array
    {
        return self::cnj($this->texto);
    }

    /**
     * 🔴 Os achados PELO DOCUMENTO. O TRT1 imprime uma segunda seção, "Busca realizada pelo
     * nome/razão social … há possibilidade de referir-se a homônimo" (réus SEM CPF/CNPJ no cadastro):
     * contá-la junto inflaria o risco do alvo com processo de outra pessoa. Medido em 2026-09-28
     * (BB no TRT1: 3 pelo CNPJ + 3 pelo nome).
     *
     * @return list<string>
     */
    public function processosPeloDocumento(): array
    {
        return self::cnj($this->partes()[0]);
    }

    /** @return list<string> os da seção "pelo nome" — possível homônimo */
    public function processosPeloNome(): array
    {
        return self::cnj($this->partes()[1]);
    }

    /** @return array{0: string, 1: string} texto antes e depois do marcador da busca por nome */
    private function partes(): array
    {
        $partes = preg_split('/Busca realizada pelo nome/u', $this->texto, 2);

        return [$partes[0], $partes[1] ?? ''];
    }

    /** @return list<string> */
    private static function cnj(string $texto): array
    {
        preg_match_all('/\b\d{7}-\d{2}\.\d{4}\.\d\.\d{2}\.\d{4}\b/', $texto, $m);

        return array_values(array_unique($m[0]));
    }
}

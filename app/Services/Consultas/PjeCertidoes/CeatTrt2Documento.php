<?php

namespace App\Services\Consultas\PjeCertidoes;

use App\Services\Consultas\Tjrj\CertidaoTjrjDocumento;

/**
 * "Certidão de Ação Trabalhista em Tramitação — Processos Físicos" do TRT2 (aplicacoes10), PDF do
 * TCPDF. Medido em 2026-09-28: BB = 85 processos pela raiz do CNPJ + 12 só pelo nome; o CNPJ da casa
 * = "NÃO CONSTA". Só o físico — a própria certidão diz que não alcança o PJe.
 *
 * Duas seções, como no legado do TRT1: "Processos localizados contendo raiz de CNPJ idêntico" (do
 * alvo) e "contendo NOME idêntico … para os quais não houve o cadastro do CNPJ" (possível homônimo).
 * O número vem com 20 dígitos, sem máscara; sai daqui no formato CNJ. Validade: 90 dias da expedição.
 */
final class CeatTrt2Documento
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
        return (bool) preg_match('/PROCESSOS F.{1,2}SICOS/u', $this->texto) && $this->numero() !== null;
    }

    /** "NÃO CONSTA ação" é negativa; "CONSTAM … as ações" é positiva. Nada disso = sem veredito. */
    public function veredito(): ?string
    {
        return match (true) {
            (bool) preg_match('/N.{1,2}O CONSTA a/u', $this->texto) => CeatPjeDocumento::NEGATIVA,
            (bool) preg_match('/\bCONSTAM\b/u', $this->texto) => CeatPjeDocumento::POSITIVA,
            default => null,
        };
    }

    public function numero(): ?string
    {
        return preg_match('#Certid.{1,2}o n.{1,2}\s*(\d+)\s*/\s*(\d{4})#u', $this->texto, $m) ? "{$m[1]}/{$m[2]}" : null;
    }

    public function codigo(): ?string
    {
        return preg_match('/Autenticidade:\s*([0-9A-Za-z]{10,})/u', $this->texto, $m) ? $m[1] : null;
    }

    public function emissao(): ?string
    {
        return preg_match('#expedi.{1,4}o do documento:\s*(\d{2}/\d{2}/\d{4})#u', $this->texto, $m) ? $m[1] : null;
    }

    /** 90 dias da expedição — a certidão não imprime a data, imprime o prazo. */
    public function validade(): ?string
    {
        $emissao = $this->emissao();

        return $emissao !== null ? \Carbon\CarbonImmutable::createFromFormat('d/m/Y', $emissao)->addDays(90)->format('d/m/Y') : null;
    }

    public function documento(): ?string
    {
        return preg_match('#(?:CPF|CNPJ):\s*([\d./-]{11,18})#u', $this->texto, $m) ? (preg_replace('/\D/', '', $m[1]) ?: null) : null;
    }

    /** @return list<string> */
    public function processosPeloDocumento(): array
    {
        return self::cnj(explode('contendo NOME', $this->texto, 2)[0]);
    }

    /** @return list<string> possível homônimo */
    public function processosPeloNome(): array
    {
        return self::cnj(explode('contendo NOME', $this->texto, 2)[1] ?? '');
    }

    /** @return list<string> 20 dígitos → NNNNNNN-DD.AAAA.J.TR.OOOO, na ordem, sem repetir */
    private static function cnj(string $texto): array
    {
        preg_match_all('/\b(\d{7})(\d{2})(\d{4})(\d)(\d{2})(\d{4})\b/', $texto, $m, PREG_SET_ORDER);

        return array_values(array_unique(array_map(fn (array $p) => "{$p[1]}-{$p[2]}.{$p[3]}.{$p[4]}.{$p[5]}.{$p[6]}", $m)));
    }
}

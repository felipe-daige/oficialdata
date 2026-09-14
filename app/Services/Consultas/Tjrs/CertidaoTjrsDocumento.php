<?php

namespace App\Services\Consultas\Tjrs;

use App\Services\Consultas\Inbox\CertidaoPdf;
use App\Support\Documento;

/**
 * Leitura da certidão judicial que o TJRS entrega em `proc/alvara/alvara.php`.
 *
 * Medido em 2026-09-14 nas certidões reais emitidas pelo portal (códigos de controle
 * `4056f83d…` cível e `41c1585f…` falência). O gerador escreve WinAnsi e COLA a última palavra de
 * cada linha na primeira da seguinte ("de ação cívelem tramitação"), então todo padrão daqui
 * tolera a ausência do espaço.
 *
 * 🔴 **O título dos dois documentos é o MESMO** — "CERTIDÃO JUDICIAL CÍVEL NEGATIVA", tanto na
 * cível quanto na de falência. Quem diz o que foi pesquisado é a frase do corpo, e é por isso que
 * `natureza()` existe: sem ela, pedir falência e receber cível passaria despercebido.
 *
 * ⚠️ **Nenhuma certidão POSITIVA do TJRS foi vista, e não sai pela internet.** A ausência da frase
 * de negativa devolve `null`, nunca `false` — a mesma regra do `CertidaoSajPdf`, pela mesma razão
 * (o falso positivo do `certidao_tcu`, 2026-07-29).
 */
final class CertidaoTjrsDocumento
{
    private const MESES = [
        'janeiro' => 1, 'fevereiro' => 2, 'março' => 3, 'marco' => 3, 'abril' => 4, 'maio' => 5,
        'junho' => 6, 'julho' => 7, 'agosto' => 8, 'setembro' => 9, 'outubro' => 10,
        'novembro' => 11, 'dezembro' => 12,
    ];

    private string $texto;

    public function __construct(string $texto)
    {
        $this->texto = trim((string) preg_replace('/\s+/u', ' ', $texto));
    }

    public static function de(string $pdf): self
    {
        $bruto = CertidaoPdf::de($pdf)->texto();

        return new self(mb_check_encoding($bruto, 'UTF-8')
            ? $bruto
            : (string) mb_convert_encoding($bruto, 'UTF-8', 'Windows-1252'));
    }

    /** O código de controle (32 hex) que valida a certidão no site do tribunal. */
    public function codigo(): ?string
    {
        return preg_match('/c[óo]digo de controle:\s*([0-9a-f]{32})/iu', $this->texto, $m) ? $m[1] : null;
    }

    /** Data da emissão em `d/m/Y` — o fecho escreve "14 de setembro de 2026, às 19:45:26". */
    public function emissao(): ?string
    {
        if (! preg_match('/(\d{1,2})\s*de\s*([a-zç]+)\s*de\s*(\d{4}),\s*[àa]s/iu', $this->texto, $m)) {
            return null;
        }

        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT', mb_strtolower($m[2]));
        $mes = self::MESES[mb_strtolower($m[2])] ?? self::MESES[$ascii !== false ? $ascii : ''] ?? null;

        return $mes === null ? null : sprintf('%02d/%02d/%s', (int) $m[1], $mes, $m[3]);
    }

    /**
     * O que ESTA certidão pesquisou, como o corpo escreve: "ação cível" ou "açãofalimentar,
     * concordatária, recuperação judicial e extrajudicial" (a colagem é do gerador).
     */
    public function natureza(): ?string
    {
        return preg_match('/distribui[çc][ãa]o de\s*(.+?)\s*em\s*tramita[çc][ãa]o/iu', $this->texto, $m)
            ? trim($m[1])
            : null;
    }

    /** O documento impresso na certidão — 🔴 é o que MANDAMOS, não o que o tribunal validou. */
    public function documento(): ?string
    {
        return preg_match('/(?:CNPJ|CPF)\s*([0-9A-Z]{11,14})/u', $this->texto, $m)
            ? Documento::normalizar($m[1])
            : null;
    }

    /** Dias de validade que o documento declara (o TJRS imprime 90). */
    public function validadeDias(): ?int
    {
        return preg_match('/validade de\s*(\d+)\s*dias/iu', $this->texto, $m) ? (int) $m[1] : null;
    }

    /** `true` só com a frase de negativa; `null` quando ela não está lá. Nunca `false`. */
    public function nadaConsta(): ?bool
    {
        return preg_match('/expedida a presente certid[ãa]o\s*por n[ãa]o constar/iu', $this->texto) === 1
            ? true
            : null;
    }
}

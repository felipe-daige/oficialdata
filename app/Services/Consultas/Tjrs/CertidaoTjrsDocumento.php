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
        if (preg_match('/distribui[çc][ãa]o de\s*(.+?)\s*em\s*tramita[çc][ãa]o/iu', $this->texto, $m) === 1) {
            return trim($m[1]);
        }

        // 🔴 A orfanológica NÃO fala em "distribuição": o corpo dela diz "por não constar feito
        // orfanológico em tramitação". Medido em 2026-09-21 (código de controle
        // `6fd094a6f362a2989fe8874a18148051`), quando os 12 documentos do formulário foram
        // emitidos um a um. Este padrão é o FALLBACK de propósito: casasse primeiro, a cível
        // passaria a devolver "distribuição de ação cível" e a conferência de natureza das duas
        // fontes que já vendem quebraria em silêncio.
        if (preg_match('/por n[ãa]o constar\s*(.+?)\s*em\s*tramita[çc][ãa]o/iu', $this->texto, $m) === 1) {
            return trim($m[1]);
        }

        // Os criminais (alvará de folha corrida e certidão criminal) não falam em tramitação nem
        // em distribuição: eles certificam "por não constar condenação criminal com trânsito em
        // julgado [ou pena ativa] contra a seguinte parte". Medidos em 2026-09-21.
        if (preg_match('/por n[ãa]o constar\s*(.+?)\s*contra a seguinte parte/iu', $this->texto, $m) === 1) {
            return trim($m[1]);
        }

        // E os dois de 2º GRAU (LC 135/2010) falam uma terceira língua: "certifico que não foram
        // localizados feitos criminais/cíveis relativamente à parte".
        // ⚠️ `\S+` não serve aqui: o gerador cola a palavra seguinte ("feitos criminaisrelativamente
        // à parte"), então as duas naturezas possíveis entram escritas.
        return preg_match('/n[ãa]o foram localizados\s*feitos\s*(criminais|c[íi]veis)/iu', $this->texto, $m) === 1
            ? 'feitos '.mb_strtolower($m[1])
            : null;
    }

    /**
     * O RG impresso no documento — é o que identifica a parte nos dois de 2º GRAU (LC 135/2010).
     *
     * 🔴 Existe porque aqueles dois **não imprimem CPF**: a conferência de documento que protege as
     * outras nove (`documento_certidao` × `documento_consultado`) não tem o que comparar lá. E eles
     * precisam mais dela, não menos — o cível de 2º grau devolve o nome que o CADASTRO DO TRIBUNAL
     * tem, não o que enviamos (medido: mandamos "FELIPE DEVECCHI DAIGE" e voltou "FELIPE DEVECCHI
     * MOSER"), então o nome não serve de âncora e o RG é o que sobra.
     */
    public function rg(): ?string
    {
        if (preg_match('/\bRG\s*([0-9A-Za-z.\-]{4,20})/u', $this->texto, $m) !== 1) {
            return null;
        }

        $rg = (string) preg_replace('/[^0-9A-Za-z]/', '', $m[1]);

        // 🔴 Nos dois de 2º grau o RG é o ÚLTIMO campo da qualificação e o gerador cola a data de
        // emissão nele: "RG 241026721 de setembro de 2026" é o RG 2410267 seguido do dia 21. Sem
        // descolar, a conferência compararia o RG enviado com um número que não existe.
        if (preg_match('/\bRG\s*[0-9A-Za-z.\-]*?(\d{1,2})\s*de\s*[a-zç]+\s*de\s*\d{4}/iu', $this->texto, $d) === 1
            && str_ends_with($rg, $d[1])) {
            $rg = mb_substr($rg, 0, -mb_strlen($d[1]));
        }

        return $rg !== '' ? $rg : null;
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
        $formulas = [
            // As nove de 1º grau: "é expedida a presente certidão por não constar …".
            '/expedida a presente certid[ãa]o\s*por n[ãa]o constar/iu',
            // O alvará de folha corrida troca o sujeito: "é expedido o presente alvará … por não
            // constar condenação criminal com trânsito em julgado ou pena ativa".
            '/expedido o presente alvar[áa]\s*de folha corrida\s*por n[ãa]o constar/iu',
            // Os dois de 2º grau (LC 135/2010): "certifico que não foram localizados feitos …".
            '/certifico que n[ãa]o foram localizados feitos/iu',
        ];

        foreach ($formulas as $formula) {
            if (preg_match($formula, $this->texto) === 1) {
                return true;
            }
        }

        return null;
    }
}

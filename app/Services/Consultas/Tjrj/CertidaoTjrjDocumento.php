<?php

namespace App\Services\Consultas\Tjrj;

use App\Services\Consultas\Pdf\TextoPdf;
use App\Support\Documento;

/**
 * Leitura da certidão que o CJE do TJRJ entrega em `/CJE/certidao/judicial/fazerdownload`.
 *
 * Medido sobre o PDF REAL do requerimento `2026.6932155.102-1` (2026-09-17, cível, Comarca da
 * Capital, CNPJ da casa, NADA CONSTA), guardado em `tests/Fixtures/Tjrj/civel_capital_negativa.pdf`.
 *
 * ## 🔴 O texto não existe sem o `ToUnicode`
 *
 * As três fontes do documento (Arimo Regular/Bold, DejaVu Sans) são `Type0` com
 * `Encoding/Identity-H`: cada caractere viaja como um GLIFO de 2 bytes, e o que um leitor ingênuo
 * de `Tj` extrai é `&?H?U?W?L?G?m?R` no lugar de "Certidão". A primeira versão desta classe lia
 * assim e devolvia `null` em TUDO — toda certidão do TJRJ sairia INDETERMINADA, inclusive a
 * negativa mais limpa. O mapa glifo→Unicode está no próprio PDF (`/ToUnicode`, blocos `bfchar` e
 * `bfrange`), e é ele que {@see self::extrair()} aplica, fonte a fonte, seguindo o operador `Tf`.
 *
 * Sem biblioteca de propósito ([[feedback-dependencia-nova-quebra-prod]]): o `vendor/` vem da
 * imagem e o `pdftotext` não existe no contêiner do app. O PDF é pequeno e bem-comportado —
 * objetos soltos, sem `ObjStm`, streams `FlateDecode` —, e é isso que este leitor suporta.
 *
 * ## 🔴 O veredito mora numa JANELA do modelo, não no documento inteiro
 *
 * O CJE preenche um modelo fixo:
 *
 * > *…(14/09/2006 a 14/09/2026) dele(s) -.-.-.- **NADA CONSTA** .-.-.-. no nome de F. DEVECCHI…*
 *
 * {@see self::janela()} lê só o que está entre `dele(s)` e `no nome de`, sem os separadores. É o
 * que impede o erro clássico desta família: o documento inteiro contém a palavra "CONSTA" em
 * outros lugares, e a lista de competências do rodapé varia por comarca.
 *
 * ⚠️ **Só a NEGATIVA foi vista.** Uma janela que diga `CONSTA(M)` sem `NADA` é lida como positiva,
 * mas nenhuma certidão positiva do CJE foi aberta até aqui. Qualquer outro conteúdo — inclusive uma
 * lista de feitos sem a palavra — devolve `null`, e a fonte entrega o PDF como INDETERMINADO em vez
 * de afirmar o que não leu ([[feedback-flag-nada-consta-mente]]).
 */
final class CertidaoTjrjDocumento
{
    /** O que o documento imprime: "Certidão válida por 90 (noventa) dias a contar de sua emissão". */
    public const VALIDADE_DIAS = 90;

    private function __construct(private readonly string $texto) {}

    public static function de(string $pdf): self
    {
        return new self(trim((string) preg_replace('/\s+/u', ' ', self::extrair($pdf))));
    }

    public function texto(): string
    {
        return $this->texto;
    }

    /**
     * O conteúdo do espaço do veredito, sem os separadores `-.-.-`, ou `null` quando o modelo não
     * foi reconhecido.
     */
    public function janela(): ?string
    {
        if (! preg_match('/dele\(s\)(.*?)no nome de/isu', $this->texto, $m)) {
            return null;
        }

        return trim((string) preg_replace('/[\s.\-]+/u', ' ', $m[1]));
    }

    /**
     * `true` com `NADA CONSTA` na janela; `false` com `CONSTA`/`CONSTAM` sem o `NADA`; `null` em
     * qualquer outro caso — e `null` NÃO é "nada consta".
     */
    public function nadaConsta(): ?bool
    {
        $janela = $this->janela();

        if ($janela === null || $janela === '') {
            return null;
        }

        if (preg_match('/^NADA\s+CONSTA$/iu', $janela)) {
            return true;
        }

        return preg_match('/(?<!NADA\s)\bCONSTAM?\b/iu', $janela) === 1 && ! preg_match('/\bNADA\b/iu', $janela)
            ? false
            : null;
    }

    /** O CIC — Código Identificador de Certidão (`CADQ66207-ADK`), que valida o documento. */
    public function codigo(): ?string
    {
        return preg_match('/Identificador de Certid.o\s+([A-Z0-9]{4,}-[A-Z0-9]{2,})/u', $this->texto, $m) ? $m[1] : null;
    }

    /** O número do requerimento impresso sob o título (`2026.6932155.102-1`). */
    public function numeroRequerimento(): ?string
    {
        return preg_match('/\b(\d{4}\.\d{5,9}\.\d{2,5}-\d)\b/', $this->texto, $m) ? $m[1] : null;
    }

    /** Data de emissão em `d/m/Y` — de "Emitida em 17/09/2026 01:23:42". */
    public function emissao(): ?string
    {
        return preg_match('/Emitida em\s+(\d{2}\/\d{2}\/\d{4})/u', $this->texto, $m) ? $m[1] : null;
    }

    /**
     * O CNPJ/CPF PESQUISADO, só dígitos.
     *
     * 🔴 Não é o primeiro documento do texto: o PDF também imprime o do REQUERENTE ("SOLICITADO POR
     * CNPJ CNPJ: …"), num stream anterior. Aqui se lê o que vem depois de "no nome de", que é o
     * item da pesquisa.
     */
    public function documento(): ?string
    {
        if (! preg_match('/no nome de .*?(?:CNPJ|CPF)\s*:\s*([\d.\/-]{14,18})/isu', $this->texto, $m)) {
            return null;
        }

        return Documento::normalizar($m[1]) ?: null;
    }

    /** O modelo que o documento declara (`Cível`), de "Modelo Cível". */
    public function natureza(): ?string
    {
        return preg_match('/\bModelo\s+([\p{L} ]{3,40}?)\s+CERTID/u', $this->texto, $m) ? trim($m[1]) : null;
    }

    /**
     * A comarca pesquisada, como o CABEÇALHO a escreve (`Capital`).
     *
     * ⚠️ `[^.]` no grupo não é enfeite: o rodapé do documento também diz "COMARCA DA CAPITAL" (no
     * aviso sobre a Justiça Militar), e sem essa trava o casamento preguiçoso engolia meio
     * documento — a comarca saía com três frases do rodapé grudadas nela.
     */
    public function comarca(): ?string
    {
        return preg_match('/COMARCA D[AEO]S?\s+([^.]{2,60}?)\s+Poder Judici/iu', $this->texto, $m)
            ? mb_convert_case(trim($m[1]), MB_CASE_TITLE, 'UTF-8')
            : null;
    }

    /** O período pesquisado, `d/m/Y a d/m/Y` — o fim é a data-base do acervo, não a emissão. */
    public function periodo(): ?string
    {
        return preg_match('/\((\d{2}\/\d{2}\/\d{4}) a (\d{2}\/\d{2}\/\d{4})\)/u', $this->texto, $m)
            ? $m[1].' a '.$m[2]
            : null;
    }

    /**
     * O texto do PDF, com o `ToUnicode` de cada fonte aplicado.
     *
     * 🔴 **A máquina mora em {@see TextoPdf} desde 2026-09-18**, não aqui: as certidões do eproc do
     * TJSP bateram na MESMA parede `Identity-H`, e um segundo extrator significaria duas cópias das
     * armadilhas já medidas — o zero apagado pelo `?:`, o ajuste de espaçamento do `TJ`, a fonte sem
     * `ToUnicode`. O comportamento aqui não mudou, e as fixtures do CJE são a prova.
     */
    private static function extrair(string $pdf): string
    {
        return TextoPdf::identityH($pdf);
    }
}

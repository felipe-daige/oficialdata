<?php

namespace App\Services\Consultas\Mpt;

use App\Support\Documento;

/**
 * Leitura da "Certidão Negativa de Feitos" que cada Procuradoria Regional do Trabalho emite no
 * próprio site (`prt{N}.mpt.mp.br/servicos/certidao-positiva-negativa`, componente Joomla `com_mpt`).
 *
 * Medido em 2026-09-28: a certidão volta em HTML, dentro de `<div class="resposta">` — é o MESMO
 * texto que a revenda entrega em PDF (ela só passa este HTML pelo dompdf).
 *
 * 🔴 **As duas certidões dizem "foram encontrados os procedimentos abaixo relacionados"** — é a
 * frase-modelo do cabeçalho, e vem ANTES do resultado. Quem decide é o que vem depois dela:
 * "NADA FOI ENCONTRADO COM O PARÂMETRO APRESENTADO" é negativa; uma tabela com linhas é positiva.
 * Nenhum dos dois → `null`, e quem lê trata como documento ilegível, nunca "nada consta".
 *
 * O TÍTULO muda com o resultado (medido na positiva da Petrobras/PRT1, 954 procedimentos):
 * "CERTIDÃO NEGATIVA DE FEITOS PARA FINS GERAIS" × "CERTIDÃO DE FEITOS PARA FINS GERAIS". A tabela
 * tem cinco colunas — ano de autuação, classe, número, partes no polo passivo, situação —, e as
 * partes vêm separadas por `</br>`.
 */
final class CertidaoMptDocumento
{
    public const NEGATIVA = 'NEGATIVA';

    public const POSITIVA = 'POSITIVA';

    private string $texto;

    /** @var list<string> */
    private array $linhasTabela;

    private function __construct(string $html)
    {
        $documento = self::recorte($html);
        $this->texto = self::textoDe($documento);
        $this->linhasTabela = self::linhasDeTabela($documento);
    }

    public static function deHtml(string $html): self
    {
        return new self($html);
    }

    /** O `<div class="resposta">` — a certidão sem o site em volta. Sem ele, o HTML inteiro. */
    public static function recorte(string $html): string
    {
        $i = stripos($html, '<div class="resposta"');
        if ($i === false) {
            return $html;
        }
        $fim = stripos($html, '<script', $i);

        return substr($html, $i, $fim === false ? null : $fim - $i);
    }

    public function ehCertidao(): bool
    {
        return (bool) preg_match('/CERTID[ÃA]O (?:NEGATIVA )?DE FEITOS PARA FINS GERAIS/u', $this->texto);
    }

    public function texto(): string
    {
        return $this->texto;
    }

    /** `NEGATIVA` · `POSITIVA`, ou null quando o resultado não foi lido. */
    public function veredito(): ?string
    {
        if (! $this->ehCertidao()) {
            return null;
        }

        if (preg_match('/NADA FOI ENCONTRADO COM O PAR[ÂA]METRO APRESENTADO/u', $this->texto)) {
            return self::NEGATIVA;
        }

        return $this->linhasTabela !== [] ? self::POSITIVA : null;
    }

    /**
     * Um texto por procedimento, na ordem do documento: "NF 001322.2026.01.004/3 · autuado em 2026 ·
     * ATIVO · polo passivo: A; B". Tabela com outro cabeçalho cai no formato cru (células em ordem).
     *
     * @return list<string>
     */
    public function procedimentos(): array
    {
        return $this->veredito() === self::POSITIVA ? $this->linhasTabela : [];
    }

    /** Código de autenticidade (validação na página da própria PRT). */
    public function codigo(): ?string
    {
        return preg_match('/C[óo]digo\s+([0-9a-f]{12,40})\b/iu', $this->texto, $m) ? $m[1] : null;
    }

    /** `dd/mm/aaaa` da emissão. */
    public function emissao(): ?string
    {
        return preg_match('/gerada gratuitamente, via internet, em\s+(\d{2}\/\d{2}\/\d{4})/iu', $this->texto, $m)
            ? $m[1]
            : null;
    }

    /** Número da PRT emissora ("Procuradoria Regional do Trabalho da 2ª Região"). */
    public function prt(): ?int
    {
        return preg_match('/Procuradoria Regional do Trabalho da\s+(\d{1,2})/iu', $this->texto, $m) ? (int) $m[1] : null;
    }

    /** CPF/CNPJ do critério de pesquisa que a certidão imprime, só dígitos. */
    public function documento(): ?string
    {
        if (! preg_match('/crit[ée]rio de pesquisa:\s*(?:CNPJ|CPF)\s+([\d.\/-]{8,18})/iu', $this->texto, $m)) {
            return null;
        }

        return Documento::normalizar($m[1]) ?: null;
    }

    private static function textoDe(string $html): string
    {
        $semTags = strip_tags((string) preg_replace('/<(br|\/br|\/p|\/li|\/tr|\/td|\/th)\b[^>]*>/i', ' ', $html));

        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode($semTags, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    /** @return list<string> */
    private static function linhasDeTabela(string $html): array
    {
        if (! preg_match_all('/<tr\b[^>]*>(.*?)<\/tr>/is', $html, $linhas)) {
            return [];
        }

        $cabecalho = [];
        $itens = [];
        foreach ($linhas[1] as $linha) {
            if (preg_match_all('/<th\b[^>]*>(.*?)<\/th>/is', $linha, $titulos)) {
                $cabecalho = array_map(fn ($t) => mb_strtolower(self::textoDe($t)), $titulos[1]);

                continue;
            }
            if (! preg_match_all('/<td\b[^>]*>(.*?)<\/td>/is', $linha, $celulas)) {
                continue;
            }

            $item = self::procedimento($cabecalho, $celulas[1]);
            if ($item !== '') {
                $itens[] = $item;
            }
        }

        return $itens;
    }

    /**
     * @param  list<string>  $cabecalho
     * @param  list<string>  $celulas  HTML de cada `<td>`
     */
    private static function procedimento(array $cabecalho, array $celulas): string
    {
        $coluna = function (string $prefixo) use ($cabecalho, $celulas): string {
            foreach ($cabecalho as $i => $titulo) {
                if (str_starts_with($titulo, $prefixo)) {
                    return self::textoDe((string) ($celulas[$i] ?? ''));
                }
            }

            return '';
        };

        $numero = $coluna('número');
        if ($numero === '') {
            return implode(' · ', array_values(array_filter(array_map(fn ($c) => self::textoDe($c), $celulas), fn ($t) => $t !== '')));
        }

        $partes = implode('; ', array_values(array_filter(array_map(
            fn ($p) => trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($p), ENT_QUOTES | ENT_HTML5, 'UTF-8'))),
            preg_split('/<\/?br\s*\/?>/i', (string) ($celulas[array_search('partes no polo passivo', $cabecalho, true)] ?? '')) ?: [],
        ))));

        return implode(' · ', array_filter([
            trim($coluna('classe').' '.$numero),
            ($ano = $coluna('ano')) !== '' ? "autuado em {$ano}" : '',
            $coluna('situa'),
            $partes !== '' ? "polo passivo: {$partes}" : '',
        ]));
    }
}

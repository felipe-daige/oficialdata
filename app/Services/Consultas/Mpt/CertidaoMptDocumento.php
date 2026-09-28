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
 * ⚠️ A positiva ainda NÃO foi vista na origem: a leitura da tabela é conservadora de propósito.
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
        return (bool) preg_match('/CERTID[ÃA]O NEGATIVA DE FEITOS PARA FINS GERAIS/u', $this->texto);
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
     * Um texto por procedimento — as células da linha da tabela, na ordem do documento. Sem a
     * positiva medida, não se tenta dar nome às colunas.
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
        $semTags = strip_tags((string) preg_replace('/<(br|\/p|\/li|\/tr|\/td|\/th)\b[^>]*>/i', ' ', $html));

        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode($semTags, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    /** @return list<string> */
    private static function linhasDeTabela(string $html): array
    {
        if (! preg_match_all('/<tr\b[^>]*>(.*?)<\/tr>/is', $html, $linhas)) {
            return [];
        }

        $itens = [];
        foreach ($linhas[1] as $linha) {
            // Cabeçalho (`<th>`) não é procedimento.
            if (! preg_match_all('/<td\b[^>]*>(.*?)<\/td>/is', $linha, $celulas)) {
                continue;
            }
            $partes = array_values(array_filter(array_map(fn ($c) => self::textoDe($c), $celulas[1]), fn ($t) => $t !== ''));
            if ($partes !== []) {
                $itens[] = implode(' · ', $partes);
            }
        }

        return $itens;
    }
}

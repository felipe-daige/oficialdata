<?php

namespace App\Services\Consultas\PjeCertidoes;

use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * A Certidão Eletrônica de Ações Trabalhistas que o app de certidões do PJe devolve em
 * `conteudoHTML` — o MESMO `<article class="certidao">` nos TRTs medidos (2026-09-28, TRT15:
 * raiz de CNPJ, CPF e nome). Spec: docs/plataforma/camada-consultas/ceat-trt-direta.md.
 *
 * 🔴 **O veredito é o `<strong>` da frase "Certifica-se … que até a presente data …"** —
 * `NÃO CONSTAM` ou `CONSTAM`. As observações repetem "não contempla" em qualquer desfecho, então
 * procurar "não" no texto inteiro erraria a positiva. Frase fora dos dois valores = sem veredito,
 * e quem chama devolve INDETERMINADO: nunca "nada consta" por falta de leitura.
 *
 * Os processos vêm em pares `p.grupo-de-processos-certidao` (vara ou o próprio tribunal, no 2º
 * grau) + `ul.processos-certidao`. Na busca por NOME a origem marca com `(H)` o processo que pode
 * ser de homônimo; o sufixo sai do número e o processo é contado mesmo assim.
 */
final class CeatPjeDocumento
{
    public const NEGATIVA = 'negativa';

    public const POSITIVA = 'positiva';

    private function __construct(private ?DOMXPath $xpath) {}

    public static function deHtml(string $html): self
    {
        if (! str_contains($html, 'class="certidao"')) {
            return new self(null);
        }

        $dom = new DOMDocument;
        $anterior = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($anterior);

        return new self(new DOMXPath($dom));
    }

    public function ehCertidao(): bool
    {
        return $this->xpath !== null && $this->codigo() !== null;
    }

    public function veredito(): ?string
    {
        foreach ($this->nos('//article[contains(@class,"certidao")]/p/strong') as $strong) {
            $texto = mb_strtoupper($this->texto($strong));

            if ($texto === 'NÃO CONSTAM') {
                return self::NEGATIVA;
            }

            if ($texto === 'CONSTAM') {
                return self::POSITIVA;
            }
        }

        return null;
    }

    /** Código de verificação, só dígitos. */
    public function codigo(): ?string
    {
        $codigo = preg_replace('/\D/', '', $this->primeiro('codigo-certidao'));

        return $codigo !== '' ? $codigo : null;
    }

    /** Número do TRT lido do cabeçalho ("Tribunal Regional do Trabalho da 15ª Região"). */
    public function trt(): ?int
    {
        return preg_match('/(\d{1,2})\s*ª\s*Regi/u', $this->primeiro('linha-tribunal-certidao'), $m) ? (int) $m[1] : null;
    }

    /** Documento que a certidão certificou (raiz de 8 ou CPF de 11), só dígitos. */
    public function documento(): ?string
    {
        $documento = preg_replace('/\D/', '', $this->primeiro('documento-pesquisado-certidao'));

        return $documento !== '' ? $documento : null;
    }

    /** Nomes que a origem associa à raiz do CNPJ (só na PJ). */
    public function nomesAssociados(): array
    {
        $texto = $this->primeiro('nomes-com-documento-certidao');

        if ($texto === '') {
            return [];
        }

        return array_values(array_filter(array_map(
            fn (string $nome) => trim((string) preg_replace('/^\d+\.\s*/u', '', trim($nome))),
            explode(';', $texto),
        )));
    }

    /** `d/m/Y` da emissão. */
    public function emissao(): ?string
    {
        return preg_match('#(\d{2}/\d{2}/\d{4})#', $this->primeiro('horario-de-emissao-certidao'), $m) ? $m[1] : null;
    }

    /**
     * Processos agrupados pelo órgão que a certidão imprime acima de cada lista.
     *
     * @return list<array{vara: string, processos: list<string>}>
     */
    public function processosPorVara(): array
    {
        $grupos = [];

        foreach ($this->nos('//ul[contains(@class,"processos-certidao")]') as $lista) {
            $vara = '';
            for ($anterior = $lista->previousSibling; $anterior !== null; $anterior = $anterior->previousSibling) {
                if ($anterior instanceof DOMElement) {
                    $vara = str_contains($anterior->getAttribute('class'), 'grupo-de-processos-certidao') ? $this->texto($anterior) : '';
                    break;
                }
            }

            $processos = [];
            foreach ($lista->getElementsByTagName('li') as $item) {
                $numero = trim((string) preg_replace('/\(H\)/u', '', $this->texto($item)));
                if ($numero !== '') {
                    $processos[] = $numero;
                }
            }

            if ($processos !== []) {
                $grupos[] = ['vara' => $vara, 'processos' => $processos];
            }
        }

        return $grupos;
    }

    /** O `<article>` sozinho, para o PDF — sem o `<img>` do brasão, que aponta para o app da origem. */
    public static function recorte(string $html): string
    {
        return (string) preg_replace('/<img\b[^>]*>/i', '', $html);
    }

    private function primeiro(string $classe): string
    {
        $no = $this->nos('//*[contains(concat(" ", normalize-space(@class), " "), " '.$classe.' ")]')[0] ?? null;

        return $no !== null ? $this->texto($no) : '';
    }

    /** @return list<DOMElement> */
    private function nos(string $consulta): array
    {
        if ($this->xpath === null) {
            return [];
        }

        $nos = [];
        foreach ($this->xpath->query($consulta) ?: [] as $no) {
            if ($no instanceof DOMElement) {
                $nos[] = $no;
            }
        }

        return $nos;
    }

    private function texto(\DOMNode $no): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{a0}", ' ', $no->textContent)));
    }
}

<?php

namespace App\Services\Consultas\Tjgo;

use DOMDocument;
use DOMXPath;

/** Metadados administrativos públicos; sem inteiro teor ou descoberta de partes. */
final class ProadPublicoTjgoParser
{
    public function parse(string $html, string $numero): array
    {
        $vazio = ['status' => 'inconclusivo', 'numero_proad' => $numero, 'andamentos' => [], 'originais_obtidos' => false];
        $dom = new DOMDocument;
        $anterior = libxml_use_internal_errors(true);
        try {
            $dom->loadHTML(mb_encode_numericentity($html, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8'), LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($anterior);
        }
        $xp = new DOMXPath($dom);
        $campos = [];
        foreach ($xp->query('//div[contains(concat(" ",normalize-space(@class)," ")," card-body ")]//table//tr') as $linha) {
            $celulas = $xp->query('./td', $linha);
            if ($celulas->length === 2) {
                $chave = $this->texto($celulas->item(0)->textContent);
                if (isset($campos[$chave])) {
                    return $vazio;
                }
                $campos[$chave] = $this->texto($celulas->item(1)->textContent);
            }
        }
        if (($campos['Número:'] ?? '') !== $numero || empty($campos['Assunto:']) || empty($campos['Autuação:'])) {
            return $vazio;
        }
        $itens = $xp->query('//ul[contains(concat(" ",normalize-space(@class)," ")," timeline ")]//div[contains(concat(" ",normalize-space(@class)," ")," timeline-item ")]');
        if ($itens->length === 0) {
            return $vazio;
        }
        $andamentos = [];
        $marcoArquivamento = null;
        $situacao = $this->texto($xp->evaluate('string(//span[contains(concat(" ",normalize-space(@class)," ")," badge ")])')) ?: null;
        foreach ($itens as $item) {
            $data = $this->texto($xp->evaluate('string(.//span[contains(concat(" ",normalize-space(@class)," ")," time ")])', $item));
            $unidade = $this->texto($xp->evaluate('string(.//h3[contains(concat(" ",normalize-space(@class)," ")," timeline-header ")])', $item));
            if ($data === '' && $situacao === 'Arquivado' && str_starts_with($unidade, 'Arquivado por ')
                && $xp->query('../i[contains(concat(" ",normalize-space(@class)," ")," fa-archive ")]', $item)->length === 1
                && $marcoArquivamento === null) {
                $marcoArquivamento = $unidade;

                continue;
            }
            if (! $this->dataValida($data) || $unidade === '') {
                return $vazio;
            }
            $documentos = [];
            foreach ($xp->query('.//div[contains(concat(" ",normalize-space(@class)," ")," timeline-body ")]/text()', $item) as $texto) {
                $valor = $this->texto($texto->textContent);
                if ($valor === '') {
                    continue;
                }
                if (! preg_match('/^(.+) \((\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}(?:\.\d{1,6})?)\)$/u', $valor, $m)
                    || ! $this->dataValida($m[2])) {
                    return $vazio;
                }
                $documentos[] = ['tipo' => $m[1], 'data_origem' => $m[2], 'original_obtido' => false];
            }
            // Links/códigos de inteiro teor não são consumidos por este coletor público.
            if ($xp->query('.//div[contains(concat(" ",normalize-space(@class)," ")," timeline-body ")]//a', $item)->length > 0) {
                return $vazio;
            }
            $andamentos[] = ['data_origem' => $data, 'unidade' => $unidade, 'documentos' => $documentos];
        }

        return ['status' => 'confirmado', 'numero_proad' => $numero, 'assunto' => $campos['Assunto:'],
            'autuacao_origem' => $campos['Autuação:'],
            'situacao_publicada' => $situacao, 'marco_arquivamento_origem' => $marcoArquivamento,
            'andamentos' => $andamentos, 'originais_obtidos' => false, 'integralidade_comprovada' => false];
    }

    private function dataValida(string $valor): bool
    {
        if (! preg_match('/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})(?:\.\d{1,6})?$/', $valor, $m)) {
            return false;
        }
        $data = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $m[1]);

        return $data && $data->format('Y-m-d H:i:s') === $m[1];
    }

    private function texto(string $valor): string
    {
        return trim(preg_replace('/\s+/u', ' ', $valor) ?? '');
    }
}

<?php

namespace App\Services\Consultas\Tjgo;

use DOMDocument;
use DOMXPath;

/** Texto da relação pública; não é original/PDF nem a trilha de movimentos do processo. */
final class PublicacoesTjgoParser
{
    public function parse(string $html, string $numero, int $pagina): array
    {
        $vazio = ['status' => 'inconclusivo', 'publicacoes' => [], 'pagina_atual' => $pagina, 'paginas' => null];
        $dom = new DOMDocument;
        $anterior = libxml_use_internal_errors(true);
        try {
            // O HTML da origem declara ISO-8859-1 mesmo após a conversão pelo transporte.
            // Entidades numéricas impedem que esse meta reconverta os acentos em UTF-8.
            $dom->loadHTML(mb_encode_numericentity($html, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8'), LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($anterior);
        }
        $xp = new DOMXPath($dom);
        $form = '//form[@id="Formulario" and @action="ConsultaPublicacao"]';
        $consultado = $xp->evaluate('string('.$form.'//input[@name="ProcessoNumero"]/@value)');
        $posicao = $xp->evaluate('string('.$form.'//input[@name="PosicaoPaginaAtual"]/@value)');
        if ($consultado !== $numero || $posicao !== (string) ($pagina - 1)
            || preg_match("/var mensagemErro\\s*=\\s*'([^']+)'/", $html)) {
            return $vazio;
        }
        $itens = $xp->query('//div[contains(concat(" ",normalize-space(@class)," ")," search-result ")]');
        if ($itens->length === 0) {
            // Um formulário sem resultados/sem marcador medido nunca prova negativa.
            return $vazio;
        }
        $publicacoes = [];
        foreach ($itens as $item) {
            $cabecalho = $xp->evaluate('string(.//h4)', $item);
            $onclick = $xp->evaluate('string(.//h4//a/@onclick)', $item);
            if (! preg_match('/\b(\d{7}-\d{2}\.\d{4}\.8\.09\.\d{4})\b/', $cabecalho, $cnj)
                || $cnj[1] !== $numero
                || ! preg_match("/abrirArquivo\\('ConsultaPublicacao',\\s*'(\\d+)'\\)/", $onclick, $id)) {
                return $vazio;
            }
            $campos = $xp->query('.//p/b', $item);
            if ($campos->length !== 4) {
                return $vazio;
            }
            $valores = [];
            foreach ($campos as $campo) {
                $valores[] = $this->texto($campo->textContent);
            }
            $data = \DateTimeImmutable::createFromFormat('!d/m/Y H:i:s', $valores[3]);
            $conteudo = $xp->query('.//p[contains(@style,"text-align:justify")]', $item)->item(0);
            $texto = $conteudo ? trim(preg_replace('/\n{3,}/', "\n\n",
                preg_replace('/[^\S\n]+/u', ' ', $this->textoRelacao($conteudo)))) : '';
            if (! $data || $data->format('d/m/Y H:i:s') !== $valores[3]
                || in_array('', $valores, true) || $texto === '' || isset($publicacoes[$id[1]])) {
                return $vazio;
            }
            $publicacoes[$id[1]] = ['processo' => $numero, 'id_arquivo' => $id[1],
                'unidade' => $valores[0], 'magistrado' => $valores[1], 'tipo' => $valores[2],
                // Horário como publicado, sem conversão de fuso por inferência.
                'publicado_em_origem' => $valores[3], 'texto_relacao' => $texto];
        }
        $paginacao = $xp->query('//div[@id="Paginacao"]')->item(0);
        $paginas = 1;
        if ($paginacao !== null) {
            $links = $xp->query('.//a/@onclick', $paginacao);
            $posicoes = [];
            foreach ($links as $link) {
                if (preg_match('/submitForm\((\d+)\)/', $link->nodeValue, $m)) {
                    $posicoes[] = (int) $m[1];
                }
            }
            if ($posicoes === []) {
                return $vazio;
            }
            $paginas = max($posicoes) + 1;
        }
        if ($paginas < $pagina) {
            return $vazio;
        }

        return ['status' => 'confirmado', 'publicacoes' => array_values($publicacoes),
            'pagina_atual' => $pagina, 'paginas' => $paginas, 'tem_mais_paginas' => $pagina < $paginas,
            'originais_obtidos' => false];
    }

    private function texto(string $valor): string
    {
        return trim(preg_replace('/\s+/u', ' ', $valor) ?? '');
    }

    private function textoRelacao(\DOMNode $no): string
    {
        if ($no instanceof \DOMText) {
            return preg_replace('/\s+/u', ' ', $no->textContent) ?? '';
        }
        if (strtolower($no->nodeName) === 'br') {
            return "\n";
        }
        $texto = '';
        foreach ($no->childNodes as $filho) {
            $texto .= $this->textoRelacao($filho);
        }

        return in_array(strtolower($no->nodeName), ['p', 'div', 'li', 'tr', 'h1', 'h2', 'h3', 'h4'], true)
            ? "\n".$texto."\n" : $texto;
    }
}

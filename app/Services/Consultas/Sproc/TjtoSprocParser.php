<?php

namespace App\Services\Consultas\Sproc;

use DOMDocument;
use DOMNode;
use DOMXPath;
use RuntimeException;

/** Contrato real do SPROC público: docs/provedores/tjto-sproc/README.md. */
class TjtoSprocParser
{
    private function dom(string $html): DOMXPath
    {
        $html = mb_check_encoding($html, 'UTF-8') ? $html : mb_convert_encoding($html, 'UTF-8', 'Windows-1252');
        $dom = new DOMDocument;
        $anterior = libxml_use_internal_errors(true);
        try {
            $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($anterior);
        }

        return new DOMXPath($dom);
    }

    private function texto(?DOMNode $node): string
    {
        return trim(preg_replace('/\s+/u', ' ', $node?->textContent ?? '') ?? '');
    }

    private function pagina(DOMXPath $x): int
    {
        return (int) $x->evaluate('string(//input[@id="TXT_NRAbosolutePage"]/@value)');
    }

    public function partes(string $html): array
    {
        $x = $this->dom($html);
        $texto = $this->texto($x->query('//body')->item(0));
        if (! str_contains($texto, 'Consulta Processual pelo Nome da Parte') || $this->pagina($x) < 1) {
            throw new RuntimeException('Resposta de partes SPROC não reconhecida.');
        }
        $total = null;
        if (preg_match('/Total:\s*(\d+)/u', $texto, $m)) {
            $total = (int) $m[1];
        }
        $partes = [];
        foreach ($x->query('//a[contains(@href,"ResConProc01_Certidao.asp?")]') as $a) {
            parse_str(parse_url($a->getAttribute('href'), PHP_URL_QUERY) ?? '', $p);
            if (! preg_match('/^\d+$/', $p['TXT_Param1'] ?? '')) {
                throw new RuntimeException('Cadastro SPROC inválido.');
            }
            $tds = $x->query('./td', $x->query('ancestor::tr[1]', $a)->item(0));
            $partes[] = ['id' => $p['TXT_Param1'], 'nome' => $this->texto($a),
                'documento' => preg_replace('/\D/', '', $this->texto($tds->item(2)))];
        }

        return ['pagina' => $this->pagina($x), 'total' => $total, 'partes' => $partes,
            'tem_proxima' => $x->query('//input[@id="CMD_Proximo" and not(@disabled)]')->length > 0];
    }

    public function processos(string $html): array
    {
        $x = $this->dom($html);
        $texto = $this->texto($x->query('//body')->item(0));
        $total = preg_match('/Nº de registros:\s*(\d+)/u', $texto, $m) ? (int) $m[1] : null;
        if ($this->pagina($x) < 1 || ($total === null && ! preg_match('/Mostrando de \d+ a \d+/u', $texto))) {
            throw new RuntimeException('Relação de processos SPROC não reconhecida.');
        }
        $lista = [];
        foreach ($x->query('//a[contains(@href,"ResConProc02.asp?")]') as $a) {
            $numero = $this->texto($a);
            if (! preg_match('/^\d{4}\.\d{4}\.\d{4}-\d\/\d+$/', $numero)) {
                throw new RuntimeException('Protocolo SPROC inválido.');
            }
            $t = $this->texto($x->query('ancestor::table[1]', $a)->item(0));
            $classe = $this->texto($a->parentNode?->parentNode?->parentNode);
            $lista[] = ['processo' => $numero, 'classe' => trim(substr($classe, strlen($numero)), ' -'),
                'sistema_origem' => 'sproc', 'acervo_historico' => true,
                'movimentacoes_nao_servidas' => true,
                'distribuicao' => preg_match('/Data do Protocolo:\s*(\d{2}\/\d{2}\/\d{4} \d{2}:\d{2})/', $t, $d) ? $d[1] : '',
                'vara' => preg_match('/Órgão Julgador:\s*(.+?)(?=Requerente|Requerido|Relator|Localização|$)/u', $t, $v) ? trim($v[1]) : '',
                'url_origem' => 'http://sproc.tjto.jus.br/SPROCNEWCONSULTAS/Juridico/'.$a->getAttribute('href')];
        }

        return ['pagina' => $this->pagina($x), 'total' => $total, 'processos' => $lista,
            'documento_parte' => preg_match('/CGC\s*:\s*([\d.\/-]+)/u', $texto, $doc) ? preg_replace('/\D/', '', $doc[1]) : null,
            'tem_proxima' => $x->query('//input[@id="CMD_Proximo" and not(@disabled)]')->length > 0];
    }

    public function ficha(string $html, string $numero): array
    {
        $x = $this->dom($html);
        $texto = $this->texto($x->query('//body')->item(0));
        if (! str_contains($texto, 'Dados Gerais') || ! str_contains($texto, $numero) || ! str_contains($texto, 'Movimentações')) {
            throw new RuntimeException('Ficha SPROC não reconhecida.');
        }
        $movimentos = [];
        foreach ($x->query('//tr') as $tr) {
            $tds = $x->query('./td', $tr);
            $data = $this->texto($tds->item(0));
            if ($tds->length === 3 && preg_match('/^\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}$/', $data)) {
                $evento = preg_replace('/^\d+(?=\D)/', '', $this->texto($tds->item(1)));
                $observacao = $this->texto($tds->item(2));
                $movimentos[] = ['data' => $data, 'movimento' => $evento.($observacao === '' ? '' : ' — '.$observacao)];
            }
        }
        $campos = [];
        foreach ($x->query('//td[font/b]') as $td) {
            $label = $this->texto($x->query('./font[1]', $td)->item(0));
            $campos[$label] = $this->texto($x->query('./font/b', $td)->item(0));
        }
        if (! str_starts_with($campos['Numero do Processo:'] ?? '', $numero.' ')) {
            throw new RuntimeException('A ficha não corresponde ao protocolo solicitado.');
        }
        $partes = [];
        foreach ($x->query('//td/font') as $font) {
            $t = $this->texto($font);
            if (preg_match('/^(Requerente|Requerido|Autor|Réu)\s*:\s*(.+)$/u', $t, $m)) {
                $partes[] = ['tipo' => $m[1], 'nome' => $m[2]];
            }
        }

        return ['processo' => $numero, 'classe' => trim(str_replace($numero, '', $campos['Numero do Processo:'] ?? '')),
            'distribuicao' => $campos['Data do Protocolo:'] ?? '', 'partes' => $partes,
            'ultimas_movimentacoes' => $movimentos, 'movimentacoes_nao_servidas' => false,
            'acervo_historico' => true, 'sistema_origem' => 'sproc'];
    }
}

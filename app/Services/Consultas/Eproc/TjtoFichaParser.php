<?php

namespace App\Services\Consultas\Eproc;

use DOMDocument;
use DOMXPath;

/** Contrato da consulta_publica do TJTO, medido por número em 2026-10-06. */
class TjtoFichaParser
{
    public function ficha(string $capa, string $partes, string $eventos): ?array
    {
        $x = $this->dom($capa);
        $registro = [];
        foreach (['Número do Processo' => 'processo', 'Data de autuação' => 'distribuicao', 'Situação' => 'situacao', 'Órgão Julgador' => 'vara', 'Magistrado(a)' => 'juiz', 'Relator(a)' => 'relator', 'Classe' => 'classe'] as $rotulo => $campo) {
            $registro[$campo] = $this->texto($x->query('//p[normalize-space(.)="'.$rotulo.'"]/following-sibling::p[1]')->item(0)?->textContent ?? '');
        }
        if (! preg_match('/^\d{7}-\d{2}\.\d{4}\.8\.27\.\d{4}$/', $registro['processo'])) {
            return null;
        }
        $registro['distribuicao'] = preg_replace('/ (\d{2}:\d{2}):\d{2}$/', ' às $1', $registro['distribuicao']);
        $registro['assunto'] = $this->texto($x->query('//li[@aria-label="assunto principal"]')->item(0)?->textContent ?? '');
        if ($registro['relator'] !== '') {
            $registro['juiz'] = $registro['relator'];
        }
        $registro['partes_rotulos'] = [];
        foreach ($this->dom($partes)->query('//div[contains(concat(" ",normalize-space(@class)," ")," column ")]') as $coluna) {
            $xp = new DOMXPath($coluna->ownerDocument);
            $rotulo = mb_strtolower($this->texto($xp->query('./h1', $coluna)->item(0)?->textContent ?? ''));
            if ($rotulo === '') {
                continue;
            }
            $registro['partes_rotulos'][] = $rotulo;
            $registro[$rotulo] = '';
            foreach ($xp->query('./ul/li', $coluna) as $li) {
                $nome = '';
                foreach ($li->childNodes as $filho) {
                    if ($filho->nodeName !== 'ul') {
                        $nome .= $filho->textContent;
                    }
                }
                $advogados = array_map(fn ($n) => $this->texto($n->textContent), iterator_to_array($xp->query('./ul/li', $li)));
                $parte = $this->texto(preg_replace('/\([^)]*\)/', '', $nome));
                if ($advogados) {
                    $parte .= ' Advogado: '.implode(' | ', $advogados);
                }
                $registro[$rotulo] .= ($registro[$rotulo] !== '' ? ' | ' : '').$parte;
            }
        }
        $registro['ultimas_movimentacoes'] = [];
        $numeros = [];
        $xe = $this->dom($eventos);
        foreach ($xe->query('//table[.//th[contains(.,"Descrição do Evento")]]//tr[@id]') as $tr) {
            $td = $tr->getElementsByTagName('td');
            if ($td->length < 3) {
                continue;
            }
            $n = (int) ltrim($this->texto($td->item(0)->textContent), '#');
            $numeros[] = $n;
            $registro['ultimas_movimentacoes'][] = ['evento' => $n, 'data' => preg_replace('/ (\d{2}:\d{2}):\d{2}$/', ' às $1', $this->texto($td->item(1)->textContent)), 'movimento' => $this->texto($td->item(2)->textContent)];
        }
        $maior = $numeros ? max($numeros) : 0;
        $registro['eventos_janela'] = ['maior' => $maior, 'visiveis' => count($numeros)];
        sort($numeros);
        if (! $numeros || $numeros !== range(1, $maior)) {
            $registro['janela_movimentacoes'] = 'Somente eventos publicados na consulta pública do TJTO; histórico completo não confirmado.';
        }

        return $registro;
    }

    private function dom(string $html): DOMXPath
    {
        $d = new DOMDocument;
        @$d->loadHTML('<?xml encoding="UTF-8">'.$html);

        return new DOMXPath($d);
    }

    private function texto(string $texto): string
    {
        return trim(preg_replace('/\s+/u', ' ', $texto));
    }
}

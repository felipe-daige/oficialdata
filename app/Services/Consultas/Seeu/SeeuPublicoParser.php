<?php

namespace App\Services\Consultas\Seeu;

use App\Support\DataBr;
use DOMDocument;
use DOMXPath;
use UnexpectedValueException;

/** Contrato público medido: docs/provedores/cnj/README.md. */
class SeeuPublicoParser
{
    public function dom(string $html): DOMXPath
    {
        $doc = new DOMDocument;
        $anterior = libxml_use_internal_errors(true);
        try {
            // O corpo já foi convertido; metas WinAnsi aninhadas não podem reinterpretá-lo.
            $html = preg_replace('/<meta\b[^>]*charset[^>]*>/i', '', $html);
            $doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($anterior);
        }

        return new DOMXPath($doc);
    }

    public function ficha(string $html, string $cnj): array
    {
        $xp = $this->dom($html);
        $titulo = $xp->query('//form[@id="processoBuscaForm"]//h3')->item(0);
        if (! $titulo || ! preg_match('/Processo\s+(\d{7}-\d{2}\.\d{4}\.\d\.\d{2}\.\d{4})/u', $titulo->textContent, $m)
            || $m[1] !== $cnj) {
            throw new UnexpectedValueException('O SEEU não confirmou a ficha do número solicitado.');
        }
        $campos = [];
        foreach ($xp->query('//form[@id="processoBuscaForm"]//td[label]') as $td) {
            $rotulo = $this->texto($xp->query('./label', $td)->item(0));
            $valor = $xp->query('following-sibling::td[1]', $td)->item(0);
            if ($valor) {
                $copia = $valor->cloneNode(true);
                // Código JS de callout não faz parte do valor do campo.
                foreach (iterator_to_array($copia->getElementsByTagName('script')) as $script) {
                    $script->parentNode->removeChild($script);
                }
                $campos[rtrim($rotulo, ':')] = $this->texto($copia);
            }
        }
        if (($campos['Nível de Sigilo'] ?? '') !== 'Público'
            || empty($campos['Classe Processual']) || empty($campos['Assunto Principal'])
            || empty($campos['Juízo']) || empty($campos['Comarca/Subseção'])) {
            throw new UnexpectedValueException('O SEEU não confirmou os dados e o acesso público da ficha.');
        }
        $partes = [];
        foreach ($xp->query('//div[@id="tabprefix1"]//h4') as $tituloPolo) {
            $polo = $this->texto($tituloPolo);
            foreach ($xp->query('following-sibling::table[1]/tbody/tr', $tituloPolo) as $tr) {
                $nome = $this->texto($xp->query('./td[1]', $tr)->item(0));
                if ($nome !== '') {
                    $partes[$polo][] = ['nome' => $nome];
                }
            }
        }

        $distribuicao = null;
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2}) (\d{2}:\d{2})/', $campos['Distribuição'] ?? '', $data)) {
            $distribuicao = $data[3].'/'.$data[2].'/'.$data[1].' '.$data[4];
        }

        return ['numero_processo' => $cnj, 'classe_processual' => $campos['Classe Processual'],
            'assunto_principal' => $campos['Assunto Principal'], 'comarca' => $campos['Comarca/Subseção'],
            'orgao_julgador' => $campos['Juízo'], 'juiz' => $campos['Juiz'] ?? null,
            'situacao' => ($campos['Extinto'] ?? '') === 'Sim' ? 'Extinto' : (($campos['Extinto'] ?? '') === 'Não' ? 'Não extinto' : null),
            'data_distribuicao' => $distribuicao,
            'nivel_sigilo' => 'Público', 'partes' => $partes, 'informacoes_gerais' => $campos];
    }

    public function movimentacoes(string $html): array
    {
        $xp = $this->dom($html);
        $tabela = $xp->query('//table[@id="idTableMovimentacoesmov1Grau1"]');
        if ($tabela->length !== 1) {
            throw new UnexpectedValueException('O SEEU não confirmou a tabela de movimentações públicas.');
        }
        $saida = [];
        foreach ($xp->query('./tbody/tr[starts-with(@id,"mov1Grau")]', $tabela->item(0)) as $tr) {
            $tds = $xp->query('./td', $tr);
            if ($tds->length !== 5) {
                throw new UnexpectedValueException('O SEEU respondeu com uma linha de movimentação incompleta.');
            }
            $seq = $this->texto($tds->item(1));
            $datahora = $this->texto($tds->item(2));
            $evento = $this->texto($xp->query('./b | ./strike/b', $tds->item(3))->item(0));
            if (! ctype_digit($seq) || isset($saida[$seq])
                || ! preg_match('/^(\d{2}\/\d{2}\/\d{4}) \d{2}:\d{2}:\d{2}$/', $datahora, $data)
                || DataBr::parse($data[1]) === null || $evento === '') {
                throw new UnexpectedValueException('O SEEU respondeu com uma movimentação incompleta ou duplicada.');
            }
            $saida[$seq] = ['sequencia' => $seq, 'datahora' => $datahora, 'evento' => $evento,
                'descricao' => $this->texto($tds->item(3)),
                'invalido' => str_contains($tr->getAttribute('id'), ',INVALIDO,'),
                'movimentado_por' => $this->texto($tds->item(4))];
        }
        if ($saida === []) {
            throw new UnexpectedValueException('Tabela sem atos não confirma ausência de movimentações.');
        }
        // Nas duas amostras reais o AJAX entrega 1..última sequência, incluindo invalidados.
        // Um bloco cortado ou uma lacuna não pode ser vendido como trilha integral.
        if (min(array_keys($saida)) !== 1 || max(array_keys($saida)) !== count($saida)) {
            throw new UnexpectedValueException('O SEEU não confirmou a sequência completa de movimentações.');
        }
        krsort($saida, SORT_NUMERIC);

        return array_values($saida);
    }

    private function texto(?\DOMNode $node): string
    {
        return trim(preg_replace('/\s+/u', ' ', str_replace("\u{00a0}", ' ', $node?->textContent ?? '')) ?? '');
    }
}

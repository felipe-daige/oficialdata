<?php

namespace App\Services\Consultas\Inpi;

/**
 * Lê as telas da busca de marcas por titular do pePI (`busca.inpi.gov.br/pePI`). Contrato medido
 * em `docs/provedores/inpi/inpi-marcas-titular.md`. As páginas são ISO-8859-1 e vêm INTEIRAS em
 * latin-1 (sem o mojibake da SPU).
 */
class PepiParser
{
    public function decodificar(string $bytes): string
    {
        return mb_convert_encoding($bytes, 'UTF-8', 'ISO-8859-1');
    }

    /**
     * Primeiro passo: os TITULARES com aquele CPF/CNPJ. Um documento pode ter várias grafias de
     * titular ("PETROBRAS" e "PETROBRÁS" são dois titulares no INPI, com 1.022 processos só no
     * segundo), e cada uma abre a própria lista de marcas pelo índice `pos`.
     *
     * `[]` = "Nenhum Nome de Titular foi encontrado" (nada consta). `null` = página não reconhecida.
     *
     * @return list<array{pos: int, nome: string}>|null
     */
    public function titulares(string $html): ?array
    {
        if (preg_match('#Nenhum\s+Nome\s+de\s+Titular\s+foi\s+encontrado#i', $html) === 1) {
            return [];
        }

        preg_match_all('#Action=searchMarca&(?:amp;)?tipoPesquisa=BY_CNPJ_NOME&(?:amp;)?pos=(\d+)"[^>]*>(.*?)</a>#is', $html, $m, PREG_SET_ORDER);

        if ($m === []) {
            return null;
        }

        return array_map(fn (array $t) => ['pos' => (int) $t[1], 'nome' => $this->texto($t[2])], $m);
    }

    /**
     * Segundo passo: a página de processos de UM titular, no formato de `processos[]` da revenda
     * (`numero, prioridade, tipo, marca, registro, situacao, titular, classe`). `tipo` e `registro`
     * são ÍCONES na tela — o texto sai do `alt` ("Marca Mista", "Marca Registrada").
     *
     * @return array{total: int, pagina_atual: int, total_paginas: int, processos: list<array<string, string>>}|null
     */
    public function processos(string $html): ?array
    {
        if (preg_match('#Foram\s+encontrados\s*(?:<b>)?\s*(\d+)\s*(?:</b>)?\s*processos.*?p.gina\s*(?:<b>)?\s*(\d+)\s*(?:</b>)?\s*de\s*(?:<b>)?\s*(\d+)#isu', $html, $cab) !== 1) {
            return null;
        }

        $processos = [];
        preg_match_all('#<tr\s+bgColor[^>]*class=normal>(.*?)</tr>#is', $html, $linhas);

        foreach ($linhas[1] as $linha) {
            preg_match_all('#<td[^>]*>(.*?)</td>#is', $linha, $tds);
            $c = $tds[1];
            if (count($c) < 8) {
                continue;
            }

            $processos[] = [
                'numero' => $this->texto($c[0]),
                'prioridade' => $this->texto($c[1]),
                'tipo' => $this->alt($c[2]),
                'marca' => $this->texto($c[3]),
                'registro' => $this->alt($c[4]),
                'situacao' => $this->texto($c[5]),
                'titular' => $this->texto($c[6]),
                'classe' => $this->texto($c[7]),
            ];
        }

        return [
            'total' => (int) $cab[1],
            'pagina_atual' => (int) $cab[2],
            'total_paginas' => (int) $cab[3],
            'processos' => $processos,
        ];
    }

    private function alt(string $html): string
    {
        return preg_match('#alt="([^"]*)"#i', $html, $m) === 1 ? $this->texto($m[1]) : '';
    }

    private function texto(string $html): string
    {
        $html = preg_replace('#<!--.*?-->#s', '', $html) ?? $html;
        $texto = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $texto = str_replace("\u{00A0}", ' ', $texto);

        return trim(preg_replace('/\s+/u', ' ', $texto) ?? '');
    }
}

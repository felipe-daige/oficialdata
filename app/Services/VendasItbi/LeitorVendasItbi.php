<?php

namespace App\Services\VendasItbi;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Lê os arquivos do ITBI e devolve só venda inteira de apartamento, com valor, área, CEP e número. Nenhum arquivo
 * traz comprador ou vendedor; a unidade vendida também não é guardada.
 */
class LeitorVendasItbi
{
    private const VALOR_MINIMO = 50000;

    private const AREA_MINIMA = 15;

    /**
     * @param  list<string>  $arquivos
     * @return iterable<array{data: string, valor: float, area: float, cep: string, numero: string, logradouro: string, bairro: string}>
     */
    public function linhas(string $cidade, array $arquivos): iterable
    {
        $vistas = [];
        foreach ($arquivos as $arquivo) {
            $linhas = match ($cidade) {
                'sao_paulo' => $this->saoPaulo($arquivo),
                'belo_horizonte' => $this->beloHorizonte($arquivo),
                'porto_alegre' => $this->portoAlegre($arquivo),
            };
            foreach ($linhas as $l) {
                $id = md5((string) $l['id'], true);
                unset($l['id']);
                $l['numero'] = ltrim((string) preg_replace('/\D/', '', $l['numero']), '0');
                if (isset($vistas[$id]) || $l['data'] === null || $l['valor'] < self::VALOR_MINIMO || $l['area'] < self::AREA_MINIMA
                    || strlen($l['cep']) !== 8 || $l['numero'] === '') {
                    continue;
                }
                $vistas[$id] = true;
                yield $l;
            }
        }
    }

    private function saoPaulo(string $arquivo): iterable
    {
        $abas = 0;
        foreach (PlanilhaXlsx::abas($arquivo) as $linhas) {
            $col = null;
            foreach ($linhas as $r) {
                if ($col === null) {
                    // Legendas e tabelas de uso são abas sem este cabeçalho.
                    if (! str_contains((string) ($r[0] ?? ''), 'Cadastro (SQL)')) {
                        break;
                    }
                    $col = $this->colunas($r, ['rua' => 'Nome do Logradouro', 'numero' => 'Número', 'bairro' => 'Bairro', 'cep' => 'CEP', 'natureza' => 'Natureza de Transação',
                        'valor' => 'Valor de Transação', 'data' => 'Data de Transação', 'parte' => 'Proporção Transmitida', 'area' => 'Área Construída', 'uso' => 'Descrição do uso']);
                    $abas++;

                    continue;
                }
                $c = fn (string $k) => trim((string) ($r[$col[$k]] ?? ''));
                if (! str_starts_with($c('natureza'), '1.') || (float) $c('parte') < 99 || ! str_contains(mb_strtoupper($c('uso')), 'APARTAMENTO EM')) {
                    continue;
                }
                $dias = (int) $c('data');
                yield ['id' => implode('|', [$r[0], $dias, $c('valor')]), 'valor' => (float) $c('valor'), 'area' => (float) $c('area'),
                    'data' => $dias > 40000 ? CarbonImmutable::create(1899, 12, 30)->addDays($dias)->toDateString() : null,
                    'cep' => str_pad(explode('.', $c('cep'))[0], 8, '0', STR_PAD_LEFT), 'numero' => explode('.', $c('numero'))[0], 'logradouro' => $c('rua'), 'bairro' => $c('bairro')];
            }
        }
        if ($abas === 0) {
            throw new RuntimeException('A planilha de São Paulo mudou de formato.');
        }
    }

    private function beloHorizonte(string $arquivo): iterable
    {
        $col = null;
        foreach ($this->csv($arquivo) as $r) {
            if ($col === null) {
                $col = $this->colunas($r, ['endereco' => 'Endereco', 'bairro' => 'Bairro', 'area' => 'Area Construida Adquirida', 'tipo' => 'Tipo Construtivo',
                    'uso' => 'Tipo Ocupacao', 'valor' => 'Valor Declarado', 'data' => 'Data Quita']);

                continue;
            }
            $c = fn (string $k) => trim((string) ($r[$col[$k]] ?? ''));
            // "RUA JAIME GOMES 62 - APT 301 - FLORESTA - 31015-240 - BELO HORIZONTE - MG"
            if ($c('tipo') !== 'AP' || ! str_contains(mb_strtoupper($c('uso')), 'RESID') || ! preg_match('/^(.+?) (\d+)(?: -|$)/', $c('endereco'), $e)) {
                continue;
            }
            preg_match('/(\d{5})-?(\d{3})\b/', $c('endereco'), $cep);
            yield ['id' => implode('|', [$c('endereco'), $c('data'), $c('valor')]), 'valor' => $this->decimal($c('valor')), 'area' => $this->decimal($c('area')),
                'data' => preg_match('#^(\d{2})/(\d{2})/(\d{4})#', $c('data'), $d) ? "{$d[3]}-{$d[2]}-{$d[1]}" : null,
                'cep' => ($cep[1] ?? '').($cep[2] ?? ''), 'numero' => $e[2], 'logradouro' => $e[1], 'bairro' => $c('bairro')];
        }
    }

    private function portoAlegre(string $arquivo): iterable
    {
        $zip = new ZipArchive;
        if ($zip->open($arquivo) !== true) {
            throw new RuntimeException('O arquivo de Porto Alegre não abriu.');
        }
        $csv = $arquivo.'.csv';
        file_put_contents($csv, $zip->getStream($zip->getNameIndex(0)));
        $zip->close();
        $col = null;
        foreach ($this->csv($csv) as $r) {
            if ($col === null) {
                $col = $this->colunas($r, ['guia' => 'numero_guia', 'data' => 'data_pagamento', 'valor' => 'base_de_calculo', 'parte' => 'perc_transmitido', 'tipo' => 'finalidade_construcao',
                    'rua' => 'logradouro', 'numero' => 'n_endereco', 'bairro' => 'bairro', 'cep' => 'cep', 'area' => 'area_constr_privativa']);

                continue;
            }
            $c = fn (string $k) => trim((string) ($r[$col[$k]] ?? ''));
            if ((float) $c('parte') < 99 || ! str_starts_with($c('tipo'), 'APARTAMENTO')) {
                continue;
            }
            yield ['id' => $c('guia'), 'valor' => (float) $c('valor'), 'area' => (float) $c('area'),
                'data' => preg_match('/^\d{4}-\d{2}-\d{2}/', $c('data'), $d) ? $d[0] : null,
                'cep' => $c('cep'), 'numero' => $c('numero'), 'logradouro' => $c('rua'), 'bairro' => $c('bairro')];
        }
    }

    /**
     * Posição de cada coluna pelo começo do nome, sem acento. Coluna sumida derruba a carga e a base anterior fica no ar.
     *
     * @param  array<string, string>  $nomes
     * @return array<string, int>
     */
    private function colunas(array $cabecalho, array $nomes): array
    {
        $limpo = fn ($t) => Str::lower(Str::ascii(trim((string) $t, "\xEF\xBB\xBF \"")));
        $cabecalho = array_map($limpo, $cabecalho);
        $saida = [];
        foreach ($nomes as $chave => $nome) {
            $nome = $limpo($nome);
            $i = array_search($nome, $cabecalho, true);
            $i = $i !== false ? $i : collect($cabecalho)->search(fn ($c) => str_contains($c, $nome));
            if ($i === false) {
                throw new RuntimeException("O arquivo do ITBI veio sem a coluna \"{$nome}\".");
            }
            $saida[$chave] = (int) $i;
        }

        return $saida;
    }

    private function csv(string $arquivo): iterable
    {
        $utf8 = mb_check_encoding((string) file_get_contents($arquivo), 'UTF-8');
        $f = fopen($arquivo, 'r');
        while (($r = fgetcsv($f, null, ';', '"', '')) !== false) {
            yield $utf8 ? $r : array_map(fn ($v) => mb_convert_encoding((string) $v, 'UTF-8', 'ISO-8859-1'), $r);
        }
        fclose($f);
    }

    private function decimal(string $v): float
    {
        return (float) str_replace(['.', ','], ['', '.'], $v);
    }
}

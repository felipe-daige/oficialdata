<?php

namespace App\Services\Consultas\Fontes\Advocacia\Concerns;

/**
 * O que toda CEAT com TRT FIXO da busca processual nacional tem em comum — a Digital
 * ({@see \App\Services\Consultas\Fontes\Advocacia\CeatDigitalTrtNacionalFonte}) e a física
 * ({@see \App\Services\Consultas\Fontes\Advocacia\CeatTrtNacionalFonte}): o TRT da região, o
 * segmento CNJ que a projeção usa para a sigla e o formato que a busca lê (`registros[]`,
 * `total_registros`, `relacao_limitada`).
 *
 * Spec: docs/plataforma/api/busca-processual-nacional.md §10 e §11.
 */
trait CeatNacionalPorRegiao
{
    /**
     * Teto de `registros[]` na resposta da busca; a contagem segue completa em `total_registros`. Era
     * 100 e cortava a lista de certidão grande (lote 1170: TRT1 com 167, TRT15 com 101). Agora é o
     * mesmo teto do que o bloco grava (`CeatDigitalTrtDiretaFonte::MAX_PROCESSOS_GRAVADOS`).
     */
    public const MAX_REGISTROS = 500;

    public function trt(): int
    {
        return $this->trt;
    }

    /** Segmento CNJ do tribunal (`5.03`), o que a projeção usa para a sigla. */
    public function segmentoCnj(): string
    {
        return '5.'.str_pad((string) $this->trt, 2, '0', STR_PAD_LEFT);
    }

    public function chave(): string
    {
        return self::PREFIXO.$this->trt;
    }

    /**
     * Acrescenta ao bloco já normalizado da certidão o formato da busca nacional.
     *
     * @param  array<string, mixed>  $saida
     * @return array<string, mixed>
     */
    protected function comRegistrosDaBusca(array $saida): array
    {
        $bloco = (array) ($saida[$this->chave()] ?? []);
        $status = strtoupper((string) ($bloco['status'] ?? ''));

        if (! in_array($status, ['POSITIVA', 'NEGATIVA'], true)) {
            return $saida;
        }

        $registros = [];
        foreach ((array) ($bloco['processos_por_vara'] ?? []) as $grupo) {
            $vara = trim((string) ($grupo['vara'] ?? ''));
            // "Só pelo nome" (TRT1/TRT2) é possível homônimo: não é processo do documento.
            if (str_contains($vara, 'homônimo')) {
                continue;
            }
            foreach ((array) ($grupo['processos'] ?? []) as $numero) {
                if (count($registros) >= self::MAX_REGISTROS) {
                    break 2;
                }
                $registros[] = ['processo' => (string) $numero, 'vara' => $vara !== '' ? $vara : null];
            }
        }
        $total = (int) ($bloco['total_processos'] ?? count($registros));

        $bloco['registros'] = $registros;
        $bloco['total_registros'] = $status === 'NEGATIVA' ? 0 : $total;
        // Não há página 2 a comprar: a certidão inteira está no documento anexo.
        $bloco['tem_mais_paginas'] = false;
        $bloco['relacao_limitada'] = $status === 'POSITIVA' && $total > count($registros);
        $saida[$this->chave()] = $bloco;

        return $saida;
    }
}

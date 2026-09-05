<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJSP 2º grau — processos por parte (`tribunal/tjsp/segundo-grau`), e-SAJ/cposg. Lista os
 * recursos e ações originárias de segunda instância em que o CPF/CNPJ figura como parte.
 *
 * É fonte SEPARADA da de 1º grau de propósito: `Fonte` = 1 chamada, e os dois acervos do e-SAJ são
 * distintos. O smoke provou que a separação é real e não teórica — o mesmo CNPJ com 40 páginas no
 * 1º grau devolveu `612` ("nada consta") no 2º. Quem quer cobertura completa seleciona as duas.
 *
 * Contrato CONFIRMADO em smoke pago (2026-07-28, `200`, `header.price` R$ 0,20, comprovante
 * `.html`): `data[0]` traz `lista_processos[]` + `numero_paginas` + o DRILL do primeiro processo
 * espalhado no mesmo nível (`numero_processo`, `classe`, `assunto`, `area`, `relator`,
 * `orgao_julgador`, `secao`, `origem`, `valor_acao`, `volume_apenso`, `partes[]`
 * {`tipo_participacao`, `nome_parte`, `advogados`}, `movimentacoes[]` {`data`, `descricao`},
 * `julgamentos`, `composicao_julgamento`, `dados_primeira_instancia`, `peticoes`,
 * `subprocessos_recursos`, `apensos_vinculados`).
 *
 * ⚠️ **`lista_processos` é lista de NÚMEROS soltos, não de objetos** — diferente de todas as
 * outras fontes processuais. Descoberto no smoke: o normalizador genérico produzia 24 registros
 * vazios. O tratamento vive em `TjspProcessosFonteBase::mapearSucesso`.
 *
 * Como a relação só tem números, o drill é o único detalhe disponível sem pagar de novo — vai para
 * `processo_detalhado`. **Não é o primeiro item de `lista_processos`**: no smoke a relação trazia
 * números de 2º grau (`21…-2026.8.26.0000`) e o drill era um processo de origem
 * (`1500649-95.2024.8.26.0050`). Por isso o rótulo não promete ordem — chamá-lo de "primeiro
 * processo" seria afirmar um vínculo que a origem não declara. Detalhar os demais exigiria 1
 * chamada paga por número: ação sob demanda, nunca automática no lote.
 */
class TjspSegundoGrauFonte extends TjspProcessosFonteBase
{
    /** Campos do drill preservados no bloco (subset enxuto do data[0]). */
    private const CAMPOS_DRILL = [
        'numero_processo', 'classe', 'assunto', 'area', 'relator', 'orgao_julgador',
        'secao', 'origem', 'valor_acao', 'partes', 'movimentacoes',
    ];

    private const MAX_MOVIMENTACOES = 3;

    private const MAX_DESCRICAO_MOVIMENTO = 300;

    public function chave(): string
    {
        return 'tjsp_segundo_grau';
    }

    public function slug(): string
    {
        return 'tribunal/tjsp/segundo-grau';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.tjsp_segundo_grau', 1.00);
    }

    protected function chavesLista(): array
    {
        return ['lista_processos'];
    }

    protected function chaveTotalPaginas(): string
    {
        return 'numero_paginas';
    }

    public function chaveParamProcesso(): string
    {
        return 'numero_processo';
    }

    public function grausAtendidos(): array
    {
        return [2];
    }

    /**
     * O 2º grau devolve `lista_processos[]` como NÚMEROS SOLTOS — a relação não carrega
     * movimentação. As `movimentacoes[]` vêm só no drill de UM processo, que nem sequer
     * corresponde ao item 0 da lista. Portanto a relação por documento não serve para detectar
     * movimentação aqui; só a consulta POR NÚMERO (que devolve o drill daquele processo) serve.
     */
    public function movimentacoesDe(array $registro): array
    {
        $movs = $registro['movimentacoes'] ?? [];

        if (! is_array($movs)) {
            return [];
        }

        $saida = [];
        foreach ($movs as $mov) {
            if (! is_array($mov)) {
                continue;
            }

            $texto = trim((string) ($mov['descricao'] ?? ''));
            $bruta = $mov['data'] ?? null;
            $data = is_string($bruta) ? \App\Support\DataBr::parse($bruta) : null;

            if ($texto === '' || $data === null) {
                continue;
            }

            $saida[] = ['data' => $data->toDateString(), 'texto' => $texto];
        }

        return $saida;
    }

    /**
     * Só usado se a origem passar a devolver objetos em `lista_processos` — hoje ela devolve
     * números, tratados pelo ramo escalar da base. Mantido para não regredir em silêncio.
     */
    protected function camposResumo(): array
    {
        return [
            'numero_processo', 'processo', 'classe', 'assunto', 'area',
            'relator', 'orgao_julgador', 'secao', 'origem', 'partes', 'valor_acao',
        ];
    }

    protected function extras(array $data): array
    {
        $drill = array_filter(
            array_intersect_key($data, array_flip(self::CAMPOS_DRILL)),
            fn ($v) => $v !== null && $v !== '' && $v !== [],
        );

        if (is_array($drill['movimentacoes'] ?? null)) {
            $drill['movimentacoes'] = array_map(
                fn ($m) => is_array($m)
                    ? ['data' => $m['data'] ?? null, 'descricao' => $this->resumirMovimento($m['descricao'] ?? '')]
                    : ['descricao' => $this->resumirMovimento((string) $m)],
                array_slice($drill['movimentacoes'], 0, self::MAX_MOVIMENTACOES),
            );
        }

        return $drill === [] ? [] : ['processo_detalhado' => $drill];
    }

    /**
     * Uma única movimentação do e-SAJ pode trazer ~2 KB de boilerplate (pauta de julgamento
     * virtual, resolução do CNJ, manuais). Persistir isso por consulta, por alvo, não informa
     * mais que a primeira linha — corta preservando o começo, que é onde está o ato.
     */
    private function resumirMovimento(string $descricao): string
    {
        $descricao = trim(preg_replace('/\s+/u', ' ', $descricao) ?? '');

        return mb_strlen($descricao) > self::MAX_DESCRICAO_MOVIMENTO
            ? mb_substr($descricao, 0, self::MAX_DESCRICAO_MOVIMENTO).'…'
            : $descricao;
    }
}

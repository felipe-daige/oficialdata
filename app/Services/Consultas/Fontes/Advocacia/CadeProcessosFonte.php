<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteListaInfoSimples;

/** Processos e documentos administrativos no SEI do CADE. */
class CadeProcessosFonte extends FonteListaInfoSimples
{
    public function chave(): string
    {
        return 'cade_processos';
    }

    public function slug(): string
    {
        return 'cade/processos';
    }

    public function pronta(): bool
    {
        // A consulta avulsa atual executa alvos CPF/CNPJ, mas esta origem exige processo ou termo.
        // Manter hard-gated mesmo se entrar na allowlist para nunca disparar uma busca ampla paga.
        return false;
    }

    public function aceitaPessoa(): array
    {
        return [];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.cade_processos', 1.00);
    }

    protected function chavesLista(): array
    {
        return ['processos'];
    }

    /**
     * Contrato do painel InfoSimples, recebido em 2026-07-26 (sem chamada externa):
     * - origem: pesquisa pública do SEI/CADE;
     * - modos: processo/documento, query livre ou interessado_remetente; pagina default 1;
     * - tipo_pesquisa aceita os valores exatos "processos", "documentos gerados" e
     *   "documentos externos"; ausente pesquisa os três tipos;
     * - fluxo preparado: somente número de processo/documento, sem paginação automática;
     * - cada item de data[] contém metadados, paginação, andamentos[] e protocolos[];
     * - 611: origem incompleta; 612: nenhum registro; ambos billable no exemplo;
     * - o 200 de exemplo não trouxe comprovante; 611/612 podem trazer site_receipts[].
     *
     * Smoke autorizado de 2026-07-27: code 200, billable=true, price=0.24, data_count=6 e seis
     * comprovantes no topo; as chaves reais coincidem com o mapping. A cobrança interna segue no
     * stub de R$ 1,00. Busca livre, interessado e páginas adicionais exigem política explícita de
     * input, homônimos e custo antes de qualquer liberação pública.
     */
    public function params(array $alvo): array
    {
        $processo = trim((string) ($alvo['processo'] ?? ''));

        return $processo !== '' ? ['processo' => $processo] : [];
    }

    public function aplicavelPara(array $alvo): bool
    {
        return $this->params($alvo) !== [];
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'Informe um número de processo ou documento para consultar o CADE.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status !== 'sucesso') {
            return parent::normalizar($raw, $status);
        }

        $processos = array_values(array_filter(
            (array) ($raw['data'] ?? []),
            fn ($processo) => is_array($processo),
        ));

        $adaptado = $raw;
        $adaptado['data'] = [[
            'processos' => $processos,
            'total' => is_numeric($raw['data_count'] ?? null)
                ? (int) $raw['data_count']
                : count($processos),
            'site_receipt' => $this->primeiroComprovanteDosProcessos($processos),
        ]];

        return parent::normalizar($adaptado, $status);
    }

    protected function camposResumo(): array
    {
        return [
            'pagina',
            'total_paginas',
            'andamentos',
            'data_registro',
            'interessados',
            'processo',
            'protocolos',
            'tipo',
            'mensagem',
            'codigo_autenticidade',
            'url',
        ];
    }

    protected function maxRegistros(): int
    {
        return max(1, (int) config('consultas.lista_max_registros_processual', 200));
    }

    private function primeiroComprovanteDosProcessos(array $processos): ?string
    {
        foreach ($processos as $processo) {
            $url = $processo['site_receipt'] ?? null;
            if (is_string($url) && trim($url) !== '') {
                return trim($url);
            }
        }

        return null;
    }
}

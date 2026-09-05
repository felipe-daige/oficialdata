<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteListaInfoSimples;

/** Processos administrativos fiscais no Conselho Administrativo de Recursos Fiscais. */
class CarfProcessoFonte extends FonteListaInfoSimples
{
    public function chave(): string
    {
        return 'carf_processo';
    }

    public function slug(): string
    {
        return 'carf/processo';
    }

    public function pronta(): bool
    {
        return parent::pronta() && $this->validadaParaPublico();
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.carf_processo', 1.00);
    }

    protected function chavesLista(): array
    {
        return ['processos'];
    }

    /**
     * Contrato do painel InfoSimples, recebido em 2026-07-26 (sem chamada externa):
     * - origem: CARF/SINCON;
     * - modos: processo, cpf ou cnpj; data_inicio/data_fim ISO são filtros opcionais;
     * - fluxo atual: somente cpf/cnpj do alvo, sem período;
     * - cada item de data[] representa um processo e contém processo, contribuinte, data,
     *   tributo, andamentos[] e recursos[]; o resumo respeita o teto processual configurado;
     * - 611: origem incompleta; 612: nenhum registro; ambos billable no exemplo;
     * - o 200 de exemplo não trouxe comprovante; 611/612 podem trazer site_receipts[].
     *
     * O preço "0.2" é exemplo histórico do painel, não custo vigente confirmado; a cobrança
     * interna continua no stub configurável de R$ 1,00 até smoke autorizado. A consulta direta
     * por número de processo depende de um fluxo de input próprio e permanece fora do gate.
     * Smoke dirigido de 2026-07-27: número publicado pelo CARF retornou 200 billable, price=0.2,
     * confirmou o modo `processo` e entregou comprovante arquivado em PDF.
     */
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
        return ['processo', 'contribuinte', 'data', 'tributo', 'andamentos', 'recursos'];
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

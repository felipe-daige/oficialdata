<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteListaInfoSimples;

/** Busca nominal na lista consolidada de sanções do Conselho de Segurança da ONU. */
class OnuSancoesFonte extends FonteListaInfoSimples
{
    public function chave(): string
    {
        return 'onu_sancoes';
    }

    public function slug(): string
    {
        return 'onu/sancoes';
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
        return (float) config('consultas.fontes.onu_sancoes', 1.00);
    }

    protected function chavesLista(): array
    {
        return ['resultados'];
    }

    /**
     * Contrato do painel InfoSimples, recebido em 2026-07-27 (sem chamada externa):
     * - origem: lista consolidada do Conselho de Segurança da ONU;
     * - query é obrigatória; min_score (0..100) é opcional e default 0;
     * - fluxo preparado: query = nome/razão social do alvo, sem inferir min_score;
     * - 200: count, resultados[], site_origem e site_receipt em data[0];
     * - o exemplo do painel não exibia score nos registros;
     * - o exemplo tem count=1 com dois itens em resultados[]; o total usa o array real e a
     *   contagem declarada pela origem fica preservada separadamente;
     * - 611: origem incompleta; 612: nenhuma correspondência; ambos billable no exemplo.
     *
     * Smoke autorizado de 2026-07-27: code 200, billable=true, price=0.2, count=2 e dois itens;
     * cada item incluiu `search_score`, campo ausente no exemplo do painel. Liberada em 2026-07-27
     * para teste manual, sem inferir `min_score`; todo match permanece sujeito a revisão humana.
     */
    public function params(array $alvo): array
    {
        $query = trim((string) ($alvo['razao_social'] ?? ''));
        if ($query === '') {
            $query = trim((string) ($alvo['nome'] ?? ''));
        }

        return $query !== '' ? ['query' => $query] : [];
    }

    public function aplicavelPara(array $alvo): bool
    {
        return $this->params($alvo) !== [];
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'Nome completo ou razão social é obrigatório para pesquisar sanções da ONU.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'nao_encontrado') {
            return $this->blocoFiltrado([
                'status' => 'Negativa',
                'nada_consta' => true,
                'total_registros' => 0,
                'registros' => [],
                'requer_revisao_manual' => false,
                'mensagem' => 'Nenhuma possível correspondência foi encontrada na lista da ONU.',
                'comprovante' => $this->comprovanteDe($raw),
            ]);
        }

        return parent::normalizar($raw, $status);
    }

    protected function camposResumo(): array
    {
        return [
            'type',
            'data_id',
            'first_name',
            'second_name',
            'third_name',
            'fourth_name',
            'un_list_type',
            'reference_number',
            'listed_on',
            'gender',
            'submitted_by',
            'submitted_on',
            'comments1',
            'nationality',
            'nationality2',
            'title',
            'designation',
            'list_type',
            'last_day_updated',
            'aliases',
            'document_number',
            'delisted_on',
            'search_score',
        ];
    }

    protected function mapearSucesso(array $data): array
    {
        // Relação AUSENTE não é relação vazia — ver FonteListaInfoSimples::relacaoAusente().
        if (($ausente = $this->relacaoAusente($data, 'resultados', ['count', 'site_origem'])) !== null) {
            return $ausente;
        }

        $resultados = array_values(array_filter(
            (array) ($data['resultados'] ?? []),
            fn ($resultado) => is_array($resultado),
        ));
        $total = count($resultados);
        $contagemOrigem = is_numeric($data['count'] ?? null) ? (int) $data['count'] : null;

        return [
            'status' => $total > 0 ? 'Positiva' : 'Negativa',
            'nada_consta' => $total === 0,
            'total_registros' => $total,
            'registros' => array_map(
                fn (array $resultado) => array_intersect_key($resultado, array_flip($this->camposResumo())),
                array_slice($resultados, 0, $this->maxRegistros()),
            ),
            'contagem_origem' => $contagemOrigem,
            'contagem_divergente' => $contagemOrigem !== null && $contagemOrigem !== $total,
            'site_origem' => $data['site_origem'] ?? null,
            'requer_revisao_manual' => $total > 0,
            'mensagem' => $total > 0
                ? "Foram encontradas {$total} possível(is) correspondência(s) na lista da ONU; a identidade deve ser revisada manualmente."
                : 'Nenhuma possível correspondência foi encontrada na lista da ONU.',
        ];
    }

    protected function maxRegistros(): int
    {
        return max(1, (int) config('consultas.lista_max_registros_integridade', 200));
    }
}

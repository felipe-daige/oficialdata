<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteListaInfoSimples;

/** Busca nominal nas listas de sanções da OFAC. */
class OfacSancoesFonte extends FonteListaInfoSimples
{
    public function chave(): string
    {
        return 'ofac_sancoes';
    }

    public function slug(): string
    {
        return 'ofac/sancoes';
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
        return (float) config('consultas.fontes.ofac_sancoes', 1.00);
    }

    protected function chavesLista(): array
    {
        return ['resultados'];
    }

    /**
     * Contrato do painel InfoSimples, recebido em 2026-07-27 (sem chamada externa):
     * - origem: OFAC Sanctions List Search;
     * - query é obrigatória; country e min_score (1..100) são opcionais;
     * - fluxo preparado: query = nome/razão social do alvo, sem country e sem min_score;
     * - 200: resultados[] com url, name, address, type, program, list e score;
     * - 611: origem incompleta; 612: nenhuma correspondência; ambos billable no exemplo;
     * - comprovante: data[0].site_receipt e/ou site_receipts[].
     *
     * O preço "0.2" é exemplo histórico do painel, não custo vigente confirmado; a cobrança
     * interna continua no stub de R$ 1,00. Um resultado é correspondência potencial, não identidade
     * confirmada. Liberada em 2026-07-27 para teste manual, sempre com aviso de revisão humana e
     * sem inferir `country` ou `min_score`.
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
        return 'Nome completo ou razão social é obrigatório para pesquisar sanções da OFAC.';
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
                'mensagem' => 'Nenhuma possível correspondência foi encontrada na OFAC.',
                'comprovante' => $this->comprovanteDe($raw),
            ]);
        }

        return parent::normalizar($raw, $status);
    }

    protected function camposResumo(): array
    {
        return ['url', 'name', 'address', 'type', 'program', 'list', 'score'];
    }

    protected function mapearSucesso(array $data): array
    {
        // Relação AUSENTE não é relação vazia — ver FonteListaInfoSimples::relacaoAusente().
        if (($ausente = $this->relacaoAusente($data, 'resultados', [])) !== null) {
            return $ausente;
        }

        $resultados = array_values(array_filter(
            (array) ($data['resultados'] ?? []),
            fn ($resultado) => is_array($resultado),
        ));
        $total = count($resultados);

        return [
            'status' => $total > 0 ? 'Positiva' : 'Negativa',
            'nada_consta' => $total === 0,
            'total_registros' => $total,
            'registros' => array_map(
                fn (array $resultado) => array_intersect_key($resultado, array_flip($this->camposResumo())),
                array_slice($resultados, 0, $this->maxRegistros()),
            ),
            'requer_revisao_manual' => $total > 0,
            'mensagem' => $total > 0
                ? "Foram encontradas {$total} possível(is) correspondência(s) na OFAC; a identidade deve ser revisada manualmente."
                : 'Nenhuma possível correspondência foi encontrada na OFAC.',
        ];
    }

    protected function maxRegistros(): int
    {
        return max(1, (int) config('consultas.lista_max_registros_integridade', 200));
    }
}

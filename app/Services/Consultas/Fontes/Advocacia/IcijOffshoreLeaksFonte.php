<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteListaInfoSimples;

/** Busca nominal na base Offshore Leaks do ICIJ. */
class IcijOffshoreLeaksFonte extends FonteListaInfoSimples
{
    public function chave(): string
    {
        return 'icij_offshore_leaks';
    }

    public function slug(): string
    {
        return 'icij/offshore-leaks';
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
        return (float) config('consultas.fontes.icij_offshore_leaks', 1.00);
    }

    protected function chavesLista(): array
    {
        return ['entidades'];
    }

    /**
     * Contrato do painel InfoSimples, recebido em 2026-07-27 (sem chamada externa):
     * - origem: Offshore Leaks Database do ICIJ;
     * - query é obrigatória; country é opcional;
     * - fluxo preparado: query = nome/razão social do alvo, sem inferir country;
     * - 200: entidades[], entidades_count e site_receipt em data[0];
     * - cada entidade traz descricao, endereco_pais, origem e url, sem score de correspondência;
     * - 611: origem incompleta; 612: nenhuma correspondência; ambos billable no exemplo;
     * - comprovante: data[0].site_receipt e/ou site_receipts[].
     *
     * O preço "0.2" é exemplo histórico do painel, não custo vigente confirmado; a cobrança
     * interna continua no stub de R$ 1,00. Uma ocorrência é vínculo potencial, não identidade ou
     * ilícito confirmado. Liberada em 2026-07-27 para teste manual com mensagem pública obrigatória
     * de revisão humana, sem inferir `country`.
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
        return 'Nome completo ou razão social é obrigatório para pesquisar a base Offshore Leaks.';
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
                'mensagem' => 'Nenhuma possível correspondência foi encontrada na base Offshore Leaks.',
                'comprovante' => $this->comprovanteDe($raw),
            ]);
        }

        return parent::normalizar($raw, $status);
    }

    protected function camposResumo(): array
    {
        return ['descricao', 'endereco_pais', 'origem', 'url'];
    }

    protected function mapearSucesso(array $data): array
    {
        // Relação AUSENTE não é relação vazia — ver FonteListaInfoSimples::relacaoAusente().
        if (($ausente = $this->relacaoAusente($data, 'entidades', ['entidades_count'])) !== null) {
            return $ausente;
        }

        $entidades = array_values(array_filter(
            (array) ($data['entidades'] ?? []),
            fn ($entidade) => is_array($entidade),
        ));
        $total = count($entidades);
        $contagemOrigem = is_numeric($data['entidades_count'] ?? null)
            ? (int) $data['entidades_count']
            : null;

        return [
            'status' => $total > 0 ? 'Positiva' : 'Negativa',
            'nada_consta' => $total === 0,
            'total_registros' => $total,
            'registros' => array_map(
                fn (array $entidade) => array_intersect_key($entidade, array_flip($this->camposResumo())),
                array_slice($entidades, 0, $this->maxRegistros()),
            ),
            'contagem_origem' => $contagemOrigem,
            'contagem_divergente' => $contagemOrigem !== null && $contagemOrigem !== $total,
            'requer_revisao_manual' => $total > 0,
            'mensagem' => $total > 0
                ? "Foram encontradas {$total} possível(is) correspondência(s) na base Offshore Leaks; o vínculo deve ser revisado manualmente."
                : 'Nenhuma possível correspondência foi encontrada na base Offshore Leaks.',
        ];
    }

    protected function maxRegistros(): int
    {
        return max(1, (int) config('consultas.lista_max_registros_integridade', 200));
    }
}

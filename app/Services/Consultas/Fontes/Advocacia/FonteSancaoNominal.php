<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\Concerns\UsaListaPublicaLocal;
use App\Services\Consultas\Fontes\FonteListaInfoSimples;

/**
 * Busca nominal numa lista internacional de sanções (ONU, União Europeia, Reino Unido): casar o nome
 * é correspondência potencial, então todo achado sai com revisão humana.
 */
abstract class FonteSancaoNominal extends FonteListaInfoSimples
{
    use UsaListaPublicaLocal;

    /** Colunas dos registros da União Europeia e do Reino Unido, na ordem em que o card as mostra. */
    public const COLUNAS_BASE_PROPRIA = [
        'nome_principal' => 'Nome na lista',
        'nome_casado' => 'Nome que coincidiu',
        'search_score' => 'Score',
        'tipo' => 'Tipo',
        'referencia' => 'Referência',
        'programa' => 'Programa',
        'medidas' => 'Medidas',
        'data_inclusao' => 'Incluído em',
        'apelidos' => 'Outros nomes',
    ];

    /** Nome da lista com a contração, como entra nas frases: "da ONU", "do Reino Unido". */
    abstract protected function nomeLista(): string;

    /**
     * O que o bloco sem correspondência leva além do comum.
     *
     * @return array<string,mixed>
     */
    protected function extrasSemCorrespondencia(array $raw): array
    {
        return [];
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    protected function chavesLista(): array
    {
        return ['resultados'];
    }

    /** A lista é pesquisada só pelo nome ou razão social do alvo. */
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
        return "Nome completo ou razão social é obrigatório para pesquisar sanções {$this->nomeLista()}.";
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
                'mensagem' => "Nenhuma possível correspondência foi encontrada na lista {$this->nomeLista()}.",
                'comprovante' => $this->comprovanteDe($raw),
                ...$this->extrasSemCorrespondencia($raw),
            ]);
        }

        return parent::normalizar($raw, $status);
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
                ? "Foram encontradas {$total} possível(is) correspondência(s) na lista {$this->nomeLista()}; a identidade deve ser revisada manualmente."
                : "Nenhuma possível correspondência foi encontrada na lista {$this->nomeLista()}.",
        ];
    }

    protected function maxRegistros(): int
    {
        return max(1, (int) config('consultas.lista_max_registros_integridade', 200));
    }
}

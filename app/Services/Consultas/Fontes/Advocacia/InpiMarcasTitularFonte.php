<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\FonteListaInfoSimples;

/**
 * INPI — primeira página de marcas vinculadas ao titular CPF/CNPJ.
 *
 * **Dois caminhos, trocados por env sem deploy** (`CONSULTAS_INPI_MARCAS_TITULAR_PROVIDER`):
 * - `infosimples` (default): a revenda, R$ 0,15 por chamada, com `site_receipt`.
 * - `inpi_pepi`: a busca pública do pePI, R$ 0, mesmo envelope (`InpiPepiProvider`). Sem documento
 *   da origem: o comprovante é o nosso (`FonteSemComprovanteDaOrigem`, inerte com a revenda).
 *   Recon: docs/provedores/inpi/inpi-marcas-titular.md.
 */
class InpiMarcasTitularFonte extends FonteListaInfoSimples implements FonteSemComprovanteDaOrigem
{
    public function chave(): string
    {
        return 'inpi_marcas_titular';
    }

    public function slug(): string
    {
        return 'inpi/marcas-titular';
    }

    public function provider(): string
    {
        return (string) config('consultas.inpi_marcas_titular_provider', 'infosimples');
    }

    /** No caminho próprio não há token de revenda a exigir — só a liberação ao público. */
    public function pronta(): bool
    {
        if ($this->provider() === 'inpi_pepi') {
            return $this->validadaParaPublico();
        }

        return parent::pronta() && $this->validadaParaPublico();
    }

    public function colunasComprovante(): array
    {
        return [
            'numero' => 'Processo',
            'marca' => 'Marca',
            'situacao' => 'Situação',
            'classe' => 'Classe',
            'titular' => 'Titular',
        ];
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function params(array $alvo): array
    {
        return parent::params($alvo) + ['pagina' => 1];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.inpi_marcas_titular', 1.00);
    }

    protected function chavesLista(): array
    {
        return ['processos'];
    }

    protected function camposResumo(): array
    {
        return ['numero', 'prioridade', 'tipo', 'marca', 'registro', 'situacao', 'titular', 'classe'];
    }

    protected function mapearSucesso(array $data): array
    {
        // Relação AUSENTE não é relação vazia — ver FonteListaInfoSimples::relacaoAusente().
        if (($ausente = $this->relacaoAusente($data, 'processos', ['processos_total', 'total_paginas'])) !== null) {
            return $ausente;
        }

        $processos = is_array($data['processos'] ?? null) ? $data['processos'] : [];
        $total = is_numeric($data['processos_total'] ?? null)
            ? (int) $data['processos_total']
            : count($processos);
        $totalPaginas = is_numeric($data['total_paginas'] ?? null) ? (int) $data['total_paginas'] : 1;
        $paginaAtual = is_numeric($data['pagina_atual'] ?? null) ? (int) $data['pagina_atual'] : 1;

        return [
            'status' => $total === 0 ? 'Negativa' : 'Positiva',
            'nada_consta' => $total === 0,
            'total_registros' => $total,
            'registros' => array_map(
                fn ($item) => array_intersect_key((array) $item, array_flip($this->camposResumo())),
                array_slice($processos, 0, $this->maxRegistros()),
            ),
            'pagina_atual' => $paginaAtual,
            'total_paginas' => $totalPaginas,
            'tem_mais_paginas' => $paginaAtual < $totalPaginas,
            'mensagem' => $total === 0
                ? 'Nenhuma marca encontrada para este titular.'
                : ($total === 1 ? 'Foi encontrado 1 processo de marca' : "Foram encontrados {$total} processos de marca")
                    ."; exibindo a página {$paginaAtual} de {$totalPaginas}.",
        ];
    }
}

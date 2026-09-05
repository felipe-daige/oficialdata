<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteListaInfoSimples;

/** Processos de execução penal na consulta pública do SEEU/CNJ. */
class CnjSeeuProcessosFonte extends FonteListaInfoSimples
{
    public function chave(): string
    {
        return 'cnj_seeu_processos';
    }

    public function slug(): string
    {
        return 'cnj/seeu/processos';
    }

    public function pronta(): bool
    {
        // Execução penal expõe dado pessoal sensível. Exige os dois gates independentes:
        // contrato/smoke público e liberação LGPD específica após DPIA, retenção e acesso.
        return parent::pronta()
            && $this->validadaParaPublico()
            && (bool) config('advocacia.fontes_sensiveis.cnj_seeu_processos', false);
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.cnj_seeu_processos', 1.00);
    }

    protected function chavesLista(): array
    {
        return ['processos_encontrados'];
    }

    /**
     * Contrato do painel InfoSimples, recebido em 2026-07-26 (sem chamada externa):
     * - origem: consulta pública do SEEU/PJe-CNJ;
     * - modos: nome_parte, nome_mae, numero_processo, cnpj ou cpf;
     * - fluxo preparado: exatamente cpf ou cnpj do alvo; nomes/número exigem input próprio;
     * - 200: processos_encontrados[] e primeiro_processo{} em data[0];
     * - o detalhe preserva movimentacoes[], informacoes_gerais{} e partes por polo;
     * - 611: origem incompleta; 612: nenhum registro; ambos billable no exemplo;
     * - comprovante: data[0].site_receipt e/ou site_receipts[].
     *
     * O preço "0.24" é exemplo histórico do painel, não custo vigente confirmado; a cobrança
     * interna continua no stub de R$ 1,00. A fonte permanece duplamente gated por tratar execução
     * penal: não liberar antes de decisão de finalidade, acesso, retenção e transparência LGPD.
     */
    protected function camposResumo(): array
    {
        return ['numero_processo', 'partes', 'data_distribuicao', 'classe_processual'];
    }

    protected function mapearSucesso(array $data): array
    {
        // Relação AUSENTE não é relação vazia — ver FonteListaInfoSimples::relacaoAusente().
        if (($ausente = $this->relacaoAusente($data, 'processos_encontrados', ['primeiro_processo'])) !== null) {
            return $ausente;
        }

        $processos = array_values(array_filter(
            (array) ($data['processos_encontrados'] ?? []),
            fn ($processo) => is_array($processo),
        ));
        $detalhe = is_array($data['primeiro_processo'] ?? null) ? $data['primeiro_processo'] : [];
        $temProcesso = $processos !== [] || $detalhe !== [];
        $total = $processos !== [] ? count($processos) : ($detalhe !== [] ? 1 : 0);

        return [
            'status' => $temProcesso ? 'Positiva' : 'Negativa',
            'nada_consta' => ! $temProcesso,
            'total_registros' => $total,
            'registros' => array_map(
                fn (array $processo) => array_intersect_key($processo, array_flip($this->camposResumo())),
                array_slice($processos, 0, $this->maxRegistros()),
            ),
            'primeiro_processo' => $detalhe === [] ? null : array_intersect_key(
                $detalhe,
                array_flip(['movimentacoes', 'informacoes_gerais', 'partes']),
            ),
            'mensagem' => $temProcesso
                ? "Constam {$total} ".($total === 1 ? 'processo' : 'processos').' de execução penal no SEEU.'
                : 'Nada consta na consulta pública de processos do SEEU.',
        ];
    }

    protected function maxRegistros(): int
    {
        return max(1, (int) config('consultas.lista_max_registros_processual', 200));
    }
}

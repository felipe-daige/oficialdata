<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteListaInfoSimples;

/** Processos administrativos sancionadores e inquéritos da CVM. */
class CvmProcessoAdministrativoFonte extends FonteListaInfoSimples
{
    public function chave(): string
    {
        return 'cvm_processo_administrativo';
    }

    public function slug(): string
    {
        return 'cvm/processo-administrativo';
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
        return (float) config('consultas.fontes.cvm_processo_administrativo', 1.00);
    }

    protected function chavesLista(): array
    {
        return ['lista_processos'];
    }

    /**
     * Contrato do painel InfoSimples, recebido em 2026-07-26 (sem chamada externa):
     * - origem: consulta pública de inquéritos e processos administrativos da CVM;
     * - modos: numero_processo, nome, cpf ou cnpj;
     * - fluxo atual: somente cpf/cnpj do alvo; nome e número exigem input próprio;
     * - 200: lista_processos[] e primeiro_processo_listado{} em data[0];
     * - o detalhe preserva fase, localização, movimentos[] e acusados[];
     * - 611: origem incompleta; 612: nenhum registro; ambos billable no exemplo;
     * - comprovante: data[0].site_receipt e/ou site_receipts[].
     *
     * O preço "0.2" é exemplo histórico do painel, não custo vigente confirmado; a cobrança
     * interna continua no stub configurável de R$ 1,00 até smoke autorizado.
     * Smoke dirigido de 2026-07-27: `numero_processo` publicado pela CVM retornou 200 billable,
     * price=0.2, data_count=1 e confirmou `lista_processos`, `primeiro_processo_listado` e receipt.
     */
    protected function camposResumo(): array
    {
        return ['processo', 'objeto', 'ementa', 'acusados'];
    }

    protected function mapearSucesso(array $data): array
    {
        // Relação AUSENTE não é relação vazia — ver FonteListaInfoSimples::relacaoAusente().
        if (($ausente = $this->relacaoAusente($data, 'lista_processos', ['primeiro_processo_listado'])) !== null) {
            return $ausente;
        }

        $processos = array_values(array_filter(
            (array) ($data['lista_processos'] ?? []),
            fn ($processo) => is_array($processo),
        ));
        $detalhe = is_array($data['primeiro_processo_listado'] ?? null)
            ? $data['primeiro_processo_listado']
            : [];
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
            'primeiro_processo_listado' => $detalhe === [] ? null : array_intersect_key(
                $detalhe,
                array_flip([
                    'numero_processo',
                    'assunto',
                    'data_abertura',
                    'data_rel_com_inquerito',
                    'encarregao_instrucao_processo',
                    'fase_atual',
                    'sub_fase_atual',
                    'data_ultima_mudanca_fase',
                    'local_atual',
                    'data_ultima_movimentacao_local',
                    'movimentos',
                    'acusados',
                ]),
            ),
            'mensagem' => $temProcesso
                ? "Constam {$total} ".($total === 1 ? 'processo administrativo' : 'processos administrativos').' na CVM.'
                : 'Nada consta na consulta de processos administrativos da CVM.',
        ];
    }

    protected function maxRegistros(): int
    {
        return max(1, (int) config('consultas.lista_max_registros_processual', 200));
    }
}

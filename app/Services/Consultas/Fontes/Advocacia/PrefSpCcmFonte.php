<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteDadosInfoSimples;

/** Cadastro de Contribuintes Mobiliários (CCM) da Prefeitura de São Paulo. */
class PrefSpCcmFonte extends FonteDadosInfoSimples
{
    public function chave(): string
    {
        return 'pref_sp_ccm';
    }

    public function slug(): string
    {
        return 'pref/sp/sao-paulo/ccm';
    }

    public function pronta(): bool
    {
        return parent::pronta() && $this->validadaParaPublico();
    }

    /**
     * ⚠️ **PF liberado em 2026-08-24 SEM smoke pago**, por decisão do Felipe, para teste manual na
     * tela. Não há corpo real de CPF observado nesta fonte: a primeira consulta PF de produção é
     * o teste, e ela cobra. Se o CPF voltar `606`/`607` de param, tirar a chave de
     * `ADVOCACIA_FONTES_PF_LIBERADAS` — é env, não deploy.
     */
    public function aceitaPessoa(): array
    {
        // O contrato declara CPF e CNPJ, mas PF continua bloqueada até smoke dirigido próprio.
        return $this->tiposPessoaComPfValidado();
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.pref_sp_ccm', 0.20);
    }

    /**
     * Contrato do painel InfoSimples recebido em 2026-07-27, sem chamada de descoberta:
     * - alvo: exatamente `cnpj` ou `cpf`;
     * - 200: ficha CCM, endereço, CNAEs e tributos em data[0];
     * - 611: origem incompleta/indeterminada; 612: cadastro não localizado;
     * - comprovante: data[0].site_receipt e/ou site_receipts[].
     *
     * Smoke CNPJ de 2026-07-27: 200, billable=true, price=0.20, ficha completa e PDF arquivado.
     * CPF permanece bloqueado até smoke próprio.
     */
    protected function mapearSucesso(array $data): array
    {
        $cnaes = array_values(array_filter(array_map(
            fn ($cnae) => is_array($cnae) ? array_intersect_key($cnae, array_flip([
                'codigo', 'descricao', 'tipo', 'data_inicio',
            ])) : null,
            (array) ($data['cnaes'] ?? []),
        )));
        $tributos = array_values(array_filter(array_map(
            fn ($tributo) => is_array($tributo) ? array_intersect_key($tributo, array_flip([
                'codigo', 'data_inicio', 'tributo', 'aliquota', 'quantidade',
            ])) : null,
            (array) ($data['tributos'] ?? []),
        )));
        $cancelada = array_key_exists('cancelada', $data)
            ? (bool) $data['cancelada']
            : null;

        return [
            'identificadores' => array_filter([
                'ccm' => $data['ccm'] ?? null,
                'ccm_normalizado' => $data['normalizado_ccm'] ?? null,
                'ccm_centralizador' => $data['ccm_centralizador'] ?? null,
                'cnpj' => $data['cnpj'] ?? null,
                'cnpj_normalizado' => $data['normalizado_cnpj'] ?? null,
                'cpf' => $data['cpf'] ?? null,
                'cpf_normalizado' => $data['normalizado_cpf'] ?? null,
                'iptu_numero' => $data['iptu_numero'] ?? null,
            ], fn ($valor) => $valor !== null && $valor !== ''),
            'dados' => [
                'nome' => $data['nome'] ?? null,
                'situacao' => $cancelada === null ? null : ($cancelada ? 'Cancelada' : 'Ativa'),
                'cancelada' => $cancelada,
                'pessoa_juridica' => $data['pessoa_juridica'] ?? null,
                'atualizacao_data' => $data['normalizado_atualizacao_data']
                    ?? ($data['atualizacao_data'] ?? null),
                'cancelamento_data' => $data['cancelamento_data'] ?? null,
                'inicio_data' => $data['normalizado_inicio_data'] ?? ($data['inicio_data'] ?? null),
                'inscricao_data' => $data['normalizado_inscricao_data']
                    ?? ($data['inscricao_data'] ?? null),
                'telefone' => $data['telefone'] ?? null,
                'tipo_unidade' => $data['tipo_unidade'] ?? null,
                'endereco' => array_filter([
                    'tipo' => $data['endereco_tipo'] ?? null,
                    'localizacao' => $data['endereco_localizacao'] ?? null,
                    'bairro' => $data['endereco_bairro'] ?? null,
                    'cep' => $data['normalizado_endereco_cep'] ?? ($data['endereco_cep'] ?? null),
                ], fn ($valor) => $valor !== null && $valor !== ''),
                'cnaes' => $cnaes,
                'tributos' => $tributos,
            ],
            'mensagem' => 'Cadastro CCM localizado na Prefeitura de São Paulo.',
        ];
    }
}

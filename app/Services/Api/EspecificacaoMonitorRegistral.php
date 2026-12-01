<?php

namespace App\Services\Api;

/**
 * Monitor Registral do RI Digital (em breve): o cartório avisa quando entra ato novo na matrícula.
 *
 * O contrato público do serviço (`monitorregistral.asmx`) pede cartório, matrícula, data de início e
 * de término, e devolve o valor mensal, a quantidade de meses e o total. É a peça que torna viável
 * o "vigia até a escritura": olhar a matrícula todo dia pagaria uma visualização por dia.
 */
class EspecificacaoMonitorRegistral extends EspecificacaoOnrEmBreve
{
    public function slug(): string
    {
        return 'monitor-registral';
    }

    public function chaveFonte(): ?string
    {
        return 'registradores_monitor_registral';
    }

    public function nome(): string
    {
        return 'Monitor Registral';
    }

    public function resumo(): string
    {
        return 'Avisa quando entra um ato novo na matrícula (penhora, hipoteca, venda) durante o período contratado.';
    }

    protected function artigoNome(): string
    {
        return 'o monitoramento';
    }

    protected function servicoTabela(): string
    {
        return 'monitor_registral';
    }

    public function descricao(): array
    {
        return [
            'O cartório acompanha a matrícula pelo período que você escolher e avisa a cada ato novo: penhora, '
                .'hipoteca, alienação, averbação. Serve para proteger uma negociação entre a proposta e o registro da escritura.',
            'O contrato do serviço informa valor mensal, quantidade de meses e total. Nem todo estado oferece: na tabela '
                .'pública ele aparece em 21, e em vários só em parte das cidades.',
        ];
    }

    public function parametros(): array
    {
        return array_merge($this->parametrosDoImovel(), [
            ['nome' => 'inicio', 'tipo' => 'string (data)', 'obrigatorio' => false, 'descricao' => 'Início do acompanhamento, `AAAA-MM-DD`. Padrão: hoje.', 'exemplo' => '2026-12-01'],
            ['nome' => 'termino', 'tipo' => 'string (data)', 'obrigatorio' => true, 'descricao' => 'Fim do acompanhamento, `AAAA-MM-DD`. O valor é mensal: o total depende dos meses do período.', 'exemplo' => '2027-02-28'],
        ]);
    }

    public function camposResposta(): array
    {
        return array_merge(parent::camposResposta(), [
            ['caminho' => 'monitoramento.inicio', 'tipo' => 'string (data)', 'descricao' => 'Início contratado.'],
            ['caminho' => 'monitoramento.termino', 'tipo' => 'string (data)', 'descricao' => 'Fim contratado.'],
            ['caminho' => 'monitoramento.meses', 'tipo' => 'integer', 'descricao' => 'Meses cobrados.'],
            ['caminho' => 'alertas', 'tipo' => 'array', 'descricao' => 'Atos novos: `data_resultado`, `data_registro` e a descrição do cartório.'],
        ]);
    }

    public function exemploRequisicao(): array
    {
        return ['cpf_cnpj' => '19131243000197', 'imovel_matricula' => '21916', 'imovel_cartorio' => 1, 'imovel_municipio' => 'Taquaritinga', 'imovel_uf' => 'SP', 'termino' => '2027-02-28'];
    }
}

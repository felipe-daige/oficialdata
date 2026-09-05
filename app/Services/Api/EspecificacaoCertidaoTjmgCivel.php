<?php

namespace App\Services\Api;

/**
 * Certidão CÍVEL do TJMG, 1ª instância, por comarca.
 *
 * Cível e criminal são DUAS APIs e não uma com parâmetro, pelo mesmo motivo das duas fontes:
 * `tipoNaturezaCertidao` é escalar na origem, o cliente compra uma, a outra ou as duas, e cada
 * qual é um pedido, um documento e um escopo de token.
 *
 * É a natureza PROVADA em produção (2026-08-27): solicitação `202608270035507109`, "CERTIDÃO CÍVEL
 * NEGATIVA" liberada no mesmo minuto, PDF de 15 KB, custo de origem R$ 0,00.
 */
class EspecificacaoCertidaoTjmgCivel extends EspecificacaoCertidaoTjmg
{
    public function slug(): string
    {
        return 'certidao-tjmg-civel';
    }

    public function chaveFonte(): ?string
    {
        return 'certidao_tjmg_civel';
    }

    public function nome(): string
    {
        return 'Certidão Cível — TJMG';
    }

    public function resumo(): string
    {
        return 'Certidão de feitos cíveis em andamento na 1ª instância do TJMG, por comarca, com PDF oficial.';
    }

    protected function natureza(): string
    {
        return 'cível';
    }

    public function exemploResposta(): array
    {
        return [
            'status' => 'Negativa',
            'nada_consta' => true,
            'numero_solicitacao' => '202608270035507109',
            'certidao_codigo' => 'A1B2-C3D4-E5F6',
            'comarca' => 'Belo Horizonte',
            'emissao_data' => '2026-08-27',
            'data_validade' => '2026-11-25',
            'mensagem' => 'Certidão cível negativa emitida pela comarca de Belo Horizonte.',
        ];
    }
}

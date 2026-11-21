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

    /**
     * ✅ **ABERTA a cliente em 2026-11-09**, pedida pelo integrador da LM Corretora e provada com
     * smoke pago autorizado, no alvo próprio (CNPJ 63112970000107, `comarca_id = 24`).
     *
     * Protocolo 1093: `202` no aceite e `200` no acompanhamento, com **certidão NEGATIVA emitida** —
     * solicitação RUPE `202611090036452638`, código `2611-0916-0022-0021-3270`, válida até
     * 2027-02-07. Ledger: `docs/provedores/tjmg/smokes.md`.
     *
     * 🔴 **A emissão saiu IMEDIATA, não em 2 dias úteis** — confirma a medição de 2026-08-27 e
     * corrige a expectativa anterior, que previa o lote fechar em `EM_EMISSAO`.
     *
     * ⚠️ A certidão é POR COMARCA. `municipio` resolve os 853 municípios mineiros
     * (`ComarcaTjmg::resolver`, mapa do Guia Judiciário desde 2026-08-28); `comarca_id` é atalho
     * opcional. Sem nenhum dos dois o pedido é recusado na porta, em vez de emitir documento
     * inútil já pago.
     *
     * ✅ **Corrigido em 2026-11-11**: `comarca` e `mensagem` voltavam `null` na resposta mesmo com
     * `comarca_id` aceito e usado. A causa era no provider — a tela de andamento do RUPE não repete
     * a comarca e `RpaTjmgProvider::andamento()` montava o payload só com o que ela diz, então
     * `normalizar()` lia um `comarca_id` que nunca existia. Agora a comarca viaja do pedido para a
     * resposta e o bloco a nomeia.
     */
    public function integravel(): bool
    {
        return true;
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

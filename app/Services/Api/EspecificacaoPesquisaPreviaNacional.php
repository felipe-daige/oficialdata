<?php

namespace App\Services\Api;

/**
 * Pesquisa Prévia em TODOS os estados num pedido só (em breve) — a F4 "multi-UF" do ONR.
 *
 * 🔴 São 26 pedidos pagos e emolumento NÃO estorna: o desenho exige preço total à vista antes do
 * clique e reconciliação por UF antes de qualquer reenvio
 * (`docs/provedores/onr/f4-f5-multi-uf-e-qualificada.md` §0 e §3).
 */
class EspecificacaoPesquisaPreviaNacional extends EspecificacaoOnrEmBreve
{
    public function slug(): string
    {
        return 'pesquisa-previa-nacional';
    }

    public function chaveFonte(): ?string
    {
        return 'pesquisa_previa_nacional';
    }

    public function nome(): string
    {
        return 'Pesquisa Prévia Nacional';
    }

    public function resumo(): string
    {
        return 'Em quais matrículas do Brasil inteiro o CPF/CNPJ aparece, num pedido só.';
    }

    protected function artigoNome(): string
    {
        return 'a pesquisa';
    }

    protected function servicoTabela(): string
    {
        return 'pesquisa_previa';
    }

    public function descricao(): array
    {
        return [
            'A Pesquisa Prévia de Bens varre um estado por pedido. Esta faz a mesma busca em todos os estados com '
                .'cartórios integrados e devolve as matrículas encontradas, estado por estado.',
            'O preço é a soma dos emolumentos de cada estado e aparece inteiro antes da confirmação. Como na prévia, '
                .'o resultado é indício: diz que o documento consta na matrícula, não a que título.',
        ];
    }

    public function parametros(): array
    {
        return [
            ['nome' => 'cpf_cnpj', 'tipo' => 'string', 'obrigatorio' => true, 'descricao' => 'CPF ou CNPJ da pessoa pesquisada. Aceita com ou sem máscara.', 'exemplo' => '19131243000197'],
            ['nome' => 'ufs_excluidas', 'tipo' => 'array<string>', 'obrigatorio' => false, 'descricao' => 'Estados que você não quer pagar, por exemplo os já pesquisados.', 'exemplo' => ['SP']],
        ];
    }

    public function camposResposta(): array
    {
        return array_merge(parent::camposResposta(), [
            ['caminho' => 'por_uf', 'tipo' => 'array', 'descricao' => 'Um item por estado: `uf`, `status` e as matrículas encontradas, no formato da Pesquisa Prévia de Bens.'],
        ]);
    }

    public function exemploRequisicao(): array
    {
        return ['cpf_cnpj' => '19131243000197'];
    }
}

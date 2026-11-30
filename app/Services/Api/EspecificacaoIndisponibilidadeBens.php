<?php

namespace App\Services\Api;

/**
 * Indisponibilidade de bens (CNIB), operada pelo ONR (em breve).
 *
 * 🔴 Medido em 30/11/2026 no site oficial: NÃO há consulta de terceiro. "Consulta Pessoal" exige o
 * certificado digital do próprio titular e sai de graça; "Validar Relatório" é público e confere o
 * relatório pelo hash. Por isso o contrato previsto é conferir o relatório que o titular emitiu, e
 * esta API nunca pede certificado de ninguém. A consulta pública por CPF/CNPJ foi anunciada pelo
 * registro de imóveis em fev/2025 e não está no ar: se abrir, o contrato muda.
 *
 * Levantamento: docs/provedores/onr/produtos-novos.md.
 */
class EspecificacaoIndisponibilidadeBens extends EspecificacaoOnrEmBreve
{
    public function slug(): string
    {
        return 'indisponibilidade-de-bens';
    }

    public function chaveFonte(): ?string
    {
        return 'cnib_indisponibilidade';
    }

    public function nome(): string
    {
        return 'Indisponibilidade de Bens';
    }

    public function resumo(): string
    {
        return 'Confere o relatório de indisponibilidade de bens (CNIB) emitido pelo próprio titular.';
    }

    protected function artigoNome(): string
    {
        return 'a conferência';
    }

    protected function servicoTabela(): string
    {
        return 'cnib';
    }

    public function descricao(): array
    {
        return [
            'A central nacional de indisponibilidade de bens (CNIB) reúne as ordens de juízes e autoridades que impedem '
                .'uma pessoa de vender ou dar em garantia os seus bens.',
            'Hoje só o próprio titular consulta o seu nome, de graça e com o certificado digital dele. O vendedor emite o '
                .'relatório e esta API confere se ele é autêntico, pelo código impresso no documento.',
            'A consulta do CPF ou CNPJ de outra pessoa não está disponível na origem e não faz parte deste contrato.',
        ];
    }

    public function parametros(): array
    {
        return [
            ['nome' => 'cpf_cnpj', 'tipo' => 'string', 'obrigatorio' => true, 'descricao' => 'CPF ou CNPJ do titular que emitiu o relatório. Aceita com ou sem máscara.', 'exemplo' => '19131243000197'],
            ['nome' => 'relatorio_hash', 'tipo' => 'string', 'obrigatorio' => true, 'descricao' => 'O código (hash) impresso no relatório. Nunca envie certificado digital nem senha.', 'exemplo' => 'código impresso no relatório'],
        ];
    }

    public function exemploRequisicao(): array
    {
        return ['cpf_cnpj' => '19131243000197', 'relatorio_hash' => 'código impresso no relatório'];
    }
}

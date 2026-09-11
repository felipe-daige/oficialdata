<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJSP · CERTIDÃO DE DISTRIBUIÇÃO DE AÇÕES CRIMINAIS (`modelo=6`). Só PF.
 *
 * 🔴 É a de MAIOR atrito da família: além do que toda PF já exige (RG/CIN e gênero — os dois
 * medidos como `606` billable), a origem pede `nome_mae` **e** `birthdate`. Faltando qualquer um, a
 * fonte fica INDISPONÍVEL e **não cobra**.
 *
 * ⚠️ **Não é o `antecedentes_sp`.** Aquele é atestado da SSP-SP e exige RG paulista (medido: RG de
 * outro estado devolve `607` cobrado). Esta é certidão do TRIBUNAL, de distribuição.
 * A `certidao_tjsp_execucao_penal` (`modelo=7`) cobre o lado penal sem exigir o nascimento — mas
 * exige o nome da mãe do mesmo jeito, ao contrário do que o painel dá a entender.
 */
class TjspCriminalFonte extends TjspDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjsp_criminal';
    }

    protected function modelo(): string
    {
        return '6';
    }

    /**
     * 🔴 **PJ entrou em 2026-09-10, e o `['PF']` anterior era PRESUNÇÃO, não medição.** A origem
     * exige `nome_mae`, `genero` e `birthdate` só do ramo PF, e isso foi lido como "o modelo 6 é
     * PF-only" — deixando em branco as linhas A115/A117 do Anexo III do checklist do cliente,
     * justamente no bloco que ele monta para uma pessoa JURÍDICA.
     *
     * Medido (pedido 100242980, R$ 0,24, CNPJ da nossa própria empresa): `pedido-certidao` com
     * `modelo=6` + `cnpj` + `razao_social` devolveu `200` ecoando `pessoa: "Jurídica"` e
     * `modelo: "CERTIDÃO DE DISTRIBUIÇÃO DE AÇÕES CRIMINAIS"`, com todo campo de PF nulo.
     *
     * ⚠️ Aceitar PJ aqui é o contrato OPERACIONAL. Quem decide se o card aparece na vitrine é
     * `advocacia.catalogo_fontes.*.tipos_pessoa` — e ele só abre para PJ quando a etapa 2
     * entregar o PDF, porque fonte de 2 etapas vendida sem entrega provada cobra hoje e falha
     * dias depois.
     */
    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    protected function exigeNomeMae(): bool
    {
        return true;
    }

    protected function exigeNascimento(): bool
    {
        return true;
    }
}

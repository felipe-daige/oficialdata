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

    public function aceitaPessoa(): array
    {
        return ['PF'];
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

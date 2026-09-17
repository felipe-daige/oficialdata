<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJRJ · Certidão de distribuição de **Ações Cíveis** pelo CJE (competência `CV`).
 *
 * O portal declara o que esta competência abrange, palavra por palavra (tela de competências,
 * 2026-09-17): *"todo o inciso I do art. 21 da CNCGJ-Judicial, e as competências Cível, Família,
 * Empresarial, Órfãos e Sucessões, Acidentes do Trabalho, Registro Público, Infância e Juventude, e
 * Juizado Especial Cível"*. É a mais larga das cinco, e resolve a primeira prioridade do cliente.
 *
 * ⚠️ **Ela não dispensa a de falências.** A competência `FC` responde pelas ações privativas das
 * Varas Empresariais, e o tribunal as emite em documentos separados — mesma relação entre a cível e
 * a de falência no TJDFT.
 *
 * 🔴 **As finalidades são listas DIFERENTES nos dois ramos**, medido no mesmo dia:
 * o interior oferece 7 (`100` = *Outros (Ação Cível)*) e a Capital oferece 68 (`172` = *Auditoria*).
 * Mandar o id do ramo errado leva o assistente de volta à tela da finalidade, sem recado — falha
 * silenciosa, que é a assinatura de grafia errada nesta família de origens.
 */
class TjrjCivelDiretaFonte extends TjrjDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjrj_civel';
    }

    protected function competencia(): string
    {
        return 'CV';
    }

    /** `Outros (Ação Cível)` — a finalidade genérica do ramo do interior. */
    protected function finalidadeInterior(): string
    {
        return (string) config('advocacia.tjrj.finalidade_civel_interior', '100');
    }

    /** `Auditoria` — a que descreve due diligence na lista de 68 da Capital. */
    protected function finalidadeCapital(): string
    {
        return (string) config('advocacia.tjrj.finalidade_civel_capital', '172');
    }

    protected function objeto(): string
    {
        return 'ações cíveis';
    }

    /**
     * O PDF real declara **`Modelo Cível`** no cabeçalho — não "Ações Cíveis", que é o rótulo da
     * TELA de competências. Medido no requerimento `2026.6932155.102-1` (2026-09-17).
     */
    protected function natureza(): string
    {
        return '/^C[íi]vel$/iu';
    }
}

<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJRJ · Certidão de distribuição de **Ações de Falência e Concordata** pelo CJE (competência `FC`).
 *
 * O portal declara o escopo (tela de competências, 2026-09-17): *"Ações privativas das Varas
 * Empresariais, como Falências, Concordatas, Recuperações Judiciais e Extrajudiciais e demais ações
 * e precatórias distribuídas às varas com competência Empresariais"*. É a certidão que o art. 69,
 * II da Lei 14.133/2021 exige em licitação.
 *
 * 🔴 **A lista de finalidades desta competência tem DUAS opções, e só elas**: `232` Concorrência e
 * `233` Licitação — nos dois ramos, medido em 2026-09-17. Não existe "Outros" aqui, e é por isso
 * que esta fonte não pode herdar a finalidade da cível: o id `100` levaria o assistente de volta à
 * tela sem recado nenhum.
 */
class TjrjFalenciaDiretaFonte extends TjrjDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjrj_falencia';
    }

    protected function competencia(): string
    {
        return 'FC';
    }

    /** `Licitação` — é o uso do art. 69, II, e a única das duas que descreve a habilitação. */
    protected function finalidadeInterior(): string
    {
        return (string) config('advocacia.tjrj.finalidade_falencia', '233');
    }

    /** A Capital oferece a MESMA lista de 2 nesta competência — um id só serve aos dois ramos. */
    protected function finalidadeCapital(): string
    {
        return $this->finalidadeInterior();
    }

    protected function objeto(): string
    {
        return 'falências, concordatas e recuperações judiciais';
    }

    /**
     * O PDF real declara **`Modelo Falência e Concordata`** no cabeçalho — medido no requerimento
     * `2026.6932157.971-1` (Comarca de Petrópolis, 2026-09-17). A cível traz `Modelo Cível`, então
     * receber uma pela outra é pego aqui e sai INDETERMINADO, com o documento anexo.
     */
    protected function natureza(): string
    {
        return '/^Fal[êe]ncia/iu';
    }
}

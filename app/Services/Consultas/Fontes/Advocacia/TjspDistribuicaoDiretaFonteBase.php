<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * As 5 certidões de distribuição do TJSP pelo SAJ, sobre a base comum
 * {@see SajDistribuicaoDiretaFonteBase}. Só declara o tribunal — tudo o que é do SAJ mora na base,
 * e cada filha declara o seu modelo e a frase de natureza que o PDF dela escreve.
 */
abstract class TjspDistribuicaoDiretaFonteBase extends SajDistribuicaoDiretaFonteBase
{
    /**
     * Campos de PF comuns aos 5 modelos do TJSP, medidos em
     * `consultarCamposPorModeloSelecionado.do` (2026-09-11): o RG é obrigatório em TODOS, e o
     * gênero é opcional — quem o exige são os modelos criminais, que sobrescrevem este mapa.
     *
     * @return array<string, bool>
     */
    protected function camposPfDoModelo(): array
    {
        return ['rg' => true, 'genero' => false];
    }

    /** Os 5 modelos do TJSP existem para PF (o 54 existe SÓ para ela). */
    protected function modeloAceitaPf(): bool
    {
        return true;
    }

    protected function tribunal(): string
    {
        return 'tjsp';
    }

    /** A tela de resultado do TJSP imprime "Prazo máximo para liberação da Certidão 05 dias." (pedido 100278979). */
    protected function prazoDeclaradoDias(): ?int
    {
        return 5;
    }

    /** O TJSP já tinha bloco próprio antes da base existir; o nome fica para não trocar config viva. */
    protected function configBackoff(): string
    {
        return 'advocacia.tjsp_distribuicao_direta';
    }
}

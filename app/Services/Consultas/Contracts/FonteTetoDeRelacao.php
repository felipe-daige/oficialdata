<?php

namespace App\Services\Consultas\Contracts;

/**
 * Fonte cuja ORIGEM trunca a relação num teto — e que por isso não pode vender as páginas
 * seguintes.
 *
 * 🔴 Existe por medição, 2026-09-12. O `total_registros` que o e-SAJ declara no 1º grau **não é
 * contagem, é teto do portal**: dois litigantes sem nenhuma relação entre si devolvem o MESMO
 * número redondo, e são números diferentes por tribunal.
 *
 * | 1º grau | Itaú `60701190000104` | INSS `29979036000140` |
 * |---|---|---|
 * | TJAL | 2.000 | 2.000 |
 * | TJCE | 3.000 | 3.000 |
 * | TJMS | 500 | 500 |
 * | TJSP | 1.000 | 1.000 |
 *
 * A consequência é de COBRANÇA, e é o que este contrato impede: `EsajProcessosFonteBase`
 * implementa `FontePaginada`, então a tela oferecia as páginas 2..N a R$ 1,00 cada — 79 no TJAL,
 * **119 no TJCE** — de um conjunto que a origem já cortou. Acima do teto, `total_paginas` é ficção
 * derivada de uma ficção: vender a página 80 é vender o que não existe.
 *
 * ⚠️ Não confundir com `FontePaginada::paginaMaximaConsultavel()`, que é o teto de PÁGINA que a API
 * aceita pedir. Este é o teto de REGISTROS que a origem devolve para uma busca, e só se descobre
 * comparando dois alvos grandes — motivo de ele viver em config, ao lado da URL do portal, com o
 * número medido anotado.
 *
 * Abaixo do teto a expansão segue válida e a soma fecha: medido em 2026-09-11, uma sessão do 2º
 * grau do TJSP com 20 páginas devolveu 496 processos, páginas disjuntas, igual ao total declarado.
 *
 * Ver `docs/verticais/advocacia/conferencia-tribunais.md`.
 */
interface FonteTetoDeRelacao
{
    /**
     * Quantos registros a origem entrega, no máximo, para UMA busca — ou `null` quando não há
     * teto medido para este acervo.
     *
     * Relação que bate nesse número não é o acervo: é o corte. Quem responde `null` não trava
     * nada, e é o default honesto — teto não se infere por parentesco entre tribunais.
     */
    public function tetoDaRelacao(): ?int;
}

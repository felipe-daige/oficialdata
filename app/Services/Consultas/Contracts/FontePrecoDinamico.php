<?php

namespace App\Services\Consultas\Contracts;

/**
 * Fonte cujo preço de venda **não cabe num número fixo por fonte**: ele depende do ALVO.
 *
 * O caso que originou o contrato é o emolumento de cartório — fixado por lei ESTADUAL e variável por
 * município. Cotado em 2026-08-11: Belo Horizonte R$ 9,79, São Paulo R$ 22,95, Rio de Janeiro
 * R$ 52,18. O Rio custa 5,3× BH; nenhum preço fixo serve para os dois.
 *
 * 🔴 **O bug que este contrato existe para impedir.** Em 2026-08-11 a `RegistradoresMatriculaFonte`
 * foi ao ar com preço dinâmico implementado, mas ligado APENAS ao guard de disponibilidade. A
 * cobrança e a vitrine continuavam lendo `advocacia.precos.{chave}` — que não tinha a chave — e
 * caíam no default de **R$ 1,00** para um documento que custa R$ 23,08 de emolumento. Prejuízo de
 * R$ 22 por pedido, com a fonte já visível ao cliente. Implementar preço dinâmico sem ligá-lo ao
 * `CatalogoFontesAvulsas` é exatamente esse defeito.
 *
 * Quem implementa isto passa a ser precificado por `CatalogoFontesAvulsas::precoDe($chave, $alvo)`.
 * Sem alvo (vitrine, listagem, estimativa antes de escolher o imóvel), o catálogo cai no preço
 * estático de referência — que por isso precisa ser um **piso honesto**, nunca um valor otimista.
 */
interface FontePrecoDinamico
{
    /**
     * Preço de venda em reais para ESTE alvo, ou `null` quando não deu para determinar.
     *
     * `null` não pode virar "usa o preço de tabela": num produto de repasse, cobrar tabela quando o
     * custo real é desconhecido é apostar dinheiro nosso. O catálogo trata `null` como fonte
     * indisponível, e a fonte não chega a ser executada.
     */
    public function precoPara(array $alvo): ?float;

    /**
     * Preço mínimo plausível, para vitrine e estimativas — sempre rotulado "a partir de".
     *
     * Tem que ser um PISO real: se a vitrine anuncia menos do que qualquer venda possível, o cliente
     * é surpreendido no checkout e o time perde a confiança do número.
     */
    public function precoReferencia(): float;
}

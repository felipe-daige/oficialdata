<?php

namespace App\Services\Consultas\Contracts;

/**
 * Fonte cujo PDF é emitido pela ORIGEM — e não é, ele mesmo, a compra.
 *
 * É o grupo do meio entre os dois contratos vizinhos, e os três se excluem:
 *
 *  - {@see FonteSemComprovanteDaOrigem} — a origem responde uma TELA e nada mais. O documento que o
 *    cliente recebe é comprovante NOSSO, sintetizado do bloco normalizado, e vai **incluso**: não
 *    se cobra por papel que a gente mesmo imprimiu.
 *  - **Esta** — certidão de tribunal, CND estadual/municipal: o arquivo é do órgão, com número e
 *    código de autenticidade, e vale como prova para quem recebe. O dado responde a pergunta; o
 *    documento é o que se junta num processo ou se mostra a quem contratou a diligência. Por isso é
 *    o único grupo em que o PDF tem preço próprio pela API (`api.preco_documento_oficial`), pedido
 *    por parâmetro na chamada.
 *  - {@see FonteDocumentoEntrega} — matrícula, inteiro teor, pesquisa prévia: o PDF **é** o produto,
 *    pago em emolumento. Cobrar por ele de novo seria cobrar duas vezes, e não pedi-lo não faz
 *    sentido — então ali o parâmetro não se aplica e o arquivamento acontece sempre.
 *
 * 🔴 Marcadora de propósito, sem método, e **contrato em vez de lista** pela mesma razão escrita nos
 * dois vizinhos: um array de chaves em outro arquivo envelhece calado, e a próxima fonte de certidão
 * nasceria no grupo errado — entregando documento do órgão de graça, ou cobrando R$ 0,10 por um PDF
 * que a gente mesmo gerou. Aqui a própria fonte declara o que ela entrega, ao lado do código que faz
 * o pedido.
 *
 * ⚠️ O que muda por causa dela: a taxa do documento ({@see \App\Support\Api\FaixaPrecoApi}) e, pela
 * API, o arquivamento condicionado ao parâmetro — sem ele os bytes morrem no job, a conta não gasta
 * armazenamento e `documento_url` não aparece na resposta. Na área logada nada muda: lá o
 * comprovante continua sendo arquivado sempre.
 *
 * Contrato de produto: `docs/plataforma/api/precos-por-faixa-e-protestos.md` §3.4 e §3.5.
 */
interface FonteDocumentoOficialDaOrigem {}

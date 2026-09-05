<?php

namespace App\Services\Consultas\Contracts;

/**
 * Fonte cuja REPETIÇÃO gasta dinheiro na origem, não só na integração.
 *
 * Numa fonte comum, repetir uma consulta que falhou é barato e reversível: no pior caso queima outra
 * chamada do provedor. Aqui não — `registradores/matric/pedido` **protocola um ato no cartório** e
 * debita o emolumento do NOSSO saldo pré-pago. Não existe estorno depois do ato.
 *
 * 🔴 O caso concreto que originou o contrato (2026-08-11): o `605` (timeout) volta com
 * `billable: false`, o que faz `ResultadoFonte::ehPenduravel()` classificá-lo como reteste seguro —
 * a pendência entra na fila e o `consultas:reprocessar-pendencias` reconsulta sozinho, a cada
 * minuto. Num `matric/pedido` isso protocolaria um SEGUNDO pedido da mesma matrícula e pagaria o
 * emolumento duas vezes.
 *
 * Pior: o `605` é **ambíguo por natureza**. Ele diz que a resposta não chegou no tempo, não que o
 * cartório deixou de processar. Um pedido pode ter sido protocolado e cobrado sem que a resposta
 * voltasse — e nesse caso o reteste automático é a receita para pagar dois emolumentos por um
 * documento só.
 *
 * Quem implementa isto sai do reteste automático. A falha é estornada na hora, e a recuperação passa
 * a exigir decisão humana: reconciliar em `registradores/matric/lista` para descobrir se o pedido
 * existe antes de tentar de novo.
 */
interface FonteNaoIdempotente
{
    /**
     * Frase mostrada ao usuário quando a falha não pode ser retestada sozinha.
     *
     * Precisa dizer que o dinheiro dele voltou e que ninguém ficou com um pedido pela metade — senão
     * o cliente refaz por conta própria, que é justamente o que se quer evitar.
     */
    public function motivoSemReteste(): string;
}

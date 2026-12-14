<?php

namespace App\Services\Consultas\Contracts;

use App\Services\Consultas\Dto\RespostaProvider;

/**
 * Provider que sabe reperguntar o desfecho de um pedido que ele mesmo aceitou — sem protocolar de
 * novo e sem gastar nada na origem.
 *
 * É o que torna a espera de `FonteEsperaCurta` possível: o motor pergunta "já respondeu?" a cada
 * poucos segundos lendo o estado que a fila do RPA grava, em vez de refazer a chamada.
 *
 * 🔴 `reconferir` NUNCA pode tocar a origem de um jeito que cobre. Numa fonte que debita emolumento
 * por ato, reconferir que protocola é o pior bug possível: uma espera de 3 minutos com uma
 * releitura a cada 3 segundos viraria 60 emolumentos.
 */
interface ProviderReconferivel
{
    /**
     * @param  array<string,mixed>  $raw  o `raw` da resposta anterior (traz `pedido_id`/`protocolo`)
     * @return RespostaProvider|null null quando não há o que reconferir (payload sem correlação)
     */
    public function reconferir(array $raw): ?RespostaProvider;

    /**
     * O motor vai devolver o dinheiro: o pedido que ainda não tocou a origem sai da fila, para não
     * reservar caixa nem ser pago depois da devolução.
     *
     * @param  array<string,mixed>  $raw
     * @return RespostaProvider|null null = retirado; resposta = não dava mais, e este é o estado real
     */
    public function desistir(array $raw): ?RespostaProvider;
}

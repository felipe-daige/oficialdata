<?php

namespace App\Services\Consultas\Contracts;

/**
 * Caminho DIRETO de uma certidão de duas etapas — o robô nosso que substitui a revenda.
 *
 * 🔴 **Existe porque os dois gates não são um só, e o {@see \App\Services\Consultas\CaminhoDiretoResolver}
 * precisa perguntar por eles sem saber de que família a fonte é.** Até 2026-09-18 ele perguntava
 * pelo TIPO (`instanceof SajDistribuicaoDiretaFonteBase`), o que funcionava enquanto só o SAJ tinha
 * caminho direto de certidão; as certidões do eproc do TJSP quebraram a premissa — mesmo desenho,
 * outra família, e um segundo `instanceof` no resolver seria o começo da lista que o mapa
 * `CAMINHOS_DIRETOS` existe para não ter.
 *
 * ## Os dois gates, e por que são separados
 *
 * - **`pronta()`** (de {@see Fonte}) libera a **CONFERÊNCIA**: ler um pedido que já existe é
 *   idempotente, não depende do alvo e vale inclusive para o pedido que a REVENDA protocolou — no
 *   tribunal é o mesmo pedido. É o gate que começa a render primeiro.
 * - **`protocoloPronto()`** libera o **PROTOCOLO**, que é ato jurídico em nome do consultado. Uma
 *   vendida de pé sobre uma direta que só confere seria um card incapaz de PEDIR a certidão.
 *
 * A assimetria é o ponto: a família do eproc confere por caminho nosso desde 2026-09-18 e
 * **protocola pela revenda**, porque protocolar lá exige conta GOV.BR prata/ouro por pedido. Sem
 * esta separação, ligar a conferência obrigaria a ligar o que não existe.
 */
interface FonteCertidaoDireta extends Fonte, FonteDuasEtapas
{
    /**
     * Este caminho direto protocola sozinho, ou só confere?
     *
     * `false` mantém a etapa 1 na fonte vendida — o cliente compra o mesmo produto, e só a
     * conferência muda de mãos.
     */
    public function protocoloPronto(): bool;
}

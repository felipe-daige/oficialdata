<?php

namespace App\Services\Consultas\Contracts;

/**
 * Fonte que sabe, **antes de qualquer chamada**, que a origem recusaria este pedido — e por isso
 * não pode ser vendida.
 *
 * Nasceu do laço mais caro do vertical de imóvel (lotes #298, #299 e #300 — R$ 132,00 em três
 * rodadas): o RI Digital recusa um segundo pedido da mesma matrícula enquanto o anterior está
 * vigente, a recusa vem `620` **faturada**, e o cliente pagava, apanhava da origem e era estornado
 * sem receber documento nenhum. O estorno conserta o dinheiro; não conserta o laço, porque nada
 * impedia a mesma venda de acontecer de novo no minuto seguinte.
 *
 * 🔴 O bloqueio é da **conta PJ compartilhada**, não do cliente: quem pediu antes pode ter sido
 * outro usuário. A mensagem devolvida vai para a tela de quem está comprando agora — então diz o
 * que aconteceu e quando libera, **nunca quem pediu**.
 *
 * Separado de `aplicavelPara()` de propósito: aquele predicado roda no `ProcessarConsultaJob` com o
 * alvo já enriquecido (a CND Municipal, por exemplo, só ganha a inscrição municipal lá), então não
 * serve como gate de tela. Este responde cedo, com o alvo cru que o usuário digitou.
 */
interface FonteVendaBloqueada
{
    /**
     * Motivo pelo qual esta venda não pode ser feita agora, ou `null` quando o caminho está livre.
     *
     * O texto vai direto ao usuário: precisa dizer o que houve, o que ele faz agora e quando pode
     * tentar de novo — senão ele repete o pedido, que é exatamente o que a origem está recusando.
     */
    public function motivoVendaBloqueada(array $alvo): ?string;
}

<?php

namespace App\Services\Consultas\Contracts;

use App\Models\User;

/**
 * Produto pedido pela TELA PRÓPRIA (cotação no cartório, débito único, envio pago uma vez), nunca pelo carrinho
 * genérico: certidões por tipo, pesquisa qualificada, pesquisa nacional, monitor registral, e-Protocolo. No catálogo o
 * card leva à tela quando o portão está aberto para quem vê; fechado, fica "Em breve".
 *
 * `habilitadaPara(null)` responde pela vitrine PÚBLICA (sem usuário): aberto a todos, não só ao admin.
 */
interface FonteDaTelaPropria
{
    public function habilitadaPara(?User $usuario): bool;

    /** Nome da rota da tela (`route()`), conferido com `Route::has` antes de virar link. */
    public function rotaDaTela(): string;
}

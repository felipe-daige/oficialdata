<?php

namespace App\Services\Assistente;

use App\Models\AssistenteConversa;
use App\Models\User;

/**
 * O que um turno precisa para rodar sem `Request`: quem fala, quem paga, a conversa e o canal de
 * streaming. Nada de sessão: o token de confirmação de prévia deriva da conversa e do nonce dela.
 */
final class ContextoTurno
{
    public function __construct(
        public readonly User $ator,
        public readonly User $dono,
        public readonly AssistenteConversa $conversa,
        public readonly ?CanalTurno $canal = null,
        // O pedido DESTE turno, que só vai ao banco no fim dele: as ferramentas que dependem do que a
        // pessoa disse (uma placa citada abre as fontes que partem de placa) leem daqui.
        public readonly string $mensagem = '',
    ) {}
}

<?php

namespace App\Services\Whatsapp;

use Illuminate\Http\Client\Response;
use RuntimeException;

/**
 * O envio NÃO saiu. Existe para que falhar seja barulhento: antes a Evolution podia recusar em 400
 * e o painel gravava a bolha assim mesmo, com `status_entrega = enviada` e um uuid nosso no lugar
 * do id da origem — mensagem que ninguém recebeu e ninguém reenvia, porque parece entregue.
 *
 * A `message` é escrita para o agente ler na tela (sem emoji, frase de gente — memory
 * `feedback_tom_mensagens_cliente`), então quem captura converte direto em erro de formulário.
 */
class EnvioWhatsappException extends RuntimeException
{
    /**
     * Traduz a recusa da Evolution para uma frase com conserto.
     *
     * `exists:false` é a recusa mais comum e a única que a pessoa resolve sozinha (conferir o
     * número). O resto vira uma frase genérica de propósito: o corpo da origem é técnico
     * (`Bad Request`, stack de Baileys) e não ajuda quem está atendendo — ele vai para o log.
     */
    public static function daResposta(Response $resposta): self
    {
        $mensagens = (array) ($resposta->json('response.message') ?? []);

        foreach ($mensagens as $item) {
            if (is_array($item) && array_key_exists('exists', $item) && $item['exists'] === false) {
                return new self('Este número não tem WhatsApp.');
            }
        }

        return new self('O WhatsApp recusou o envio. Nada foi registrado — confira o número e tente de novo.');
    }

    /** Respondeu 200, mas sem o id da mensagem: não há o que casar com o eco do webhook. */
    public static function semConfirmacao(): self
    {
        return new self('O WhatsApp não confirmou o envio. Nada foi registrado — tente de novo.');
    }
}

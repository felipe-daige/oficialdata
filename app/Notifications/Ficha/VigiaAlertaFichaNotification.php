<?php

namespace App\Notifications\Ficha;

use App\Models\FichaPedido;
use App\Support\Ficha\MarcaFicha;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Vigia até a escritura: um aviso novo no acompanhamento do vendedor ou da matrícula. Sem CPF/CNPJ do vendedor. */
class VigiaAlertaFichaNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  array{id?: string, tipo?: string, texto?: string}  $alerta */
    public function __construct(public FichaPedido $pedido, public array $alerta) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $imovel = (array) data_get($this->pedido->dados, 'imovel', []);

        return EmailFicha::montar('Aviso do Vigia até a escritura', 'Apareceu algo novo antes da escritura',
            (string) ($this->alerta['texto'] ?? 'Há uma novidade no acompanhamento.').' Imóvel da matrícula '.($imovel['matricula'] ?? '').' de '
            .($imovel['municipio'] ?? '').'/'.($imovel['uf'] ?? '').'. Confira antes de assinar.',
            'Ver o acompanhamento', MarcaFicha::url('/pedidos/'.$this->pedido->token));
    }
}

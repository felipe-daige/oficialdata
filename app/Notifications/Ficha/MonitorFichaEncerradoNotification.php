<?php

namespace App\Notifications\Ficha;

use App\Models\FichaPedido;
use App\Support\Ficha\MarcaFicha;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Fim do monitor da matrícula (Ficha do Imóvel, 09/12/2026). Não há PDF: o e-mail diz se o cartório registrou um ato
 * novo (aí o cliente pede a matrícula atualizada para ver o quê) ou se o período terminou sem mudança.
 */
class MonitorFichaEncerradoNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public FichaPedido $pedido) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $d = (array) $this->pedido->dados;
        $m = (array) ($d['monitor'] ?? []);
        $qual = 'a matrícula '.($m['matricula'] ?? '').' do '.($m['cartorio'] ?? '').'º Registro de Imóveis de '.($m['municipio'] ?? '').'/'.($m['uf'] ?? '');

        if (data_get($d, 'motor.monitor.encerramento') === 'ocorrencia') {
            return EmailFicha::montar('Houve mudança na matrícula do imóvel', 'A matrícula mudou',
                'O cartório registrou um ato novo n'.$qual.'. Peça a matrícula atualizada para ver o que mudou.',
                'Pedir a matrícula atualizada', MarcaFicha::url('/documentos/matricula/pedir?uf='.($m['uf'] ?? '')));
        }

        return EmailFicha::montar('Monitor encerrado sem mudança na matrícula', 'Nada mudou na matrícula',
            'O acompanhamento d'.$qual.' terminou sem nenhum ato novo no período.',
            'Ver o pedido', MarcaFicha::url('/pedidos/'.$this->pedido->token));
    }
}

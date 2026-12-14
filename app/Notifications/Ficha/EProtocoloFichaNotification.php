<?php

namespace App\Notifications\Ficha;

use App\Models\FichaPedido;
use App\Support\Ficha\MarcaFicha;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * e-Protocolo na Ficha do Imóvel (09/12/2026): o que o cartório fez com o título. Exigência, custas e devolução a equipe
 * resolve com o cliente pelo e-mail do pedido; o registro fecha o pedido, e a matrícula atualizada mostra o ato.
 */
class EProtocoloFichaNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public FichaPedido $pedido, public string $situacao) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $e = (array) data_get($this->pedido->dados, 'eprotocolo', []);
        $onde = 'no '.($e['cartorio'] ?? '').'º Registro de Imóveis de '.($e['municipio'] ?? '').'/'.($e['uf'] ?? '');
        $pedido = MarcaFicha::url('/pedidos/'.$this->pedido->token);
        $equipe = ' A nossa equipe vai falar com você pelo e-mail do pedido para resolver.';

        return match ($this->situacao) {
            'exigencia' => EmailFicha::montar('O cartório fez uma exigência no seu título', 'Exigência do cartório',
                'O cartório '.$onde.' analisou o título e pediu uma correção ou um documento a mais.'.$equipe, 'Ver o pedido', $pedido),
            'pagamento' => EmailFicha::montar('O cartório calculou as custas do registro', 'Custas do registro',
                'O cartório '.$onde.' calculou as custas do registro e aguarda o pagamento.'.$equipe, 'Ver o pedido', $pedido),
            'devolvido' => EmailFicha::montar('O cartório devolveu o título', 'Título devolvido',
                'O cartório '.$onde.' devolveu o título.'.$equipe, 'Ver o pedido', $pedido),
            'registrado' => EmailFicha::montar('Título registrado no cartório', 'Registro concluído',
                'O cartório '.$onde.' registrou o título. Para ver o registro na matrícula, peça a matrícula atualizada.',
                'Pedir a matrícula atualizada', MarcaFicha::url('/documentos/matricula/pedir?uf='.($e['uf'] ?? ''))),
            default => EmailFicha::montar('O cartório encerrou o protocolo sem registrar', 'Protocolo encerrado',
                'O cartório '.$onde.' encerrou o protocolo do título sem registrar.'.$equipe, 'Ver o pedido', $pedido),
        };
    }
}

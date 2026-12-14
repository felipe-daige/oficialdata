<?php

namespace App\Notifications\Ficha;

use App\Support\Ficha\AreaFicha;
use App\Support\Ficha\MarcaFicha;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ResumoAdminFichaNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $data,
        public int $vendas,
        public float $valor,
        public int $pixGerados,
        public int $pixPagos,
        public int $contas,
        public int $fila,
        public int $fontesFora = 0,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = MarcaFicha::url('/app/admin') ?: 'https://'.MarcaFicha::DOMINIO.'/app/admin';

        return EmailFicha::montar(
            'Ficha do Imóvel: resumo de '.$this->data,
            'Resumo de '.$this->data,
            'Movimento de ontem e pendências atuais da Ficha.',
            'Abrir administração',
            $url,
            [
                'Vendas' => $this->vendas.' · '.AreaFicha::brl($this->valor),
                'Pix gerados' => $this->pixGerados,
                'Pix pagos' => $this->pixPagos,
                'Contas novas' => $this->contas,
                'Precisa de você' => $this->fila,
            ] + ($this->fontesFora > 0 ? ['Produtos com fonte fora' => $this->fontesFora] : []),
        );
    }
}

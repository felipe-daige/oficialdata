<?php

namespace App\Notifications;

use App\Notifications\Channels\TelegramChannel;
use App\Support\Mail\Blocos;
use App\Support\Telegram\Mensagem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Avisa a equipe que **um cliente pagou por uma certidão que só uma pessoa consegue pedir**.
 *
 * 🔴 É o único aviso do produto em que o relógio do cliente já está correndo e nada acontece sem
 * alguém agir. Nas demais fontes, se ninguém olhar, o robô entrega; aqui a fila fica parada e o
 * prazo do órgão nem começou — porque ele conta do PROTOCOLO, não da compra. Um fim de semana sem
 * ninguém ver já come dias que o cliente acha que estão sendo usados.
 *
 * 🔴 **Traz o roteiro dentro do e-mail, não só o link da fila.** Quem recebe às 9h precisa saber
 * onde entrar e o que preencher sem abrir três telas — e é isso que separa "avisei" de "a pessoa
 * consegue agir". Portal, balcão e campos saem da própria fonte
 * ({@see \App\Services\Consultas\Contracts\FonteAtendimentoAssistido}).
 *
 * ⚠️ **Nunca leva credencial.** O roteiro é público: endereço e sequência de cliques. Login e senha
 * do operador não passam por aqui.
 */
class AtendimentoAssistidoPendenteAdmin extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<string, string>  $campos  rótulo da origem => valor, já filtrado pela fonte
     * @param  list<string>  $passos
     */
    public function __construct(
        public int $pedidoId,
        public string $fonte,
        public string $alvo,
        public string $balcao = '',
        public string $portal = '',
        public array $campos = [],
        public array $passos = [],
        public ?string $prazo = null,
    ) {}

    public function via(object $notifiable): array
    {
        // Telegram ao LADO do e-mail, como nos demais avisos de operação: o e-mail é o documento
        // com o roteiro; o Telegram é o cutucão que faz alguém abrir agora. Falha no push não
        // derruba o e-mail.
        return ['mail', TelegramChannel::class];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = Blocos::comEtiqueta(new MailMessage, 'Aguarda protocolo', Blocos::NAVY);

        $mail->subject("[OficialData] Pedido #{$this->pedidoId} aguarda protocolo: {$this->fonte}")
            ->greeting('Um pedido entrou na fila de atendimento assistido.')
            ->line('O cliente **já pagou**, e o prazo do órgão só começa a correr quando alguém '
                .'protocolar. Enquanto a fila fica parada, o relógio que corre é o da expectativa '
                .'dele, não o do balcão.')
            ->line(Blocos::ficha(array_filter([
                'Pedido' => "#{$this->pedidoId}",
                'Fonte' => $this->fonte,
                'Alvo' => $this->alvo,
                'Onde protocolar' => $this->balcao !== '' ? $this->balcao : null,
                'Prazo ao cliente' => $this->prazo,
            ]), 'Pedido'));

        // 🔴 Os campos vão NO E-MAIL, e não só na fila: quem lê às 9h precisa conseguir agir sem
        // abrir três telas. É o que separa "avisei" de "a pessoa consegue protocolar".
        if ($this->campos !== []) {
            $mail->line(Blocos::ficha($this->campos, 'O que preencher na origem'));
        }

        if ($this->passos !== []) {
            $mail->line('**Passo a passo:**');

            foreach ($this->passos as $i => $passo) {
                $mail->line(($i + 1).'. '.$passo);
            }
        }

        if ($this->portal !== '') {
            $mail->line("Portal da origem: {$this->portal}");
        }

        return $mail->action('Abrir a fila', route('app.admin.index', ['fila' => 'assistido', 'detalhes' => 1]));
    }

    public function toTelegram(object $notifiable): Mensagem
    {
        $msg = Mensagem::make("Pedido #{$this->pedidoId} aguarda protocolo", '🧾 Atendimento assistido');

        $msg->linha('O cliente já pagou e o prazo do órgão só começa quando alguém protocolar.');

        $msg->ficha(array_filter([
            'Fonte' => $this->fonte,
            'Alvo' => $this->alvo,
            'Onde' => $this->balcao !== '' ? $this->balcao : null,
        ]));

        return $msg->link('Abrir a fila', route('app.admin.index', ['fila' => 'assistido', 'detalhes' => 1]));
    }
}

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
 * O bot do Skynet pediu captcha (fontes fora da venda) ou o captcha foi resolvido (fontes de volta).
 *
 * Sai por e-mail e pelo Telegram de plantão (`@oficialdatabot`, Bot API), que não depende da ponte
 * travada. Ver {@see \App\Services\Telegram\VerificacaoSkynet}.
 */
class VerificacaoSkynetAdmin extends Notification implements ShouldQueue
{
    use Queueable;

    public const PENDENTE = 'pendente';

    public const LIBERADA = 'liberada';

    /** @param list<string> $fontes */
    public function __construct(
        public string $estado,
        public string $peer,
        public array $fontes = [],
        public ?string $detalhe = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', TelegramChannel::class];
    }

    /** @return list<array{0: string, 1: string}> [título, descrição] */
    private function passos(): array
    {
        return [
            ['Abra a conversa', "No app do Telegram da conta da ponte, abra a conversa com {$this->peer}."],
            ['Resolva o captcha', 'Toque na resposta certa.'],
            ['Desafio expirado?', 'Se a mensagem disser "faça uma consulta novamente em cerca de 2 minutos", '
                .'mande você mesmo uma consulta pelo app para receber outro desafio e resolva.'],
            ['Liberação', 'Automática em até 1 minuto. Se o aviso de liberado não chegar: '
                .'php artisan skynet:verificacao liberar'],
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $pendente = $this->estado === self::PENDENTE;

        $mail = Blocos::comEtiqueta(new MailMessage, $pendente ? 'Ação necessária' : 'Resolvido', $pendente ? '#dc2626' : '#15803d');

        $mail->subject($pendente
            ? '[AÇÃO] Skynet pediu captcha: fontes fora do ar'
            : '[OficialData] Captcha do Skynet resolvido: fontes de volta')
            ->greeting($pendente ? 'O bot do Skynet pediu verificação humana.' : 'O captcha do Skynet foi resolvido.');

        if ($pendente) {
            $mail->line('Nenhuma pergunta sai para o bot até o captcha ser resolvido. As fontes abaixo '
                .'saíram da venda e ninguém é cobrado enquanto isso.')
                ->line(Blocos::passos(array_map(fn (array $p) => [$p[0], e($p[1])], $this->passos())));
        } else {
            $mail->line('As fontes que o captcha derrubou voltaram à venda.');
        }

        return $mail->line(Blocos::ficha(array_filter([
            'Bot' => $this->peer,
            'Fontes' => $this->fontes !== [] ? implode(', ', $this->fontes) : null,
            $pendente ? 'O bot disse' : 'Sinal' => $this->detalhe,
        ]), $pendente ? 'Ocorrência' : 'Liberação'));
    }

    public function toTelegram(object $notifiable): Mensagem
    {
        $pendente = $this->estado === self::PENDENTE;

        $msg = Mensagem::make('Captcha do Skynet', $pendente ? '🔴 Fontes fora do ar' : '🟢 Resolvido');

        if ($pendente) {
            foreach ($this->passos() as $i => [$titulo, $descricao]) {
                $msg->linha(($i + 1).". {$titulo}: {$descricao}");
            }
        } else {
            $msg->linha('As fontes que o captcha derrubou voltaram à venda.');
        }

        return $msg->ficha(array_filter([
            'Fontes' => $this->fontes !== [] ? implode(', ', $this->fontes) : null,
            $pendente ? 'O bot disse' : 'Sinal' => $this->detalhe,
        ]));
    }
}

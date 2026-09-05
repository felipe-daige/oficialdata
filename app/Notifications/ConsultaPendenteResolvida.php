<?php

namespace App\Notifications;

use App\Support\Mail\Blocos;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

/**
 * "O resultado que faltava já está disponível" — entrega diferida das consultas penduradas por
 * indisponibilidade da origem (docs/plataforma/camada-consultas/saude-fontes.md).
 *
 * AGRUPADA POR LOTE de propósito: um kit com 3 fontes penduradas manda 1 e-mail listando as 3, e
 * não 3 e-mails para a mesma pessoa no mesmo minuto.
 *
 * O tom evita pedir desculpa por falha nossa: quem caiu foi o órgão. O que o usuário precisa saber
 * é que (a) não precisou fazer nada, (b) não foi cobrado duas vezes e (c) onde ver o resultado.
 */
class ConsultaPendenteResolvida extends Notification implements ShouldQueue
{
    use Queueable;

    /** @var list<array{fonte: string, nome: string, documento: ?string}> */
    public array $itens;

    /** @param Collection<int, \App\Models\ConsultaPendencia> $pendencias */
    public function __construct(Collection $pendencias, public int $loteId)
    {
        // Só escalares no payload: a fila serializa a notificação, e carregar models Eloquent
        // aqui deixaria o job refém do estado do banco no momento do processamento.
        $this->itens = $pendencias->map(fn ($p) => [
            'fonte' => (string) $p->fonte,
            'nome' => \App\Support\NomeFonte::de($p->fonte),
            'documento' => $p->alvo_documento,
        ])->values()->all();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $quantidade = count($this->itens);
        $umaSo = $quantidade === 1;

        $frase = $umaSo
            ? 'A consulta que não pôde ser concluída porque o órgão oficial estava fora do ar foi '
                .'refeita automaticamente, e o resultado já está na sua consulta.'
            : "As {$quantidade} consultas que não puderam ser concluídas porque o órgão oficial "
                .'estava fora do ar foram refeitas automaticamente, e os resultados já estão na sua consulta.';

        $mail = Blocos::comEtiqueta(new MailMessage, 'Resultado disponível', Blocos::VERDE);

        $mail->subject($umaSo
                ? 'O resultado da sua consulta já está disponível'
                : "Os {$quantidade} resultados pendentes já estão disponíveis")
            ->greeting('O que faltava já chegou.')
            ->line($frase)
            ->line(Blocos::ficha(
                collect($this->itens)
                    ->mapWithKeys(fn ($i) => [$i['nome'] => $i['documento'] ?? '—'])
                    ->all(),
                $umaSo ? 'Consulta concluída' : 'Consultas concluídas',
            ))
            ->line('**Você não precisou fazer nada e não foi cobrado de novo** — o valor da consulta '
                .'original ficou reservado enquanto tentávamos, e só foi confirmado agora que o '
                .'resultado chegou.')
            // `app.consulta.lote.show` — a rota /app/consulta/resultado/{id} NÃO existe;
            // usar route() em vez de url() para o link quebrar no teste, e não na caixa do cliente.
            ->action('Ver resultado', route('app.consulta.lote.show', $this->loteId));

        return $mail;
    }
}

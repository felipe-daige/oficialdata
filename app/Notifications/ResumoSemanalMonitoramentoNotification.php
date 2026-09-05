<?php

namespace App\Notifications;

use App\Support\Mail\Blocos;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Resumo SEMANAL do monitoramento, agrupado por cliente.
 *
 * É o e-mail que o escritório repassa: cada bloco é um cliente, com o que aconteceu nos processos
 * dele na semana e o link do dossiê em PDF daquela parte — o mesmo relatório em lote da tela, que
 * já sai com a ressalva no rodapé de todas as páginas. Sem esse link o advogado teria de montar o
 * repasse à mão, que é o trabalho que a feature existe para tirar.
 *
 * Vai para quem escolheu a cadência `semanal`. Para esse usuário, o e-mail imediato e o digest
 * diário não rodam — então aqui entra TUDO, inclusive prazo e decisão, e a lista mostra a
 * severidade real de cada item.
 *
 * Specs: docs/verticais/advocacia/feats/digest-e-alertas.md (F5) ·
 *        docs/verticais/advocacia/feats/relatorio-pdf-do-processo.md
 */
class ResumoSemanalMonitoramentoNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** Máximo de itens listados por cliente. O resto fica na Central. */
    private const ITENS_POR_GRUPO = 8;

    /**
     * @param  list<array{nome:string,alvo:?string,itens:list<array{titulo:string,severidade:string,url:?string}>}>  $grupos
     *                                                                                                                        já ordenados por volume, com o alvo canônico do acervo (`cliente:5` / `participante:12`)
     */
    public function __construct(
        private array $grupos,
        private int $total,
        private \Illuminate\Support\Carbon $inicio,
        private \Illuminate\Support\Carbon $fim,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $clientes = count($this->grupos);

        $mail = Blocos::comEtiqueta(new MailMessage, 'Resumo da semana', Blocos::NAVY);

        $mail->subject($this->total.' '.($this->total === 1 ? 'novidade' : 'novidades')
                .' na semana — '.$this->inicio->format('d/m').' a '.$this->fim->format('d/m'))
            ->greeting('O que aconteceu nos seus processos esta semana')
            ->line('**'.$this->total.'** '.($this->total === 1 ? 'novidade' : 'novidades')
                .' em '.$clientes.' '.($clientes === 1 ? 'cliente' : 'clientes')
                .', entre '.$this->inicio->format('d/m/Y').' e '.$this->fim->format('d/m/Y').'.');

        foreach ($this->grupos as $grupo) {
            $mail->line('**'.$grupo['nome'].'** — '.count($grupo['itens'])
                .' '.(count($grupo['itens']) === 1 ? 'novidade' : 'novidades'));

            $mostrados = array_slice($grupo['itens'], 0, self::ITENS_POR_GRUPO);
            $mail->line(Blocos::listaAlertas(array_map(
                fn (array $item) => $item + ['valor_risco' => 0.0],
                $mostrados,
            )));

            $resto = count($grupo['itens']) - count($mostrados);

            if ($resto > 0) {
                $mail->line('E mais **'.$resto.'** neste cliente.');
            }

            // O dossiê só existe para parte que ESTÁ no cadastro: o balde "Sem cliente vinculado"
            // não endereça relatório nenhum, e um link que devolve 404 é pior que link nenhum.
            if ($grupo['alvo'] !== null) {
                $mail->line('Dossiê em PDF deste cliente: '
                    .url('/app/processos/relatorio-lote.pdf?alvo='.$grupo['alvo'])
                    .' — cobre os processos da parte, com a ressalva no rodapé de todas as páginas.');
            }
        }

        return $mail
            ->action('Ver os processos', url('/app/processos/acervo'))
            // Quem está na cadência semanal desligou o aviso na hora. Dizer isso no rodapé é o que
            // impede o e-mail de parecer atrasado — e mostra onde mudar.
            ->line('Você escolheu receber as movimentações uma vez por semana. Para ser avisado na '
                .'hora dos prazos e decisões, mude a cadência em Configurações › Notificações.')
            ->line('Serviço auxiliar de acompanhamento. Não substitui a consulta ao Diário de '
                .'Justiça nem ao sistema do tribunal, e não constitui aviso oficial de prazo.');
    }
}

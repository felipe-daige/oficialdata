<?php

namespace App\Notifications;

use App\Models\Alerta;
use App\Support\Mail\Blocos;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Alerta operacional/monitoramento de severidade alta ou média, no momento em que
 * é detectado. Gate + idempotência (`alertas.notificado_em`) ficam no
 * AlertaCentralService::notificarSeRelevante — aqui só a peça de e-mail.
 *
 * Copia os campos do Alerta no construtor (como o AlertaDigestNotification): o payload
 * da fila fica enxuto e imune a mudança/exclusão do alerta antes de o worker rodar —
 * não serializa o model Eloquent inteiro (com `detalhes` jsonb).
 */
class AlertaImediatoNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** Traduz a categoria interna no "de onde veio isso" que o usuário entende. */
    private const ORIGEM = [
        'monitoramento' => 'Monitoramento contínuo',
        'compliance' => 'Compliance de CNPJ',
        'notas_fiscais' => 'Acervo de notas fiscais',
        'importacao' => 'Importação de arquivos',
    ];

    public int $alertaId;

    private string $titulo;

    private string $descricao;

    private string $severidade;

    private string $categoria;

    private int $totalAfetados;

    private float $valorRisco;

    private string $detectadoEm;

    /** Processo de que o alerta trata, quando há um. 0 = alerta que não é de monitoramento. */
    private int $processoId;

    public function __construct(Alerta $alerta)
    {
        $this->alertaId = (int) $alerta->id;
        $this->titulo = (string) $alerta->titulo;
        $this->descricao = (string) $alerta->descricao;
        $this->severidade = (string) $alerta->severidade;
        $this->categoria = (string) $alerta->categoria;
        $this->totalAfetados = (int) $alerta->total_afetados;
        $this->valorRisco = (float) $alerta->valor_risco;
        $this->detectadoEm = ($alerta->created_at ?? now())->format('d/m/Y \à\s H:i');
        $this->processoId = (int) ($alerta->detalhes['processo_id'] ?? 0);
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $critico = $this->severidade === 'alta';

        $dados = [
            'Origem' => self::ORIGEM[$this->categoria] ?? ucfirst($this->categoria),
            'Detectado em' => $this->detectadoEm,
        ];

        if ($this->totalAfetados > 0) {
            $dados['Registros afetados'] = (string) $this->totalAfetados;
        }

        // O valor NÃO entra na ficha: quando existe, ele é o hero (repetir seria ruído).

        $mail = Blocos::comEtiqueta(
            new MailMessage,
            $critico ? 'Risco alto detectado' : 'Ponto de atenção',
            $critico ? Blocos::VERMELHO : Blocos::AMBAR
        );

        $mail->subject(($critico ? '[Crítico] ' : '[Atenção] ').$this->titulo)
            ->greeting($this->titulo)
            ->line(Blocos::chipSeveridade($this->severidade))
            ->line($this->descricao);

        // O valor exposto é a headline quando existe — é o número que faz o contador agir.
        if ($this->valorRisco > 0) {
            $mail->line(Blocos::hero(
                Blocos::brl($this->valorRisco),
                'Valor exposto',
                'Em notas escrituradas com esta contraparte',
                Blocos::VERMELHO
            ));
        }

        $mail->line(Blocos::ficha($dados, 'Ficha do alerta'));

        if ($critico) {
            $mail->line(Blocos::destaque(
                '<strong style="color: #111827;">Por que não deixar pra depois</strong><br>'
                .'Certidão positiva trava licitação e crédito. Nota de fornecedor irregular é candidata '
                .'a glosa — o crédito tomado pode ser exigido de volta, com multa.',
                Blocos::VERMELHO
            ));
        }

        // Alerta de processo abre o PROCESSO, não a ficha do alerta: o que o advogado precisa ver
        // é a linha do tempo — onde a mudança está datada e comparada com o estado anterior. A
        // ficha do alerta repete o que este e-mail já disse.
        return $mail
            ->action(
                $this->processoId > 0 ? 'Ver o processo' : 'Ver o alerta e o que fazer',
                url($this->processoId > 0
                    ? '/app/processos/'.$this->processoId
                    : '/app/alertas/'.$this->alertaId),
            )
            // O fechamento acompanha o botão. Mandar "marque como resolvido na central" embaixo de
            // um botão que abre o processo manda o leitor a duas telas diferentes na mesma frase —
            // e "para de pesar no seu score" nem se aplica a alerta processual, que não pontua.
            ->line($this->processoId > 0
                ? 'A mudança está datada na linha do tempo do processo. Para arquivar o aviso, marque '
                    .'como resolvido na central de alertas.'
                : 'Já tratou? Marque como resolvido na central — ele sai do painel e para de pesar no seu score.');
    }
}

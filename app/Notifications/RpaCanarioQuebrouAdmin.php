<?php

namespace App\Notifications;

use App\Notifications\Channels\TelegramChannel;
use App\Services\Rpa\RpaDisponibilidade;
use App\Support\Mail\Blocos;
use App\Support\Telegram\Mensagem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Avisa o OPERADOR que o canário da camada RPA acusou mudança de forma no portal.
 *
 * O ponto do aviso é o que a máquina NÃO decide: ler o comprovante arquivado, comparar com a
 * medição anterior e atualizar `docker/rpa/seletores.json`. Enquanto isso não acontece, a fonte não
 * deve vender — quebra de layout descoberta pelo cliente custa emolumento gasto e resultado errado.
 */
class RpaCanarioQuebrouAdmin extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param list<string> $quebradas */
    public function __construct(
        public string $alvo,
        public string $codigo,
        public array $quebradas,
        public string $versaoSeletores,
        public string $comprovante = '',
    ) {}

    public function via(object $notifiable): array
    {
        // Telegram entra ao LADO do e-mail, nunca no lugar: o e-mail é o documento com a causa e o
        // passo a passo; o Telegram é o cutucão que faz o operador abrir o e-mail agora, e não à
        // tarde. Falha no push não derruba o e-mail — o canal engole a exceção de propósito.
        return ['mail', TelegramChannel::class];
    }

    /** Códigos em que quem caiu foi a ORIGEM: não há seletor nosso a corrigir. */
    private function origemFora(): bool
    {
        return in_array(
            $this->codigo,
            [...RpaDisponibilidade::CODIGOS_INDISPONIVEL, ...RpaDisponibilidade::CODIGOS_SEM_RESPOSTA],
            true,
        );
    }

    public function toMail(object $notifiable): MailMessage
    {
        // 🔴 São TRÊS causas, e mandar a errada custa a manhã do operador: em 2026-08-22 o portal
        // simplesmente não respondeu (`TIMEOUT`) e o e-mail mandou caçar diff em `seletores.json`,
        // onde nada tinha mudado. Captcha, origem fora e forma alterada pedem ações diferentes.
        $captcha = $this->codigo === 'CAPTCHA_VISIVEL';
        $origemFora = $this->origemFora();

        $cor = match (true) {
            $captcha => '#dc2626',
            $origemFora => Blocos::AMBAR,
            default => Blocos::NAVY,
        };

        $etiqueta = match (true) {
            $captcha => 'Ação necessária',
            $origemFora => 'Origem fora do ar',
            default => 'Canário do RPA',
        };

        $assunto = match (true) {
            $captcha => "[AÇÃO] Canário do RPA acusou {$this->alvo}",
            $origemFora => "[OficialData] {$this->alvo} fora do ar",
            default => "[OficialData] Canário do RPA acusou {$this->alvo}",
        };

        $abertura = match (true) {
            $captcha => 'O portal está **exibindo o reCAPTCHA**. O robô detectou, avisou e parou — resolver '
                .'captcha não é o nosso caminho. Enquanto durar, nenhum pedido sai por aqui.',
            $origemFora => 'O portal **não respondeu**. Não é a forma dele que mudou, e não há nada em '
                .'`seletores.json` para corrigir: a origem está fora. O disjuntor tira a fonte da venda '
                .'sozinho e volta a liberá-la assim que uma chamada passar — não é preciso mexer em nada '
                .'para ela voltar.',
            default => 'A **forma** do portal mudou: um campo de que o fluxo depende sumiu ou mudou de '
                .'atributo. O canário valida forma, não valor — então isto NÃO significa que uma '
                .'consulta deu resultado errado; significa que a próxima daria.',
        };

        $oQueFazer = $origemFora
            ? 'O que fazer: nada agora. Se passar de algumas horas, conferir se é manutenção anunciada '
                .'do ONR e avisar o suporte deles — e, quando voltar, rodar `rpa:canario` para provar '
                .'que só a disponibilidade tinha caído, e não a forma.'
            : 'O que fazer: abrir o comprovante arquivado, comparar com a medição anterior e '
                .'atualizar `docker/rpa/seletores.json` — os seletores vivem num arquivo só justamente '
                .'para esta correção ser um diff de dados, não uma caça a string no código.';

        $mail = Blocos::comEtiqueta(new MailMessage, $etiqueta, $cor);

        $mail->subject($assunto)
            ->greeting($origemFora
                ? "O {$this->alvo} não respondeu ao canário."
                : "O canário do {$this->alvo} não passou.")
            ->line($abertura)
            ->line(Blocos::ficha(array_filter([
                'Alvo' => $this->alvo,
                'Código' => $this->codigo,
                'Checagens quebradas' => $this->quebradas === [] ? null : implode(', ', $this->quebradas),
                // Origem fora não devolve versão nenhuma — mostrar `?` só dá ao operador um campo
                // para investigar que não existe.
                'Versão dos seletores' => in_array($this->versaoSeletores, ['', '?'], true) ? null : $this->versaoSeletores,
                'Comprovante arquivado' => $this->comprovante === '' ? null : $this->comprovante,
            ]), 'Ocorrência'))
            ->line($oQueFazer);

        return $mail;
    }

    public function toTelegram(object $notifiable): Mensagem
    {
        $captcha = $this->codigo === 'CAPTCHA_VISIVEL';
        $origemFora = $this->origemFora();

        $etiqueta = match (true) {
            $captcha => '🔴 Ação necessária',
            $origemFora => '🟡 Origem fora do ar',
            default => '🔵 Canário do RPA',
        };

        $abertura = match (true) {
            $captcha => 'O portal está exibindo reCAPTCHA. O robô parou. Enquanto durar, nenhum pedido sai por aqui.',
            $origemFora => 'O portal não respondeu — a origem está fora, não há seletor a corrigir. O disjuntor tira a fonte da venda e a devolve sozinho.',
            default => 'A forma do portal mudou: um campo do fluxo sumiu ou trocou de atributo. Nenhuma consulta saiu errada ainda — a próxima sairia.',
        };

        $msg = Mensagem::make(
            $origemFora ? "{$this->alvo} fora do ar" : "Canário acusou {$this->alvo}",
            $etiqueta,
        );

        $msg->linha($abertura)->ficha([
            'Código' => $this->codigo,
            'Checagens quebradas' => $this->quebradas === [] ? null : implode(', ', $this->quebradas),
            'Versão dos seletores' => in_array($this->versaoSeletores, ['', '?'], true) ? null : $this->versaoSeletores,
            'Comprovante' => $this->comprovante === '' ? null : $this->comprovante,
        ]);

        return $msg->linha($origemFora
            ? 'Nada a fazer agora. Passando de algumas horas, conferir manutenção anunciada do ONR.'
            : 'Abrir o comprovante arquivado, comparar com a medição anterior e atualizar docker/rpa/seletores.json.');
    }
}

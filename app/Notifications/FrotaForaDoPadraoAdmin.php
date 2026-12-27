<?php

namespace App\Notifications;

use App\Notifications\Channels\TelegramChannel;
use App\Services\Rpa\AuditorFrota;
use App\Support\Mail\Blocos;
use App\Support\Telegram\Mensagem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Plantão do padrão de alocação da frota de RPA — irmão do {@see JuntaSessaoCaiuAdmin}, mesmo par de
 * canais (e-mail com o passo, Telegram com o cutucão).
 *
 * 🔴 **Só sai quando aparece achado NOVO** ({@see AuditorFrota::novos()}). A frota carrega violações
 * estruturais que só saem com janela do Felipe; repetir as mesmas todo dia treina o leitor a apagar
 * o aviso, e é assim que a próxima passa batida. O estado completo é do relatório
 * (`rpa:auditar-frota`) e do painel, não do plantão.
 *
 * Não pede ação urgente: nenhuma violação deste conjunto derruba venda sozinha — isso é trabalho da
 * {@see \App\Services\Consultas\Saude\PortaDeVendaSessoes}. Aqui o risco é de PERDA no próximo
 * reboot ou rebuild, e o prazo é a próxima janela.
 */
class FrotaForaDoPadraoAdmin extends Notification implements ShouldQueue
{
    use Concerns\RetentaAvisoOperacional, Queueable;

    /**
     * @param  list<array<string, mixed>>  $novos  achados que não existiam na leitura anterior
     * @param  int  $total  quantas violações a frota tem no todo
     */
    public function __construct(public array $novos, public int $total) {}

    public function via(object $notifiable): array
    {
        return ['mail', TelegramChannel::class];
    }

    private function abertura(): string
    {
        return 'A frota de RPA passou a divergir do padrão de alocação em ponto que não havia na leitura anterior. '
            .'Nenhuma destas violações tira fonte da venda por si, quem faz isso é o vigia de sessões. '
            .'O que elas custam é PERDA no próximo reboot ou rebuild, e o prazo é a próxima janela.';
    }

    /** @return list<string> */
    private function linhas(): array
    {
        return array_map(
            fn (array $a) => ($a['invariante'] ?? '?').' · '.($a['alvo'] ?? '?').' - '.($a['detalhe'] ?? ''),
            $this->novos,
        );
    }

    private function passos(): string
    {
        return 'O que fazer: `php artisan rpa:auditar-frota --sem-prova` para o quadro inteiro. '
            .'Perfil fora de volume e contêiner à mão se resolvem pelo runbook do rebuild; '
            .'código fora do repositório se resolve commitando ou apagando, com a cópia de resgate antes. '
            .'Nenhum passo aqui pede login humano, reinício de Chrome ou chamada paga. '
            .'Padrão, ritos e limites em docs/plataforma/rpa/organizacao-da-frota.md.';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mensagem = Blocos::comEtiqueta(new MailMessage, 'Frota fora do padrão', '#d97706')
            ->subject('[FROTA] '.count($this->novos).' violação(ões) nova(s) no padrão de alocação')
            ->greeting('A frota de RPA divergiu do padrão.')
            ->line($this->abertura())
            ->line(Blocos::ficha(['Violações novas' => (string) count($this->novos), 'Total na frota' => (string) $this->total], 'Leitura'));

        foreach ($this->linhas() as $linha) {
            $mensagem->line($linha);
        }

        return $mensagem->line($this->passos())->action('Abrir painel de sessões', route('app.admin.fontes', ['ver' => 'inventario']));
    }

    public function toTelegram(object $notifiable): Mensagem
    {
        return Mensagem::make(
            count($this->novos).' violação(ões) nova(s) · '.$this->total.' no total',
            '🟠 Frota fora do padrão',
        )
            ->linha($this->abertura())
            ->linha(implode("\n", $this->linhas()))
            ->linha('Quadro completo: php artisan rpa:auditar-frota --sem-prova');
    }
}

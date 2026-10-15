<?php

namespace App\Notifications;

use App\Notifications\Channels\TelegramChannel;
use App\Services\Rpa\JuntasSessaoVigia;
use App\Support\Mail\Blocos;
use App\Support\Telegram\Mensagem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Mesmo canal de plantão para sessões, silêncio, processo e certificado. Cada motivo informa
 * a intervenção adequada; falha técnica não deve pedir login humano. Ver {@see JuntasSessaoVigia}.
 */
class JuntaSessaoCaiuAdmin extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param list<string> $juntas chaves do catálogo (`jucees`, `jucemg`…) */
    public function __construct(public array $juntas, public string $motivo) {}

    public function via(object $notifiable): array
    {
        // Mesmo par dos outros avisos do RPA: o e-mail é o passo a passo, o Telegram é o cutucão.
        return ['mail', TelegramChannel::class];
    }

    private function nomes(): string
    {
        $nomes = array_map(fn (string $j) => JuntasSessaoVigia::JUNTAS[$j] ?? strtoupper($j), $this->juntas);

        return $nomes === [] ? 'juntas' : implode(', ', $nomes);
    }

    private function abertura(): string
    {
        return match ($this->motivo) {
            'silencio' => 'Estes alvos ultrapassaram o prazo de relato: navegador 20 minutos, sessões eproc 35 minutos e ONR 80 minutos. Confira o processo de manutenção, o container e a conexão CDP; silêncio não prova sessão expirada.',
            'sem_chrome' => 'A manutenção não conseguiu conectar ao Chrome. Confira a porta CDP e o processo existente antes de pedir login ou reiniciar qualquer recurso.',
            'processo_parado' => 'O batimento deste processo está ausente, vencido ou inválido. Confira o processo e seu container; o navegador e a sessão podem continuar vivos.',
            'acesso_recusado' => 'A origem recusou o nível de acesso da conta gov.br. A sessão pode existir; confira a autorização e o nível exigido pela origem. Não é resultado vazio nem indisponibilidade geral.',
            'certificado_vencido' => 'O certificado A1 de sistema venceu. Integrações que dependem dele precisam de substituição do material e conferência dos perfis NSS, sem reiniciar os navegadores indiscriminadamente.',
            'certificado_a_vencer' => 'O certificado A1 de sistema vence em até 14 dias. Programe a renovação e a atualização das cópias usadas pelas integrações.',
            'certificado_invalido' => 'O certificado A1 de sistema está ausente ou não pôde ser lido. Confira arquivo, senha e permissões; isto não comprova recusa da origem.',
            'falha_tecnica' => 'Há falha técnica ou resposta não reconhecida há pelo menos '.JuntasSessaoVigia::FALHA_MINUTOS.' minutos. Confira rede, WAF, formulário e contrato; isto não é resultado negativo nem prova de sessão expirada.',
            'recuperou' => 'O componente voltou a apresentar sinal positivo após um incidente. Para sessões, isto significa marcador autenticado; para processos, batimento recente. Isto não comprova renovação futura nem consulta comercial completa.',
            default => 'O alvo voltou à autenticação e não reentrou pelo SSO. Confira a sessão existente; login, CAPTCHA, 2FA ou autorização podem exigir intervenção humana.',
        };
    }

    private function passos(): string
    {
        $alvos = implode(',', $this->juntas) ?: 'jucees,jucemg';

        if ($this->motivo === 'recuperou') {
            return 'Incidente encerrado por sinal positivo do próprio alvo. Acompanhe a próxima leitura; não é necessário reiniciar recursos.';
        }

        if ($this->motivo === 'processo_parado') {
            return 'Confira o status.json do componente e os logs do atendente. Reative apenas o processo afetado se necessário, preservando o Chrome, o perfil e as abas. Não é um pedido de novo login.';
        }
        if (str_starts_with($this->motivo, 'certificado_')) {
            return 'Substitua o certificado de sistema pelo procedimento operacional, confira a validade e as cópias nos executores. Não envie PFX, senha ou chave privada em mensagens. Lembrete diário até normalizar.';
        }

        return 'O que fazer: conferir `docker/rpa/ferramentas/login-humano-vnc.sh manter-status --rotulo ROTULO_EXISTENTE`. '
            .'Preserve perfis e abas. Se o processo parou, use a porta do Chrome ativo; se o alvo exigir humano, religue o VNC nesse Chrome. '
            .'Depois, se necessário, `encadear --rotulo ROTULO_EXISTENTE --alvos '.$alvos.'` e `manter --rotulo ROTULO_EXISTENTE --alvos '
            .$alvos.'`'.(in_array('ccc', $this->juntas, true) ? ' e `atendente --rotulo govbr` (o CCC só responde com o atendente de pé)' : '')
            .(in_array('mte', $this->juntas, true) ? ' e `atendente --rotulo govbr --qual mte` (a certidão do MTE só sai com ele de pé)' : '')
            .'. Passo a passo em docs/plataforma/rpa/playbook-rpa-novo.md §1.1.4.';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $recuperou = $this->motivo === 'recuperou';
        $assunto = ($recuperou ? '[RECUPEROU] ' : '[AÇÃO] ').$this->motivo.': '.$this->nomes();

        return Blocos::comEtiqueta(new MailMessage, $recuperou ? 'Recuperação' : 'Ação necessária', $recuperou ? '#16a34a' : '#dc2626')
            ->subject($assunto)
            ->greeting($recuperou ? 'Sinal positivo recuperado.' : 'Integração precisa de atenção.')
            ->line($this->abertura())
            ->line(Blocos::ficha(['Alvos' => $this->nomes(), 'Motivo' => $this->motivo], 'Ocorrência'))
            ->line($this->passos());
    }

    public function toTelegram(object $notifiable): Mensagem
    {
        return Mensagem::make(
            $this->motivo.': '.$this->nomes(),
            $this->motivo === 'recuperou' ? '🟢 Recuperação' : '🔴 Ação necessária',
        )
            ->linha($this->abertura())
            ->linha($this->motivo === 'recuperou' ? 'Incidente encerrado. Detalhe no e-mail.' : 'Preserve o Chrome e confira o motivo antes de agir. Detalhe no e-mail.');
    }
}

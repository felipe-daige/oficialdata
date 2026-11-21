<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\OrientacaoVigilanciaProcessualNotification;
use App\Services\Whatsapp\IniciarConversaService;
use App\Support\TelefoneBr;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

/**
 * Orienta por e-mail + WhatsApp quem acompanha processos pela repetição do catálogo de Consultas
 * em vez da Vigilância (decidido com o Felipe em 2026-10-27, texto aprovado por ele antes do
 * disparo).
 *
 * Sem `--enviar` o comando é SECO: imprime os dois textos e não toca em ninguém. É assim porque o
 * destinatário é cliente real — rodar para conferir não pode ser o mesmo gesto que enviar.
 *
 * A trava de uma vez por destinatário é `Cache::add` (store `database`, compartilhado entre app,
 * worker e scheduler): atômica, então duas execuções no mesmo minuto não mandam dois e-mails.
 *
 * O e-mail sai por `sendNow`, não pela fila: o WhatsApp do mesmo contato só deve sair se o e-mail
 * saiu, e enfileirar devolveria o controle antes de saber disso.
 */
class OrientarVigilanciaProcessualCommand extends Command
{
    protected $signature = 'vigilancia:orientar
        {user : id do usuário que recebe}
        {--tribunal=TJMG 1º grau : rótulo do tribunal como o cliente o lê}
        {--alvo=BIM Distribuidora : nome do monitorado, como está no cadastro}
        {--enviar : envia de verdade; sem isto apenas imprime}';

    protected $description = 'Orienta um contato a usar a Vigilância em vez da repetição por fonte (e-mail + WhatsApp)';

    /** 60 dias: a trava tem que sobreviver à conversa toda, não só ao dia do disparo. */
    private const TRAVA_DIAS = 60;

    public function handle(IniciarConversaService $conversas): int
    {
        $user = User::find((int) $this->argument('user'));

        if (! $user) {
            $this->error('Usuário '.$this->argument('user').' não existe.');

            return self::FAILURE;
        }

        $tribunal = (string) $this->option('tribunal');
        $alvo = (string) $this->option('alvo');
        $telefone = TelefoneBr::canonico($user->telefone);
        $corpo = $this->corpoWhatsapp($user, $tribunal, $alvo);

        if (! $this->option('enviar')) {
            $this->info('SECO — nada foi enviado. Para enviar, repita com --enviar.');
            $this->newLine();
            $this->line('Destinatário: '.$user->name.' <'.$user->email.'> · WhatsApp '.($telefone ?: 'SEM TELEFONE'));
            $this->line('Assunto: Monitoramento do '.$tribunal.' na sua conta — caminho recomendado');
            $this->newLine();
            $this->line('WhatsApp:');
            $this->line($corpo);

            return self::SUCCESS;
        }

        if (! Cache::add($this->chaveTrava($user), now()->toIso8601String(), now()->addDays(self::TRAVA_DIAS))) {
            $this->warn('Já enviado para o usuário '.$user->id.' — trava ativa. Nada feito.');

            return self::SUCCESS;
        }

        Notification::sendNow($user, new OrientacaoVigilanciaProcessualNotification($tribunal, $alvo));
        $this->info('E-mail enviado para '.$user->email.'.');

        if ($telefone === '') {
            $this->warn('Usuário sem telefone — WhatsApp não enviado.');

            return self::SUCCESS;
        }

        // Falha de WhatsApp não desfaz o e-mail nem solta exceção: o aviso já chegou por um canal,
        // e quem lê a saída precisa saber exatamente qual dos dois ficou faltando.
        try {
            $conversas->iniciar($telefone, $corpo, $this->ator($user), null, $user->name);
            $this->info('WhatsApp enviado para '.$telefone.'.');
        } catch (\Throwable $e) {
            $this->error('WhatsApp NÃO enviado ('.$e->getMessage().'). O e-mail saiu; reenvie a mensagem à mão.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * Ator da conversa: o admin, porque a mensagem é da operação e não do próprio destinatário —
     * é o que a trilha de `/app/whatsapp` mostra como autor.
     */
    private function ator(User $destinatario): User
    {
        return User::where('is_admin', true)->orderBy('id')->first() ?? $destinatario;
    }

    private function chaveTrava(User $user): string
    {
        return 'orientacao-vigilancia-processual:'.$user->id;
    }

    private function corpoWhatsapp(User $user, string $tribunal, string $alvo): string
    {
        $primeiroNome = explode(' ', trim($user->name))[0];

        return implode("\n\n", [
            $primeiroNome.', bom dia. Aqui é da OficialData.',
            'Vimos que a conta de vocês tem um monitoramento do '.$tribunal.' ativo pelo catálogo '
                .'de Consultas, repetindo a cada 7 dias, para a '.$alvo.'. Ele avisa que o '
                .'resultado mudou, mas não diz o que mudou.',
            'Para acompanhar processos de uma parte, o caminho certo é a Vigilância, em Processos: '
                .'traz a movimentação com o teor do ato, prazos na agenda e a linha do tempo do '
                .'processo. E a vigilância de partes entra na franquia do plano de vocês, em vez '
                .'de ser cobrada por ciclo.',
            'Podemos transferir isso para vocês sem perder histórico. Quer que a gente faça?',
            'Aproveitando: se tiver qualquer dúvida ou qualquer problema no sistema, me chama '
                .'aqui. Queremos saber.',
        ]);
    }
}

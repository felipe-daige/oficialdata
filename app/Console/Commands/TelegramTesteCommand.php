<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Telegram\Mensagem;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Prova de ponta a ponta do canal de plantão do Telegram, e a única peça que GRITA quando algo
 * está errado.
 *
 * O {@see \App\Notifications\Channels\TelegramChannel} engole toda falha de propósito — não pode
 * derrubar o e-mail que vai junto. O efeito colateral é que um token errado ou um chat inexistente
 * viram uma linha de log que ninguém lê, e o plantão fica mudo sem ninguém saber. Aqui é o
 * contrário: cada etapa é conferida e o erro sai na cara.
 *
 * Também resolve o ovo-e-galinha do `chat_id`: sem ele configurado, mostra os chats que já falaram
 * com o bot (`getUpdates`) para o valor ser copiado pro `.env`.
 */
class TelegramTesteCommand extends Command
{
    protected $signature = 'telegram:teste {--chat= : Chat de destino, ignorando o do .env}';

    protected $description = 'Confere token, destino e entrega do canal de plantão do Telegram';

    public function handle(): int
    {
        $token = trim((string) config('telegram.bot.token'));

        if ($token === '') {
            $this->components->error('TELEGRAM_BOT_TOKEN vazio. Se acabou de editar o .env, rode `php artisan config:cache`.');

            return self::FAILURE;
        }

        $bot = Http::timeout(15)->get("https://api.telegram.org/bot{$token}/getMe");

        if ($bot->json('ok') !== true) {
            $this->components->error('Token recusado pela API: '.($bot->json('description') ?? $bot->status()));

            return self::FAILURE;
        }

        $this->components->info('Bot: @'.$bot->json('result.username'));

        $chat = trim((string) ($this->option('chat') ?: config('telegram.bot.chat_id')));

        if ($chat === '') {
            $this->components->warn('TELEGRAM_CHAT_ID vazio.');

            return $this->mostrarChatsConhecidos($token);
        }

        $texto = Mensagem::make('Canal de plantão ligado', '🔵 Teste')
            ->linha('Se esta mensagem chegou, os avisos de operação passam a cair aqui: saldo de provedor, fonte fora da venda e canário do RPA.')
            ->ficha([
                'Ambiente' => (string) app()->environment(),
                'Enviado em' => \App\Support\HoraBr::agora(),
            ])
            ->render();

        $envio = Http::timeout(15)->asJson()->post("https://api.telegram.org/bot{$token}/sendMessage", [
            'chat_id' => $chat,
            'text' => $texto,
            'parse_mode' => 'HTML',
            'link_preview_options' => ['is_disabled' => true],
        ]);

        if ($envio->json('ok') !== true) {
            $this->components->error('Envio recusado: '.($envio->json('description') ?? $envio->status()));

            return self::FAILURE;
        }

        $this->components->info("Mensagem entregue no chat {$chat}.");

        $this->conferirRoteamento();

        return self::SUCCESS;
    }

    /** Sem `chat_id`, o caminho é o operador falar com o bot uma vez e o valor aparecer aqui. */
    private function mostrarChatsConhecidos(string $token): int
    {
        $updates = Http::timeout(15)->get("https://api.telegram.org/bot{$token}/getUpdates")->json('result') ?? [];

        $chats = [];

        foreach ($updates as $u) {
            $c = $u['message']['chat'] ?? $u['channel_post']['chat'] ?? null;

            if ($c !== null) {
                $chats[(string) $c['id']] = trim(($c['first_name'] ?? '').' '.($c['last_name'] ?? '').' '.($c['title'] ?? '').' @'.($c['username'] ?? ''));
            }
        }

        if ($chats === []) {
            $this->line('Nenhum chat conhecido. Abra t.me/'.trim((string) Http::timeout(10)->get("https://api.telegram.org/bot{$token}/getMe")->json('result.username')).' e mande /start.');

            return self::FAILURE;
        }

        $this->line('Chats que já falaram com o bot — copie o id para TELEGRAM_CHAT_ID:');

        foreach ($chats as $id => $nome) {
            $this->line("  {$id}  {$nome}");
        }

        return self::FAILURE;
    }

    /**
     * A entrega acima prova a API. Isto prova o PRODUTO: se nenhum admin roteia, os avisos reais
     * continuam sem destino mesmo com o token e o chat certos.
     */
    private function conferirRoteamento(): void
    {
        $roteiam = User::query()->where('is_admin', true)->get()
            ->filter(fn (User $u) => $u->routeNotificationForTelegram() !== null);

        if ($roteiam->isEmpty()) {
            $this->components->warn('Nenhum admin roteia para o Telegram — as notificações reais não vão chegar. Confira TELEGRAM_OPERADOR_USER_ID.');

            return;
        }

        $this->components->info('Admins que recebem: '.$roteiam->pluck('email')->implode(', '));

        if ($roteiam->count() > 1) {
            $this->components->warn('Mais de um admin aponta para o MESMO chat: cada aviso chegaria repetido. Fixe TELEGRAM_OPERADOR_USER_ID.');
        }
    }
}

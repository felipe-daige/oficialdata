<?php

namespace App\Jobs;

use App\Services\Telegram\PonteClient;
use App\Services\Telegram\PonteIndisponivel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Mandar mensagem pela ponte MTProto sem perder a intenção e sem apressar a conta.
 *
 * É a metade "não perder" da arquitetura; a metade "não tomar ban" mora dentro do container. A
 * divisão é de propósito: a fila `database` sobrevive a restart e sabe esperar, mas ela tem 3
 * workers — ritmo aplicado aqui seria ritmo furado por 3 chamadores simultâneos. O gargalo serial
 * é a ponte, e este job só sabe respeitar a recusa dela.
 *
 * 🔴 **A distinção que evita mensagem repetida:** recusa NO PORTÃO (em pausa, teto batido, ponte
 * congelada ou desligada) significa que **nada saiu** — então dá para voltar depois com segurança,
 * e é daí que vem o "não perde dado". Falha DURANTE o envio (timeout, rede) é ambígua: o Telegram
 * pode ter entregue e só a resposta ter se perdido. Essa NÃO se retenta às cegas — retentar
 * duplica, e mensagem duplicada é o sinal de spam que faz uma conta ser limitada. Ela vai para o
 * dead-letter e a reconciliação se faz contra `PonteClient::historico()`, que é o livro-razão de
 * verdade.
 */
class EnviarPeloTelegramJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Alto porque quase toda tentativa é um `release()` barato, que nem toca a rede. */
    public int $tries = 25;

    /** Nenhum envio pode ficar preso na fila para sempre: depois disso, vira problema humano. */
    public int $timeout = 180;

    public function __construct(
        public string $texto,
        public ?string $para = null,
    ) {
        $this->onQueue('telegram');
    }

    public function handle(PonteClient $ponte): void
    {
        try {
            $ponte->enviar($this->texto, $this->para);
        } catch (PonteIndisponivel $e) {
            $this->reagir($e);
        } catch (\Throwable $e) {
            // 🔴 A metade ambígua da promessa do topo desta classe, que só o `catch` de cima
            // cumpria: timeout e queda de rede sobem como `ConnectionException`, não como
            // `PonteIndisponivel`. Deixá-la escapar entregava o job ao retry padrão da fila — até
            // `$tries` reenvios de uma mensagem que o Telegram pode já ter entregue. Dead-letter, e
            // a reconciliação se faz contra `PonteClient::historico()`.
            Log::error('telegram/ponte: falha durante o envio, sem retentativa', [
                'excecao' => $e::class,
                'erro' => $e->getMessage(),
            ]);

            $this->fail($e);
        }
    }

    private function reagir(PonteIndisponivel $e): void
    {
        // Comportamento, não ritmo: congelada, sessão morta, peer fora da lista. Nenhuma melhora
        // com o tempo, e insistir é o que agrava.
        if (! $e->retentavel()) {
            Log::warning('telegram/ponte: envio abortado', ['codigo' => $e->codigo, 'erro' => $e->getMessage()]);

            $this->fail($e);

            return;
        }

        // O prazo é do SERVIDOR do Telegram quando ele o informa — obedecer ao número dele vale
        // mais que qualquer backoff nosso. Sem número, sobe devagar.
        $espera = $e->esperarSegundos() ?: min(300, 15 * max(1, $this->attempts()));

        Log::info('telegram/ponte: envio adiado', [
            'codigo' => $e->codigo,
            'espera_s' => $espera,
            'tentativa' => $this->attempts(),
        ]);

        $this->release($espera);
    }
}

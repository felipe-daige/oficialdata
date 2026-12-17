<?php

namespace App\Jobs;

use App\Models\ContatoMarketing;
use App\Models\User;
use App\Services\Whatsapp\EnvioWhatsappException;
use App\Services\Whatsapp\IniciarConversaService;
use App\Support\HoraBr;
use App\Support\TelefoneBr;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Uma boas-vindas, para um lead. Desde 18/11/2026 é despachada sozinha no cadastro
 * ({@see \App\Http\Controllers\Auth\AuthController::agendarBoasVindasWhatsapp}); o disparo em
 * lote do painel de marketing saiu.
 *
 * 🔴 **Os freios contra ban moram AQUI, não em quem despacha.** São 3 workers: ritmo aplicado pelo
 * chamador é ritmo que 3 chamadores furam ao mesmo tempo — a mesma lição que o
 * {@see EnviarPeloTelegramJob} já registra sobre a ponte do Telegram. Quem despacha só agenda;
 * quem decide se este envio pode sair agora é este `handle()`.
 *
 * Três freios, cada um cobrindo um buraco do outro (o jitter de 20-60s morava no disparo em lote,
 * removido em 18/11/2026; uma boas-vindas por cadastro já chega espaçada):
 *
 * | freio | onde | o que impede |
 * |---|---|---|
 * | `WithoutOverlapping` | aqui, `middleware()` | 3 workers transformando o intervalo em rajada |
 * | janela 08h-20h (SP) | aqui | mensagem comercial de madrugada |
 * | teto diário | aqui | rajada num dia, que é o gatilho — não o total do mês |
 *
 * 🔴 **Recusa no portão adia; falha no envio, não.** Fora da janela ou acima do teto **nada saiu**,
 * então voltar depois é seguro. Já a recusa da origem (número sem WhatsApp) é desfecho, não
 * tropeço: retentar às cegas duplicaria mensagem, e mensagem duplicada é o sinal de spam que faz
 * uma conta ser limitada. Mesma distinção do `EnviarPeloTelegramJob`.
 */
class EnviarBoasVindasLeadJob implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * 🔴 Sem `$tries`: ele conta TODO `release()` — o da janela, o do teto e o do
     * `WithoutOverlapping` —, e um lote de 50 às 08:00 queimava as 3 voltas só esperando a vez
     * do lock. Quem limita é o prazo ({@see retryUntil()}) e o número de EXCEÇÕES de verdade.
     */
    public int $maxExceptions = 3;

    /**
     * Quando este envio foi ADIADO, e para quando. Fica público porque é o que distingue
     * "não saiu, volta depois" de "não sai mais" — e é o que o teste observa sem precisar de
     * uma fila de verdade rodando.
     */
    public ?CarbonImmutable $reagendadoPara = null;

    public function __construct(
        public int $leadId,
        public int $atorId,
        public string $texto,
    ) {}

    /**
     * Folga para atravessar uma noite e um fim de semana de teto batido. Passou disso, a
     * boas-vindas já não é boas-vindas.
     */
    public function retryUntil(): \DateTimeInterface
    {
        return now()->addDays(3);
    }

    /**
     * 🔴 Chave pela INSTÂNCIA do WhatsApp, que é o recurso serial de verdade — não pelo lead (dois
     * leads diferentes sairiam juntos e a rajada voltaria). `dontRelease()` não serve aqui: quem
     * chega junto precisa VOLTAR para a fila, não ser descartado.
     *
     * @return array<int, object>
     */
    public function middleware(): array
    {
        $instancia = (string) config('services.evolution.instance');

        return [(new WithoutOverlapping("whatsapp:envio:{$instancia}"))->releaseAfter(30)->expireAfter(180)];
    }

    public function handle(): void
    {
        $lead = User::find($this->leadId);
        $ator = User::find($this->atorId);

        if ($lead === null || $ator === null) {
            return;
        }

        // Descartes: já aconteceu o que este job ia fazer. Não reagenda — voltaria para sempre.
        if ($this->jaAbordado() || $this->jaConversando($lead)) {
            return;
        }

        $espera = $this->esperaNecessaria();

        if ($espera !== null) {
            $this->reagendadoPara = $espera;
            // 🔴 Nesta ordem: no Carbon 3 `diffInSeconds` é ASSINADO, e `$espera->diffInSeconds(now)`
            // dava negativo — `release(-7740)` devolvia o job na hora e ele morria em segundos
            // (lote das 05:51 de 2026-09-28, nenhuma mensagem saiu).
            $this->release(max(60, (int) ceil(CarbonImmutable::now()->diffInSeconds($espera))));

            return;
        }

        try {
            app(IniciarConversaService::class)->iniciar(
                telefone: TelefoneBr::canonico($lead->telefone),
                corpo: $this->texto,
                ator: $ator,
                leadExplicito: $lead->id,
                nomeCadastro: trim($lead->name.' '.$lead->sobrenome) ?: null,
            );
        } catch (EnvioWhatsappException $e) {
            // Desfecho, não tropeço: o lead segue em "Nunca contatados", que é a verdade e já é a
            // fila de trabalho de quem opera. Sem exceção para fora — ela cancelaria o batch
            // inteiro e os outros 46 leads pagariam pelo número errado de um.
            Log::warning('EnviarBoasVindasLeadJob: origem recusou', [
                'lead' => $this->leadId,
                'motivo' => $e->getMessage(),
            ]);
        }
    }

    /** Alguém já abordou esta pessoa por qualquer canal — é o que `contatos_marketing` guarda. */
    private function jaAbordado(): bool
    {
        return ContatoMarketing::where('user_id', $this->leadId)->exists();
    }

    /**
     * Já existe conversa com esta pessoa, pelo cadastro OU pelo número.
     *
     * 🔴 Só o `user_id` não basta: quem abre uma segunda conta com o mesmo telefone tem id novo e
     * recebia a boas-vindas outra vez (contas 708, 712 e 740, 2026-12-16). A regra é a mesma das
     * duas portas manuais, e por isso vem do serviço em vez de ser reescrita aqui.
     */
    private function jaConversando(User $lead): bool
    {
        return app(IniciarConversaService::class)
            ->conversaJaExiste(TelefoneBr::canonico($lead->telefone), $lead->id) !== null;
    }

    /**
     * `null` = pode enviar agora. Senão, o instante em que este envio deve ser tentado de novo.
     *
     * 🔴 A janela e o teto são calculados no fuso de **São Paulo** e só então comparados com o
     * `now()` em UTC: o dia do negócio vira à meia-noite de SP, não às 21h (regra do `CLAUDE.md`
     * sobre janela operacional, a mesma de `PagamentoOrigemResolver::pagarComTeto()`).
     */
    private function esperaNecessaria(): ?CarbonImmutable
    {
        $agora = CarbonImmutable::now(HoraBr::FUSO);
        $inicio = (int) config('marketing.disparo.janela_inicio', 8);
        $fim = (int) config('marketing.disparo.janela_fim', 20);

        if ($agora->hour < $inicio) {
            return $agora->setTime($inicio, 0);
        }

        if ($agora->hour >= $fim) {
            return $agora->addDay()->setTime($inicio, 0);
        }

        $hoje = ContatoMarketing::where('canal', 'whatsapp')
            ->whereBetween('contatado_em', [
                $agora->startOfDay()->utc(),
                $agora->endOfDay()->utc(),
            ])
            ->count();

        if ($hoje >= (int) config('marketing.disparo.teto_diario', 50)) {
            return $agora->addDay()->setTime($inicio, 0);
        }

        return null;
    }
}

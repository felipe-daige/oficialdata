<?php

namespace App\Console\Commands;

use App\Jobs\CompletarFichasProcessuaisJob;
use App\Models\Processo;
use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteFichaCompletavel;
use App\Services\Consultas\FonteRegistry;
use Illuminate\Console\Command;

/**
 * Remanda para a fila a ficha que ficou pelo caminho.
 *
 * 🔴 **O estrago que ele conserta, medido em 2026-09-17.** A fatia do
 * {@see CompletarFichasProcessuaisJob} é contada em FICHAS (200) e o worker mata por TEMPO (600 s).
 * No 2º grau do TJRJ cada ficha custa ~6 s (sai pelo proxy residencial), a fatia pediria 20 minutos
 * e o job morria no meio — com o resto dela indo para lugar nenhum. Saldo: **2.190 processos do Rio
 * com "0 movimentações"**, que na tela é indistinguível de processo sem andamento.
 *
 * O job passou a respeitar um orçamento de tempo, então o buraco não se repete; este comando existe
 * para o acervo que JÁ ficou para trás — e para qualquer fatia perdida por queda de worker, deploy
 * no meio do caminho ou origem fora do ar.
 *
 * **Não custa provedor onde a ficha abre sozinha** (TJMG, TRF6): o `hash` da linha responde sem
 * captcha. No TJRJ custa um Turnstile por SESSÃO (~R$ 0,01 a cada fatia), porque lá a ficha só abre
 * em sessão que passou pelo captcha.
 *
 * Idempotente: quem já tem `extras['ficha_lida_em']` é pulado no comando E de novo dentro do job.
 */
class CompletarFichasPendentesCommand extends Command
{
    protected $signature = 'processos:completar-fichas
                            {--fonte= : Só esta fonte (ex.: tjrj_eproc_segundo_grau)}
                            {--limite=2000 : Teto de processos por conta+fonte}';

    protected $description = 'Reenfileira a leitura das fichas de processos que ficaram só com a linha';

    public function handle(FonteRegistry $registry): int
    {
        $limite = max(1, (int) $this->option('limite'));

        $pendentes = Processo::comArquivados()
            ->whereRaw("(extras->>'ficha_url') is not null")
            ->whereRaw("(extras->>'ficha_lida_em') is null")
            ->when($this->option('fonte'), fn ($q, $fonte) => $q->where('fonte_chave', $fonte))
            ->orderBy('id')
            // `user_id` no agrupamento porque o job é POR CONTA: o id vindo do payload nunca pode
            // alcançar o acervo de outra pessoa (a trava está lá dentro, e aqui não se testa sorte).
            ->get(['id', 'user_id', 'fonte_chave'])
            ->groupBy(fn (Processo $p) => $p->fonte_chave.'|'.$p->user_id);

        $enfileirados = 0;
        $fontes = [];

        foreach ($pendentes as $chave => $grupo) {
            [$chaveFonte, $userId] = explode('|', (string) $chave);
            $fonte = $registry->get($chaveFonte);

            // O gate é o CONTRATO, não o nome: fonte que não guarda endereço de ficha não tem o
            // que completar, e o job devolveria na hora.
            if (! $fonte instanceof FonteFichaCompletavel || ! $fonte instanceof Fonte) {
                continue;
            }

            $ids = $grupo->pluck('id')->take($limite)->values()->all();

            CompletarFichasProcessuaisJob::dispatch($chaveFonte, (int) $userId, $ids);

            $enfileirados += count($ids);
            $fontes[$chaveFonte] = ($fontes[$chaveFonte] ?? 0) + count($ids);
        }

        $this->info("{$enfileirados} ficha(s) reenfileirada(s).");

        foreach ($fontes as $chaveFonte => $quantas) {
            $this->line("  {$chaveFonte}: {$quantas}");
        }

        return self::SUCCESS;
    }
}

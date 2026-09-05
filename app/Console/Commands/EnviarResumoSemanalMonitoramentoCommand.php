<?php

namespace App\Console\Commands;

use App\Models\Alerta;
use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use App\Notifications\ResumoSemanalMonitoramentoNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Resumo SEMANAL do monitoramento, por cliente — o repasse do escritório ao cliente final.
 *
 * Atende quem escolheu a cadência `semanal` (`users.alertas_monitoramento_cadencia`). Para esse
 * usuário o e-mail imediato não sai e o digest diário o pula de propósito: a fila inteira da
 * semana chega aqui, com a severidade real de cada item e o link do dossiê em PDF de cada parte.
 *
 * Roda segunda de manhã porque é quando a semana é planejada — o digest das 18h é o oposto
 * (fechamento do dia). Rodar duas vezes na mesma semana não reenvia: a guarda é
 * `ultimo_resumo_monitoramento_em`, não a data do cron.
 *
 * Specs: docs/verticais/advocacia/feats/digest-e-alertas.md (F5)
 */
class EnviarResumoSemanalMonitoramentoCommand extends Command
{
    protected $signature = 'monitoramento:resumo-semanal
        {--user= : envia só para este usuário}
        {--limite=5000 : teto de alertas carregados por execução}
        {--force : ignora a cadência e não move a âncora (manual/teste)}
        {--dry-run : mostra o que enviaria, sem mandar e-mail nem marcar nada}';

    protected $description = 'Envia o resumo semanal do monitoramento processual, agrupado por cliente';

    public function handle(): int
    {
        $fim = now();
        $force = (bool) $this->option('force');
        $dryRun = (bool) $this->option('dry-run');

        $pendentes = $this->pendentes()->groupBy('user_id');

        if ($pendentes->isEmpty()) {
            $this->info('Nenhuma novidade pendente de resumo semanal.');

            return self::SUCCESS;
        }

        $enviados = 0;
        $pulados = 0;

        foreach ($pendentes as $userId => $alertas) {
            $user = User::find((int) $userId);

            // Sem usuário os alertas ficam pendentes de propósito: some a conta, some o resumo,
            // mas não se apaga a fila de quem pode voltar.
            if (! $user) {
                continue;
            }

            // Toggle desligado: marca sem enviar, senão a fila dele volta em toda execução e a
            // consulta cresce sem limite.
            if (! $user->alertas_monitoramento) {
                if (! $dryRun) {
                    $this->marcar($alertas);
                }

                continue;
            }

            // Cadência guardada pela âncora e não pela data do cron: rodar o comando duas vezes na
            // mesma semana não reenvia, e mudar o schedule não muda a frequência prometida.
            // Folga de 6 dias pelo jitter do agendador, igual ao resumo da conta.
            if (! $force
                && $user->ultimo_resumo_monitoramento_em !== null
                && $user->ultimo_resumo_monitoramento_em->greaterThan($fim->copy()->subDays(6))) {
                $pulados++;

                continue;
            }

            $grupos = $this->agrupar($alertas);

            if ($dryRun) {
                $this->line("user {$userId}: {$alertas->count()} novidade(s) em ".count($grupos).' cliente(s)');
                $enviados++;

                continue;
            }

            // Marca ANTES de enviar, igual aos outros canais: se o mailer falhar, o pior caso é um
            // resumo a menos, nunca o mesmo resumo duas semanas seguidas.
            $this->marcar($alertas);

            // A janela declarada no e-mail parte da âncora anterior — sem buraco entre semanas.
            $inicio = $user->ultimo_resumo_monitoramento_em ?? $fim->copy()->subDays(7);

            try {
                $user->notify(new ResumoSemanalMonitoramentoNotification(
                    $grupos,
                    $alertas->count(),
                    $inicio,
                    $fim,
                ));

                // Âncora só no envio agendado: `--force` é reenvio manual e não pode suprimir o
                // envio real do ciclo.
                if (! $force) {
                    $user->forceFill(['ultimo_resumo_monitoramento_em' => $fim])->saveQuietly();
                }

                $enviados++;
            } catch (\Throwable $e) {
                Log::warning('Falha ao enfileirar resumo semanal de monitoramento', [
                    'user_id' => $userId,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        $this->info("Resumo semanal do monitoramento: {$enviados} usuário(s), {$pulados} pulado(s).");

        return self::SUCCESS;
    }

    /**
     * A fila da semana: alerta de monitoramento ativo, ainda não notificado, de quem escolheu a
     * cadência semanal.
     *
     * Todas as severidades — para este usuário nada saiu antes, e filtrar por `baixa` (como faz o
     * digest na cadência padrão) esconderia justamente o prazo.
     *
     * @return Collection<int, Alerta>
     */
    private function pendentes(): Collection
    {
        return Alerta::query()
            ->where('categoria', 'monitoramento')
            ->where('status', 'ativo')
            ->whereNull('notificado_em')
            ->whereIn('user_id', User::query()->select('id')
                ->where('alertas_monitoramento_cadencia', 'semanal'))
            ->when($this->option('user'), fn ($q, $id) => $q->where('user_id', (int) $id))
            ->orderBy('user_id')
            ->orderByDesc('created_at')
            ->limit((int) $this->option('limite'))
            ->get();
    }

    /**
     * Alertas do usuário em blocos por parte, do mais movimentado ao menos.
     *
     * O `alvo` é a chave CANÔNICA do acervo (`cliente:5` / `participante:12`) — a mesma que o
     * relatório em lote aceita. Parte sem cadastro cai no balde nomeado e fica sem dossiê: um
     * link que devolve 404 é pior que link nenhum.
     *
     * @param  Collection<int, Alerta>  $alertas
     * @return list<array{nome:string,alvo:?string,itens:list<array{titulo:string,severidade:string}>}>
     */
    private function agrupar(Collection $alertas): array
    {
        $clientes = $this->nomes(Cliente::class, $alertas->pluck('cliente_id'));
        $participantes = $this->nomes(Participante::class, $alertas->pluck('participante_id'));

        $grupos = [];

        foreach ($alertas as $alerta) {
            [$nome, $alvo] = match (true) {
                (bool) ($alerta->cliente_id && isset($clientes[$alerta->cliente_id])) => [
                    $clientes[$alerta->cliente_id], 'cliente:'.$alerta->cliente_id,
                ],
                (bool) ($alerta->participante_id && isset($participantes[$alerta->participante_id])) => [
                    $participantes[$alerta->participante_id], 'participante:'.$alerta->participante_id,
                ],
                default => ['Sem cliente vinculado', null],
            };

            $grupos[$nome] ??= ['nome' => $nome, 'alvo' => $alvo, 'itens' => []];
            $processoId = (int) ($alerta->detalhes['processo_id'] ?? 0);

            $grupos[$nome]['itens'][] = [
                'titulo' => $alerta->titulo,
                'severidade' => in_array($alerta->severidade, ['alta', 'media', 'baixa'], true)
                    ? $alerta->severidade
                    : 'baixa',
                // Mesmo endereçamento do digest diário: o item abre o processo de que ele fala.
                // Alerta anterior ao `processo_id` no `detalhes` fica sem link, nunca com link
                // quebrado.
                'url' => $processoId > 0 ? url('/app/processos/'.$processoId) : null,
            ];
        }

        // Mais movimentado primeiro: é por onde a semana do escritório começa.
        uasort($grupos, fn ($a, $b) => count($b['itens']) <=> count($a['itens']));

        return array_values($grupos);
    }

    /** @param  Collection<int, Alerta>  $alertas */
    private function marcar(Collection $alertas): void
    {
        Alerta::whereIn('id', $alertas->pluck('id'))->update(['notificado_em' => now()]);
    }

    /**
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $modelo
     * @return array<int, string>
     */
    private function nomes(string $modelo, Collection $ids): array
    {
        $ids = $ids->filter()->unique()->all();

        if ($ids === []) {
            return [];
        }

        return $modelo::whereIn('id', $ids)
            ->get()
            ->mapWithKeys(fn ($p) => [
                $p->id => trim((string) ($p->nome ?? '')) ?: (trim((string) ($p->razao_social ?? '')) ?: (string) $p->documento),
            ])
            ->all();
    }
}

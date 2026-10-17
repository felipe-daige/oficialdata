<?php

namespace App\Console\Commands;

use App\Models\Alerta;
use App\Models\Cliente;
use App\Models\Participante;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Notifications\MonitoramentoDigestNotification;
use App\Services\Monitoramento\AgendaPrazos;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Digest diário do monitoramento: entrega o que ficou mudo.
 *
 * O `NotificadorMovimentacoes` marca movimentação RELEVANTE como severidade `baixa` com a nota
 * "consumida pelo digest" — e o digest não existia. Na prática, tudo que não era prazo/decisão
 * ficava só na Central, sem nunca chegar a ninguém. O mesmo vale para alteração cadastral não
 * urgente (`NotificadorAlteracoes`).
 *
 * Roda depois da varredura das 6h. Usuário sem novidade **não** recebe nada: e-mail diário vazio
 * é o jeito mais rápido de ensinar alguém a filtrar a sua mensagem.
 *
 * Spec: docs/verticais/advocacia/feats/digest-e-alertas.md
 */
class EnviarDigestMonitoramentoCommand extends Command
{
    protected $signature = 'monitoramento:digest
        {--user= : envia só para este usuário}
        {--limite=2000 : teto de alertas carregados por execução}
        {--dry-run : mostra o que enviaria, sem mandar e-mail nem marcar nada}';

    protected $description = 'Envia o resumo diário das novidades de monitoramento de severidade baixa';

    public function __construct(private AgendaPrazos $agenda)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        if (! $this->option('dry-run')) {
            app(\App\Support\Monitoramento\AvisosRenovacao::class)->resolverPrevistasObsoletas(
                $this->option('user') ? (int) $this->option('user') : null,
            );
        }
        $pendentes = $this->pendentes();

        // Prazos que começam a correr AMANHÃ. Entram no MESMO e-mail e são motivo suficiente para
        // enviá-lo: um dia sem novidade nenhuma e com prazo começando amanhã é justamente o dia em
        // que o silêncio custa caro. Ver docs/verticais/advocacia/feats/agenda-de-prazos.md (F5).
        $vesperas = $this->agenda
            ->vesperas($this->option('user') ? (int) $this->option('user') : null)
            ->groupBy('user_id');

        if ($pendentes->isEmpty() && $vesperas->isEmpty()) {
            $this->info('Nenhuma novidade pendente de digest.');

            return self::SUCCESS;
        }

        $porUsuario = $pendentes->groupBy('user_id');
        $enviados = 0;
        $avisadas = 0;

        foreach ($porUsuario->keys()->merge($vesperas->keys())->unique() as $userId) {
            $userId = (int) $userId;
            $alertas = $porUsuario->get($userId, collect());
            $vespera = $vesperas->get($userId, collect());
            $user = User::find($userId);

            // Toggle do usuário e conta viva: mesmo gate do e-mail imediato. Sem o usuário, os
            // alertas ficam pendentes de propósito — some a conta, some o digest, mas não se
            // apaga a fila de quem pode voltar.
            if (! $user || ! $user->alertas_monitoramento) {
                // Marca mesmo sem enviar: quem desligou o aviso não deve acumular fila eterna —
                // sem isto, os alertas dele voltariam em TODA execução diária e a consulta cresceria
                // sem limite até estourar a memória do comando.
                if (! $this->option('dry-run')) {
                    $this->marcar($alertas, $vespera);
                }

                continue;
            }

            if ($this->option('dry-run')) {
                $this->line("user {$userId}: {$alertas->count()} alertas, {$vespera->count()} véspera(s)");
                $enviados++;

                continue;
            }

            try {
                // Marca e jobs da fila database na mesma transação: falhou ao enfileirar,
                // a fila de avisos continua pendente e pode ser retomada.
                DB::transaction(function () use ($user, $alertas, $vespera) {
                    $this->marcar($alertas, $vespera);
                    $user->notify(new MonitoramentoDigestNotification(
                        $alertas->all(),
                        $this->nomes(Cliente::class, $alertas->pluck('cliente_id')->merge($vespera->pluck('cliente_id'))),
                        $this->nomes(Participante::class, $alertas->pluck('participante_id')->merge($vespera->pluck('participante_id'))),
                        $vespera->values()->all(),
                        $user->cadenciaMonitoramento(),
                    ));
                });
                $avisadas += $vespera->count();
                $enviados++;
            } catch (\Throwable $e) {
                Log::warning('Falha ao enfileirar digest de monitoramento', [
                    'user_id' => $userId,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        $this->info("Digest de monitoramento: {$enviados} usuário(s), {$pendentes->count()} alerta(s), "
            ."{$avisadas} véspera(s) de prazo.");

        return self::SUCCESS;
    }

    /**
     * Fecha as duas filas do usuário — alertas e vésperas.
     *
     * @param  \Illuminate\Support\Collection<int, Alerta>  $alertas
     * @param  \Illuminate\Support\Collection<int, array<string,mixed>>  $vesperas
     */
    private function marcar(\Illuminate\Support\Collection $alertas, \Illuminate\Support\Collection $vesperas): void
    {
        if ($alertas->isNotEmpty()) {
            Alerta::whereIn('id', $alertas->pluck('id'))->update(['notificado_em' => now()]);
        }

        if ($vesperas->isNotEmpty()) {
            ProcessoMovimentacao::whereIn('id', $vesperas->pluck('id'))
                ->update(['vespera_avisada_em' => now()]);
        }
    }

    /**
     * A fila do digest diário: alerta de monitoramento ATIVO ainda não notificado.
     *
     * `notificado_em IS NULL` é a dedup entre canais — o que saiu como e-mail imediato já está
     * marcado e não pode voltar aqui. Repetição é o que ensina o usuário a ignorar.
     *
     * A severidade que entra depende da CADÊNCIA do usuário (feature 9, F4):
     *  - `imediato` (default) — só `baixa`; alta e média já saíram na hora.
     *  - `diario` — tudo, porque nada saiu na hora.
     *  - `semanal` — nada: o resumo de segunda é o canal dele, inclusive para a severidade baixa.
     *
     * O filtro é feito em SQL, com subquery por cadência, e não em PHP: o comando roda sobre a
     * instalação inteira e carregar alerta que será descartado é trabalho e memória à toa.
     *
     * @return \Illuminate\Support\Collection<int, Alerta>
     */
    private function pendentes(): \Illuminate\Support\Collection
    {
        $comCadencia = fn (string $cadencia) => User::query()
            ->select('id')
            ->where('alertas_monitoramento_cadencia', $cadencia);

        return Alerta::query()
            ->where('categoria', 'monitoramento')
            ->where('status', 'ativo')
            ->whereNull('notificado_em')
            ->where(fn ($q) => $q
                // Renovação de certidão sai SEMPRE no resumo do dia, em qualquer cadência e
                // severidade: o cliente pediu para ser avisado no dia em que ela roda.
                ->whereIn('tipo', \App\Support\Monitoramento\RenovacaoCertidao::TIPOS_ALERTA)
                ->orWhere(fn ($q) => $q
                    ->where(fn ($q) => $q
                        ->where('severidade', 'baixa')
                        ->orWhereIn('user_id', $comCadencia('diario')))
                    ->whereNotIn('user_id', $comCadencia('semanal'))))
            ->when($this->option('user'), fn ($q, $id) => $q->where('user_id', (int) $id))
            ->orderBy('user_id')
            ->orderByDesc('created_at')
            // Teto por execução: o comando roda diariamente sobre a instalação inteira, e sem
            // limite uma fila represada viraria OOM no scheduler. O resto sai no dia seguinte.
            ->limit((int) $this->option('limite'))
            ->get();
    }

    /**
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $modelo
     * @return array<int, string>
     */
    private function nomes(string $modelo, \Illuminate\Support\Collection $ids): array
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

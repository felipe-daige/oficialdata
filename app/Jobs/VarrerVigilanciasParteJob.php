<?php

namespace App\Jobs;

use App\Models\VigilanciaParte;
use App\Services\Monitoramento\CobrancaMonitoramento;
use App\Services\Monitoramento\VigilanciaPartes;
use App\Support\Monitoramento\TribunalCnj;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

/** Cobra o primeiro ciclo e faz a linha de base sem esperar o scheduler horário. */
class VarrerVigilanciasParteJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public array $pendentesTjsp = [];

    public array $pendentesTjmt = [];

    /**
     * @param  list<int>  $vigilanciaIds
     * @param  int|null  $userId  Dono da espera. Junto com o `tabId` forma a chave do cache de
     *                            progresso — o MESMO contrato das outras esperas do produto.
     * @param  string|null  $tabId  Aba que está olhando. `null` no scheduler horário, que roda sem
     *                              tela nenhuma esperando: publicar progresso ali encheria o cache
     *                              de chaves que ninguém lê, todas colidindo no mesmo sufixo vazio.
     */
    public function __construct(
        public array $vigilanciaIds,
        public ?int $userId = null,
        public ?string $tabId = null,
    ) {}

    public function handle(CobrancaMonitoramento $cobranca, VigilanciaPartes $vigilancias): void
    {
        $ativas = VigilanciaParte::query()
            ->whereIn('id', $this->vigilanciaIds)
            ->where('status', VigilanciaParte::STATUS_ATIVA)
            // Retry do job não repete a chamada das assinaturas que já formaram a linha de base.
            ->where(function ($q) {
                $q->whereNull('ultima_varredura_em');
                if (config('monitoramento_processos.vigilancia_parte.tjsp.habilitado', false)
                    && \Illuminate\Support\Facades\Schema::hasTable('vigilancia_execucoes')) {
                    $q->orWhere(fn ($sp) => $sp->where('tribunal', '8.26')->whereExists(fn ($e) => $e
                        ->selectRaw('1')->from('vigilancia_execucoes')
                        ->whereColumn('vigilancia_id', 'vigilancias_parte.id')->whereNull('finalizada_em')
                        ->whereRaw("not jsonb_exists(acervos, 'somente_indice')")));
                }
            })
            ->with(['participante', 'cliente'])
            ->get();

        $aptas = $ativas->filter(function (VigilanciaParte $vigilancia) use ($cobranca): bool {
            $resultado = $cobranca->cobrarVigilancia($vigilancia, reservarVarredura: true);

            return in_array($resultado, [
                CobrancaMonitoramento::COBRADO,
                CobrancaMonitoramento::VIGENTE,
            ], true);
        })->map(fn (VigilanciaParte $vigilancia) => $vigilancia->fresh(['participante', 'cliente']));

        $total = $aptas->count();
        $iniciadoEm = now()->timestamp;
        $novos = 0;
        $pendentes = 0;
        $interrompidas = 0;

        // Primeiro tique ANTES de qualquer chamada externa, como no contrato de etapas do resto do
        // produto: a tela abre já sabendo o tamanho do que contratou, em vez de esperar a primeira
        // origem responder para descobrir.
        $this->progresso('processando', 0, $total, $iniciadoEm, $total > 0
            ? "Preparando {$total} parte(s)…"
            : 'Nada a varrer agora.', 0);

        if ($aptas->isNotEmpty()) {
            $vigilancias->executar($aptas, function (int $feitos, VigilanciaParte $vigilancia, array $desta) use ($total, $iniciadoEm, &$novos, &$pendentes, &$interrompidas): void {
                $novos += (int) ($desta['novos'] ?? 0);
                $pendentes += (int) ($desta['pendentes'] ?? 0);
                $interrompidas += (int) ($desta['canceladas'] ?? 0);
                if (($desta['pendentes'] ?? 0) > 0) {
                    if ($vigilancia->tribunal === '8.11') {
                        $this->pendentesTjmt[$vigilancia->id] = $vigilancia->id;
                        if ($this->userId && $this->tabId) {
                            Cache::put('vigilancia:espera:tjmt:'.$vigilancia->id, [
                                'user' => $this->userId, 'tab' => $this->tabId,
                                'execucao' => $vigilancia->fresh()->tjmt_coleta['id'] ?? null,
                            ], 7200);
                        }
                    } else {
                        $this->pendentesTjsp[$vigilancia->id] = $vigilancia->id;
                    }
                }
                if (($desta['adiadas'] ?? 0) > 0) {
                    RetomarVigilanciaTjspJob::dispatch($vigilancia->id, $vigilancia->documento(),
                        ($vigilancia->inicio_vigilancia_em ?? $vigilancia->created_at)->toIso8601String(), $this->userId, $this->tabId)
                        ->delay(now()->addSeconds(\App\Services\Monitoramento\VigilanciaTjsp::ADIAMENTO_SEGUNDOS))->afterCommit();
                }

                $this->progresso(
                    'processando',
                    max(0, $feitos - $pendentes),
                    $total,
                    $iniciadoEm,
                    TribunalCnj::sigla($vigilancia->tribunal)." {$vigilancia->grau}º grau ({$feitos} de {$total})",
                    $novos,
                );
            });
        }

        $interrompida = $interrompidas > 0 || ($this->vigilanciaIds !== [] && $aptas->isEmpty());
        $this->progresso($interrompida ? 'erro' : ($pendentes > 0 ? 'processando' : 'concluido'), max(0, $total - $pendentes), $total, $iniciadoEm,
            $interrompida ? 'Verificação interrompida: vigilância deixou de estar elegível; cobertura não concluída.'
                : ($pendentes > 0 ? 'Verificação pendente; retomada programada, sem conclusão de cobertura.' : 'Varredura concluída.'), $novos);
    }

    /**
     * Publica a espera no cache do produto (`progresso:{user}:{tab}`, pendente 7200 s; final 600 s) — a mesma chave
     * que `ProcessarConsultaJob` e o clearance usam. Chave nova para o mesmo objeto divergiria.
     *
     * Silencioso sem `tabId`: ver o construtor.
     */
    private function progresso(string $status, int $feitos, int $total, int $iniciadoEm, string $mensagem, int $novos): void
    {
        if ($this->userId === null || ($this->tabId ?? '') === '') {
            return;
        }

        Cache::put("progresso:{$this->userId}:{$this->tabId}", [
            'tab_id' => $this->tabId,
            'status' => $status,
            'progresso' => $total > 0 ? (int) round($feitos / $total * 100) : 100,
            'mensagem' => $mensagem,
            'vigilancias_feitas' => $feitos,
            'total_vigilancias' => $total,
            // Processos novos achados até agora: é o sinal de que a espera está PRODUZINDO, e não
            // só passando o tempo. Sem ele, 20 partes em fila são 20 tiques e nada mais.
            'achados' => $novos,
            // Relógio do SERVIDOR: é dele que sai o "restam". O do navegador erra por fuso e por
            // máquina atrasada.
            'iniciado_em' => $iniciadoEm,
            'pendentes_tjsp' => array_values($this->pendentesTjsp),
            'pendentes_tjmt' => array_values($this->pendentesTjmt),
        ], $status === 'processando' ? 7200 : 600);
    }
}

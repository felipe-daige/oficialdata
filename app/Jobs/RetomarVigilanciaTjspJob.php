<?php

namespace App\Jobs;

use App\Models\VigilanciaExecucao;
use App\Models\VigilanciaParte;
use App\Services\Monitoramento\DescobertasTjsp;
use App\Services\Monitoramento\VigilanciaTjsp;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

/** Continuação de execução existente: não contrata, cobra ou inicia outro ciclo. */
class RetomarVigilanciaTjspJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 600;

    public int $maxExceptions = 2;

    public int $backoff = 300;

    public int $uniqueFor = 86400;

    public int $limiteEm;

    // Defaults na propriedade também valem para payloads enfileirados antes destes campos.
    public ?int $userId = null;

    public ?string $tabId = null;

    public function __construct(public int $vigilanciaId, public string $documento, public string $inicio,
        ?int $userId = null, ?string $tabId = null)
    {
        $this->userId = $userId;
        $this->tabId = $tabId;
        $this->limiteEm = now()->addDay()->timestamp;
        $this->onConnection('database');
        $this->onQueue(config('monitoramento_processos.vigilancia_parte.tjsp.fila_recuperacao', 'monitoramento'));
    }

    public function uniqueId(): string
    {
        return $this->vigilanciaId.':'.$this->documento.':'.$this->inicio;
    }

    public function retryUntil(): int
    {
        return $this->limiteEm;
    }

    public function handle(VigilanciaTjsp $motor, DescobertasTjsp $descobertas): void
    {
        if (! config('monitoramento_processos.vigilancia_parte.tjsp.habilitado', false)) {
            return;
        }
        $v = VigilanciaParte::find($this->vigilanciaId);
        if (! $descobertas->ativa($v) || $v->documento() !== $this->documento
            || ($v->inicio_vigilancia_em ?? $v->created_at)->toIso8601String() !== $this->inicio) {
            $this->progresso(cancelada: true);

            return;
        }
        $execucoes = VigilanciaExecucao::where('vigilancia_id', $v->id)
            ->where('iniciada_em', '>=', $v->inicio_vigilancia_em ?? $v->created_at)
            ->whereRaw("not jsonb_exists(acervos, 'somente_indice')");
        if ((clone $execucoes)->exists() && ! (clone $execucoes)->whereNull('finalizada_em')->exists()) {
            $this->progresso();

            return;
        }
        $r = $motor->executar($v);
        $vigente = $v->fresh();
        if (! $descobertas->ativa($vigente) || $vigente->documento() !== $this->documento
            || ($vigente->inicio_vigilancia_em ?? $vigente->created_at)->toIso8601String() !== $this->inicio) {
            $this->progresso(cancelada: true);

            return;
        }
        if (($r['adiadas'] ?? 0) > 0) {
            // retryUntil limita a espera por contenção; não aumenta tentativas de jobs alheios.
            $this->release(VigilanciaTjsp::ADIAMENTO_SEGUNDOS);
        }
        $this->progresso(pendente: ($r['pendentes'] ?? 0) > 0);
    }

    private function progresso(bool $pendente = false, bool $cancelada = false): void
    {
        if ($this->userId === null || ! $this->tabId) {
            return;
        }
        $chave = 'progresso:'.$this->userId.':'.$this->tabId;
        $trava = Cache::lock('tjsp:'.$chave, 10);
        if (! $trava->get()) {
            return;
        }
        try {
            $p = Cache::get($chave);
            if (! is_array($p) || ! in_array($this->vigilanciaId, $p['pendentes_tjsp'] ?? [], true)) {
                return;
            }
            if ($cancelada) {
                $p['status'] = 'erro';
                $p['mensagem'] = 'Retomada interrompida: vigilância deixou de estar elegível; cobertura não concluída.';
            } elseif (! $pendente) {
                $p['pendentes_tjsp'] = array_values(array_diff($p['pendentes_tjsp'], [$this->vigilanciaId]));
                $p['vigilancias_feitas'] = min($p['total_vigilancias'], $p['vigilancias_feitas'] + 1);
                $p['progresso'] = (int) round(100 * $p['vigilancias_feitas'] / max(1, $p['total_vigilancias']));
                $p['status'] = $p['progresso'] === 100 ? 'concluido' : 'processando';
                $p['mensagem'] = $p['progresso'] === 100
                    ? 'Relações verificadas; consulte o alcance parcial por acervo.' : 'Outras verificações continuam pendentes.';
            }
            Cache::put($chave, $p, 7200);
        } finally {
            $trava->release();
        }
    }
}

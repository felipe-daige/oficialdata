<?php

namespace App\Services\Api;

use App\Models\ConsultaLote;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * A vez de cada conta na fila da API (`api.em_voo`), sem recusar ninguém.
 *
 * 🔴 Até 07/12/2026 a 6ª consulta em andamento da mesma conta recebia `429` (o Marvin, conta 79,
 * levou três numa rajada de pesquisas prévias). Decisão do Felipe: aceitar e enfileirar. A consulta
 * é aceita e cobrada como qualquer outra; o lote nasce NA ESPERA (`resultado_resumo.api_espera`) e o
 * job dele só roda quando a conta tem menos de `por_conta` lotes NA VEZ (e a API inteira menos de
 * `global`). Quem espera volta ao fim da fila, então os outros clientes passam na frente, que era o
 * que o `429` protegia: um integrador com 300 alvos não toma os workers da API de todo mundo.
 */
class VagaApiConta
{
    /** Segundos entre uma olhada e outra de quem espera a vez. */
    public const RELEASE_SEGUNDOS = 15;

    /**
     * Posição na espera para uma consulta NOVA desta conta, ou `null` se ela entra na vez agora.
     */
    public function posicaoParaNovo(User $dono): ?int
    {
        $porConta = $this->porConta();
        $global = $this->global();

        $cheiaConta = $porConta > 0 && $this->naVez()->where('user_id', $dono->id)->count() >= $porConta;
        $cheiaGlobal = $global > 0 && $this->naVez()->count() >= $global;
        $esperando = $this->naEspera()->where('user_id', $dono->id)->count();

        // Já há fila: o novo entra atrás dela, mesmo que uma vaga acabe de abrir (quem chegou antes vai antes).
        if (! $cheiaConta && ! $cheiaGlobal && $esperando === 0) {
            return null;
        }

        return $esperando + 1;
    }

    /** Marca o lote recém-criado como na espera. Antes do dispatch: o job lê a marca. */
    public function marcarEspera(ConsultaLote $lote, int $posicao): void
    {
        $resumo = (array) $lote->resultado_resumo;
        $resumo['api_espera'] = ['posicao' => $posicao, 'desde' => now()->toIso8601String(), 'liberada_em' => null];
        $lote->forceFill(['resultado_resumo' => $resumo])->save();
    }

    /**
     * O job deste lote pode rodar agora? Lote que não está na espera, sempre. Na espera: só com vaga
     * na conta e na API, e quem toma a vaga a marca sob trava (dois workers não tomam a mesma).
     */
    public function tomar(int $loteId): bool
    {
        $lote = ConsultaLote::find($loteId);
        if ($lote === null || ! $this->esperando($lote)) {
            return true;
        }

        return (bool) Cache::lock('api:vaga:'.$lote->user_id, 10)->block(5, function () use ($lote) {
            $lote->refresh();
            if (! $this->esperando($lote)) {
                return true;
            }

            $porConta = $this->porConta();
            $global = $this->global();
            if (($porConta > 0 && $this->naVez()->where('user_id', $lote->user_id)->count() >= $porConta)
                || ($global > 0 && $this->naVez()->count() >= $global)
                || $this->temEsperaMaisAntiga($lote)) {
                return false;
            }

            $resumo = (array) $lote->resultado_resumo;
            $resumo['api_espera']['liberada_em'] = now()->toIso8601String();
            $lote->forceFill(['resultado_resumo' => $resumo])->save();

            return true;
        });
    }

    /** Lote ainda esperando a vez. */
    public function esperando(ConsultaLote $lote): bool
    {
        $espera = $lote->resultado_resumo['api_espera'] ?? null;

        return is_array($espera) && ($espera['liberada_em'] ?? null) === null;
    }

    /** Lotes da API abertos que já têm a vez (não esperam). */
    private function naVez(): Builder
    {
        return $this->abertos()->whereRaw("(resultado_resumo->'api_espera') is null or (resultado_resumo->'api_espera'->>'liberada_em') is not null");
    }

    /** Lotes da API abertos que ainda esperam a vez. */
    private function naEspera(): Builder
    {
        return $this->abertos()->whereRaw("(resultado_resumo->'api_espera') is not null and (resultado_resumo->'api_espera'->>'liberada_em') is null");
    }

    /** Ordem de chegada dentro da conta: o mais antigo que espera vai primeiro. */
    private function temEsperaMaisAntiga(ConsultaLote $lote): bool
    {
        return $this->naEspera()->where('user_id', $lote->user_id)->where('id', '<', $lote->id)->exists();
    }

    private function abertos(): Builder
    {
        return ConsultaLote::query()
            ->where('origem', ConsultaLote::ORIGEM_API)
            ->whereIn('status', [ConsultaLote::STATUS_PENDENTE, ConsultaLote::STATUS_PROCESSANDO])
            // Travado não prende a conta para sempre; o `expirar-travados` fecha e devolve.
            ->where('created_at', '>=', now()->subMinutes((int) config('api.em_voo.janela_minutos', 120)));
    }

    private function porConta(): int
    {
        return (int) config('api.em_voo.por_conta', 5);
    }

    private function global(): int
    {
        return (int) config('api.em_voo.global', 15);
    }
}

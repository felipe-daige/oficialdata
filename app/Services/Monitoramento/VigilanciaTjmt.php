<?php

namespace App\Services\Monitoramento;

use App\Jobs\RetomarVigilanciaTjmtJob;
use App\Models\Processo;
use App\Models\VigilanciaParte;
use App\Services\AlertaCentralService;
use App\Services\Consultas\Fontes\Advocacia\TjmtProcessosFonte;
use App\Services\Consultas\Persistencia\PersistenciaProcessos;
use App\Services\Consultas\ProviderResolver;
use App\Services\Consultas\Tjmt\ColetaPaginada;
use App\Support\Documento;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Enumeração por documento; continuação da mesma coleta não abre nova cobrança. */
class VigilanciaTjmt
{
    public function __construct(private ProviderResolver $providers, private PersistenciaProcessos $persistencia,
        private AlertaCentralService $alertas, private TjmtProcessosFonte $fonte) {}

    public static function pendente(VigilanciaParte $v): bool
    {
        return $v->tribunal === '8.11' && isset($v->tjmt_coleta['id'])
            && ! ($v->tjmt_coleta['concluida'] ?? false)
            && ColetaPaginada::corresponde($v->tjmt_coleta, $v->documento() ?? '');
    }

    public function executar(VigilanciaParte $v): array
    {
        $r = ['chamadas' => 0, 'processos' => 0, 'novos' => 0, 'alertas' => 0];
        $trava = Cache::lock('vigilancia-tjmt:'.$v->id, 300);
        if (! $trava->get()) {
            return $r + ['pendentes' => 1];
        }
        try {
            $v = $v->fresh(['cliente', 'participante']);
            if (! $this->ativa($v) || ! $this->fonte->pronta()) {
                return $r + ['canceladas' => 1];
            }
            $documento = $v->documento();
            if (! self::pendente($v)) {
                if ($v->inclusa_plano && ! app(FranquiaPartes::class)->reservarVerificacao($v)) {
                    $v->update(['proxima_varredura_em' => now()->addDays(7)]);

                    return $r;
                }
                $v->update(['tjmt_coleta' => ColetaPaginada::iniciar($documento)]);
            }
            $id = $v->tjmt_coleta['id'];
            $provider = $this->providers->resolver($this->fonte->provider());
            for ($i = 0; $i < ColetaPaginada::PAGINAS_POR_LOTE; $i++) {
                $estado = $v->tjmt_coleta;
                $r['chamadas']++;
                $resp = $provider->consultar($this->fonte->slug(), ['documento' => $documento,
                    'pagina' => $estado['proxima_pagina'], 'somente_relacao' => true]);
                if (! in_array($resp->status, ['sucesso', 'nao_encontrado'], true)) {
                    throw new \RuntimeException('O TJMT não confirmou a consulta por documento.');
                }
                $dados = $resp->raw['data'][0] ?? [];
                $seguinte = ColetaPaginada::avancar($estado, $dados, $this->fonte->paginaMaximaConsultavel());
                $desta = DB::transaction(function () use ($v, $id, $documento, $resp, $dados, $seguinte) {
                    $atual = VigilanciaParte::lockForUpdate()->find($v->id);
                    if (! $this->ativa($atual) || $atual->documento() !== $documento || ($atual->tjmt_coleta['id'] ?? null) !== $id) {
                        return null;
                    }
                    $itens = array_values(array_filter($dados['processos'], fn ($item) => ($item['identidade_confirmada'] ?? false) === true));
                    $seguinte['nao_confirmados'] += count($dados['processos']) - count($itens);
                    $numeros = array_map(fn ($item) => Processo::normalizarNumero($item['processo']), $itens);
                    $conhecidos = Processo::withoutGlobalScopes()->where('user_id', $v->user_id)->whereIn('numero_cnj', $numeros)->pluck('numero_cnj')->all();
                    $raw = $resp->raw;
                    $raw['data'][0]['processos'] = $itens;
                    $gravado = $this->persistencia->gravar($this->fonte, $raw, $v->user_id, $v->participante_id, $v->cliente_id);
                    $novos = Processo::where('user_id', $v->user_id)->whereIn('numero_cnj', array_diff($numeros, $conhecidos))->get();
                    if ($novos->isNotEmpty()) {
                        $this->alertar($atual, $novos, $id);
                    }
                    $campos = ['tjmt_coleta' => $seguinte, 'paginas_conhecidas' => $seguinte['paginas'],
                        'proxima_pagina' => $seguinte['concluida'] ? 1 : $seguinte['proxima_pagina'],
                        'proxima_varredura_em' => $seguinte['concluida']
                            ? \App\Support\Monitoramento\CalendarioForense::proximoDiaUtil(now()->addDays($v->frequencia_dias))
                            : now()->addHour()];
                    if ($seguinte['concluida']) {
                        $campos += ['ultima_varredura_em' => now(), 'varreduras_total' => $atual->varreduras_total + 1, 'pausada_motivo' => null];
                    }
                    $atual->update($campos);

                    return ['processos' => $gravado['processos'], 'novos' => $novos->count(), 'alertas' => $novos->count()];
                });
                if ($desta === null) {
                    return $r + ['canceladas' => 1];
                }
                foreach ($desta as $k => $valor) {
                    $r[$k] += $valor;
                }
                $v->refresh();
                if ($v->tjmt_coleta['concluida']) {
                    return $r + ['cobertura' => $this->cobertura($v->tjmt_coleta)];
                }
            }
            RetomarVigilanciaTjmtJob::dispatch($v->id, $documento, $id)->delay(now()->addSeconds(5))->afterCommit();

            return $r + ['pendentes' => 1, 'cobertura' => $this->cobertura($v->tjmt_coleta)];
        } catch (\Throwable $e) {
            report($e);
            // Falha mantém página e relógio da última conclusão. Scheduler retoma sem novo débito.
            if ($v && $this->ativa($v->fresh())) {
                $v->update(['proxima_varredura_em' => now()->addHour()]);
            }

            return $r + ['pendentes' => 1, 'sem_resposta' => 1];
        } finally {
            $trava->release();
        }
    }

    private function ativa(?VigilanciaParte $v): bool
    {
        return $v !== null && $v->status === VigilanciaParte::STATUS_ATIVA
            && in_array($v->pausada_motivo, [null, 'cobertura'], true) && Documento::valido($v->documento() ?? '');
    }

    private function cobertura(array $estado): array
    {
        return array_intersect_key($estado, array_flip(['paginas_lidas', 'paginas', 'concluida', 'limitada', 'instavel', 'restritos', 'nao_confirmados']));
    }

    private function alertar(VigilanciaParte $v, \Illuminate\Support\Collection $novos, string $execucao): void
    {
        $this->alertas->registrarAlertaMonitoramento([
            'user_id' => $v->user_id, 'tipo' => 'processo_novo_contra_parte', 'severidade' => 'alta',
            'titulo' => $novos->count().' processo(s) encontrado(s) para '.$v->nomeDaParte(),
            'descricao' => $novos->take(10)->map(fn ($p) => $p->numero_formatado ?: $p->numero_cnj)->implode("\n")
                ."\n\nColeta paginada do TJMT; processos restritos e limites da consulta pública podem reduzir o alcance.",
            'cliente_id' => $v->cliente_id, 'participante_id' => $v->participante_id,
            'dedup_extra' => 'vigilancia:'.$v->id.':'.$execucao.':'.$novos->max('id'),
        ]);
    }
}

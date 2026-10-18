<?php

namespace App\Jobs;

use App\Models\Processo;
use App\Models\VigilanciaParte;
use App\Services\AlertaCentralService;
use App\Services\Consultas\Persistencia\PersistenciaProcessos;
use App\Services\Consultas\ProviderResolver;
use App\Services\Monitoramento\ConferenciaParteDistribuicao;
use App\Services\Monitoramento\TribunalRouter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Abre a ficha do eproc do TJSP de um processo achado PELO NOME na lista de distribuição e confere
 * se é do cliente (`ConferenciaParteDistribuicao`): confirmado, provável ou descartado (homônimo).
 *
 * Razão social idêntica permanece candidata. Abertura adicional PJ exige gate explícito; não
 * acrescenta solver pago à fila vigente. Alerta só de identidade comprovada e processo
 * processo distribuído depois do início da vigilância — o histórico entra calado no acervo.
 *
 * A ficha sai pela porta eproc do e-SAJ (`sistema = eproc`, `consulta_unificada`, um Turnstile pela
 * saída residencial, ~R$ 0,01). Descartado e não monitorado: o processo SAI do acervo — é de outra
 * pessoa. Confirmado/provável com vigilância ativa da parte no TJSP: alerta (o da vigilância espera
 * por esta conferência, para não avisar de processo de homônimo).
 */
class ConferirProcessoDistribuicaoJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 300;

    public function __construct(public int $processoId)
    {
        $this->onQueue('monitoramento');
    }

    public function handle(
        TribunalRouter $router,
        ProviderResolver $providers,
        PersistenciaProcessos $persistencia,
        ConferenciaParteDistribuicao $conferencia,
        AlertaCentralService $alertas,
    ): void {
        $processo = Processo::find($this->processoId);

        if ($processo === null || isset(((array) $processo->extras)['conferencia'])) {
            return;
        }

        // A ficha já foi lida (partes com documento)? Senão, lê agora pela porta eproc.
        $documento = (string) (($processo->participante ?? $processo->cliente)?->documento ?? '');
        $podeAbrir = strlen(\App\Support\Documento::normalizar($documento)) !== 14
            || config('monitoramento_processos.vigilancia_parte.tjsp.conferir_nominais_pj', false);
        if (! isset(((array) $processo->extras)['partes_documentos']) && empty(((array) $processo->extras)['ficha_indisponivel']) && $conferencia->precisaDaFicha($processo) && $podeAbrir) {
            $fonte = $router->resolver($processo->numero_cnj, $processo->grau ?: 1);

            if ($fonte === null) {
                return;
            }

            $entrada = ['processo' => $processo->numero_cnj, 'grau' => $processo->grau ?: 1, 'sistema' => 'eproc'];
            $resp = $providers->resolver($fonte->provider())->consultar($fonte->slugPara($entrada), $fonte->params($entrada));

            // Ficha fechada: "não encontrado", ou a porta falhando até a última tentativa (o 2º grau do
            // eproc do TJSP, medido em 2026-10-07). Nunca fica sem decisão — vai ao usuário.
            if ($resp->status === 'nao_encontrado' || ($resp->status !== 'sucesso' && $this->attempts() >= $this->tries)) {
                // A porta não abre a ficha (medido 2026-10-07: o 2º grau do eproc do TJSP volta "não
                // encontrado"). Não há documento a conferir — quem decide é o usuário, pelo quadro.
                $extras = (array) $processo->extras;
                $extras['ficha_indisponivel'] = true;
                $processo->extras = $extras;
                $processo->save();
            } elseif ($resp->status !== 'sucesso') {
                // Porta fora do ar: tenta de novo mais tarde, sem decidir nada.
                $this->release($this->backoff);

                return;
            } else {
                $persistencia->gravar($fonte, $resp->raw, $processo->user_id, $processo->participante_id, $processo->cliente_id, $processo->numero_cnj);
                $processo->refresh();

                // Gravar a ficha reescreve os extras e apagava a marca de origem: o processo deixava
                // de se dizer "achado pelo nome" (medido no lote 856).
                $extras = (array) $processo->extras;
                $extras['correspondencia'] = 'nome';
                $processo->extras = $extras;
                $processo->save();
            }
        }

        $resultado = $conferencia->conferir($processo);

        if ($resultado === null) {
            return;
        }

        $extras = (array) $processo->extras;
        $extras['conferencia'] = $resultado + ['conferido_em' => now()->toIso8601String(), 'por' => 'automatica'];
        $processo->extras = $extras;
        $processo->save();

        if ($resultado['nivel'] === 'descartado' && ! $processo->monitorado) {
            // O processo sai do acervo: o log é a única prova do descarte (medição de falso positivo).
            Log::info('Processo da lista de distribuição descartado como homônimo', [
                'processo_id' => $processo->id,
                'numero_cnj' => $processo->numero_cnj,
                'user_id' => $processo->user_id,
                'cliente_id' => $processo->cliente_id,
                'participante_id' => $processo->participante_id,
                'nome_no_processo' => $resultado['informacoes']['nome_no_processo'] ?? null,
                'documento_no_processo' => $resultado['informacoes']['documento_no_processo'] ?? null,
                'documento_do_cliente' => $resultado['informacoes']['documento_do_cliente'] ?? null,
                'comarca' => $resultado['informacoes']['comarca'] ?? null,
            ]);
            $processo->delete();

            return;
        }

        $this->alertarSeVigiado($processo, $resultado, $alertas);
    }

    /** @param  array<string, mixed>  $resultado */
    private function alertarSeVigiado(Processo $processo, array $resultado, AlertaCentralService $alertas): void
    {
        if (($resultado['nivel'] ?? '') !== 'confirmado' || (! $processo->participante_id && ! $processo->cliente_id)) {
            return;
        }
        $vigilancia = VigilanciaParte::query()
            ->where('user_id', $processo->user_id)
            ->where('tribunal', '8.26')
            ->where('grau', $processo->grau ?: 1)
            ->where('status', VigilanciaParte::STATUS_ATIVA)
            ->whereNull('pausada_motivo')
            ->where(fn ($q) => $q->where('inclusa_plano', true)->orWhere('cobrado_ate', '>', now()))
            ->when($processo->participante_id, fn ($q) => $q->where('participante_id', $processo->participante_id))
            ->when(! $processo->participante_id && $processo->cliente_id, fn ($q) => $q->where('cliente_id', $processo->cliente_id))
            ->first();

        if ($vigilancia === null) {
            return;
        }

        // Só é NOVIDADE o que foi distribuído depois que a vigilância começou: o índice tem o histórico
        // desde jul/2025, e a primeira leitura não pode virar uma enxurrada de "processo novo".
        $distribuidoEm = $processo->distribuicao_em
            ?? \App\Models\EprocDistribuicao::where('tribunal', '8.26')->where('grau', $processo->grau ?: 1)
                ->where('numero_cnj', $processo->numero_cnj)->min('distribuido_em');

        if ($distribuidoEm === null || ! \Carbon\Carbon::parse($distribuidoEm)->gt($vigilancia->inicio_vigilancia_em ?? $vigilancia->created_at)) {
            return;
        }

        $nome = $vigilancia->nomeDaParte();
        $numero = $processo->numero_formatado ?: $processo->numero_cnj;
        $polo = mb_strtolower(trim((string) ($resultado['informacoes']['polo'] ?? '')));
        $contra = (int) $processo->grau === 1 && in_array($polo, ['réu', 'reu', 'requerido', 'requerida', 'executado', 'executada', 'passivo'], true);

        $alertas->registrarAlertaMonitoramento([
            'user_id' => $processo->user_id,
            'tipo' => 'processo_novo_contra_parte',
            'severidade' => 'alta',
            'titulo' => (int) $processo->grau === 2 ? "Recurso envolvendo {$nome}"
                : ($contra ? "Distribuição nova contra {$nome}" : "Distribuição nova envolvendo {$nome}"),
            'descricao' => $numero.' — '.($processo->classe ?: 'classe não informada')
                ."\n\nAchado pelo nome na lista de distribuição do eproc do TJSP. ".$resultado['motivo']
                .($contra ? ' Polo passivo comprovado.' : ' Não afirma posição na ação original.'),
            'participante_id' => $processo->participante_id,
            'cliente_id' => $processo->cliente_id,
            'processo_id' => $processo->id,
            'dedup_extra' => 'distribuicao:'.$vigilancia->id.':'.$processo->id,
        ]);
    }
}

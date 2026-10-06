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
 * Empresa (CNPJ) não abre ficha: razão social idêntica confirma (`precisaDaFicha`). Alerta só de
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
        if (! isset(((array) $processo->extras)['partes_documentos']) && $conferencia->precisaDaFicha($processo)) {
            $fonte = $router->resolver($processo->numero_cnj, $processo->grau ?: 1);

            if ($fonte === null) {
                return;
            }

            $entrada = ['processo' => $processo->numero_cnj, 'grau' => $processo->grau ?: 1, 'sistema' => 'eproc'];
            $resp = $providers->resolver($fonte->provider())->consultar($fonte->slugPara($entrada), $fonte->params($entrada));

            if ($resp->status !== 'sucesso') {
                // Porta fora do ar: tenta de novo mais tarde, sem decidir nada.
                $this->release($this->backoff);

                return;
            }

            $persistencia->gravar($fonte, $resp->raw, $processo->user_id, $processo->participante_id, $processo->cliente_id, $processo->numero_cnj);
            $processo->refresh();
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
            Log::info('Processo da lista de distribuição descartado como homônimo', ['processo_id' => $processo->id]);
            $processo->delete();

            return;
        }

        $this->alertarSeVigiado($processo, $resultado, $alertas);
    }

    /** @param  array<string, mixed>  $resultado */
    private function alertarSeVigiado(Processo $processo, array $resultado, AlertaCentralService $alertas): void
    {
        $vigilancia = VigilanciaParte::query()
            ->where('user_id', $processo->user_id)
            ->where('tribunal', '8.26')
            ->whereNull('pausada_motivo')
            ->when($processo->participante_id, fn ($q) => $q->where('participante_id', $processo->participante_id))
            ->when(! $processo->participante_id && $processo->cliente_id, fn ($q) => $q->where('cliente_id', $processo->cliente_id))
            ->first();

        if ($vigilancia === null) {
            return;
        }

        // Só é NOVIDADE o que foi distribuído depois que a vigilância começou: o índice tem o histórico
        // desde jul/2025, e a primeira leitura não pode virar uma enxurrada de "processo novo".
        $distribuidoEm = $processo->distribuicao_em
            ?? \App\Models\EprocDistribuicao::where('numero_cnj', $processo->numero_cnj)->min('distribuido_em');

        if ($distribuidoEm === null || \Carbon\Carbon::parse($distribuidoEm)->lt($vigilancia->created_at->copy()->subDay())) {
            return;
        }

        $nome = $vigilancia->nomeDaParte();
        $numero = $processo->numero_formatado ?: $processo->numero_cnj;
        $provavel = $resultado['nivel'] === 'provavel';

        $alertas->registrarAlertaMonitoramento([
            'user_id' => $processo->user_id,
            'tipo' => 'processo_novo_contra_parte',
            'severidade' => $provavel ? 'media' : 'alta',
            'titulo' => $provavel ? "Possível processo novo de {$nome} — confirme" : "Processo novo contra {$nome}",
            'descricao' => $numero.' — '.($processo->classe ?: 'classe não informada')
                ."\n\nAchado pelo nome na lista de distribuição do eproc do TJSP. ".$resultado['motivo']
                .($provavel ? ' Abra o processo e confirme se é o seu cliente.' : ''),
            'participante_id' => $processo->participante_id,
            'cliente_id' => $processo->cliente_id,
            'processo_id' => $processo->id,
            'dedup_extra' => 'distribuicao:'.$processo->id,
        ]);
    }
}

<?php

namespace App\Jobs;

use App\Models\Processo;
use App\Models\ProcessoDocumento;
use App\Models\VigilanciaExecucao;
use App\Models\VigilanciaParte;
use App\Services\Consultas\Persistencia\PersistenciaProcessos;
use App\Services\Consultas\ProviderResolver;
use App\Services\Monitoramento\DescobertasTjsp;
use App\Services\Monitoramento\TribunalRouter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Ficha não descobre documento: apenas confere um candidato desta execução/grau/parte. */
class ConferirDocumentoTjspJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public int $processoDocumentoId, public int $execucaoId)
    {
        $this->onQueue('monitoramento');
    }

    public function handle(TribunalRouter $router, ProviderResolver $providers, PersistenciaProcessos $persistencia, DescobertasTjsp $descobertas): void
    {
        $vinculo = ProcessoDocumento::find($this->processoDocumentoId);
        $execucao = VigilanciaExecucao::find($this->execucaoId);
        $v = $execucao ? VigilanciaParte::find($execucao->vigilancia_id) : null;
        if (! $vinculo || ! $execucao || ! $descobertas->ativa($v)
            || $v->user_id !== $vinculo->user_id || $v->documento() !== $vinculo->documento
            || $execucao->documento !== $vinculo->documento
            || $execucao->iniciada_em->lt($v->inicio_vigilancia_em ?? $v->created_at)) {
            return;
        }
        $p = Processo::comArquivados()->where('user_id', $v->user_id)->find($vinculo->processo_id);
        $descoberta = \App\Models\VigilanciaDescoberta::where('execucao_id', $execucao->id)
            ->where('processo_documento_id', $vinculo->id)->where('grau', $v->grau)->first();
        if (! $p || ! $descoberta) {
            return;
        }
        $fonte = $router->resolver($p->numero_cnj, $v->grau);
        $configurada = config('consultas.providers.esaj.portais.tjsp.consulta_unificada.instancias.'.($v->grau === 1 ? 'primeiro-grau' : 'segundo-grau'));
        $podeConsultar = config('monitoramento_processos.vigilancia_parte.tjsp.conferir_nominais', false)
            && $configurada && $fonte?->provider() === 'esaj';
        $evidencia = $descoberta->evidencia;
        if (! $podeConsultar) {
            $evidencia['conferencia_ficha'] = 'pendente_acesso_ou_orcamento';
            $descoberta->update(['evidencia' => $evidencia]);

            return;
        }
        $entrada = ['processo' => $p->numero_cnj, 'sistema' => 'eproc'];
        $resposta = $providers->resolver($fonte->provider())->consultar($fonte->slugPara($entrada), $fonte->params($entrada));
        $evidencia['conferencia_ficha'] = ['tentativa_em' => now()->toIso8601String(), 'status' => $resposta->status, 'custo' => $resposta->price];
        $descoberta->update(['evidencia' => $evidencia]);
        $vigente = $v->fresh();
        if ($resposta->status !== 'sucesso' || ! $descobertas->ativa($vigente) || $vigente->documento() !== $vinculo->documento
            || $execucao->iniciada_em->lt($vigente->inicio_vigilancia_em ?? $vigente->created_at)) {
            return;
        }
        $registros = array_filter($fonte->registrosDe($resposta->raw),
            fn ($r) => Processo::normalizarNumero($r[$fonte->chaveNumeroNoRegistro()] ?? '') === $p->numero_cnj);
        if ($registros === []) {
            return;
        }
        $persistencia->gravar($fonte, $resposta->raw, $v->user_id, $v->participante_id, $v->cliente_id, $p->numero_cnj);
        foreach ($registros as $registro) {
            $descobertas->conferirFicha($vinculo, $execucao, $registro);
        }
    }
}

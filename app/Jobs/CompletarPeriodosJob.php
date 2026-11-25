<?php

namespace App\Jobs;

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjbaPjeFonteBase;
use App\Services\Consultas\ProviderResolver;
use App\Services\Consultas\ThrottleProvider;
use App\Services\Provedores\RegistroCustoProvedor;
use App\Services\SaldoService;
use App\Support\Consultas\OrcamentoCustoConsulta;
use App\Support\Documento;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Busca só os períodos de autuação que faltaram numa lista e junta no card de origem, depois do
 * aceite pago ({@see \App\Services\Consultas\ComplementoPeriodosService}).
 *
 * Uma chamada só: o provider recebe `periodos` (até 50 janelas) e `max_buscas` do orçamento do que
 * foi pago, e cabe no tempo dele (700 s, abaixo do `retry_after` de 1.000 s). `tries = 1`: uma
 * reentrega nunca paga de novo; se o worker morrer, `failed()` devolve o valor.
 *
 * Sem `CapturarTelaOrigemJob` depois: refazer o PDF de uma lista grande passou de 256 MB e derrubou
 * um worker no lote 1170 (24/11/2026).
 */
class CompletarPeriodosJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(
        public int $loteId,
        public int $resultadoId,
        public string $chaveFonte,
        /** @var list<array{de: string, ate: string}> */
        public array $janelas,
        public int $userId,
        public float $preco,
    ) {
        // A mesma fila da expansão de páginas: compra longa, nunca na frente da consulta de outro cliente.
        $this->onQueue('expansao');
    }

    public function handle(FonteRegistry $registry, ProviderResolver $providers, ThrottleProvider $throttle, SaldoService $saldo): void
    {
        $lote = ConsultaLote::find($this->loteId);
        $resultado = ConsultaResultado::find($this->resultadoId);
        $fonte = $registry->get($this->chaveFonte);
        if ($lote === null || $lote->status !== 'processando') {
            return;
        }
        if ($resultado === null || ! $fonte instanceof TjbaPjeFonteBase) {
            $this->devolver($lote, $saldo, 'A consulta de origem não está mais disponível.');

            return;
        }

        $alvo = $this->alvoDe($resultado);
        $orcamento = OrcamentoCustoConsulta::restante($lote, $this->chaveFonte, [$this->chaveFonte => $this->preco]) ?? 0.0;
        $buscas = (int) floor($orcamento / max(0.01, (float) config('consultas.providers.tjba_pje.custo_captcha', 0.04)) + 1e-9);
        if ($buscas < 1) {
            $this->devolver($lote, $saldo, 'O valor pago não cobre nenhuma busca nesta origem.');

            return;
        }

        $ledger = app(RegistroCustoProvedor::class);
        $conta = User::find($this->userId)?->accountOwner()?->ownedAccount()->value('id');
        try {
            $ledger->contexto('consulta', $this->loteId, $conta !== null ? (int) $conta : null);
            $ledger->fonte($this->chaveFonte);
            $throttle->aguardar($fonte->provider());
            $resp = $providers->resolver($fonte->provider())->consultar(
                $fonte->slugPara($alvo),
                $fonte->params($alvo) + ['periodos' => $this->janelas, 'max_buscas' => $buscas],
            );
        } catch (\Throwable $e) {
            Log::warning('CompletarPeriodosJob: falha na chamada', ['lote' => $this->loteId, 'erro' => $e->getMessage()]);
            $this->devolver($lote, $saldo, 'A origem não respondeu. O valor foi devolvido.');

            return;
        } finally {
            $ledger->fonte(null);
            $ledger->contexto(null);
        }

        if (! in_array($resp->status, ['sucesso', 'nao_encontrado'], true)) {
            $this->devolver($lote, $saldo, 'A origem não respondeu. O valor foi devolvido.');

            return;
        }

        $novo = (array) ($resp->raw['data'][0] ?? []);
        $voltaramPendentes = array_filter((array) ($novo['periodos_pendentes'] ?? []), 'is_array');
        // Nada pesquisado (todas as janelas voltaram pendentes e nenhum processo veio): não entregou.
        if ((array) ($novo['processos'] ?? []) === [] && count($voltaramPendentes) >= count($this->janelas)) {
            $this->devolver($lote, $saldo, 'A origem não pesquisou nenhum dos períodos. O valor foi devolvido.');

            return;
        }

        DB::transaction(function () use ($resultado, $fonte, $resp) {
            $linha = ConsultaResultado::whereKey($resultado->getKey())->lockForUpdate()->first();
            $dados = (array) $linha->resultado_dados;
            $dados[$this->chaveFonte] = $fonte->mesclarComplemento((array) ($dados[$this->chaveFonte] ?? []), $resp->raw, $this->janelas);
            $linha->resultado_dados = $dados;
            $linha->save();
        });

        // O que veio entra no acervo (`/app/processos`), pelo mesmo caminho da consulta original.
        if ($resp->status === 'sucesso') {
            try {
                app(\App\Services\Consultas\Persistencia\PersistenciaProcessos::class)->gravar(
                    $fonte, $resp->raw, $this->userId,
                    $resultado->participante_id !== null ? (int) $resultado->participante_id : null,
                    $resultado->cliente_id !== null ? (int) $resultado->cliente_id : null,
                );
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $resumo = (array) $lote->resultado_resumo;
        $resumo['processos_novos'] = count((array) ($novo['processos'] ?? []));
        $resumo['janelas_pendentes'] = count($voltaramPendentes);
        $lote->forceFill(['resultado_resumo' => $resumo, 'status' => 'concluido', 'processado_em' => now()])->save();
    }

    /** Worker morto ou reentrega barrada pelo `tries`: o cliente não fica pagando por nada. */
    public function failed(?\Throwable $erro): void
    {
        $lote = ConsultaLote::find($this->loteId);
        if ($lote !== null && $lote->status === 'processando') {
            $this->devolver($lote, app(SaldoService::class), 'A busca foi interrompida. O valor foi devolvido.');
        }
    }

    private function devolver(ConsultaLote $lote, SaldoService $saldo, string $motivo): void
    {
        DB::transaction(function () use ($lote, $saldo, $motivo) {
            $atual = ConsultaLote::whereKey($lote->getKey())->lockForUpdate()->first();
            if ($atual === null || $atual->status !== 'processando') {
                return;
            }
            $user = User::find($this->userId);
            if ($user !== null && $this->preco > 0) {
                $saldo->add($user, $this->preco, type: 'consulta_refund',
                    description: 'Estorno de R$ '.number_format($this->preco, 2, ',', '.').', lista não completada (#'.$atual->id.')',
                    source: $atual);
            }
            $atual->forceFill(['status' => 'erro', 'error_message' => $motivo, 'processado_em' => now()])->save();
        });
    }

    /** O alvo da consulta original, pelo contexto que o motor gravou no resultado. */
    private function alvoDe(ConsultaResultado $resultado): array
    {
        $contexto = (array) (((array) $resultado->resultado_dados)['_alvo_contexto'] ?? []);
        $documento = (string) ($contexto['documento'] ?? '');

        return $contexto + [
            'documento' => $documento,
            'tipo_pessoa' => strlen((string) Documento::normalizar($documento)) === 11 ? 'PF' : 'PJ',
        ];
    }
}

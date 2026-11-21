<?php

namespace App\Services\Consultas\Saude;

use App\Models\ConsultaPendencia;
use App\Models\IntegracaoStatus;
use App\Services\SaldoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Ciclo de vida da consulta PENDURADA (docs/plataforma/camada-consultas/saude-fontes.md).
 *
 * Regra de dinheiro: a falha por origem NÃO estorna na hora — o valor fica RETIDO enquanto o
 * sistema tenta entregar. Entregou, a cobrança fica; desistiu, estorna. Um evento de dinheiro só,
 * sem recobrança surpresa e sem risco de saldo insuficiente travar a fila no meio.
 */
class PendenciaService
{
    public function __construct(private SaldoService $saldo) {}

    /**
     * Pendura uma fonte que falhou por culpa da origem. Idempotente por
     * (lote, alvo, PRODUTO) — o retry do job não pode duplicar retenção.
     *
     * 🔴 A chave gravada é a VENDIDA, não a que executou. O `CaminhoDiretoResolver` pode escolher
     * outra porta a cada tentativa, e enquanto a pendência era por caminho o mesmo produto abria
     * uma linha por porta: no lote 573 (2026-09-04) a CND Federal teve a #21 (`cnd_federal`, que
     * entregou e encerrou) e a #23 (`cnd_federal_direta`, aberta quando o reteste saiu pelo robô),
     * que ficou viva retestando no nó de RPA uma certidão que o cliente já tinha na mão.
     */
    public function pendurar(
        int $userId,
        int $loteId,
        string $fonte,
        string $alvoTipo,
        int $alvoId,
        ?string $alvoDocumento,
        float $valorRetido,
        ?int $codigo,
        ?string $mensagem,
        string $tipo = ConsultaPendencia::TIPO_CONSULTA_CNPJ,
    ): ConsultaPendencia {
        $agora = now();

        $chave = [
            'referencia_id' => $loteId,
            'alvo_tipo' => $alvoTipo,
            'alvo_id' => $alvoId,
            'fonte' => EntregaPendencia::chaveDoProduto($fonte),
        ];

        // Já encerrada (entregue/estornada): NÃO reabrir. Sem esta guarda, um job re-executado
        // depois da entrega ressuscitaria a pendência e reteria de novo um valor já liquidado —
        // o `updateOrCreate` sozinho sobrescreve status e zera tentativas.
        $existente = ConsultaPendencia::where($chave)->first();
        if ($existente !== null && $existente->encerrada()) {
            return $existente;
        }

        // Viva: é o reteste da própria pendência voltando a falhar. Só o diagnóstico muda — a
        // escada e o prazo são dela. O `updateOrCreate` de baixo zerava `tentativas` e empurrava
        // `expira_em` para agora + teto a CADA re-falha, e o prazo de retenção nunca vencia.
        if ($existente !== null) {
            $existente->forceFill(['ultimo_codigo' => $codigo, 'ultima_mensagem' => $mensagem])->save();

            return $existente;
        }

        return ConsultaPendencia::updateOrCreate(
            $chave,
            [
                'user_id' => $userId,
                'tipo' => $tipo,
                'alvo_documento' => $alvoDocumento,
                'status' => ConsultaPendencia::STATUS_AGUARDANDO,
                'tentativas' => 0,
                'proximo_reteste_em' => $agora->copy()->addMinutes(ConsultaPendencia::minutosDaTentativa(0) ?? 5),
                // Prazo contado desde AGORA (primeira falha). Congelar a sonda sob breaker aberto
                // não estica o prazo do cliente.
                'expira_em' => $agora->copy()->addMinutes(ConsultaPendencia::tetoMinutos()),
                'valor_retido' => round($valorRetido, 2),
                'ultimo_codigo' => $codigo,
                'ultima_mensagem' => $mensagem,
            ],
        );
    }

    /**
     * Pendências prontas para retestar AGORA.
     *
     * Fonte com breaker aberto é pulada: as pendências dela congelam as escadas individuais e
     * seguem uma sonda única (`sondar()`). Sem isso, 50 pendências numa fonte morta viram 50
     * chamadas pagas a cada ciclo.
     *
     * @return \Illuminate\Support\Collection<int, ConsultaPendencia>
     */
    public function paraReprocessar(int $limite = 50): \Illuminate\Support\Collection
    {
        $fontesFora = IntegracaoStatus::query()
            ->whereIn('status', [IntegracaoStatus::STATUS_FORA, IntegracaoStatus::STATUS_MANUTENCAO])
            ->pluck('chave')
            ->all();

        return ConsultaPendencia::vencidas()
            ->when($fontesFora !== [], fn ($q) => $q->whereNotIn('fonte', $fontesFora))
            ->orderBy('proximo_reteste_em')
            ->limit($limite)
            ->get();
    }

    /**
     * Uma pendência POR FONTE com breaker aberto — a sonda. É a única chamada que a fonte morta
     * recebe por ciclo; se ela voltar `200`, o breaker fecha e todas as irmãs saem no ciclo
     * seguinte pelo caminho normal.
     *
     * @return \Illuminate\Support\Collection<int, ConsultaPendencia>
     */
    public function sondas(int $limite = 20): \Illuminate\Support\Collection
    {
        $fontesFora = IntegracaoStatus::query()
            ->where('status', IntegracaoStatus::STATUS_FORA)
            ->pluck('chave')
            ->all();

        if ($fontesFora === []) {
            return collect();
        }

        return ConsultaPendencia::vencidas()
            ->whereIn('fonte', $fontesFora)
            ->orderBy('proximo_reteste_em')
            ->get()
            // Uma só por fonte.
            ->unique('fonte')
            // Teto por ciclo: um incidente amplo (provedor inteiro fora) deixaria dezenas de fontes
            // em `fora` ao mesmo tempo, e sem limite o ciclo de 1 min viraria dezenas de chamadas
            // pagas por minuto. As demais entram nos ciclos seguintes — a espera custa nada.
            ->take(max(1, $limite))
            ->values();
    }

    /** Agenda a próxima tentativa. Escada esgotada → falha conclusiva (estorna). */
    public function reagendar(ConsultaPendencia $pendencia, ?int $codigo, ?string $mensagem): void
    {
        $pendencia->tentativas++;
        $pendencia->ultimo_codigo = $codigo;
        $pendencia->ultima_mensagem = $mensagem;

        $minutos = ConsultaPendencia::minutosDaTentativa($pendencia->tentativas);

        if ($minutos === null || ($pendencia->expira_em && $pendencia->expira_em->isPast())) {
            $this->estornar($pendencia, 'Não foi possível obter o resultado dentro do prazo — valor devolvido.');

            return;
        }

        $proximo = now()->addMinutes($minutos);

        // O último degrau somado ao atraso dos ciclos caía DEPOIS do prazo, e o comando estorna
        // expiradas antes de retestar: a tentativa final nunca acontecia. Um minuto antes do prazo
        // ela ainda roda.
        if ($pendencia->expira_em && $proximo->greaterThanOrEqualTo($pendencia->expira_em)) {
            $proximo = $pendencia->expira_em->copy()->subMinute();
        }

        $pendencia->proximo_reteste_em = $proximo;
        $pendencia->save();
    }

    /**
     * Entregou: a cobrança retida vira definitiva (nenhum lançamento novo — o valor já saiu do
     * saldo na consulta original; "reter" é justamente não devolver).
     */
    public function marcarEntregue(ConsultaPendencia $pendencia): void
    {
        $pendencia->forceFill([
            'status' => ConsultaPendencia::STATUS_ENTREGUE,
            'encerrada_em' => now(),
            'motivo_encerramento' => 'Resultado obtido no reteste automático.',
        ])->save();

        $this->avisarRenovacao($pendencia);
    }

    /**
     * Falha conclusiva: devolve o valor retido. Sob transação e com guarda de idempotência —
     * estornar duas vezes a mesma pendência daria dinheiro de graça.
     */
    public function estornar(ConsultaPendencia $pendencia, string $motivo): void
    {
        DB::transaction(function () use ($pendencia, $motivo) {
            /** @var ConsultaPendencia $fresca */
            $fresca = ConsultaPendencia::lockForUpdate()->find($pendencia->id);

            if ($fresca === null || $fresca->encerrada()) {
                return;
            }

            $valor = (float) $fresca->valor_retido;

            if ($valor > 0 && $fresca->user) {
                $this->saldo->add(
                    $fresca->user,
                    $valor,
                    type: 'consulta_refund',
                    description: 'Estorno de R$ '.number_format($valor, 2, ',', '.')
                        ." — {$fresca->fonte} indisponível no lote #{$fresca->referencia_id}",
                    source: $fresca->lote,
                );
            }

            // Cota da franquia (fix #9, 2026-09-30): célula COBERTA pendura com `valor_retido = 0`,
            // então o estorno em R$ acima não devolve nada dela — quem volta é a unidade da cota.
            // A reserva guarda a chave VENDIDA; a pendência pode vir pela da direta.
            if ($fresca->tipo === ConsultaPendencia::TIPO_CONSULTA_CNPJ && $fresca->referencia_id !== null) {
                // Busca processual: a unidade é do grupo e só volta se a busca inteira falhou.
                app(\App\Services\Consultas\FranquiaCota::class)->estornarFontes(
                    \App\Models\FranquiaConsumoRegistro::query()
                        ->where('consulta_lote_id', $fresca->referencia_id)
                        ->where('alvo_chave', "{$fresca->alvo_tipo}:{$fresca->alvo_id}"),
                    [EntregaPendencia::chaveDoProduto((string) $fresca->fonte)],
                );
            }

            $fresca->forceFill([
                'status' => ConsultaPendencia::STATUS_ESTORNADA,
                'encerrada_em' => now(),
                'motivo_encerramento' => $motivo,
            ])->save();
        });

        Log::info('Pendência de consulta estornada', [
            'pendencia_id' => $pendencia->id,
            'fonte' => $pendencia->fonte,
            'valor' => (float) $pendencia->valor_retido,
            'motivo' => $motivo,
        ]);

        $this->avisarRenovacao($pendencia);
    }

    /**
     * Pendência de um lote de renovação de certidão encerrou: o desfecho vai para o resumo das
     * 18h (o lote esperou por ela). Best-effort — o dinheiro já foi decidido acima.
     */
    private function avisarRenovacao(ConsultaPendencia $pendencia): void
    {
        if ($pendencia->tipo !== ConsultaPendencia::TIPO_CONSULTA_CNPJ || ! $pendencia->referencia_id) {
            return;
        }

        try {
            app(\App\Support\Monitoramento\AvisosRenovacao::class)->avisarDesfecho((int) $pendencia->referencia_id);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Total retido (R$) — o número que o admin precisa ver: é dinheiro de cliente parado. */
    public function totalRetido(): float
    {
        return (float) ConsultaPendencia::aguardando()->sum('valor_retido');
    }
}

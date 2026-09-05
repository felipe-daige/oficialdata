<?php

namespace App\Console\Commands;

use App\Models\ConsultaPendencia;
use App\Models\ConsultaResultado;
use App\Notifications\ConsultaPendenteResolvida;
use App\Services\Consultas\Saude\PendenciaHandlerRegistry;
use App\Services\Consultas\Saude\PendenciaService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Motor de reteste das consultas penduradas (docs/plataforma/camada-consultas/saude-fontes.md).
 *
 * Duas passadas por ciclo:
 *  1. SONDAS — uma única pendência por fonte com breaker aberto. É a única chamada que a origem
 *     morta recebe; se voltar `200`, o breaker fecha e as irmãs saem na passada normal do ciclo
 *     seguinte. Sem isso, 50 pendências numa fonte fora viravam 50 chamadas pagas por ciclo.
 *  2. NORMAIS — pendências de fontes saudáveis, cada uma na própria escada de backoff.
 *
 * O e-mail é AGRUPADO por lote: um kit com 3 fontes penduradas manda 1 e-mail listando as 3.
 */
class ReprocessarPendenciasCommand extends Command
{
    protected $signature = 'consultas:reprocessar-pendencias
                            {--limite=50 : Máximo de pendências normais por ciclo}';

    protected $description = 'Reprocessa consultas penduradas por indisponibilidade da origem';

    public function handle(
        PendenciaService $servico,
        PendenciaHandlerRegistry $handlers,
    ): int {
        // Expiradas primeiro: quem estourou o teto tem de ser estornado mesmo que a fonte siga
        // fora (senão a sonda seguraria o dinheiro do cliente indefinidamente).
        $this->estornarExpiradas($servico);

        $resolvidas = collect();

        foreach ($servico->sondas() as $sonda) {
            if ($this->processar($sonda, $servico, $handlers, sonda: true)) {
                $resolvidas->push($sonda);
            }
        }

        foreach ($servico->paraReprocessar((int) $this->option('limite')) as $pendencia) {
            if ($this->processar($pendencia, $servico, $handlers)) {
                $resolvidas->push($pendencia);
            }
        }

        $this->notificar($resolvidas);

        $this->info("Pendências resolvidas neste ciclo: {$resolvidas->count()}");

        return self::SUCCESS;
    }

    private function estornarExpiradas(PendenciaService $servico): void
    {
        foreach (ConsultaPendencia::expiradas()->get() as $pendencia) {
            $servico->estornar(
                $pendencia,
                'A origem não voltou dentro do prazo — o valor foi devolvido ao seu saldo.',
            );
            $this->warn("Expirada e estornada: #{$pendencia->id} ({$pendencia->fonte})");
        }
    }

    /** @return bool a pendência foi ENTREGUE neste ciclo? */
    private function processar(
        ConsultaPendencia $pendencia,
        PendenciaService $servico,
        PendenciaHandlerRegistry $handlers,
        bool $sonda = false,
    ): bool {
        $handler = $handlers->get($pendencia->tipo);

        if ($handler === null) {
            // Tipo sem handler registrado: não dá para reprocessar nem faz sentido segurar o
            // dinheiro do cliente por uma feature que não sabe se recuperar.
            $servico->estornar($pendencia, 'Reprocessamento indisponível para este tipo de consulta.');

            return false;
        }

        try {
            $handler->reprocessar($pendencia, $sonda);
        } catch (\Throwable $e) {
            Log::warning('Falha ao reprocessar pendência', [
                'pendencia_id' => $pendencia->id,
                'fonte' => $pendencia->fonte,
                'erro' => $e->getMessage(),
            ]);
            $servico->reagendar($pendencia, $pendencia->ultimo_codigo, $e->getMessage());

            return false;
        }

        if ($this->entregou($pendencia)) {
            $servico->marcarEntregue($pendencia);
            $this->info("Entregue: #{$pendencia->id} ({$pendencia->fonte})");

            return true;
        }

        $servico->reagendar($pendencia, $pendencia->ultimo_codigo, $pendencia->ultima_mensagem);

        return false;
    }

    /**
     * A fonte saiu da lista de erros do resultado? É o mesmo sinal que a reconsulta manual usa —
     * `_fontes_erro` só perde a chave quando a fonte entrega de verdade.
     *
     * 🔴 E a AUSÊNCIA da chave não basta sozinha: este método decide um e-mail que diz "Resultado
     * disponível" e encerra a pendência para sempre. No lote 571 (2026-09-04) a `cnd_federal_direta`
     * voltou `retry`, não gravou `_fontes_erro` — o bloco não-vazio de tela enganava a marcação —
     * e o primeiro ciclo declarou entregue uma certidão que a Receita nunca emitiu. O buraco de
     * escrita foi fechado em `ProcessarConsultaJob`; aqui fica a segunda tranca, lida do
     * `_fontes_meta` que `gravar()` escreve a CADA tentativa: `retry`/`fatal` é não-entrega, doa a
     * quem doer o mapa de erros.
     */
    private function entregou(ConsultaPendencia $pendencia): bool
    {
        $coluna = $pendencia->alvo_tipo === 'cliente' ? 'cliente_id' : 'participante_id';

        $resultado = ConsultaResultado::where('consulta_lote_id', $pendencia->referencia_id)
            ->where($coluna, $pendencia->alvo_id)
            ->first();

        if ($resultado === null) {
            return false;
        }

        $dados = (array) $resultado->resultado_dados;
        $erros = (array) ($dados['_fontes_erro'] ?? []);

        if (array_key_exists($pendencia->fonte, $erros)) {
            return false;
        }

        // Sem entrada em `_fontes_meta` (linha antiga, ou fonte que o job nem chegou a executar
        // neste ciclo) não há o que corroborar — cai na leitura do mapa de erros, como antes.
        $status = ((array) ($dados['_fontes_meta'][$pendencia->fonte] ?? []))['status'] ?? null;

        return ! in_array($status, ['retry', 'fatal'], true);
    }

    /**
     * Um e-mail por (usuário, lote), listando todas as fontes que voltaram. Kit com 3 fontes
     * penduradas não pode virar 3 e-mails para a mesma pessoa no mesmo minuto.
     *
     * @param  \Illuminate\Support\Collection<int, ConsultaPendencia>  $resolvidas
     */
    private function notificar(\Illuminate\Support\Collection $resolvidas): void
    {
        $grupos = $resolvidas->groupBy(fn ($p) => $p->user_id.':'.$p->referencia_id);

        foreach ($grupos as $grupo) {
            $primeira = $grupo->first();
            $user = $primeira->user;

            if ($user === null) {
                continue;
            }

            try {
                // Fora de transação e em try/catch próprio: falha de e-mail nunca pode desfazer
                // a entrega já registrada (project-emails-transacionais).
                $user->notify(new ConsultaPendenteResolvida($grupo->values(), (int) $primeira->referencia_id));
                ConsultaPendencia::whereIn('id', $grupo->pluck('id'))->update(['notificada_em' => now()]);
            } catch (\Throwable $e) {
                Log::warning('Falha ao notificar pendências resolvidas', [
                    'user_id' => $user->id,
                    'lote_id' => $primeira->referencia_id,
                    'erro' => $e->getMessage(),
                ]);
            }
        }
    }
}

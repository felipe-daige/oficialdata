<?php

namespace App\Services\Consultas\Saude;

use App\Models\ConsultaLote;
use App\Models\ConsultaPendencia;
use App\Models\ConsultaResultado;
use App\Notifications\ConsultaPendenteResolvida;
use Illuminate\Support\Facades\Log;

/** O reteste e a decisão de entregar, reagendar ou estornar rodam juntos, inclusive na fila do parceiro. */
class ReprocessarPendencias
{
    public function __construct(private PendenciaService $servico, private PendenciaHandlerRegistry $handlers) {}

    public function processar(
        ConsultaPendencia $pendencia,
        bool $sonda = false,
    ): bool {
        $handler = $this->handlers->get($pendencia->tipo);

        if ($handler === null) {
            // Tipo sem handler registrado: não dá para reprocessar nem faz sentido segurar o
            // dinheiro do cliente por uma feature que não sabe se recuperar.
            $this->servico->estornar($pendencia, 'Reprocessamento indisponível para este tipo de consulta.');

            return false;
        }

        // 🔴 Lote apagado depois da pendura: `referencia_id` não tem FK, a linha sobrevive e o
        // handler volta sem rodar nada. Sem esta saída a órfã reagendava pela escada inteira (~63 h)
        // e seguia na tela como consulta pendurada de um lote que não existe (#60 e #62, 2026-09-24).
        if ($pendencia->tipo === ConsultaPendencia::TIPO_CONSULTA_CNPJ && $pendencia->lote === null) {
            $this->servico->estornar($pendencia, 'A consulta de origem foi removida, o valor foi devolvido ao seu saldo.');
            Log::warning("Órfã (lote removido), estornada: #{$pendencia->id} ({$pendencia->fonte})");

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
            $this->servico->reagendar($pendencia, $pendencia->ultimo_codigo, $e->getMessage());

            return false;
        }

        if ($this->entregou($pendencia)) {
            $this->servico->marcarEntregue($pendencia);
            Log::info("Entregue: #{$pendencia->id} ({$pendencia->fonte})");

            return true;
        }

        // 🔴 Falha CONCLUSIVA encerra agora — "não entregou" tinha um desfecho só, e era reagendar.
        // A classe `fatal` precisa de mão humana (param nosso errado, credencial vencida, documento
        // recusado): insistir não muda a resposta. Reagendar prendia o dinheiro do cliente pela
        // escada inteira (~63 h) e, a cada ciclo, entregava à sonda um alvo que nunca responderia —
        // foi o que manteve a CNDT fora da venda o dia 2026-09-14 todo, com 5 CNPJs de DV inválido.
        //
        // A tranca de origem é `ResultadoFonte::ehPenduravel()`, que não deixa mais `fatal` virar
        // pendência. Esta aqui cobre a pendência que NASCEU de `retry` e só depois passou a receber
        // `fatal` — a origem voltou, e voltou recusando.
        if ($this->falhouDeVez($pendencia)) {
            $this->servico->estornar(
                $pendencia,
                'A consulta não pode ser concluída sem correção, o valor foi devolvido ao seu saldo.',
            );
            Log::warning("Falha conclusiva, estornada: #{$pendencia->id} ({$pendencia->fonte})");

            return false;
        }

        // Relê: o job acabou de gravar o diagnóstico desta tentativa (via `pendurar()`). O objeto
        // em memória ainda carrega o da pendura original, e repassá-lo congelava a mensagem.
        $pendencia->refresh();
        $this->servico->reagendar($pendencia, $pendencia->ultimo_codigo, $pendencia->ultima_mensagem);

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
     * escrita foi fechado em `ProcessarConsultaJob`; a segunda tranca lê o `_fontes_meta` que
     * `gravar()` escreve a CADA tentativa: `retry`/`fatal` é não-entrega, doa a quem doer o mapa
     * de erros.
     *
     * A regra em si mora em {@see EntregaPendencia}, que lê o PAR de caminhos do produto — é onde
     * ela ganha teste direto, sem passar pelo job inteiro.
     */
    private function entregou(ConsultaPendencia $pendencia): bool
    {
        $dados = $this->dadosDoAlvo($pendencia);

        return $dados !== null && EntregaPendencia::entregou($dados, $pendencia->fonte);
    }

    /**
     * O reteste voltou `fatal`? Regra em {@see EntregaPendencia::falhouDeVez} — aqui só a leitura.
     *
     * Resultado ausente NÃO é falha conclusiva: significa que o job não chegou a gravar (fonte
     * cortada por breaker, alvo sem linha ainda). Encerrar aí devolveria o dinheiro sem nem ter
     * tentado, e a pendura existe justamente para tentar.
     */
    private function falhouDeVez(ConsultaPendencia $pendencia): bool
    {
        $dados = $this->dadosDoAlvo($pendencia);

        return $dados !== null && EntregaPendencia::falhouDeVez($dados, $pendencia->fonte);
    }

    /** @return array<string, mixed>|null */
    private function dadosDoAlvo(ConsultaPendencia $pendencia): ?array
    {
        $coluna = $pendencia->alvo_tipo === 'cliente' ? 'cliente_id' : 'participante_id';

        $resultado = ConsultaResultado::where('consulta_lote_id', $pendencia->referencia_id)
            ->where($coluna, $pendencia->alvo_id)
            ->first();

        return $resultado === null ? null : (array) $resultado->resultado_dados;
    }

    /**
     * Um e-mail por (usuário, lote), listando todas as fontes que voltaram. Kit com 3 fontes
     * penduradas não pode virar 3 e-mails para a mesma pessoa no mesmo minuto.
     *
     * @param  \Illuminate\Support\Collection<int, ConsultaPendencia>  $resolvidas
     */
    public function notificar(\Illuminate\Support\Collection $resolvidas): void
    {
        $grupos = $resolvidas->groupBy(fn ($p) => $p->user_id.':'.$p->referencia_id);

        foreach ($grupos as $grupo) {
            $primeira = $grupo->first();
            // Entrega recuperada conserva o canal original: API não envia e-mail nem WhatsApp.
            if ($primeira->lote?->origem === ConsultaLote::ORIGEM_API) {
                continue;
            }

            // Quem consultou, não o dono da conta: num assento os dois são pessoas diferentes.
            $user = \App\Support\Mail\DestinatarioConsulta::doLote((int) $primeira->referencia_id, $primeira->user);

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

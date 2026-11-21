<?php

namespace App\Console\Commands;

use App\Models\ConsultaLote;
use App\Services\Consultas\DesfechoLoteResolver;
use App\Services\Consultas\FecharLoteService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Fecha e marca como ERRO o lote de consulta preso em `pendente`/`processando` além da janela
 * prevista (`consultas.lote.stale_minutos`).
 *
 * 🔴 Por que existe: o lote só fecha pelo `finally` do `Bus::batch`. Worker reciclado no meio do
 * lote, job sem tentativa restante ou exceção fora do try derrubam esse callback — e aí o lote
 * fica ABERTO para sempre. O cliente pagou, o card diz "Aguardando resultados" indefinidamente e
 * o estorno do que não entregou nunca roda, porque quem estorna é justamente o fechamento.
 *
 * A ordem importa e não é intercambiável:
 *   1. `FecharLoteService::fechar()` primeiro — é ele que soma o estorno por fonte e aplica a
 *      rede do "cobrou e não entregou nada". Marcar `erro` antes faria o guard `$jaFechado`
 *      pular o estorno e o dinheiro ficaria retido.
 *   2. `status = erro` depois, para a tela e o filtro dizerem a verdade e para o lote sair da
 *      contagem de consultas gratuitas (`ConsultaLote::scopeGratuitos` exclui ERRO).
 */
class ExpirarLotesTravadosCommand extends Command
{
    protected $signature = 'consultas:expirar-travados {--dry-run : Apenas lista o que seria expirado}';

    protected $description = 'Fecha (com estorno) e marca como erro lotes de consulta presos além da janela prevista';

    public function handle(DesfechoLoteResolver $desfecho, FecharLoteService $fechar): int
    {
        $janela = $desfecho->janelaMinutos();

        $travados = ConsultaLote::query()
            ->whereIn('status', [ConsultaLote::STATUS_PENDENTE, ConsultaLote::STATUS_PROCESSANDO])
            ->where('created_at', '<', now()->subMinutes($janela))
            ->orderBy('id')
            ->get()
            // A busca nacional tem janela própria, maior (`DesfechoLoteResolver::janelaMinutosDe`).
            ->filter(fn (ConsultaLote $lote) => $desfecho->expirado($lote))
            ->values();

        if ($travados->isEmpty()) {
            $this->info("Nenhum lote travado além de {$janela} min.");

            return self::SUCCESS;
        }

        foreach ($travados as $lote) {
            if ($this->option('dry-run')) {
                $this->line("[dry-run] lote #{$lote->id} · {$lote->status} · aberto desde {$lote->created_at}");

                continue;
            }

            // A janela DO LOTE: a busca nacional tem a dela (90 min), e a mensagem dizia 20.
            $janelaLote = $desfecho->janelaMinutosDe($lote);

            try {
                $fechar->fechar($lote->id, resumo: [
                    'engine' => 'laravel',
                    'origem' => 'expiracao',
                    'janela_minutos' => $janelaLote,
                ]);
            } catch (\Throwable $e) {
                // Fechar é o passo que mexe em dinheiro: se ele falha, o lote NÃO é marcado como
                // erro — fica travado e a próxima passada tenta de novo. Marcar aqui esconderia
                // um estorno que nunca aconteceu.
                Log::error('consulta: falha ao fechar lote travado', [
                    'consulta_lote_id' => $lote->id,
                    'erro' => $e->getMessage(),
                ]);
                $this->error("lote #{$lote->id}: {$e->getMessage()}");

                continue;
            }

            $lote->forceFill([
                'status' => ConsultaLote::STATUS_ERRO,
                'error_code' => 'lote_expirado',
                'error_message' => "O lote não teve retorno dentro de {$janelaLote} minutos e foi encerrado.",
            ])->save();

            Log::warning('consulta: lote expirado por falta de retorno', [
                'consulta_lote_id' => $lote->id,
                'user_id' => $lote->user_id,
                'aberto_desde' => (string) $lote->created_at,
                'janela_minutos' => $janelaLote,
            ]);

            $this->warn("lote #{$lote->id} expirado (aberto desde {$lote->created_at})");
        }

        $this->info('Lotes avaliados: '.$travados->count());

        return self::SUCCESS;
    }
}

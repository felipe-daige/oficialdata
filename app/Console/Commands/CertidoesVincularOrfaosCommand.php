<?php

namespace App\Console\Commands;

use App\Models\Certidao;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Services\Consultas\ResultadoDetalhePresenter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Dá um LOTE a pedidos de certidão que concluíram sem nenhum — para o documento aparecer no
 * histórico de consultas, e não só em Meus Arquivos e na ficha do alvo.
 *
 * 🔴 Por que existe: `consulta:smoke-fonte --registrar-pedido` cria o `CertidaoPedido` mas passa
 * `loteId = null` de propósito (o smoke não cobra, então não há o que estornar). O documento é
 * emitido de verdade, entra em `certidoes` e é arquivado — mas `/app/consulta/historico` lista
 * LOTES, então a certidão fica invisível justamente na tela onde o cliente procura o que comprou.
 * Vale para todo smoke de 2 etapas, e também para pedido cujo lote foi apagado depois.
 *
 * 💰 **O lote nasce com `creditos_cobrados = 0` e NÃO gera lançamento no ledger.** O que ele
 * registra é que a consulta ACONTECEU (a origem foi chamada, o documento veio), não que o usuário
 * pagou por ela — inventar cobrança retroativa mentiria no extrato e no relatório de consumo.
 *
 * Um lote por (usuário × alvo), agrupando as certidões daquele alvo, que é como o card do
 * histórico é lido. Idempotente: pedido já com lote é ignorado.
 *
 *   php artisan certidoes:vincular-orfaos --user=1            # ensaio (não grava)
 *   php artisan certidoes:vincular-orfaos --user=1 --aplicar
 */
class CertidoesVincularOrfaosCommand extends Command
{
    protected $signature = 'certidoes:vincular-orfaos'
        .' {--user= : restringe a um usuário}'
        .' {--aplicar : grava (sem isto é ENSAIO, só mostra o que faria)}';

    protected $description = 'Cria lote (sem cobrança) para certidões concluídas cujo pedido ficou sem lote';

    public function handle(ResultadoDetalhePresenter $presenter): int
    {
        $pedidos = CertidaoPedido::query()
            ->whereNull('consulta_lote_id')
            ->whereIn('estado', [CertidaoPedido::DISPONIVEL, CertidaoPedido::BAIXADA])
            ->when($this->option('user'), fn ($q, $u) => $q->where('user_id', (int) $u))
            ->orderBy('user_id')
            ->get();

        if ($pedidos->isEmpty()) {
            $this->info('Nenhum pedido concluído sem lote.');

            return self::SUCCESS;
        }

        $aplicar = (bool) $this->option('aplicar');
        $criados = 0;

        // Agrupa por usuário + alvo: o card do histórico é lido por alvo, e um lote por certidão
        // encheria a lista com cinco linhas do mesmo pedido.
        foreach ($pedidos->groupBy(fn (CertidaoPedido $p) => $p->user_id.'|'.$p->alvo_tipo.'|'.$p->alvo_documento) as $chave => $grupo) {
            [$userId, $alvoTipo, $documento] = explode('|', (string) $chave);
            $primeiro = $grupo->first();

            $tipos = $grupo->pluck('tipo')->unique()->values();
            $this->line(sprintf(
                '%s · %s (%s): %d certidão(ões) — %s',
                $aplicar ? 'VINCULANDO' : 'ensaio',
                $documento,
                $alvoTipo,
                $grupo->count(),
                $tipos->implode(', '),
            ));

            if (! $aplicar) {
                continue;
            }

            DB::transaction(function () use ($grupo, $userId, $alvoTipo, $tipos, $primeiro, $presenter, &$criados) {
                $lote = ConsultaLote::create([
                    'user_id' => (int) $userId,
                    'status' => 'concluido',
                    'total_participantes' => 1,
                    // Sem cobrança: o valor não saiu do saldo deste usuário (ver docblock).
                    'creditos_cobrados' => 0,
                    'fontes_selecionadas' => $tipos->all(),
                    'resultado_resumo' => [
                        'modo' => 'avulsa_fontes',
                        'engine' => 'laravel',
                        // Marca a origem para quem for auditar o extrato e não achar o débito.
                        'origem' => 'certidao_sem_lote',
                    ],
                    'processado_em' => $primeiro->concluido_em ?? $primeiro->updated_at,
                    'created_at' => $primeiro->solicitado_em ?? $primeiro->created_at,
                ]);

                // Bloco por fonte no MESMO shape que o presenter consome: quem monta é o registro
                // canônico, a mesma fonte única da ficha do alvo.
                $dados = ['consultas_realizadas' => $tipos->all()];
                foreach ($grupo as $pedido) {
                    $registro = Certidao::where('user_id', $pedido->user_id)
                        ->where('tipo', $pedido->tipo)
                        ->where('alvo_documento', $pedido->alvo_documento)
                        ->first();

                    if ($registro !== null) {
                        $dados[$pedido->tipo] = $presenter->blocoDoRegistro($registro);
                    }

                    $pedido->update(['consulta_lote_id' => $lote->id]);
                }

                ConsultaResultado::create([
                    'consulta_lote_id' => $lote->id,
                    'cliente_id' => $alvoTipo === 'cliente' ? $primeiro->cliente_id : null,
                    'participante_id' => $alvoTipo === 'participante' ? $primeiro->participante_id : null,
                    'resultado_dados' => $dados,
                    'status' => ConsultaResultado::STATUS_SUCESSO,
                    'consultado_em' => $primeiro->concluido_em ?? $primeiro->updated_at,
                ]);

                $criados++;
                $this->info("  ✓ lote #{$lote->id} criado (sem cobrança) com {$grupo->count()} certidão(ões).");
            });
        }

        $this->newLine();
        $aplicar
            ? $this->info("{$criados} lote(s) criado(s). Nenhum débito lançado no ledger.")
            : $this->warn('ENSAIO — nada gravado. Repita com --aplicar.');

        return self::SUCCESS;
    }
}

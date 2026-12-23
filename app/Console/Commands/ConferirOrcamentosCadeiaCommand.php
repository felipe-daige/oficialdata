<?php

namespace App\Console\Commands;

use App\Jobs\AndarCadeiaDominialJob;
use App\Jobs\QuitarCadeiaDominialJob;
use App\Models\CertidaoPedido;
use App\Services\Consultas\Cartorio\CadeiaDominialRobo;
use App\Services\Consultas\Cartorio\OrcamentoCadeiaDominial as O;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresCadeiaDominialFonte as Fonte;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Anda a cadeia dominial fora do sweep de emissão (docs/provedores/onr/cadeia-dominial.md): pedido
 * R$ 0 pendente, orçamento no carrinho, vencimento e lembrete, e a quitação reagendada. Nenhum
 * passo aqui paga: a quitação só sai pelo job, com a autorização gravada por ele.
 */
class ConferirOrcamentosCadeiaCommand extends Command
{
    protected $signature = 'onr:conferir-orcamentos';

    protected $description = 'Cadeia dominial: pedido, orçamento, prazo e quitação reagendada';

    public function handle(CadeiaDominialRobo $robo, O $orcamento): int
    {
        if (! Fonte::habilitada()) {
            return self::SUCCESS;
        }

        CertidaoPedido::where('tipo', Fonte::CHAVE)->whereIn('estado', O::PREVIOS)->orderBy('id')
            ->each(function (CertidaoPedido $p) use ($robo, $orcamento) {
                $c = (array) $p->correlacao;
                if ($c['cadeia_conferencia_humana'] ?? false) {
                    return;
                }
                if ($p->estado === O::COTANDO) {
                    $acao = isset($c['numero_pedido']) ? 'carrinho' : 'pedir';
                    if ($acao === 'pedir' && (int) ($c['pedido_tentativas'] ?? 0) >= CadeiaDominialRobo::MAX_TENTATIVAS_PEDIDO) {
                        return;
                    }
                    $this->despachar($p, $acao, fn () => AndarCadeiaDominialJob::dispatch($p->id, $acao)->onQueue($p->filaParceiro() ?? 'rpa'));

                    return;
                }
                if ($p->estado === O::AGUARDA) {
                    $vence = Carbon::parse($c['orcamento']['vence_em']);
                    if (now()->gte($vence)) {
                        $orcamento->expirar($p);
                    } elseif (now()->gte($vence->copy()->subDay())) {
                        $robo->avisar($p, 'lembrete');
                    }

                    return;
                }
                // QUITANDO: reagendada pelo robô, ou job perdido antes de qualquer tentativa.
                if (isset($c['quitar_em_voo'])) {
                    return; // um job já está com o pedido; reserva velha é tratada pelo próprio job
                }
                $proxima = $c['quitar_proxima_em'] ?? null;
                $perdido = (int) ($c['quitar_tentativas'] ?? 0) === 0 && now()->gte(Carbon::parse($c['aprovado_em'])->addMinutes(30));
                if (($proxima !== null && now()->gte(Carbon::parse($proxima))) || $perdido) {
                    $this->despachar($p, 'quitar', fn () => QuitarCadeiaDominialJob::dispatch($p->id)->onQueue($p->filaParceiro() ?? 'rpa'));
                }
            });

        return self::SUCCESS;
    }

    /** Um job por pedido e ação a cada 20 min (a fila `rpa` tem 3 workers; a reserva do pedido é a trava real). */
    private function despachar(CertidaoPedido $p, string $acao, \Closure $dispatch): void
    {
        if (Cache::add("cadeia:{$p->id}:{$acao}", 1, now()->addMinutes(20))) {
            $dispatch();
        }
    }
}

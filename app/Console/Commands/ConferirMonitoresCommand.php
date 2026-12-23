<?php

namespace App\Console\Commands;

use App\Jobs\AndarMonitorRegistralJob;
use App\Models\CertidaoPedido;
use App\Services\Consultas\Cartorio\MonitorRegistral as M;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Rede de segurança do monitor registral: cotação sem resposta, envio que não terminou e o acompanhamento dos
 * monitores ativos. Nenhum passo aqui paga. Ignora o portão de propósito: fechar a venda não pode abandonar
 * quem já pagou.
 */
class ConferirMonitoresCommand extends Command
{
    protected $signature = 'onr:conferir-monitores';

    protected $description = 'Monitor registral: cotação sem resposta, envio em dúvida e status dos monitores ativos';

    private const COTACAO_SEM_RESPOSTA_MIN = 15;

    public function handle(M $pedidos): int
    {
        CertidaoPedido::where('tipo', M::TIPO)->whereIn('estado', [M::COTANDO, M::ENVIANDO, M::ATIVO])->orderBy('id')
            ->each(function (CertidaoPedido $p) use ($pedidos) {
                $c = (array) $p->correlacao;
                if ($p->estado === M::COTANDO) {
                    if ($p->created_at->lte(now()->subMinutes(self::COTACAO_SEM_RESPOSTA_MIN))) {
                        $pedidos->falharCotacao($p, 'A cotação não respondeu. Nada foi cobrado; tente de novo.');
                    }

                    return;
                }
                if ($p->estado === M::ENVIANDO) {
                    // Esperando crédito nosso no ONR não é envio perdido: quem cuida é `onr:retomar-espera-caixa`.
                    if (\App\Services\Consultas\Cartorio\EsperaCaixaOnr::aguardando($p)) {
                        return;
                    }
                    $quando = $c['reconciliar_em'] ?? $c['confirmado_em'] ?? null;
                    if (! ($c['mr_conferencia_humana'] ?? false) && $quando !== null
                        && Carbon::parse($quando)->addMinutes(($c['mr_fase'] ?? '') === 'preparacao' ? 30 : 0)->isPast()) {
                        AndarMonitorRegistralJob::dispatch($p->id, 'reconciliar')->onQueue($p->filaParceiro() ?? 'rpa');
                    }

                    return;
                }
                if ($p->proxima_verificacao_em === null || $p->proxima_verificacao_em->isPast()) {
                    AndarMonitorRegistralJob::dispatch($p->id, 'acompanhar')->onQueue($p->filaParceiro() ?? 'rpa');
                }
            });

        return self::SUCCESS;
    }
}

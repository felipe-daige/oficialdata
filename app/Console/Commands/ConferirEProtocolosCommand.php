<?php

namespace App\Console\Commands;

use App\Jobs\AndarEProtocoloJob;
use App\Models\CertidaoPedido;
use App\Services\Consultas\Cartorio\EProtocolo as E;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Rede de segurança do e-Protocolo: cotação sem resposta, envio que não terminou e a leitura da situação dos protocolados. Nenhum passo aqui paga. Ignora o
 * portão de propósito: fechar a venda não pode abandonar quem já pagou.
 */
class ConferirEProtocolosCommand extends Command
{
    protected $signature = 'onr:conferir-eprotocolos';

    protected $description = 'e-Protocolo: cotação sem resposta, envio em dúvida e situação dos protocolados';

    private const COTACAO_SEM_RESPOSTA_MIN = 20;

    public function handle(E $pedidos): int
    {
        CertidaoPedido::where('tipo', E::TIPO)->whereIn('estado', [E::COTANDO, E::ENVIANDO, E::PROTOCOLADO])->orderBy('id')
            ->each(function (CertidaoPedido $p) use ($pedidos) {
                $c = (array) $p->correlacao;
                if ($p->estado === E::COTANDO) {
                    if ($p->created_at->lte(now()->subMinutes(self::COTACAO_SEM_RESPOSTA_MIN))) {
                        $pedidos->falharCotacao($p, 'A preparação no ONR não respondeu. Nada foi cobrado; tente de novo.');
                    }

                    return;
                }
                if ($p->estado === E::PROTOCOLADO) {
                    // Reagenda já ao despachar: com a fila cheia, a mesma leitura não sai duas vezes.
                    if (! ($c['ep_final'] ?? false) && ($p->proxima_verificacao_em === null || $p->proxima_verificacao_em->isPast())) {
                        $p->update(['proxima_verificacao_em' => now()->addMinutes(30)]);
                        AndarEProtocoloJob::dispatch($p->id, 'acompanhar')->onQueue($p->filaParceiro() ?? 'rpa');
                    }

                    return;
                }
                // Esperando crédito nosso no ONR não é envio perdido: quem cuida é `onr:retomar-espera-caixa`.
                if (\App\Services\Consultas\Cartorio\EsperaCaixaOnr::aguardando($p)) {
                    return;
                }
                $quando = $c['reconciliar_em'] ?? $c['confirmado_em'] ?? null;
                if (! ($c['ep_conferencia_humana'] ?? false) && $quando !== null
                    && Carbon::parse($quando)->addMinutes(($c['ep_fase'] ?? '') === 'preparacao' ? 30 : 0)->isPast()) {
                    AndarEProtocoloJob::dispatch($p->id, 'reconciliar')->onQueue($p->filaParceiro() ?? 'rpa');
                }
            });

        return self::SUCCESS;
    }
}

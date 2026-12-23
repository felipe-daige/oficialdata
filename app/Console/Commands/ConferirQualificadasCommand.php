<?php

namespace App\Console\Commands;

use App\Jobs\AndarPesquisaQualificadaJob;
use App\Models\CertidaoPedido;
use App\Services\Consultas\Cartorio\PesquisaQualificada as Q;
use App\Services\Consultas\Cartorio\PesquisaQualificadaRobo;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Rede de segurança da pesquisa qualificada (docs/provedores/onr/f4-f5-multi-uf-e-qualificada.md): job
 * perdido, worker reiniciado ou exceção não podem deixar um pedido pago parado. Nenhum passo aqui paga.
 * Ignora o portão de propósito: fechar a venda não pode abandonar quem já pagou.
 */
class ConferirQualificadasCommand extends Command
{
    protected $signature = 'onr:conferir-qualificadas';

    protected $description = 'Pesquisa qualificada: envio em dúvida, envio que não começou e cotação sem resposta';

    /** Envio confirmado que não saiu da preparação: o pior caso do job é ~9 min mais a fila. */
    private const ENVIO_PERDIDO_MIN = 30;

    public function handle(PesquisaQualificadaRobo $robo, Q $pedidos): int
    {
        CertidaoPedido::where('tipo', Q::TIPO)->whereIn('estado', [Q::COTANDO, Q::ENVIANDO, Q::AGUARDA])->orderBy('id')
            ->each(function (CertidaoPedido $p) use ($robo, $pedidos) {
                $c = (array) $p->correlacao;
                if ($p->estado === Q::COTANDO) {
                    if ($p->created_at->lte(now()->subMinutes(Q::COTACAO_SEM_RESPOSTA_MIN))) {
                        $pedidos->falharCotacao($p, 'A cotação não respondeu. Nada foi cobrado; tente de novo.');
                    }

                    return;
                }
                if ($p->estado === Q::AGUARDA) {
                    // Situação no ONR (07/12/2026). Reagenda já ao despachar: com a fila cheia, a mesma leitura não sai duas vezes.
                    if (! ($c['qualif_final'] ?? false) && ($p->proxima_verificacao_em === null || $p->proxima_verificacao_em->isPast())) {
                        $p->update(['proxima_verificacao_em' => now()->addMinutes(30)]);
                        AndarPesquisaQualificadaJob::dispatch($p->id, 'acompanhar')->onQueue($p->filaParceiro() ?? 'rpa');
                    }

                    return;
                }
                if (($c['qualif_fase'] ?? '') === 'preparacao') {
                    // Esperando crédito nosso no ONR não é envio perdido: quem cuida é `onr:retomar-espera-caixa`.
                    if (\App\Services\Consultas\Cartorio\EsperaCaixaOnr::aguardando($p)) {
                        return;
                    }
                    if (Carbon::parse($c['confirmado_em'])->lte(now()->subMinutes(self::ENVIO_PERDIDO_MIN))) {
                        $robo->envioPerdido($p);
                    }

                    return;
                }
                if (! ($c['qualif_conferencia_humana'] ?? false) && isset($c['reconciliar_em'])
                    && now()->gte(Carbon::parse($c['reconciliar_em']))
                    && Cache::add(PesquisaQualificadaRobo::chaveVarredura($p->id), 1, now()->addMinutes(10))) {
                    AndarPesquisaQualificadaJob::dispatch($p->id, 'reconciliar')->onQueue($p->filaParceiro() ?? 'rpa');
                }
            });

        return self::SUCCESS;
    }
}

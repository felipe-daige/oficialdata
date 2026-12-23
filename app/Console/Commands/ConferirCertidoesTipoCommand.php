<?php

namespace App\Console\Commands;

use App\Jobs\AndarCertidaoRiTipoJob;
use App\Models\CertidaoPedido;
use App\Services\Consultas\Cartorio\CertidaoRiTipoPedido as Q;
use App\Services\Consultas\Cartorio\CertidaoRiTipoRobo;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Rede de segurança das certidões por tipo (docs/provedores/onr/produtos-novos.md): job
 * perdido, worker reiniciado ou exceção não podem deixar um pedido pago parado. Nenhum passo aqui paga.
 * Ignora o portão de propósito: fechar a venda não pode abandonar quem já pagou.
 */
class ConferirCertidoesTipoCommand extends Command
{
    protected $signature = 'onr:conferir-certidoes-tipo';

    protected $description = 'Certidões por tipo: envio em dúvida, envio que não começou e cotação sem resposta';

    /** Envio confirmado que não saiu da preparação: o pior caso do job é ~9 min mais a fila. */
    private const ENVIO_PERDIDO_MIN = 30;

    public function handle(CertidaoRiTipoRobo $robo, Q $pedidos): int
    {
        CertidaoPedido::whereIn('tipo', Q::tipos())->whereIn('estado', [Q::COTANDO, Q::ENVIANDO])->orderBy('id')
            ->each(function (CertidaoPedido $p) use ($robo, $pedidos) {
                $c = (array) $p->correlacao;
                if ($p->estado === Q::COTANDO) {
                    if ($p->created_at->lte(now()->subMinutes(Q::COTACAO_SEM_RESPOSTA_MIN))) {
                        $pedidos->falharCotacao($p, 'A cotação não respondeu. Nada foi cobrado; tente de novo.');
                    }

                    return;
                }
                if (($c['ctipo_fase'] ?? '') === 'preparacao') {
                    // Esperando crédito nosso no ONR não é envio perdido: quem cuida é `onr:retomar-espera-caixa`.
                    if (\App\Services\Consultas\Cartorio\EsperaCaixaOnr::aguardando($p)) {
                        return;
                    }
                    if (Carbon::parse($c['confirmado_em'])->lte(now()->subMinutes(self::ENVIO_PERDIDO_MIN))) {
                        $robo->envioPerdido($p);
                    }

                    return;
                }
                if (! ($c['ctipo_conferencia_humana'] ?? false) && isset($c['reconciliar_em'])
                    && now()->gte(Carbon::parse($c['reconciliar_em']))
                    && Cache::add(CertidaoRiTipoRobo::chaveVarredura($p->id), 1, now()->addMinutes(10))) {
                    AndarCertidaoRiTipoJob::dispatch($p->id, 'reconciliar')->onQueue($p->filaParceiro() ?? 'rpa');
                }
            });

        return self::SUCCESS;
    }
}

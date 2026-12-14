<?php

namespace App\Console\Commands;

use App\Models\FichaPedido;
use App\Models\MercadoPagoPayment;
use App\Models\User;
use App\Notifications\Ficha\ResumoAdminFichaNotification;
use App\Services\Ficha\AdminFontesFicha;
use App\Services\Ficha\AdminPedidosFicha;
use App\Services\Ficha\CompradorFicha;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

class ResumoAdminFichaCommand extends Command
{
    protected $signature = 'ficha:resumo-admin';

    protected $description = 'Envia o resumo de ontem aos admins da Ficha do Imóvel';

    public function handle(AdminPedidosFicha $pedidos, AdminFontesFicha $fontes): int
    {
        if (config('app.papel') !== 'ficha') {
            return self::SUCCESS;
        }

        $hoje = CarbonImmutable::today(AdminPedidosFicha::FUSO);
        $ontem = $hoje->subDay();
        $inicio = $ontem->utc();
        $fim = $hoje->utc();
        $vendas = FichaPedido::vendas()->where('pago_em', '>=', $inicio)->where('pago_em', '<', $fim)
            ->toBase()->selectRaw('count(*) as pedidos, coalesce(sum(valor), 0) as valor')->first();
        $contas = User::where('origem_cadastro', CompradorFicha::ORIGEM);
        $novas = (clone $contas)->where('created_at', '>=', $inicio)->where('created_at', '<', $fim)->count();
        $fila = $pedidos->fila()->count();
        $fora = count($fontes->produtosFora());

        if ((int) $vendas->pedidos === 0 && $novas === 0 && $fila === 0 && $fora === 0) {
            return self::SUCCESS;
        }

        $pix = MercadoPagoPayment::query()->join('ficha_pedidos', 'ficha_pedidos.pagamento_id', '=', 'mercado_pago_payments.id')
            ->where('payment_method', 'pix')->where('tipo', 'avulso')->toBase();
        $gerados = (clone $pix)->where('mercado_pago_payments.created_at', '>=', $inicio)->where('mercado_pago_payments.created_at', '<', $fim)->count();
        $pagos = $pix->where('credited_at', '>=', $inicio)->where('credited_at', '<', $fim)->count();

        $admins = $contas->where('is_admin', true)->whereNull('bloqueado_em')->whereRaw("trim(email) <> ''")->get();
        Notification::send($admins, new ResumoAdminFichaNotification(
            $ontem->format('d/m/Y'), (int) $vendas->pedidos, (float) $vendas->valor, $gerados, $pagos, $novas, $fila, $fora,
        ));

        return self::SUCCESS;
    }
}

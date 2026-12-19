<?php

namespace App\Services\Ficha;

use App\Models\FichaPedido;
use App\Models\MercadoPagoPayment;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Relatorios\RelatorioPedidoService;
use App\Support\Ficha\PeriodoAdminFicha;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

class AdminDinheiroFicha
{
    public const PERIODOS = ['hoje' => 'Hoje', '7' => '7 dias', 'mes' => 'Este mês', 'mes-passado' => 'Mês passado'];

    public function recebimentosPorPlano(): Collection
    {
        return MercadoPagoPayment::query()
            ->join('users', 'users.id', '=', 'mercado_pago_payments.user_id')
            ->where('users.origem_cadastro', CompradorFicha::ORIGEM)
            ->where('tipo', 'subscription')->where('gateway', MercadoPagoPayment::GATEWAY_ASAAS)
            ->whereIn('pacote', AssinaturaFicha::PLANOS)->whereNotNull('credited_at')
            ->selectRaw('pacote, count(*) as cobrancas, sum(valor) as recebido')
            ->groupBy('pacote')->toBase()->get()->keyBy('pacote');
    }

    public function relatorio(string $periodo): array
    {
        [$inicio, $fim] = PeriodoAdminFicha::janela($periodo);
        $janela = [$inicio->utc(), $fim->utc()];
        $recebimentos = MercadoPagoPayment::query()
            ->join('users', 'users.id', '=', 'mercado_pago_payments.user_id')
            ->where('users.origem_cadastro', CompradorFicha::ORIGEM)
            ->where('credited_at', '>=', $janela[0])->where('credited_at', '<', $janela[1])->toBase();
        $pix = (clone $recebimentos)->join('ficha_pedidos', 'ficha_pedidos.pagamento_id', '=', 'mercado_pago_payments.id')
            ->where('tipo', 'avulso')->where('payment_method', 'pix');
        // O pacote congela o plano desta cobrança. A assinatura pode trocar de plano depois.
        $planos = (clone $recebimentos)->where('tipo', 'subscription')
            ->where('gateway', MercadoPagoPayment::GATEWAY_ASAAS)->whereIn('pacote', AssinaturaFicha::PLANOS);
        $vendas = FichaPedido::vendas()->where('pago_em', '>=', $janela[0])->where('pago_em', '<', $janela[1])->toBase();
        $estornos = SaldoTransacao::query()->join('ficha_pedidos', 'ficha_pedidos.id', '=', 'credit_transactions.source_id')
            ->where('source_type', (new FichaPedido)->getMorphClass())->where('type', RelatorioPedidoService::TIPO_ESTORNO)
            ->where('credit_transactions.created_at', '>=', $janela[0])->where('credit_transactions.created_at', '<', $janela[1])->toBase();

        $porProduto = $this->agregar(clone $pix, 'ficha_pedidos.produto', 'sum(mercado_pago_payments.valor) as pix')
            ->concat($this->agregar(clone $vendas, 'produto', 'count(*) as pedidos, sum(emolumento) as cartorio'))
            ->concat($this->agregar(clone $estornos, 'produto', 'sum(amount) as devolvido'));
        $produtos = $this->somar($porProduto)->sortByDesc('pix');

        $dia = fn (string $coluna) => "({$coluna} at time zone 'UTC' at time zone '".AdminPedidosFicha::FUSO."')::date";
        $porDia = $this->agregar($pix, $dia('credited_at'), 'sum(mercado_pago_payments.valor) as pix')
            ->concat($this->agregar($planos, $dia('credited_at'), 'sum(mercado_pago_payments.valor) as planos'))
            ->concat($this->agregar($vendas, $dia('pago_em'), 'count(*) as pedidos, sum(emolumento) as cartorio'))
            ->concat($this->agregar($estornos, $dia('credit_transactions.created_at'), 'sum(amount) as devolvido'));
        $dias = $this->somar($porDia)->sortKeys();
        $totais = $this->totais($dias);
        $saldo = User::where('origem_cadastro', CompradorFicha::ORIGEM)->toBase()
            ->selectRaw('coalesce(sum(credits), 0) as total, coalesce(sum(credito_campanha_restante), 0) as plano')->first();

        return compact('periodo', 'inicio', 'fim', 'dias', 'produtos', 'totais', 'saldo');
    }

    private function agregar(Builder $consulta, string $grupo, string $totais): Collection
    {
        return $consulta->selectRaw("{$grupo} as grupo, {$totais}")->groupBy('grupo')->get();
    }

    private function somar(Collection $linhas): Collection
    {
        return $linhas->groupBy('grupo')->map(fn (Collection $grupo) => $this->totais($grupo));
    }

    private function totais(Collection $linhas): array
    {
        $pix = round($linhas->sum('pix'), 2);
        $planos = round($linhas->sum('planos'), 2);
        $cartorio = round($linhas->sum('cartorio'), 2);
        $devolvido = round($linhas->sum('devolvido'), 2);
        $pedidos = (int) $linhas->sum('pedidos');
        $recebido = round($pix + $planos, 2);
        $nosso = round($recebido - $cartorio - $devolvido, 2);

        return compact('pix', 'planos', 'cartorio', 'devolvido', 'pedidos', 'recebido', 'nosso');
    }
}

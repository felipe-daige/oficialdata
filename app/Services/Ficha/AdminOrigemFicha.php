<?php

namespace App\Services\Ficha;

use App\Models\FichaPedido;
use App\Models\User;
use App\Support\Cadastro\OrigemUtm;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class AdminOrigemFicha
{
    public const PERIODOS = [
        'hoje' => 'Hoje',
        '7' => '7 dias',
        '30' => '30 dias',
        'mes' => 'Este mês',
        'mes-passado' => 'Mês passado',
    ];

    public function relatorio(string $periodo, bool $soSemCompra): array
    {
        [$inicio, $fim] = $this->janela($periodo);
        $origemPedido = $this->origemPedido();
        $pedidos = FichaPedido::query()->join('users as titular', 'titular.id', '=', 'ficha_pedidos.user_id')
            ->where('titular.origem_cadastro', CompradorFicha::ORIGEM);
        // O orçamento da cadeia pode virar Pix bem depois de o pedido nascer.
        $pix = (clone $pedidos)->join('mercado_pago_payments as pix', 'pix.id', '=', 'ficha_pedidos.pagamento_id')
            ->where('pix.created_at', '>=', $inicio)->where('pix.created_at', '<', $fim);
        $receita = (clone $pedidos)->vendas()->where('pago_em', '>=', $inicio)->where('pago_em', '<', $fim);
        $contas = User::where('origem_cadastro', CompradorFicha::ORIGEM)
            ->where('created_at', '>=', $inicio)->where('created_at', '<', $fim);

        $campanhas = $this->agrupar($contas, 'origem_utm', 'count(*) as contas')
            ->concat($this->agrupar(clone $pix, $origemPedido, 'count(*) as pix_gerados, count(pix.credited_at) as pix_pagos'))
            ->concat($this->agrupar($receita, $origemPedido, 'sum(valor - emolumento - coalesce(devolvido, 0)) as receita'))
            ->groupBy(fn ($grupo) => json_encode([$grupo['fonte'], $grupo['campanha']]))
            ->map(function (Collection $linhas) {
                $grupo = $linhas->reduce(fn (array $dados, array $linha) => array_replace($dados, $linha),
                    ['contas' => 0, 'pix_gerados' => 0, 'pix_pagos' => 0, 'receita' => 0]);

                return $grupo + [
                    'conversao' => $grupo['pix_gerados'] > 0 ? 100 * $grupo['pix_pagos'] / $grupo['pix_gerados'] : null,
                ];
            })
            ->sortBy([['receita', 'desc'], ['pix_gerados', 'desc'], ['contas', 'desc'], ['fonte', 'asc'], ['campanha', 'asc']])->values();

        $compraPosterior = FichaPedido::query()->from('ficha_pedidos as seguinte')->vendas()->selectRaw('1')
            ->whereColumn('seguinte.user_id', 'ficha_pedidos.user_id')
            ->whereColumn('seguinte.created_at', '>', 'ficha_pedidos.created_at')->toBase();
        $desistiram = $pix->where('ficha_pedidos.status', FichaPedido::EXPIRADO)->whereNull('pix.credited_at')
            ->when($soSemCompra, fn (Builder $q) => $q->whereNotExists($compraPosterior))
            ->select('ficha_pedidos.id', 'ficha_pedidos.produto', 'ficha_pedidos.valor', 'titular.email as email', 'pix.created_at as pix_em')
            ->selectRaw($this->camposOrigem($origemPedido))
            ->selectRaw('exists ('.$compraPosterior->toSql().') as comprou_depois', $compraPosterior->getBindings())
            ->withCasts(['pix_em' => 'datetime', 'comprou_depois' => 'boolean'])
            ->orderByDesc('pix.created_at')->orderByDesc('ficha_pedidos.id')->paginate(25)
            ->appends(['periodo' => $periodo] + ($soSemCompra ? ['sem_compra' => 1] : []));

        return compact('periodo', 'soSemCompra', 'campanhas', 'desistiram');
    }

    private function janela(string $periodo): array
    {
        $hoje = CarbonImmutable::now(AdminPedidosFicha::FUSO)->startOfDay();
        $inicio = match ($periodo) {
            'hoje' => $hoje,
            '7' => $hoje->subDays(6),
            'mes' => $hoje->startOfMonth(),
            'mes-passado' => $hoje->startOfMonth()->subMonth(),
            default => $hoje->subDays(29),
        };
        $fim = $periodo === 'mes-passado' ? $hoje->startOfMonth() : $hoje->addDay();

        return [$inicio->utc(), $fim->utc()];
    }

    private function origemPedido(): string
    {
        // Somente as chaves do catálogo, todas constantes; cadastro=google não é atribuição.
        $chaves = implode(', ', array_map(fn (string $chave) => "'{$chave}'", OrigemUtm::CHAVES));

        return "case when jsonb_exists_any(ficha_pedidos.dados->'origem', array[{$chaves}])
            then ficha_pedidos.dados->'origem' else titular.origem_utm end";
    }

    private function camposOrigem(string $origem): string
    {
        return "nullif(btrim(({$origem})->>'utm_source'), '') as fonte, nullif(btrim(({$origem})->>'utm_campaign'), '') as campanha";
    }

    private function agrupar(Builder $consulta, string $origem, string $totais): Collection
    {
        return $consulta->toBase()->selectRaw($this->camposOrigem($origem))->selectRaw($totais)
            ->groupBy('fonte', 'campanha')->get()->map(fn (object $linha) => (array) $linha);
    }

    public static function rotulo(?string $fonte, ?string $campanha): string
    {
        return match (true) {
            $fonte === null && $campanha === null => 'Sem origem',
            $fonte === null => AdminPedidosFicha::mascarar('Sem fonte / '.$campanha),
            $campanha === null => AdminPedidosFicha::mascarar($fonte),
            default => AdminPedidosFicha::mascarar($fonte.' / '.$campanha),
        };
    }
}

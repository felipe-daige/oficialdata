<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Planos\ComparativoEconomia;
use Illuminate\Http\Request;

/**
 * Admin — prévia do comparativo de economia por plano (2026-10-08). Mostra, com o uso REAL de
 * cada cliente, quanto ele pagaria em cada plano e o card que ele veria. Só leitura e só admin:
 * é a bancada para ajustar texto e regra antes de o card ir para o cliente.
 */
class AdminComparativoPlanosController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    public const PERIODOS = [30, 60, 90];

    /** Economia mínima para o card aparecer ao cliente: em reais E em proporção do gasto. */
    public const MINIMO_REAIS = 30.0;

    public const MINIMO_PCT = 20.0;

    public function __construct(private ComparativoEconomia $comparativo) {}

    public function __invoke(Request $request)
    {
        $view = 'autenticado.admin.comparativo-planos';
        $data = $this->dados($request);

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    /**
     * Clientes do período por economia possível e o selecionado: esta tela e a gaveta de Ofertas.
     *
     * @return array<string, mixed>
     */
    public function dados(Request $request): array
    {
        $dias = (int) $request->query('dias', 30);
        $dias = in_array($dias, self::PERIODOS, true) ? $dias : 30;

        $ids = ConsultaLote::where('created_at', '>=', now()->subDays($dias))
            ->distinct()->pluck('user_id');
        $clientes = [];
        foreach (User::whereIn('id', $ids)->where(fn ($q) => $q->where('is_admin', false)->orWhereNull('is_admin'))->get() as $user) {
            $r = $this->comparativo->paraUsuario($user, $dias);
            if ($r === null) {
                continue;
            }
            $clientes[] = ['user' => $user, 'r' => $r, 'mostraria' => self::mostraria($r)];
        }
        usort($clientes, fn ($a, $b) => ($b['r']['melhor']['economia'] ?? 0) <=> ($a['r']['melhor']['economia'] ?? 0));

        $selecionado = null;
        if ($request->filled('user')) {
            $user = User::find((int) $request->query('user'));
            $r = $user ? $this->comparativo->paraUsuario($user, $dias) : null;
            $selecionado = $r ? ['user' => $user, 'r' => $r, 'mostraria' => self::mostraria($r)] : null;
        }

        return [
            'dias' => $dias,
            'periodos' => self::PERIODOS,
            'clientes' => $clientes,
            'selecionado' => $selecionado ?? ($clientes[0] ?? null),
            'minimoReais' => self::MINIMO_REAIS,
            'minimoPct' => self::MINIMO_PCT,
        ];
    }

    /** O card só aparece para quem não assina e economizaria de verdade. */
    public static function mostraria(array $r): bool
    {
        $melhor = $r['melhor'] ?? null;

        return $melhor !== null
            && $r['plano_atual'] === 'free'
            && $melhor['economia'] >= self::MINIMO_REAIS
            && $r['gasto_gratuito'] > 0
            && $melhor['economia'] / $r['gasto_gratuito'] * 100 >= self::MINIMO_PCT;
    }
}

<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\IntegracaoStatus;
use App\Services\Admin\AdminAnalyticsService;
use App\Services\Admin\AdminArmazenamentoService;
use App\Services\Admin\AuditoriaReceitaService;
use App\Services\Admin\FilaOperacionalService;
use Illuminate\Http\Request;

/**
 * Console admin — dashboard de analytics do negócio (read-only, somente operador OficialData).
 * Gate: middleware EnsureAdmin na rota.
 */
class AdminAnalyticsController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    public function __construct(
        private AdminAnalyticsService $analytics,
        private AdminArmazenamentoService $armazenamento,
        private \App\Services\Mapas\ConsumoMapasService $mapas,
        private FilaOperacionalService $fila,
        private AuditoriaReceitaService $auditoria,
    ) {}

    public function executivo(Request $request)
    {
        $dias = match ($request->query('periodo')) {
            '7' => 7,
            '90' => 90,
            default => 30,
        };
        $view = 'autenticado.admin.analytics';
        $agrupar = $request->query('agrupar');
        $dados = $this->analytics->executivo($dias, is_string($agrupar) ? $agrupar : null);

        return $this->isAjaxRequest($request)
            ? view($view, $dados)
            : view(self::AUTH_LAYOUT_VIEW, ['initialView' => $view] + $dados);
    }

    public function index(Request $request)
    {
        $view = 'autenticado.admin.dashboard';
        $m = $this->analytics->resumo(['periodo' => $request->input('periodo', '30')]);
        $data = [
            'atividades' => \App\Models\AdminActionLog::with(['admin', 'alvo'])->latest('created_at')->limit(8)->get(),
            'm' => $m,
            // Os dois cards de dinheiro abrem o detalhamento que os explica linha por linha. Vão
            // renderizados NA PÁGINA (sem rota nem fetch): são poucas linhas, e assim a auditoria
            // não depende de JS-file cacheado nem de rota nova pra sobreviver ao deploy.
            'auditoria' => [
                'mrr' => $this->auditoria->mrr(),
                'receita' => $this->auditoria->receitaAprovada($m['desde']),
            ],
            // A Visão Geral mostrava três cards que só linkavam para outras abas. O operador
            // descobria dinheiro retido ou fonte vendendo fora do ar clicando aba por aba — agora
            // a fila inteira abre aqui, na mesma ordem de custo de deixar parado.
            'filas' => $this->fila->filas(),
            'operacao' => [
                'disco' => $this->armazenamento->medirDisco(),
                // Gasto de infraestrutura que NÃO passa pelo saldo do cliente: se subir sozinho,
                // ninguém é avisado por uma cobrança recusada — a conta simplesmente chega. Por
                // isso mora na mesma fila de "o que precisa de você" do disco.
                'mapas' => [
                    'custo' => $this->mapas->custoDoMes(),
                    'teto' => $this->mapas->teto(),
                    'atingido' => $this->mapas->tetoAtingido(),
                ],
                'integracoes_problemas' => IntegracaoStatus::problemasCount(),
                // Quantas foram fechadas pelo BREAKER (não pelo operador): separa "a origem caiu
                // agora" de "alguém desligou de propósito" — são reações diferentes.
                'integracoes_auto_fora' => IntegracaoStatus::atuais()
                    ->problemas()
                    ->where('origem', IntegracaoStatus::ORIGEM_AUTO)
                    ->count(),
            ],
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }
}

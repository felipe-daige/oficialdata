<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Services\Admin\ComercialParametroService;
use App\Services\Mapas\ConsumoMapasService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * Console admin — o gasto da OficialData no Google Maps (`/app/admin/mapas`).
 *
 * A prévia de endereço do canvas de investigação (satélite + fachada) é a única coisa na plataforma
 * que consome uma API paga SEM passar pelo `SaldoService`: o custo é nosso, não item de venda.
 * Enquanto `/app/investigacao` está em janela fechada, isso cabe folgado na franquia do Google — e
 * é exatamente por isso que precisa de um lugar para ser olhado ANTES de o produto abrir.
 *
 * 🔴 Tela separada de `/app/admin/provedores` de propósito. Lá o modelo é pré-pago: há saldo, ele é
 * conferido na origem, o gasto o consome. O Google é pós-pago com franquia — não há saldo a ler, há
 * fatura a evitar. Misturar os dois faria a tela de caixa mentir sobre quanto ainda temos.
 *
 * Gate: EnsureAdmin na rota.
 */
class AdminMapasController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    public function __construct(
        private ConsumoMapasService $consumo,
        private ComercialParametroService $parametros,
    ) {}

    public function index(Request $request)
    {
        $view = 'autenticado.admin.mapas.index';
        $data = $this->dados($request);

        // A view é PARCIAL: sem o layout autenticado ela sai como HTML cru, sem CSS nem sidebar —
        // o SPA troca só o `#app`, então o mesmo arquivo serve aos dois caminhos.
        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    /** Consumo, teto e estado do recurso no mês, também lidos pela gaveta "Mapas" do Sistema novo. */
    public function dados(Request $request): array
    {
        $mes = $this->mes($request);

        return [
            'tab' => 'mapas',
            'mes' => $mes,
            'resumo' => $this->consumo->resumoDoMes($mes),
            'custoMes' => $this->consumo->custoDoMes($mes),
            'porDia' => $this->consumo->porDia($mes),
            'teto' => $this->consumo->teto(),
            'tetoAtingido' => $this->consumo->tetoAtingido($mes),
            'ativo' => (bool) config('mapas.ativo'),
            'fachadaAtiva' => (bool) config('mapas.fachada_ativa'),
            // A tela precisa dizer quando a chave FALTA, não só quando o recurso está desligado:
            // sem a chave de servidor não há geocodificação precisa e NENHUMA fachada aparece,
            // e isso é indistinguível de "ninguém usou" olhando só o contador.
            'chaveWeb' => (string) config('mapas.chave_web') !== '',
            'chaveServidor' => (string) config('mapas.chave_servidor') !== '',
            'cambio' => (float) config('mapas.cambio_usd_brl'),
            'meses' => $this->mesesDisponiveis(),
        ];
    }

    /**
     * Grava o teto mensal.
     *
     * Vai para `comercial_parametros` (chave-valor do admin), não para o `.env`: mudar o freio de
     * gasto é decisão operacional, e depender de deploy para apertá-lo transforma um susto de
     * cinco minutos numa janela de horas.
     */
    public function salvarTeto(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'teto_mensal_reais' => ['required', 'numeric', 'min:0', 'max:100000'],
        ]);

        $this->parametros->definir('mapas_teto_mensal_reais', (float) $dados['teto_mensal_reais'], Auth::id());

        $valor = (float) $dados['teto_mensal_reais'];

        return back()->with('status', $valor > 0
            ? 'Teto mensal definido em R$ '.number_format($valor, 2, ',', '.').'. Ao ser atingido, a prévia de endereço para de emitir imagem e o nó volta a ser texto.'
            : 'Teto removido. O gasto com imagens passa a não ter freio, só a franquia do Google limita.');
    }

    private function mes(Request $request): Carbon
    {
        $informado = (string) $request->query('mes', '');

        if (preg_match('/^\d{4}-\d{2}$/', $informado)) {
            try {
                return Carbon::createFromFormat('Y-m-d', $informado.'-01')->startOfMonth();
            } catch (\Throwable) {
                // Mês impossível ("2026-13") cai no atual em vez de derrubar a tela.
            }
        }

        return now()->startOfMonth();
    }

    /** @return array<string,string> */
    private function mesesDisponiveis(): array
    {
        $meses = [];

        // Nome do mês por tabela, não por `translatedFormat`: ele depende do locale do Carbon, que
        // segue `app.locale` — e com a app em inglês a tela mostrava "August de 2026", metade
        // traduzida. Aqui o rótulo não depende de configuração nenhuma.
        $nomes = [
            1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho',
            'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro',
        ];

        for ($i = 0; $i < 12; $i++) {
            $mes = now()->startOfMonth()->subMonths($i);
            $meses[$mes->format('Y-m')] = $nomes[(int) $mes->format('n')].' de '.$mes->format('Y');
        }

        return $meses;
    }
}

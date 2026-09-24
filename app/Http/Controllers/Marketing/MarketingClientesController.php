<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\ContatoMarketing;
use App\Services\Marketing\MarketingClientesService;
use App\Services\Marketing\MensagensMarketing;
use App\Support\HoraBr;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Painel de marketing — quem chegou agora, com quem já se falou e o que está em aberto.
 *
 * Gate: middleware EnsureMarketing na rota. Tudo aqui é leitura da projeção fechada do
 * MarketingClientesService mais a escrita do registro de contato; não existe caminho neste
 * controller para saldo, crédito, plano ou impersonação.
 */
class MarketingClientesController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    /** Janelas oferecidas na aba Funil. */
    private const JANELAS = [7 => '7 dias', 30 => '30 dias', 90 => '90 dias', 365 => '12 meses'];

    public function __construct(
        private readonly MarketingClientesService $clientes,
        private readonly MensagensMarketing $mensagens,
    ) {}

    public function index(Request $request)
    {
        $view = 'autenticado.marketing.index';

        $filtros = $this->filtros($request);
        $lista = $this->clientes->lista($filtros, 20, (int) $request->input('page', 1));

        // Quem está aberto no painel: o `?lead=` da URL, ou o primeiro da fila. Espelha o
        // `?conversa=` do inbox — a tela abre já trabalhando, sem exigir um clique.
        $leadId = (int) $request->input('lead', 0);
        $selecionado = null;

        if ($leadId > 0) {
            $selecionado = $this->clientes->cliente($leadId);
            abort_if($selecionado === null, 404);
        } elseif ($lista->count() > 0) {
            $selecionado = $this->clientes->cliente((int) $lista->first()->id);
        }

        $painel = $selecionado === null ? null : [
            'cliente' => $selecionado,
            'perfilDeclarado' => $this->clientes->perfilDeclarado($selecionado),
            'historico' => $this->clientes->historico((int) $selecionado->id),
            'modelos' => $this->mensagens->paraCliente($selecionado),
        ];

        $data = [
            'clientes' => $lista,
            'painel' => $painel,
            'kpis' => $this->clientes->kpis(),
            'contagens' => $this->clientes->contagens($filtros),
            'situacoes' => $this->clientes->situacoes(),
            'personas' => $this->clientes->personasDisponiveis(),
            'filtros' => $filtros,
            'servico' => $this->clientes,
            // Qual painel abre no MOBILE (um por vez, como o inbox). `?lead=` é escolha de quem
            // clicou na fila ou de quem recebeu o link; sem ele, `$selecionado` é só o primeiro da
            // lista por conveniência do desktop, e abrir a ficha daquela pessoa no celular
            // esconderia a fila que se veio consultar.
            'leadExplicito' => $leadId > 0,
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    /**
     * Aba Funil — o que a chegada de gente virou depois que marketing falou com ela.
     *
     * Janela própria (`?dias=`), separada da janela da lista: a lista é fila de trabalho de hoje,
     * o funil é leitura de período. Compartilhar o mesmo parâmetro faria trocar a janela num lado
     * mexer no outro sem que ninguém tivesse pedido.
     */
    public function funil(Request $request)
    {
        $view = 'autenticado.marketing.funil';

        $dias = (int) $request->input('dias', 30);
        $dias = array_key_exists($dias, self::JANELAS) ? $dias : 30;

        $data = [
            'dias' => $dias,
            'janelas' => self::JANELAS,
            'funil' => $this->clientes->funil($dias),
            'serie' => $this->clientes->serieDiaria(min($dias, 90)),
            'porPersona' => $this->clientes->quebraPor('persona', $dias),
            'porOrigem' => $this->clientes->quebraPor('trial_source', $dias),
            'equipe' => $this->clientes->equipe($dias),
            'horasAteContato' => $this->clientes->horasAtePrimeiroContato($dias),
            'kpis' => $this->clientes->kpis(),
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    /**
     * A lista filtrada em CSV, para a planilha e para a audiência de anúncio.
     *
     * 🔴 Mesma projeção da tela — o que não pode ser lido no painel também não sai no arquivo.
     * `;` como separador e BOM no começo porque o destino real é o Excel em português: vírgula
     * quebra as colunas e sem BOM os acentos chegam trocados.
     */
    public function exportarCsv(Request $request): StreamedResponse
    {
        $filtros = $this->filtros($request);
        $linhas = $this->clientes->linhasCsv($filtros);
        $arquivo = 'oficialdata-leads-'.HoraBr::agora('Y-m-d-Hi').'.csv';

        return response()->streamDownload(function () use ($linhas) {
            $saida = fopen('php://output', 'w');
            fwrite($saida, "\xEF\xBB\xBF");

            foreach ($linhas as $linha) {
                fputcsv($saida, $linha, ';');
            }

            fclose($saida);
        }, $arquivo, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function show(Request $request, int $id)
    {
        $view = 'autenticado.marketing.cliente';

        // 404 e não 403: um usuário que marketing não pode ver (operador, conta anonimizada) não
        // deve nem confirmar que existe naquele id.
        $cliente = $this->clientes->cliente($id);
        abort_if($cliente === null, 404);

        $data = [
            'cliente' => $cliente,
            'historico' => $this->clientes->historico($id),
            'perfilDeclarado' => $this->clientes->perfilDeclarado($cliente),
            'modelos' => $this->mensagens->paraCliente($cliente),
            'canais' => ContatoMarketing::CANAIS,
            'resultados' => ContatoMarketing::RESULTADOS,
            'origem' => $this->clientes->rotuloOrigem($cliente->trial_source),
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    /** @return array{q:string,situacao:string,dias:int,ordenar:string,persona:string} */
    private function filtros(Request $request): array
    {
        return [
            'q' => (string) $request->input('q', ''),
            'situacao' => (string) $request->input('situacao', 'todos'),
            'dias' => (int) $request->input('dias', 30),
            'ordenar' => (string) $request->input('ordenar', 'created_at'),
            'persona' => (string) $request->input('persona', ''),
        ];
    }
}

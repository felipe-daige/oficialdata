<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\CertidaoEmailQuarentena;
use App\Models\CertidaoPedido;
use App\Services\Admin\FilasConsultasAdmin;
use App\Services\Consultas\CertidaoPedidoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Console admin — os e-mails de certidão que a distribuição automática NÃO resolveu.
 *
 * ⚠️ **Esta tela deve viver VAZIA.** Ela não é etapa do fluxo: é o que sobra quando a correlação
 * falha, e fila cheia é sintoma de bug, não trabalho acumulado (em 2026-09-09 tinha 19 PDFs, todos
 * cópia de documento já entregue, porque o leitor IMAP descartava o endereço do pedido). Antes de
 * tratar item a item, desconfie da automação — a cascata está em `CertidaoEmailIngestor`.
 *
 * O operador confere o PDF e: CASA com um pedido aberto **do mesmo órgão** (`compativeisCom` —
 * trava obrigatória, ver `casar()`) → finaliza pelo caminho comum; ou DESCARTA.
 * Gate: EnsureAdmin na rota. docs/verticais/advocacia/certidoes.md.
 */
class AdminCertidaoQuarentenaController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    public function __construct(private CertidaoPedidoService $pedidos) {}

    public function index(Request $request, FilasConsultasAdmin $filas)
    {
        $view = 'autenticado.admin.certidoes-quarentena.index';
        $data = $filas->certidoes();

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    /** Baixa o PDF anexo em quarentena para o operador conferir antes de casar/descartar. */
    public function anexo(CertidaoEmailQuarentena $item)
    {
        abort_if($item->anexo_path === null || ! Storage::disk('local')->exists($item->anexo_path), 404);

        return Storage::disk('local')->download($item->anexo_path, 'quarentena-'.$item->id.'.pdf');
    }

    /** Casa manualmente o e-mail com um pedido aberto e finaliza (mesmo caminho da ingestão). */
    public function casar(CertidaoEmailQuarentena $item, Request $request)
    {
        abort_if($item->resolvido_em !== null, 422, 'Este item já foi resolvido.');

        $validated = $request->validate([
            'pedido_id' => 'required|integer|exists:certidao_pedidos,id',
            'status' => 'required|string|in:Negativa,Positiva',
        ]);

        // 🔴 Trava de ÓRGÃO, não só de estado. O `pedido_id` vem do formulário: sem esta checagem,
        // um POST (ou um clique no select errado) fecharia um pedido de outro órgão com o PDF em
        // mãos — o cliente receberia como sua certidão florestal um documento da Justiça Federal de
        // outra pessoa, e o pedido de verdade morreria dado como entregue.
        $pedido = CertidaoPedido::compativeisCom($item->tipoProvavel())
            ->where('id', $validated['pedido_id'])
            ->first();

        if ($pedido === null) {
            return back()->withErrors([
                'pedido_id' => 'Esse pedido não é do mesmo órgão do PDF em quarentena, casar os dois entregaria o documento errado.',
            ]);
        }

        $pdfBytes = $item->anexo_path !== null && Storage::disk('local')->exists($item->anexo_path)
            ? Storage::disk('local')->get($item->anexo_path)
            : '';

        $this->pedidos->finalizarPorEmail($pedido, [
            'status' => $validated['status'],
            'nada_consta' => $validated['status'] === 'Negativa',
            'mensagem' => 'Certidão casada manualmente pela revisão de quarentena.',
        ], $pdfBytes);

        $item->update(['resolvido_em' => now(), 'resolvido_pedido_id' => $pedido->id]);

        return $this->voltarParaFila($request)
            ->with('ok', 'E-mail casado com o pedido e certidão finalizada.');
    }

    /**
     * Limpeza em massa das linhas legadas sem PDF anexo.
     *
     * São e-mails que a regra atual nem gravaria como pendentes; existiam antes dela. Descartar um
     * a um é trabalho inventado — e enquanto existirem, qualquer contagem "em aberto" mente.
     */
    public function descartarSemAnexo(Request $request)
    {
        $quantos = CertidaoEmailQuarentena::semAnexoEmAberto()->update(['resolvido_em' => now()]);

        return $this->voltarParaFila($request)
            ->with('ok', $quantos.' e-mail(s) sem anexo arquivado(s).');
    }

    /** Descarta (spam/irrelevante): marca resolvido sem casar com pedido. */
    public function descartar(CertidaoEmailQuarentena $item, Request $request)
    {
        abort_if($item->resolvido_em !== null, 422, 'Este item já foi resolvido.');
        $item->update(['resolvido_em' => now()]);

        return $this->voltarParaFila($request)
            ->with('ok', 'E-mail descartado da quarentena.');
    }

    private function voltarParaFila(Request $request): \Illuminate\Http\RedirectResponse
    {
        $tela = $request->input('_admin_tela');

        return match ($tela) {
            'hoje' => redirect()->route('app.admin.index', ['fila' => 'certidoes-quarentena']),
            'consultas' => redirect()->route('app.admin.consultas', ['fila' => 'certidoes-quarentena']),
            default => redirect()->route('app.admin.certidoes-quarentena.index'),
        };
    }
}

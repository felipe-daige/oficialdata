<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\CertidaoEmailQuarentena;
use App\Models\CertidaoPedido;
use App\Services\Consultas\CertidaoPedidoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Console admin — revisão dos e-mails de certidão que caíram em quarentena (trilha 2 etapas por
 * e-mail: remetente fora da allowlist, sem match ou ambiguidade). O operador confere o PDF e:
 *   - CASA manualmente com um CertidaoPedido aberto → finaliza pelo caminho comum (finalizarPorEmail);
 *   - DESCARTA (spam/irrelevante).
 * Gate: EnsureAdmin na rota. docs/verticais/advocacia/certidoes.md (F5).
 */
class AdminCertidaoQuarentenaController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    public function __construct(private CertidaoPedidoService $pedidos) {}

    public function index(Request $request)
    {
        $view = 'autenticado.admin.certidoes-quarentena.index';
        $data = [
            // A FILA é só o acionável: e-mail com PDF para conferir e casar. O resto abaixo.
            'pendentes' => CertidaoEmailQuarentena::acionaveis()
                ->orderByDesc('recebido_em')->limit(100)->get(),
            // Legado: linhas gravadas antes da regra "sem anexo não vira fila". Ficam colapsadas,
            // sem badge, com descarte em massa — não é trabalho, é limpeza.
            'semAnexo' => CertidaoEmailQuarentena::semAnexoEmAberto()
                ->orderByDesc('recebido_em')->limit(200)->get(),
            'resolvidos' => CertidaoEmailQuarentena::whereNotNull('resolvido_em')
                ->orderByDesc('resolvido_em')->limit(30)->get(),
            // Pedidos abertos entrega=email que o operador pode casar manualmente.
            'pedidosAbertos' => CertidaoPedido::where('entrega', CertidaoPedido::ENTREGA_EMAIL)
                ->whereIn('estado', CertidaoPedido::ABERTOS)
                ->orderByDesc('solicitado_em')->limit(200)
                ->get(['id', 'tipo', 'alvo_documento', 'user_id', 'solicitado_em']),
            'motivos' => [
                CertidaoEmailQuarentena::MOTIVO_REMETENTE => 'Remetente não permitido',
                CertidaoEmailQuarentena::MOTIVO_SEM_MATCH => 'Sem pedido correspondente',
                CertidaoEmailQuarentena::MOTIVO_AMBIGUO => 'Múltiplos pedidos possíveis',
                CertidaoEmailQuarentena::MOTIVO_SEM_ANEXO => 'Sem PDF anexo',
            ],
        ];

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

        $pedido = CertidaoPedido::where('id', $validated['pedido_id'])
            ->where('entrega', CertidaoPedido::ENTREGA_EMAIL)
            ->whereIn('estado', CertidaoPedido::ABERTOS)
            ->firstOrFail();

        $pdfBytes = $item->anexo_path !== null && Storage::disk('local')->exists($item->anexo_path)
            ? Storage::disk('local')->get($item->anexo_path)
            : '';

        $this->pedidos->finalizarPorEmail($pedido, [
            'status' => $validated['status'],
            'nada_consta' => $validated['status'] === 'Negativa',
            'mensagem' => 'Certidão casada manualmente pela revisão de quarentena.',
        ], $pdfBytes);

        $item->update(['resolvido_em' => now(), 'resolvido_pedido_id' => $pedido->id]);

        return redirect()->route('app.admin.certidoes-quarentena.index')
            ->with('ok', 'E-mail casado com o pedido e certidão finalizada.');
    }

    /**
     * Limpeza em massa das linhas legadas sem PDF anexo.
     *
     * São e-mails que a regra atual nem gravaria como pendentes; existiam antes dela. Descartar um
     * a um é trabalho inventado — e enquanto existirem, qualquer contagem "em aberto" mente.
     */
    public function descartarSemAnexo()
    {
        $quantos = CertidaoEmailQuarentena::semAnexoEmAberto()->update(['resolvido_em' => now()]);

        return redirect()->route('app.admin.certidoes-quarentena.index')
            ->with('ok', $quantos.' e-mail(s) sem anexo arquivado(s).');
    }

    /** Descarta (spam/irrelevante): marca resolvido sem casar com pedido. */
    public function descartar(CertidaoEmailQuarentena $item)
    {
        abort_if($item->resolvido_em !== null, 422, 'Este item já foi resolvido.');
        $item->update(['resolvido_em' => now()]);

        return redirect()->route('app.admin.certidoes-quarentena.index')
            ->with('ok', 'E-mail descartado da quarentena.');
    }
}

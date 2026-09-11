<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\CertidaoEmailQuarentena;
use App\Models\CertidaoPedido;
use App\Services\Consultas\CertidaoPedidoService;
use App\Services\Consultas\Inbox\CertidaoPdf;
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

    public function index(Request $request)
    {
        $view = 'autenticado.admin.certidoes-quarentena.index';
        // A FILA é só o acionável: e-mail com PDF para conferir e casar. O resto abaixo.
        $pendentes = CertidaoEmailQuarentena::acionaveis()
            ->orderByDesc('recebido_em')->limit(100)->get();

        $data = [
            'pendentes' => $pendentes,
            // Identidade LIDA do PDF (titular + código de validação). Sem isto a fila é ilegível:
            // o assunto do CJF é o mesmo em todas as linhas e o remetente também, então o operador
            // tinha de BAIXAR cada anexo para saber de quem era. A leitura é barata e a fila é
            // pequena por construção (tela que deve viver vazia).
            'identidades' => $pendentes->mapWithKeys(function (CertidaoEmailQuarentena $i) {
                $leitura = $this->lerAnexo($i);

                return [$i->id => [
                    'titular' => $leitura?->titular() ?: '',
                    'codigo' => $leitura?->codigoValidacao() ?: '',
                    'classe' => $leitura?->classe(),
                ]];
            }),
            // Legado: linhas gravadas antes da regra "sem anexo não vira fila". Ficam colapsadas,
            // sem badge, com descarte em massa — não é trabalho, é limpeza.
            'semAnexo' => CertidaoEmailQuarentena::semAnexoEmAberto()
                ->orderByDesc('recebido_em')->limit(200)->get(),
            'resolvidos' => CertidaoEmailQuarentena::whereNotNull('resolvido_em')
                ->orderByDesc('resolvido_em')->limit(30)->get(),
            // Pedidos abertos entrega=email que o operador pode casar manualmente, JÁ FILTRADOS
            // pelo que cada PDF pode fechar (`compativeisCom`). Oferecer a lista inteira convidava a
            // fechar um pedido de outro órgão com o documento errado.
            'pedidosPorItem' => $pendentes->mapWithKeys(fn (CertidaoEmailQuarentena $i) => [
                $i->id => CertidaoPedido::compativeisCom($i->tipoProvavel())
                    ->orderByDesc('solicitado_em')->limit(200)
                    ->get(['id', 'tipo', 'alvo_documento', 'user_id', 'solicitado_em']),
            ]),
            'motivos' => [
                CertidaoEmailQuarentena::MOTIVO_REMETENTE => 'Remetente não permitido',
                CertidaoEmailQuarentena::MOTIVO_SEM_MATCH => 'Sem pedido correspondente',
                CertidaoEmailQuarentena::MOTIVO_AMBIGUO => 'Múltiplos pedidos possíveis',
                CertidaoEmailQuarentena::MOTIVO_SEM_ANEXO => 'Sem PDF anexo',
                CertidaoEmailQuarentena::MOTIVO_DUPLICATA => 'Cópia de certidão já entregue',
            ],
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    /** Lê o PDF anexo, ou null quando o ponteiro não tem arquivo (comprovante movido/expirado). */
    private function lerAnexo(CertidaoEmailQuarentena $item): ?CertidaoPdf
    {
        if ($item->anexo_path === null || ! Storage::disk('local')->exists($item->anexo_path)) {
            return null;
        }

        return CertidaoPdf::de((string) Storage::disk('local')->get($item->anexo_path));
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
                'pedido_id' => 'Esse pedido não é do mesmo órgão do PDF em quarentena — casar os dois entregaria o documento errado.',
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

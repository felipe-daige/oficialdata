<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\CartorioDocumentoPedido;
use App\Models\CertidaoPedido;
use App\Services\Consultas\Cartorio\RegistroPedidosCartorio;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Console admin — documentos de cartório bloqueados para nova venda.
 *
 * O RI Digital recusa um segundo pedido da mesma matrícula enquanto o anterior está vigente, e o
 * bloqueio vale para a NOSSA conta PJ inteira: quem pediu antes pode ser outro cliente. O gate
 * (`FonteVendaBloqueada`) recusa a venda antes de debitar — mas fazia isso de forma invisível.
 * Quando o cliente liga dizendo "não consigo pedir a matrícula X", o suporte não tinha onde olhar.
 *
 * Existem duas situações que só um humano resolve, e são o motivo desta tela ter botão:
 *
 * 1. **A janela é uma suposição.** `janela_bloqueio_dias` vale 7 porque o link do PDF expira nesse
 *    prazo; ninguém mediu a vigência real no ONR. Se o portal liberar antes, o bloqueio nosso está
 *    recusando venda legítima — e só quem tentar na origem descobre.
 * 2. **Registro errado.** Um pedido cancelado no cartório, ou uma linha semeada por backfill com
 *    data imprecisa, trava um imóvel que está livre.
 *
 * 🔴 O que esta tela NÃO faz: entregar a um segundo cliente o documento que um primeiro pagou. Isso
 * é decisão comercial e jurídica (um emolumento, dois compradores), não código — está em aberto no
 * handoff. Aqui o admin vê o protocolo e a que lote pertence; a entrega segue pelo canal de sempre.
 *
 * Gate: EnsureAdmin na rota.
 */
class AdminBloqueiosCartorioController extends Controller
{
    use \App\Http\Controllers\Concerns\RespondeAdmin;

    public function __construct(private RegistroPedidosCartorio $registro) {}

    public function index()
    {
        $janela = $this->registro->janelaDias();
        $desde = now()->subDays($janela);

        $vigentes = CartorioDocumentoPedido::with('user')
            ->where('observado_em', '>=', $desde)
            ->orderByDesc('observado_em')
            ->limit(200)
            ->get()
            ->map(fn (CartorioDocumentoPedido $b) => $this->linha($b, $janela));

        return $this->adminView('autenticado.admin.bloqueios-cartorio.index', [
            'janela' => $janela,
            'vigentes' => $vigentes,
            // Histórico recente: o bloqueio que já venceu não impede venda, mas explica um "por que
            // eu não conseguia ontem" sem exigir consulta ao banco.
            'expirados' => CartorioDocumentoPedido::with('user')
                ->where('observado_em', '<', $desde)
                ->orderByDesc('observado_em')
                ->limit(30)
                ->get()
                ->map(fn (CartorioDocumentoPedido $b) => $this->linha($b, $janela)),
        ]);
    }

    /**
     * Libera o bloqueio à mão.
     *
     * Apaga a linha em vez de marcar `liberado_em`: o registro só existe para responder "pode
     * vender?", e uma linha liberada não responde nada. O rastro fica no log, com quem liberou e
     * por quê — que é o que uma auditoria de cobrança indevida vai procurar.
     */
    public function liberar(Request $request, int $id)
    {
        $bloqueio = CartorioDocumentoPedido::find($id);

        if (! $bloqueio) {
            return back()->with('erro', 'Bloqueio não encontrado — talvez já tenha sido liberado.');
        }

        $dados = $request->validate([
            'motivo' => ['required', 'string', 'min:5', 'max:200'],
        ], [
            'motivo.required' => 'Diga por que está liberando: é o que explica uma cobrança futura.',
            'motivo.min' => 'Motivo curto demais para servir de rastro.',
        ]);

        Log::warning('Bloqueio de cartório liberado à mão', [
            'bloqueio_id' => $bloqueio->id,
            'documento' => $bloqueio->documento,
            'matricula' => $bloqueio->matricula,
            'cartorio' => $bloqueio->cartorio,
            'municipio' => $bloqueio->municipio,
            'uf' => $bloqueio->uf,
            'origem' => $bloqueio->origem,
            'numero_pedido' => $bloqueio->numero_pedido,
            'observado_em' => $bloqueio->observado_em?->toDateTimeString(),
            'admin_id' => $request->user()?->id,
            'motivo' => $dados['motivo'],
        ]);

        $matricula = $bloqueio->matricula;
        $bloqueio->delete();

        return back()->with('sucesso', "Matrícula {$matricula} liberada para nova venda. "
            .'⚠️ Se o cartório ainda considerar o pedido anterior vigente, a próxima tentativa volta '
            .'com recusa FATURADA (~R$ 0,28) — o valor do cliente é estornado, mas a chamada é paga.');
    }

    /** @return array<string,mixed> */
    private function linha(CartorioDocumentoPedido $b, int $janela): array
    {
        $liberaEm = $b->observado_em?->copy()->addDays($janela);

        return [
            'id' => $b->id,
            'matricula' => $b->matricula,
            'cartorio' => $b->cartorio,
            'municipio' => $b->municipio,
            'uf' => $b->uf,
            'origem' => $b->origem,
            // `protocolo` pagou emolumento e tem documento; `recusa` não pagou nada e não tem.
            'origem_label' => $b->origem === CartorioDocumentoPedido::ORIGEM_PROTOCOLO
                ? 'Pedido protocolado'
                : 'Recusado pela origem',
            'numero_pedido' => $b->numero_pedido,
            'lote_id' => $b->consulta_lote_id,
            'user' => $b->user?->name ?? ('user #'.$b->user_id),
            'observado_em' => $b->observado_em?->format('d/m/Y H:i'),
            'libera_em' => $liberaEm?->format('d/m/Y'),
            'dias_restantes' => $liberaEm && $liberaEm->isFuture() ? (int) ceil(now()->diffInDays($liberaEm, false)) : 0,
            // O PDF do pedido que pagou emolumento — só para o admin localizar o arquivo, não para
            // reentrega automática a outro cliente.
            'arquivo_path' => $b->numero_pedido === null ? null : CertidaoPedido::query()
                ->where('tipo', $b->documento)
                ->whereJsonContains('correlacao->numero_pedido', $b->numero_pedido)
                ->value('arquivo_path'),
        ];
    }
}

<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\BasesLocais\PainelBasesLocais;
use App\Services\BasesLocais\PedidosCarga;
use Illuminate\Http\Request;

/**
 * Console admin — bases locais do banco `rfb` (dívida ativa da PGFN, sócios e contatos da Receita).
 *
 * Existe porque as cargas da Receita de 2026-09-15 falharam e a produção seguiu servindo 2026-08 sem
 * ninguém saber: o erro só existia numa linha do ledger. O botão não roda a carga — grava um pedido
 * que o scheduler atende (ver `PedidosCarga`). Gate: EnsureAdmin na rota.
 */
class AdminBasesLocaisController extends Controller
{
    use \App\Http\Controllers\Concerns\RespondeAdmin;

    public function __construct(
        private readonly PainelBasesLocais $painel,
        private readonly PedidosCarga $pedidos,
    ) {}

    /** Estado de cada base com o pedido pendente, também lido pelo bloco "Bases locais" do Sistema novo. */
    public function dados(bool $semRede = false): array
    {
        return array_map(fn ($b) => $b + [
            'pedido' => $this->pedidos->pendente($b['chave']),
            'ultima_saida' => $this->pedidos->ultimaSaida($b['chave']),
        ], $this->painel->bases($semRede));
    }

    public function verificarOrigem(string $base): void
    {
        $this->painel->definicao($base);
        $this->painel->versaoNaOrigem($base);
    }

    public function atualizar(Request $request, string $base)
    {
        $def = $this->painel->definicao($base);
        $forcar = $request->boolean('forcar');
        $recusa = $this->pedidos->pedir($base, $forcar, (int) $request->user()->id);

        if ($recusa !== null) {
            return back()->with('erro', $recusa);
        }

        return back()->with('sucesso', sprintf(
            '%s de %s pedida. O scheduler começa em até 1 minuto; recarregue esta tela para acompanhar.',
            $forcar ? 'Recarga forçada' : 'Atualização',
            $def['rotulo'],
        ));
    }
}

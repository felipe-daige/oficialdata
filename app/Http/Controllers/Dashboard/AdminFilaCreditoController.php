<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessarFilaCreditoJob;
use App\Models\ProvedorPedidoRepresado;
use App\Services\Consultas\Credito\FilaCreditoService;
use Illuminate\Http\Request;

/**
 * Console admin — pedidos represados por falta de crédito NOSSO em provedor pré-pago.
 *
 * O fluxo que esta tela fecha tem uma etapa que o sistema não pode executar: depositar dinheiro no
 * portal do provedor. Por isso o botão é manual e fica aqui, e não num scheduler — processar sozinho
 * antes do depósito só queimaria chamada paga (cada tentativa custa ~R$ 0,28 mesmo falhando).
 *
 * Gate: EnsureAdmin na rota. §F6 de docs/verticais/advocacia/expansao-endpoints-sp-brasil.md.
 */
class AdminFilaCreditoController extends Controller
{
    use \App\Http\Controllers\Concerns\RespondeAdmin;

    public function __construct(private FilaCreditoService $fila) {}

    public function index()
    {
        $provedores = [];

        foreach ($this->fila->executores() as $chave => $executor) {
            $aguardando = ProvedorPedidoRepresado::doProvedor($chave)->aguardando();

            // 🔴 Leitura CACHEADA, não consulta à origem. Antes esta linha chamava
            // `saldoDisponivel()` direto: cada abertura da tela custava ~R$ 0,20 por provedor, e
            // recarregar por reflexo é justamente o que se faz esperando um depósito cair. O número
            // novo agora vem do botão.
            $saldo = $this->fila->saldoCacheado($chave);

            $provedores[] = [
                'chave' => $chave,
                'nome' => $this->nomeDoProvedor($chave),
                'na_fila' => (clone $aguardando)->count(),
                'custo_estimado' => (float) (clone $aguardando)->sum('custo_estimado'),
                // `null` = provedor não expõe saldo (conta corporativa) ou nunca foi consultado. A
                // tela precisa dizer "não sei" em vez de "R$ 0,00", que faria o admin achar que o
                // depósito não caiu.
                'saldo' => $saldo['valor'],
                'saldo_em' => $saldo['em'],
            ];
        }

        return $this->adminView('autenticado.admin.fila-credito.index', [
            'provedores' => $provedores,
            'pendentes' => ProvedorPedidoRepresado::with('user')
                ->aguardando()->orderBy('id')->limit(200)->get(),
            'recentes' => ProvedorPedidoRepresado::with('user')
                ->whereIn('status', [
                    ProvedorPedidoRepresado::STATUS_CONCLUIDO,
                    ProvedorPedidoRepresado::STATUS_FALHOU,
                ])
                ->orderByDesc('processado_em')->limit(30)->get(),
        ]);
    }

    /** Dispara o processamento da fila de um provedor — o botão que o admin aperta após depositar. */
    public function processar(Request $request, string $provedor)
    {
        if (! $this->fila->executorDe($provedor)) {
            return back()->with('erro', "Provedor desconhecido: {$provedor}.");
        }

        $naFila = ProvedorPedidoRepresado::doProvedor($provedor)->aguardando()->count();

        if ($naFila === 0) {
            return back()->with('aviso', 'Nada na fila para processar.');
        }

        // Em fila, não no request: cada pedido leva ~155 s no RI Digital, então processar aqui
        // estouraria o timeout do web enquanto emolumentos continuariam sendo pagos sem ninguém ver.
        ProcessarFilaCreditoJob::dispatch($provedor);

        return back()->with('sucesso', sprintf(
            'Processamento de %d pedido(s) enviado para a fila. Cada emissão leva alguns minutos; '
            .'acompanhe nesta tela — a lista abaixo vai sendo atualizada conforme os protocolos saem.',
            $naFila
        ));
    }

    /**
     * Consulta o saldo NA ORIGEM agora — o atalho que evita abrir o portal do provedor para saber
     * se o depósito caiu.
     *
     * Ato explícito porque **custa ~R$ 0,20** (`info-conta`) e porque a resposta é o que decide se
     * vale apertar "processar fila": mandar 40 pedidos com o portal vazio queima R$ 0,28 por
     * tentativa sem emitir nada.
     */
    public function consultarSaldo(string $provedor)
    {
        if (! $this->fila->executorDe($provedor)) {
            return back()->with('erro', "Provedor desconhecido: {$provedor}.");
        }

        $saldo = $this->fila->consultarSaldo($provedor);

        if ($saldo['valor'] === null) {
            return back()->with('aviso', 'O provedor não devolveu saldo agora — pode ser conta que '
                .'não expõe crédito ou instabilidade na origem. A chamada foi feita; nada foi cobrado '
                .'do cliente nem protocolado.');
        }

        return back()->with('sucesso', 'Saldo no '.$this->nomeDoProvedor($provedor).': R$ '
            .number_format($saldo['valor'], 2, ',', '.').' (consultado agora).');
    }

    private function nomeDoProvedor(string $chave): string
    {
        return match ($chave) {
            ProvedorPedidoRepresado::PROVEDOR_RI_DIGITAL => 'RI Digital (ONR)',
            'infosimples' => 'InfoSimples',
            default => $chave,
        };
    }
}

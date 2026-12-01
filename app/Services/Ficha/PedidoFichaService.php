<?php

namespace App\Services\Ficha;

use App\Actions\Asaas\CriarDepositoAsaas;
use App\Models\FichaPedido;
use App\Models\MercadoPagoPayment;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Notifications\Ficha\PedidoFichaAtencaoAdmin;
use App\Notifications\Ficha\PedidoFichaCriadoNotification;
use App\Notifications\Ficha\RelatorioFichaProntoNotification;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;
use App\Services\Relatorios\PedidoRelatorioImovel;
use App\Support\Documento;
use App\Support\Ficha\MarcaFicha;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Compra avulsa do "Posso comprar?" na Ficha: cota, cobra no Pix e, pago, abre o R2.
 *
 * O dinheiro anda pelo depósito Asaas que já existe e pelo débito do `PedidoRelatorioImovel`. Aqui
 * só se garante: preço do servidor, trava de venda conferida ANTES do Pix, um relatório por
 * pagamento, e nunca debitar mais do que o Pix pagou. O que não fecha vira `atencao` e espera uma
 * pessoa, inclusive a devolução (decisão do Felipe, 01/12/2026).
 */
class PedidoFichaService
{
    public const PRODUTO = 'posso-comprar';

    private const RECUSA = 'Não conseguimos vender o relatório deste imóvel agora. Fale com a gente pelo e-mail do rodapé.';

    public function __construct(
        private PedidoRelatorioImovel $relatorios,
        private CompradorFicha $compradores,
        private CriarDepositoAsaas $deposito,
        private FonteRegistry $fontes,
    ) {}

    /** @return array{nosso: float, emolumento: float, total: float} */
    public function cotar(array $dados): array
    {
        return $this->orcar(new User, $dados);
    }

    /** @throws RuntimeException mensagem pronta para a tela */
    public function criar(array $dados, ?string $ip, ?string $userAgent): FichaPedido
    {
        $preco = $this->orcar(new User, $dados);
        $pedidoR2 = $this->dadosR2($dados);

        // Antes da conta e do Pix: depois de pago, o cartório não devolve. O texto da trava fala da
        // conta OficialData e não vai para o público.
        $fonte = $this->fontes->get('registradores_matricula');
        if (! $fonte instanceof RegistradoresMatriculaFonte
            || $fonte->motivoVendaBloqueada($this->relatorios->alvoImovel($pedidoR2['imovel'])) !== null) {
            throw new RuntimeException(self::RECUSA);
        }

        $user = $this->compradores->garantir($dados['comprador'], $ip, $userAgent);

        return DB::transaction(function () use ($user, $dados, $pedidoR2, $preco) {
            // Duplo clique: serializa por comprador e devolve o Pix que já existe.
            User::whereKey($user->id)->lockForUpdate()->first();
            $aberto = FichaPedido::where('user_id', $user->id)->where('status', FichaPedido::AGUARDANDO_PAGAMENTO)
                ->where('created_at', '>', now()->subMinutes(30))->latest('id')->get()
                ->first(fn (FichaPedido $p) => $p->dados == $pedidoR2 && $p->valor === $preco['total']);
            if ($aberto !== null) {
                return $aberto;
            }

            $pagamento = $this->deposito->execute($user, $preco['total'], $dados['comprador']['documento'], 'pix',
                descricao: MarcaFicha::NOME.': Posso comprar?');

            $pedido = FichaPedido::create([
                'token' => Str::random(40),
                'produto' => self::PRODUTO,
                'user_id' => $user->id,
                'dados' => $pedidoR2,
                'valor' => $preco['total'],
                'emolumento' => $preco['emolumento'],
                'pagamento_id' => $pagamento->id,
            ]);
            $user->notify(new PedidoFichaCriadoNotification($pedido));

            return $pedido->refresh();
        });
    }

    /** Pagamento confirmado: abre o relatório uma vez. Nunca lança (roda dentro do webhook). */
    public function confirmarPagamento(MercadoPagoPayment $pagamento): void
    {
        $id = FichaPedido::where('pagamento_id', $pagamento->id)->value('id');
        if ($id === null || ! $pagamento->jaCreditado()) {
            return;
        }

        try {
            DB::transaction(function () use ($id) {
                $pedido = FichaPedido::whereKey($id)->lockForUpdate()->first();
                if ($pedido->status !== FichaPedido::AGUARDANDO_PAGAMENTO) {
                    return;
                }

                $relatorio = $this->relatorios->abrir($pedido->user, $pedido->user, $pedido->dados);
                if (! $relatorio->wasRecentlyCreated) {
                    throw new RuntimeException('Já havia um relatório aberto deste imóvel e vendedor; o segundo pagamento ficou no saldo.');
                }
                // Desfaz tudo (débito e job, na mesma conexão) se o preço subiu depois do Pix.
                if (round((float) $relatorio->preco_cobrado, 2) > round($pedido->valor, 2)) {
                    throw new RuntimeException('O preço subiu depois do Pix: pago '.$pedido->valor.', agora '.$relatorio->preco_cobrado.'.');
                }

                $pedido->update(['status' => FichaPedido::EM_PRODUCAO, 'pago_em' => now(), 'relatorio_pedido_id' => $relatorio->id]);
            });
        } catch (\Throwable $e) {
            $this->atencao($id, $e->getMessage(), FichaPedido::AGUARDANDO_PAGAMENTO);
        }
    }

    /** Scheduler: retoma o pago que não abriu e acompanha o que está em produção. */
    public function conferir(): void
    {
        if (! MarcaFicha::ativo()) {
            return;
        }

        FichaPedido::with('pagamento')->where('status', FichaPedido::AGUARDANDO_PAGAMENTO)
            ->whereHas('pagamento', fn ($q) => $q->whereNotNull('credited_at'))->get()
            ->each(fn (FichaPedido $p) => $this->confirmarPagamento($p->pagamento));

        FichaPedido::with(['relatorio', 'user'])->where('status', FichaPedido::EM_PRODUCAO)->get()->each(function (FichaPedido $p) {
            if ($p->relatorio?->status === RelatorioPedido::STATUS_PRONTO) {
                // A troca de status é a trava do e-mail único.
                if (FichaPedido::whereKey($p->id)->where('status', FichaPedido::EM_PRODUCAO)
                    ->update(['status' => FichaPedido::PRONTO, 'avisado_pronto_em' => now()]) === 1) {
                    $p->user->notify(new RelatorioFichaProntoNotification($p));
                }
            } elseif ($p->relatorio === null || $p->relatorio->status === RelatorioPedido::STATUS_FALHOU) {
                $this->atencao($p->id, 'O relatório falhou: '.($p->relatorio?->erro ?? 'sem registro').' Devolver o Pix pelo painel do Asaas.', FichaPedido::EM_PRODUCAO);
            }
        });
    }

    private function atencao(int $id, string $motivo, string $de): void
    {
        try {
            $mudou = FichaPedido::whereKey($id)->where('status', $de)->update([
                'status' => FichaPedido::ATENCAO,
                'motivo_atencao' => mb_substr($motivo, 0, 1000),
                'pago_em' => DB::raw("coalesce(pago_em, '".now()->toDateTimeString()."')"),
            ]);
            Log::error('ficha: pedido pago exige atenção', ['ficha_pedido' => $id, 'motivo' => $motivo]);
            if ($mudou === 1) {
                Notification::send(User::where('is_admin', true)->whereNotNull('email')->get(), new PedidoFichaAtencaoAdmin(FichaPedido::findOrFail($id)));
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** @return array{nosso: float, emolumento: float, total: float} */
    private function orcar(User $owner, array $dados): array
    {
        $preco = $this->relatorios->orcar($owner, $this->dadosR2($dados))['preco'];

        return ['nosso' => (float) $preco['nosso'], 'emolumento' => (float) $preco['emolumento'], 'total' => (float) $preco['total']];
    }

    /** Só os campos do R2: nada mais do pedido público chega ao motor. */
    private function dadosR2(array $dados): array
    {
        $texto = fn (string $chave) => trim((string) data_get($dados, $chave, ''));

        return [
            'imovel' => ['matricula' => $texto('imovel.matricula'), 'cartorio' => $texto('imovel.cartorio'),
                'municipio' => $texto('imovel.municipio'), 'uf' => strtoupper($texto('imovel.uf'))],
            'vendedores' => [['documento' => Documento::normalizar($texto('vendedor.documento')), 'nome' => $texto('vendedor.nome'),
                'nascimento' => $texto('vendedor.nascimento') ?: null]],
            'iptu_prefeitura' => $texto('iptu_prefeitura') ?: null,
            'iptu_inscricao' => $texto('iptu_inscricao') ?: null,
        ];
    }
}

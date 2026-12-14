<?php

namespace App\Actions\Asaas;

use App\Models\CartaoSalvo;
use App\Models\MercadoPagoPayment;
use App\Notifications\CompraConfirmadaNotification;
use App\Notifications\RecargaAutomaticaConfirmadaNotification;
use App\Services\Pagamentos\CarteiraCartoes;
use App\Services\Pagamentos\EstornoCompra;
use App\Services\SaldoService;
use Illuminate\Support\Facades\DB;

/**
 * Aplica uma cobrança AVULSA do Asaas (depósito de saldo) já relida na API por
 * {@see ProcessarCobrancaAsaas}. Espelha o `ProcessarPagamentoMercadoPago`:
 *
 * - paga e ainda não creditada → saldo entra UMA vez (`purchase`, `credited_at`) e o recibo vai depois
 *   do commit;
 * - estornada/contestada → sai do saldo o que voltou ao pagador ({@see EstornoCompra}), parcial pela
 *   soma dos `refunds` concluídos.
 *
 * Só mexe em depósito NOSSO: a linha é achada pelo id da cobrança ou pelo `externalReference`
 * `deposito:{id}`. Qualquer outra cobrança avulsa da conta (guia, cobrança feita no painel) é ignorada.
 */
class ProcessarDepositoAsaas
{
    public function __construct(
        private SaldoService $saldo = new SaldoService,
        private ?EstornoCompra $estornos = null,
        private AplicarRecargaAsaas $recarga = new AplicarRecargaAsaas,
        private ?CarteiraCartoes $carteira = null,
    ) {
        $this->estornos ??= new EstornoCompra($this->saldo);
        $this->carteira ??= app(CarteiraCartoes::class);
    }

    /** @param  array<string, mixed>  $cobranca */
    public function execute(array $cobranca, bool $avisar = true): ?MercadoPagoPayment
    {
        $cobrancaId = (string) ($cobranca['id'] ?? '');
        $status = ProcessarCobrancaAsaas::status($cobranca);
        $recibo = false;
        $estorno = null;
        $acoesRecarga = [];

        $payment = DB::transaction(function () use ($cobranca, $cobrancaId, $status, &$recibo, &$estorno, &$acoesRecarga) {
            $payment = $this->localizar($cobrancaId, $cobranca['externalReference'] ?? null);
            if ($payment === null) {
                return null;
            }

            $statusAnterior = $payment->status;
            $payload = (array) $payment->payload;
            $payload['cobranca'] = $cobranca; // o QR Pix gerado no checkout fica

            $payment->fill([
                'mp_payment_id' => $cobrancaId,
                'status' => $status,
                'status_detail' => (string) ($cobranca['status'] ?? ''),
                'payment_method' => ProcessarCobrancaAsaas::meio($cobranca['billingType'] ?? null) ?? $payment->payment_method,
                'payload' => $payload,
            ]);

            if ($status === MercadoPagoPayment::STATUS_APPROVED && ! $payment->jaCreditado()) {
                $this->saldo->add(
                    $payment->user,
                    (float) $payment->creditos,
                    'purchase',
                    "Compra de saldo: pacote {$payment->pacote} (Asaas #{$cobrancaId})",
                    $payment,
                );
                $payment->credited_at = now();
                $recibo = true;
            }

            $estorno = $this->estornos->ate($payment, $this->alvoEstorno($payment, $cobranca, $status), $status);

            // Cartão salvo único: o depósito e a 1ª recarga pagos no cartão deixam o cartão na carteira
            // (a recarga, logo abaixo, passa a apontar para ele). A cobrança pelo token não muda nada.
            if ($recibo && in_array($payment->tipo, ['avulso', AplicarRecargaAsaas::TIPO_ATIVACAO], true)) {
                $this->carteira->registrarDaCobranca(
                    (int) $payment->user_id,
                    $cobranca,
                    $payment->tipo === 'avulso' ? CartaoSalvo::ORIGEM_DEPOSITO : CartaoSalvo::ORIGEM_RECARGA,
                );
            }

            // Recarga automática: liga com o token da 1ª recarga, ou solta/pausa a cobrança pelo token.
            $acoesRecarga = $this->recarga->aplicar($payment, $cobranca, $status, $statusAnterior, $recibo);

            $payment->save();

            return $payment;
        });

        if ($payment === null) {
            return null;
        }

        if ($estorno !== null) {
            $this->estornos->avisarAdmins($payment, $estorno);
        }

        $this->recarga->depoisDoCommit($acoesRecarga);
        $this->carteira->depoisDoCommit();

        // Compra avulsa da Ficha do Imóvel: abre o relatório (nunca lança) e o recibo de saldo da
        // OficialData não vai para quem comprou lá.
        // Desligada, nem consulta: o depósito de todos não pode depender da tabela dela.
        // Qualquer falha da Ficha nunca derruba o depósito de ninguém. A tabela é conferida antes: no
        // PostgreSQL, consultar tabela inexistente aborta a transação de quem chamou, e o catch não desfaz.
        $daFicha = false;
        try {
            $daFicha = \App\Support\Ficha\MarcaFicha::ativo()
                && \Illuminate\Support\Facades\Schema::hasTable('ficha_pedidos')
                && \App\Models\FichaPedido::where('pagamento_id', $payment->id)->exists();
            if ($daFicha) {
                app(\App\Services\Ficha\PedidoFichaService::class)->confirmarPagamento($payment);
            }
        } catch (\Throwable $e) {
            report($e);
        }

        if ($recibo && $avisar && ! $daFicha && $payment->user !== null) {
            $forma = ['pix' => 'Pix', 'boleto' => 'Boleto', 'credit_card' => 'Cartão', 'debit_card' => 'Cartão de débito'][$payment->payment_method] ?? 'Asaas';
            $payment->user->notify($payment->tipo === AplicarRecargaAsaas::TIPO_COBRANCA
                ? new RecargaAutomaticaConfirmadaNotification((string) $payment->pacote, (float) $payment->valor, $cobrancaId)
                : new CompraConfirmadaNotification((string) $payment->pacote, (float) $payment->valor, $cobrancaId, $forma));
        }

        return $payment;
    }

    private function localizar(string $cobrancaId, ?string $referencia): ?MercadoPagoPayment
    {
        $query = MercadoPagoPayment::query()->lockForUpdate()->where('gateway', MercadoPagoPayment::GATEWAY_ASAAS);

        $payment = $cobrancaId !== '' ? (clone $query)->where('mp_payment_id', $cobrancaId)->first() : null;

        // Pela referência também acha a recarga: a cobrança pelo token que deu timeout do nosso lado
        // não tem o id do Asaas gravado, e ainda assim pode ter passado.
        // Só a nossa: a conta do Asaas é a mesma da Ficha do Imóvel, e os ids dos dois bancos repetem.
        if ($payment === null && preg_match('/^deposito:(\d+)$/', (string) \App\Services\Asaas\PrefixoReferencia::minha($referencia), $m)) {
            $payment = (clone $query)->whereKey((int) $m[1])->whereIn('tipo', ['avulso', ...AplicarRecargaAsaas::TIPOS])->first();
        }

        return $payment;
    }

    /** Quanto desta compra já deveria ter saído do saldo: tudo no estorno/chargeback; a fração devolvida no parcial. */
    private function alvoEstorno(MercadoPagoPayment $payment, array $cobranca, string $status): float
    {
        $creditado = round((float) $payment->creditos, 2);

        if (in_array($status, [MercadoPagoPayment::STATUS_REFUNDED, MercadoPagoPayment::STATUS_CHARGED_BACK], true)) {
            return $creditado;
        }

        $devolvido = collect((array) ($cobranca['refunds'] ?? []))
            ->filter(fn ($r) => is_array($r) && ($r['status'] ?? null) === 'DONE')
            ->sum(fn ($r) => (float) ($r['value'] ?? 0));
        $valor = (float) $payment->valor;

        return $devolvido > 0 && $valor > 0 ? round($creditado * min(1.0, $devolvido / $valor), 2) : 0.0;
    }
}

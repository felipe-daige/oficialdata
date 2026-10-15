<?php

namespace App\Console\Commands;

use App\Actions\Asaas\ProcessarCobrancaAsaas;
use App\Models\AccountSubscription;
use App\Services\Asaas\AsaasClient;
use Illuminate\Console\Command;
use Throwable;

/**
 * Rede de segurança do webhook do Asaas: relê as cobranças de toda assinatura vinculada e aplica as
 * que faltam. Webhook perdido (fila pausada, deploy no meio) não pode virar renovação esquecida nem
 * inadimplência que ninguém viu. Idempotente — só lê (`GET`) e grava o que mudou.
 */
class AsaasConciliarAssinaturasCommand extends Command
{
    protected $signature = 'asaas:conciliar-assinaturas
        {--assinatura= : só esta assinatura (sub_…)}
        {--sem-aviso : não manda e-mail ao cliente (carga inicial de assinatura recém-vinculada)}';

    protected $description = 'Relê no Asaas as cobranças das assinaturas vinculadas e aplica as que faltam';

    public function handle(ProcessarCobrancaAsaas $processar): int
    {
        $asaas = AsaasClient::recebimento();
        $subs = AccountSubscription::whereNotNull('asaas_subscription_id')
            ->when($this->option('assinatura'), fn ($q, $id) => $q->where('asaas_subscription_id', $id))
            ->where('status', '!=', AccountSubscription::STATUS_CANCELADA)
            ->pluck('asaas_subscription_id');

        $falhas = 0;
        foreach ($subs as $id) {
            try {
                foreach ($asaas->cobrancasDaAssinatura($id) as $cobranca) {
                    $pagamento = $processar->execute((string) $cobranca['id'], avisar: ! $this->option('sem-aviso'));
                    $this->line("{$id} · {$cobranca['id']} · ".($pagamento->status ?? 'ignorada'));
                }
            } catch (Throwable $e) {
                $falhas++;
                report($e);
                $this->error("{$id}: {$e->getMessage()}");
            }
        }

        $this->info($subs->count().' assinatura(s) conferida(s).');

        return $falhas === 0 ? self::SUCCESS : self::FAILURE;
    }
}

<?php

namespace App\Console\Commands;

use App\Actions\Asaas\CriarAssinaturaAsaas;
use App\Models\User;
use App\Support\Documento;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Abre no Asaas a assinatura de uma oferta exclusiva (preço negociado de `config/ofertas.php`) e
 * devolve a fatura para mandar ao cliente. Substitui o `preapproval_plan` próprio do Mercado Pago.
 *
 * Sem `--aplicar` só mostra o que seria cobrado — nada sai para o Asaas. Nada muda na conta até a
 * 1ª fatura ser paga; fatura vencida sem pagamento remove a assinatura lá (é preciso abrir de novo).
 */
class AsaasOfertaExclusivaCommand extends Command
{
    protected $signature = 'asaas:oferta-exclusiva
        {user : id do dono da conta}
        {oferta : chave do perfil em config/ofertas.php}
        {--dias=7 : dias até o vencimento da 1ª fatura}
        {--aplicar : cria no Asaas (sem isto, só simula)}';

    protected $description = 'Abre no Asaas a assinatura de uma oferta exclusiva e mostra a fatura';

    public function handle(CriarAssinaturaAsaas $criar): int
    {
        $user = User::find((int) $this->argument('user'));
        $chave = (string) $this->argument('oferta');
        $perfil = config('ofertas.'.$chave);

        if ($user === null || ! is_array($perfil)) {
            $this->error($user === null ? 'Usuário não encontrado.' : "Oferta desconhecida: {$chave}.");

            return self::FAILURE;
        }

        $doc = $user->cnpj ?: $user->cpf;
        $this->line(($perfil['rotulo'] ?? $chave).' · R$ '.number_format((float) $perfil['mensalidade'], 2, ',', '.').'/mês');
        $this->line("Conta {$user->id} · {$user->email} · ".($user->empresa ?: $user->name).' · '.(Documento::formatar($doc) ?? 'sem documento'));

        if (! $this->option('aplicar')) {
            $this->comment('Simulação. Use --aplicar para criar no Asaas.');

            return self::SUCCESS;
        }

        try {
            $fatura = $criar->oferta($user, $chave, max(1, (int) $this->option('dias')));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Assinatura {$fatura['asaas_subscription_id']} criada. Fatura para o cliente:");
        $this->line($fatura['invoice_url']);

        return self::SUCCESS;
    }
}

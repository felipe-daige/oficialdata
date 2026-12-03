<?php

namespace App\Console\Commands;

use App\Services\Asaas\AsaasClient;
use Illuminate\Console\Command;

/**
 * Cadastra (ou atualiza) no Asaas o webhook de recebimento, apontando para `api.asaas.webhook` com o
 * token de `services.asaas.webhook_token` — sem copiar segredo para o painel à mão.
 *
 * Sem `--aplicar` só mostra o que existe e o que seria gravado. Eventos conferidos contra a API do
 * sandbox em 2026-10-15 (nome inválido devolve 400).
 */
class AsaasWebhookRecebimentoCommand extends Command
{
    public const NOME = 'oficialdata-recebimento';

    public const NOME_FICHA = 'ficha-recebimento';

    public const EVENTOS = [
        'PAYMENT_CONFIRMED', 'PAYMENT_RECEIVED', 'PAYMENT_OVERDUE', 'PAYMENT_DELETED', 'PAYMENT_RESTORED',
        'PAYMENT_REFUNDED', 'PAYMENT_PARTIALLY_REFUNDED', 'PAYMENT_CHARGEBACK_REQUESTED',
        'SUBSCRIPTION_DELETED', 'SUBSCRIPTION_INACTIVATED',
    ];

    protected $signature = 'asaas:webhook-recebimento {--email= : e-mail que o Asaas avisa se a fila parar} {--aplicar : grava no Asaas}';

    protected $description = 'Cadastra no Asaas o webhook de recebimento (cobranças e assinaturas)';

    public function handle(): int
    {
        $token = \App\Services\Asaas\TokenWebhook::valor();
        if (strlen($token) < 32) {
            $this->error('Token do webhook vazio ou curto (mínimo 32).');

            return self::FAILURE;
        }

        // 🔴 A conta do Asaas é a mesma da Ficha do Imóvel (APP_PAPEL=ficha): cada instalação tem o próprio
        // aviso. Na Ficha, endereço fixo (FICHA_URL) e busca SÓ pelo nome: com APP_URL errado, achar pelo
        // endereço sobrescreveria o aviso da OficialData.
        $ficha = config('app.papel') === 'ficha';
        if ($ficha && ! \App\Support\Ficha\MarcaFicha::ativo()) {
            $this->error('FICHA_URL vazio: sem o endereço da Ficha não há aviso a cadastrar.');

            return self::FAILURE;
        }
        $nome = $ficha ? self::NOME_FICHA : self::NOME;
        $url = $ficha ? \App\Support\Ficha\MarcaFicha::url('/api/asaas/webhook') : route('api.asaas.webhook');
        $asaas = AsaasClient::recebimento();
        $existente = collect($asaas->webhooks())->first(fn (array $w) => ($w['name'] ?? null) === $nome || (! $ficha && ($w['url'] ?? null) === $url));

        $this->line('Ambiente: '.$asaas->ambiente().' · URL: '.$url);
        $this->line($existente ? "Existe: {$existente['id']} (enabled=".json_encode($existente['enabled'] ?? null).')' : 'Não existe ainda.');

        if (! $this->option('aplicar')) {
            $this->comment('Simulação. Use --aplicar para gravar.');

            return self::SUCCESS;
        }

        $salvo = $asaas->salvarWebhook([
            'name' => $nome,
            'url' => $url,
            'email' => (string) ($this->option('email') ?: config('mail.from.address')),
            'enabled' => true,
            'interrupted' => false,
            'apiVersion' => 3,
            'authToken' => $token,
            'sendType' => 'SEQUENTIALLY',
            'events' => self::EVENTOS,
        ], $existente['id'] ?? null);

        $this->info('Webhook gravado: '.($salvo['id'] ?? '?'));

        return self::SUCCESS;
    }
}

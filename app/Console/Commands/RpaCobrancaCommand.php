<?php

namespace App\Console\Commands;

use App\Services\Rpa\EstadoLeitura;
use App\Services\Rpa\RpaClient;
use Illuminate\Console\Command;

/**
 * "O dinheiro saiu, e o serviço começou?" — as duas perguntas que um pedido pago levanta quando o
 * PNB não responde.
 *
 * Nasceu de um caso real (2026-08-19): a cobrança `7b34472a…` ficou `Efetivado` no SIPE, com R$ 7,62
 * debitados do saldo, e o pedido `PB260800065219` NUNCA apareceu no PNB. Sem esta ferramenta o
 * diagnóstico é "sumiu o pedido"; com ela é "pagamos e eles não iniciaram", que é o que se leva para
 * um chamado.
 *
 * 🔴 Só leitura. Não protocola, não paga, não custa nada — pagar um pendente é `--pagar`, que exige
 * a trava `RPA_ONR_PERMITIR_PROTOCOLO` aberta no container e o slug do pedido.
 */
class RpaCobrancaCommand extends Command
{
    protected $signature = 'rpa:cobranca
                            {id : uuid da cobrança no SIPE (`cobranca_uuid` da criação do pedido)}
                            {--pagar= : slug do pedido; PAGA a cobrança com saldo (custa emolumento)}';

    protected $description = 'Consulta (ou paga) uma cobrança do PNB no SIPE';

    public function handle(RpaClient $rpa): int
    {
        if (! $rpa->configurado()) {
            $this->error('RPA_TOKEN ausente no .env — o container recusaria a chamada.');

            return self::FAILURE;
        }

        $id = (string) $this->argument('id');
        $resposta = $rpa->cobranca($id);

        if (EstadoLeitura::de($resposta['estado'] ?? 'FALHA') === EstadoLeitura::FALHA) {
            $this->error('Falha ('.($resposta['codigo'] ?? '?').'): '.($resposta['mensagem'] ?? ''));

            return self::FAILURE;
        }

        $vendor = $resposta['vendorStatus'] ?? null;
        $this->table(['Item', 'Valor'], [
            ['protocolo', (string) ($resposta['protocolo'] ?? '—')],
            ['status do pagamento', (string) ($resposta['status'] ?? '—')],
            ['forma', (string) ($resposta['formaPagamento'] ?? '—')],
            ['valor', 'R$ '.number_format((float) ($resposta['valor'] ?? 0), 2, ',', '.')],
            ['pago em', (string) ($resposta['pagoEm'] ?? '—')],
            ['vence em', (string) ($resposta['venceEm'] ?? '—')],
            // Campo do SIPE, mostrado cru: vem nulo até em pedido que deu certo, então não vale
            // como prova de nada — está aqui só para o chamado no ONR.
            ['vendor_status (SIPE)', $vendor === null ? '—' : (string) $vendor],
        ]);

        // 🔴 `vendor_status` NÃO serve de sinal: o pedido que deu certo (PB260800060888, respondido
        // com matrícula) também tem `vendor_status: null`. Medido em 2026-08-19 comparando os dois.
        // Quem responde "o serviço saiu?" é a LISTAGEM do PNB — por isso o comando manda olhar lá.
        if (($resposta['status'] ?? null) === 'Efetivado') {
            $this->line('Pagamento confirmado no SIPE. Se o serviço saiu, quem diz é a listagem do PNB:');
            $this->line('  php artisan tinker --execute=\'print_r(app(\\App\\Services\\Rpa\\RpaClient::class)->listagem());\'');
        }

        $slug = (string) ($this->option('pagar') ?? '');
        if ($slug === '') {
            return self::SUCCESS;
        }

        if (($resposta['status'] ?? null) === 'Efetivado') {
            $this->error('Esta cobrança JÁ está Efetivada — pagar de novo seria cobrar duas vezes.');

            return self::FAILURE;
        }

        if (! $this->confirm('Pagar R$ '.number_format((float) ($resposta['valor'] ?? 0), 2, ',', '.').' com saldo, agora?', false)) {
            $this->line('Nada foi pago.');

            return self::SUCCESS;
        }

        $pago = $rpa->pagarPendente($slug, $id, esperar: true); // comando de operador: mostra o resultado na hora
        if (EstadoLeitura::de($pago['estado'] ?? 'FALHA') === EstadoLeitura::FALHA) {
            $this->error('Pagamento falhou ('.($pago['codigo'] ?? '?').'): '.($pago['mensagem'] ?? ''));

            return self::FAILURE;
        }

        $this->info('Pago. Status da pesquisa: '.($pago['status'] ?? '—'));

        return self::SUCCESS;
    }
}

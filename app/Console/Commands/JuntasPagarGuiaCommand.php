<?php

namespace App\Console\Commands;

use App\Services\Asaas\AsaasClient;
use App\Services\Asaas\GuiaRecusada;
use App\Services\Asaas\PagadorGuiaPix;
use Illuminate\Console\Command;

/**
 * Paga, à mão e conferido, a guia (DUA-ES/DAE-MG) que o robô da junta gerou — o 1º pedido pago.
 *
 * Sem `--confirmar` é SIMULAÇÃO: decodifica o Pix na Asaas e mostra valor, recebedor e se ele está
 * em `ASAAS_RECEBEDORES_GUIA` — nada sai da conta. Com `--confirmar`, paga pelo `PagadorGuiaPix`
 * (as mesmas três travas do robô) e acompanha a transação até o status final.
 *
 * `--producao` troca o ambiente SÓ neste processo: o `.env` segue em sandbox até a rotina automática
 * existir. O webhook de validação de saque (app-1) aceita o token dos dois painéis e lê a autorização
 * do cache compartilhado, então aprova o pagamento feito daqui.
 *
 * Robô da guia: `docker/rpa/ferramentas/jucees-pedido.mjs`. Doc: docs/provedores/jucer/junta-comercial-ro.md.
 */
class JuntasPagarGuiaCommand extends Command
{
    protected $signature = 'juntas:pagar-guia
        {pix : Pix copia-e-cola da guia (começa em 000201)}
        {valor : valor esperado em reais, ex.: 16.74}
        {--referencia= : descrição na Asaas (ex.: JUCEES inteiro teor 32900912649)}
        {--producao : usar a conta REAL (sem isto, sandbox)}
        {--confirmar : pagar de verdade (sem isto, só simula)}';

    protected $description = 'Confere e paga pela Asaas o Pix de uma guia de junta comercial';

    public function handle(AsaasClient $asaas, PagadorGuiaPix $pagador): int
    {
        if ($this->option('producao')) {
            config(['services.asaas.ambiente' => 'producao']);
        }

        $pix = trim((string) $this->argument('pix'));
        $valor = (float) str_replace(',', '.', (string) $this->argument('valor'));
        $referencia = (string) ($this->option('referencia') ?: 'Guia de junta comercial');

        if (! str_starts_with($pix, '000201') || $valor <= 0) {
            $this->error('Pix (000201…) e valor positivo são obrigatórios.');

            return self::INVALID;
        }

        $this->line('Ambiente Asaas: <comment>'.$asaas->ambiente().'</comment>');

        if (! $asaas->configurado()) {
            $this->error('Asaas sem chave de API para este ambiente.');

            return self::FAILURE;
        }

        $saldo = $asaas->saldo();
        $qr = $asaas->decodificarQrPix($pix);
        $recebedor = preg_replace('/\D/', '', (string) ($qr['receiver']['cpfCnpj'] ?? ''));
        $aceito = in_array($recebedor, (array) config('services.asaas.recebedores_guia', []), true);

        $this->table(['Campo', 'Valor'], [
            ['Saldo da conta', 'R$ '.number_format((float) ($saldo['balance'] ?? 0), 2, ',', '.')],
            ['Valor do QR', 'R$ '.number_format((float) ($qr['totalValue'] ?? $qr['value'] ?? 0), 2, ',', '.')],
            ['Valor esperado', 'R$ '.number_format($valor, 2, ',', '.')],
            ['Recebedor', ($qr['receiver']['name'] ?? '?').' · '.$recebedor],
            ['Recebedor na lista aceita', $aceito ? 'sim' : 'NÃO — incluir em ASAAS_RECEBEDORES_GUIA só se for o órgão certo'],
            ['Aceita valor livre', ($qr['canBePaidWithDifferentValue'] ?? false) ? 'SIM (não é guia)' : 'não'],
        ]);

        if (! $this->option('confirmar')) {
            $this->info('Simulação: nada foi pago. Repita com --confirmar para pagar.');

            return self::SUCCESS;
        }

        try {
            $tx = $pagador->pagar($pix, $valor, $referencia);
        } catch (GuiaRecusada $e) {
            $this->error('Recusado antes de pagar: '.$e->getMessage());

            return self::FAILURE;
        }

        $id = (string) $tx['id'];
        $this->line("Transação criada: <comment>{$id}</comment> ({$tx['status']})");

        // A resposta do pay não é confirmação: o status final vem da consulta (~25 s no sandbox).
        $status = (string) ($tx['status'] ?? '');
        for ($i = 0; $i < 24 && ! in_array($status, ['DONE', 'CANCELLED', 'REFUSED', 'FAILED'], true); $i++) {
            sleep(5);
            $status = (string) ($asaas->transacaoPix($id)['status'] ?? '');
            $this->line("  status: {$status}");
        }

        if ($status !== 'DONE') {
            $this->error("A transação não concluiu (status {$status}). Conferir no painel da Asaas antes de repetir.");

            return self::FAILURE;
        }

        $this->info("Pago. Transação {$id} DONE. A certidão sai quando a SEFAZ reconhecer o pagamento.");

        return self::SUCCESS;
    }
}

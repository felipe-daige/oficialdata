<?php

namespace App\Console\Commands;

use App\Models\PesquisaPreviaPedido;
use App\Services\Rpa\PesquisaPreviaService;
use App\Services\Rpa\ReconciliacaoPesquisaPrevia;
use App\Services\Rpa\RpaClient;
use Illuminate\Console\Command;

/**
 * A varredura que fecha o ciclo: confere na ORIGEM o que as nossas linhas dizem.
 *
 * 🔴 Só LÊ. Nunca paga, nunca protocola. O risco medido é `criar-sem-pagar` e, pior, `dinheiro
 * fora sem serviço` — nos dois casos repetir a ação é o erro. Esta varredura marca `divergente` e
 * chama o humano; retomar um pendente é decisão consciente, via `rpa:cobranca --pagar`.
 *
 * Pendente vence em 5 dias no portal. Rodar isto diariamente é o que evita descobrir um pendente
 * depois do vencimento — ou um pago que a origem nunca entregou.
 */
class RpaReconciliarCommand extends Command
{
    protected $signature = 'rpa:reconciliar
                            {--limite=25 : quantos pedidos conferir nesta passada}
                            {--idade=30 : só reconfere quem não é conferido há N minutos}
                            {--divergentes : inclui os já marcados como divergentes (para depois do chamado)}
                            {--listagem : varre a LISTAGEM da origem atrás de pedido pago sem linha nossa (F3)}
                            {--dias=90 : janela da varredura da listagem}
                            {--aplicar : com --listagem, grava o protocolo no meio-órfão e avisa os admins}';

    protected $description = 'Confere na origem os pedidos de Pesquisa Prévia em aberto';

    public function handle(RpaClient $rpa, PesquisaPreviaService $servico, ReconciliacaoPesquisaPrevia $reconciliacao): int
    {
        if (! $rpa->configurado()) {
            $this->error('RPA_TOKEN ausente no .env.');

            return self::FAILURE;
        }

        if ($this->option('listagem')) {
            return $this->varrerListagem($reconciliacao);
        }

        $idade = now()->subMinutes((int) $this->option('idade'));

        // Divergente sai da varredura de propósito: precisa de humano, não de mais poll. Volta só
        // com `--divergentes`, que é o que se roda depois de o ONR responder um chamado.
        $base = $this->option('divergentes')
            ? PesquisaPreviaPedido::query()->whereIn('estado', [
                PesquisaPreviaPedido::CRIADO, PesquisaPreviaPedido::PAGO, PesquisaPreviaPedido::DIVERGENTE,
            ])
            : PesquisaPreviaPedido::emAberto();

        $pedidos = $base
            ->where(fn ($q) => $q->whereNull('conferido_em')->orWhere('conferido_em', '<', $idade))
            ->orderBy('conferido_em')
            ->limit((int) $this->option('limite'))
            ->get();

        if ($pedidos->isEmpty()) {
            $this->info('Nada a reconciliar.');

            return self::SUCCESS;
        }

        $linhas = [];
        $divergentes = 0;

        foreach ($pedidos as $pedido) {
            $antes = $pedido->estado;
            $conferido = $servico->conferir($pedido);

            $linhas[] = [
                $conferido->protocolo ?? '—',
                $antes,
                $conferido->estado,
                $conferido->status_pagamento ?? '—',
                $conferido->debitou() ? 'sim' : 'não',
            ];

            $divergentes += $conferido->estado === PesquisaPreviaPedido::DIVERGENTE ? 1 : 0;
        }

        $this->table(['protocolo', 'antes', 'agora', 'pagamento', 'debitou'], $linhas);

        if ($divergentes > 0) {
            // O aviso é o produto: divergente = dinheiro nosso do lado deles sem serviço entregue.
            $this->warn("🔴 {$divergentes} pedido(s) DIVERGENTE(s): pago e sem serviço na origem. Abrir chamado no ONR — não repetir pagamento.");
        }

        return self::SUCCESS;
    }

    /**
     * A varredura no sentido ORIGEM → nós: pedido pago no portal sobre o qual não temos linha.
     *
     * 🔴 É a metade que faltava do ciclo, e é a que custa dinheiro. `conferir()` parte da nossa
     * linha; quando a linha não existe — como nos dois pedidos de R$ 15,24 de 2026-08-19 —, ele
     * nunca vai encontrar nada. Aqui a pergunta é feita ao contrário.
     *
     * Sem `--aplicar` é ENSAIO: lista o que faria e não escreve nem avisa ninguém. É a mesma
     * disciplina do `bens:reclassificar-imoveis` e do wipe, e pelo mesmo motivo — a passada que
     * mexe em dinheiro se lê antes de rodar.
     */
    private function varrerListagem(ReconciliacaoPesquisaPrevia $reconciliacao): int
    {
        $aplicar = (bool) $this->option('aplicar');
        $resumo = $reconciliacao->varrer((int) $this->option('dias'), $aplicar);

        if ($resumo['erro'] !== null) {
            // Origem fora não é falha nossa e não é achado: dizer "0 órfãos" aqui seria afirmar
            // que está tudo certo com base numa leitura que não aconteceu — o falso "nada consta".
            $this->error('Listagem do PNB indisponível: '.$resumo['erro'].'. Nada foi conferido.');

            return self::FAILURE;
        }

        $novos = $resumo['orfaos_novos'] ?? $resumo['orfaos'];
        $reconhecidos = count($resumo['orfaos']) - count($novos);

        $this->info(sprintf(
            '%s: %d pedido(s) lidos na origem · %d já conhecidos · %d meio-órfãos · %d órfãos%s.',
            $aplicar ? 'Varredura' : 'Varredura (ENSAIO)',
            $resumo['lidos'],
            $resumo['casados'],
            count($resumo['adotados']),
            count($resumo['orfaos']),
            $reconhecidos > 0 ? " ({$reconhecidos} já reconhecido(s))" : '',
        ));

        if ($resumo['truncada']) {
            // O container pede 100 itens da página 1 e só. A bisseção da janela cobre quase tudo,
            // mas um único dia com mais de 100 pedidos não tem como ser fatiado — e um protocolo
            // que ficou de fora seria lido por `conferir()` como "sumiu da origem", ou seja,
            // DIVERGENTE. Melhor declarar o recorte do que emitir alarme falso de dinheiro perdido.
            $this->warn('⚠️ A listagem veio truncada em algum trecho da janela (mais de 100 pedidos num único dia). Rode com --dias menor para cobrir o resto.');
        }

        if ($resumo['adotados'] !== []) {
            $this->table(
                ['protocolo', 'pedido local', 'documento', 'status', 'valor'],
                array_map(fn (array $a) => [
                    $a['protocolo'], $a['pedido_id'], $a['documento'], $a['status'] ?? '—', $a['valor'] ?? '—',
                ], $resumo['adotados']),
            );
            $this->line($aplicar
                ? 'Protocolo gravado nas linhas acima — eram pedidos nossos que perderam o vínculo.'
                : 'Rode com --aplicar para gravar o protocolo nessas linhas.');
        }

        if ($resumo['orfaos'] !== []) {
            // ⚠️ A tabela mostra TODOS, reconhecidos inclusive, com o motivo na última coluna.
            // Sumir com eles da listagem seria apagar dinheiro do relatório: o que a lista de
            // `orfaos_reconhecidos` silencia é o AVISO, nunca o número.
            $this->table(
                ['protocolo', 'documento', 'nome', 'status', 'valor', 'pedido em', 'decisão'],
                array_map(fn (array $o) => [
                    $o['protocolo'], $o['documento'], $o['nome'] ?? '—',
                    $o['status'] ?? '—', $o['valor'] ?? '—', $o['pedido_em'] ?? '—',
                    $o['reconhecido'] ?? '🔴 NOVO',
                ], $resumo['orfaos']),
            );

            $totalNovos = array_sum(array_map(fn (array $o) => (float) ($o['valor'] ?? 0), $novos));

            if ($novos !== []) {
                $this->warn(sprintf(
                    '🔴 %d pedido(s) NOVO(s) pago(s) no ONR SEM linha nossa%s. Não repetir o pedido — o emolumento não estorna.',
                    count($novos),
                    $totalNovos > 0 ? sprintf(' (R$ %s expostos)', number_format($totalNovos, 2, ',', '.')) : '',
                ));

                if ($aplicar) {
                    $this->line('Admins avisados por e-mail e Telegram.');
                }
            } else {
                $this->line('Nenhum órfão novo — os listados acima já têm decisão registrada em `rpa.onr.orfaos_reconhecidos`.');
            }
        }

        return self::SUCCESS;
    }
}

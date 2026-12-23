<?php

namespace App\Jobs;

use App\Models\PesquisaPreviaPedido;
use App\Services\Consultas\Cartorio\EsperaCaixaOnr;
use App\Services\Rpa\PesquisaPreviaService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * A FILA entre o Laravel e o RPA — a arquitetura cravada em 2026-08-19:
 * *"deve haver uma fila de pedidos entre o Laravel e o(s) RPA(s) sempre, para não ter conflitos"*.
 *
 * 🔴 **Por que a fila existe: a sessão do portal é ÚNICA por conta.** Dois pedidos rodando em
 * paralelo na mesma conta se atropelam — um sobrescreve o cookie jar / o token do outro no meio de
 * um ato PAGO. A requisição web nunca fala com o RPA; ela grava a linha, enfileira e devolve na
 * hora. Aqui os pedidos passam um a um.
 *
 * O serial é garantido em DUAS camadas, de propósito:
 *   - aqui, `WithoutOverlapping` chaveado pela CONTA: dois jobs da mesma conta não rodam juntos,
 *     mesmo com vários workers — e somar contas passa a ser paralelismo real, sem tocar em código;
 *   - no container, mutex por conta + 1 browser/1 aba.
 * A de cima impede o conflito nascer; a de baixo é a rede de segurança se um worker escapar.
 *
 * 🔴 **`tries = 1` e nenhum `release()` cego.** Retry automático aqui é bug de dinheiro: protocolar
 * de novo paga de novo, e o portal já mostrou devolver erro COM o débito feito. Só há reenfileiro
 * quando NADA aconteceu no portal (disjuntor aberto, saldo insuficiente, trava fechada) — e mesmo
 * assim com teto de tentativas. O resto é trabalho da reconciliação (`rpa:reconciliar`).
 */
class ProcessarPesquisaPreviaRpaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    /** Criar + pagar + poll curto no container. Acima disso é a origem travando, não trabalho. */
    public int $timeout = 300;

    /** Teto de esperas por indisponibilidade/saldo. Depois disso o pedido espera humano, não fila. */
    private const TENTATIVAS_MAX = 8;

    /** Backoff da espera, em minutos: origem em manutenção dura dezenas de minutos. */
    private const ESPERA_MINUTOS = 10;

    public function __construct(public int $pedidoId) {}

    /** Prévia esperando crédito além do prazo: encerra sem tocar o portal e avisa. `true` se encerrou. */
    public static function encerrarSeVencida(PesquisaPreviaPedido $pedido): bool
    {
        if (now()->lt(EsperaCaixaOnr::venceEmPrevia($pedido))) {
            return false;
        }
        $ilegivel = (((array) ($pedido->erro ?? []))['codigo'] ?? null) === 'SALDO_ILEGIVEL';
        $motivo = $ilegivel ? 'a sessão do ONR não voltou a tempo' : 'o crédito do ONR não cobriu o emolumento a tempo';
        if (app(PesquisaPreviaService::class)->encerrar($pedido, $ilegivel ? 'SALDO_ILEGIVEL' : 'SEM_SALDO', ucfirst($motivo).'.')) {
            app(EsperaCaixaOnr::class)->avisarPreviaDevolvida($pedido, $motivo);
        }

        return true;
    }

    /** @return list<object> */
    public function middleware(): array
    {
        $conta = PesquisaPreviaPedido::find($this->pedidoId)?->conta ?? 'principal';

        // `dontRelease()`: job que esbarrou no lock é descartado, não empilhado — a fila não pode
        // inchar de duplicatas da mesma conta. Quem garante que ninguém se perde é a varredura.
        return [(new WithoutOverlapping("rpa:conta:{$conta}"))->dontRelease()];
    }

    public function handle(PesquisaPreviaService $servico): void
    {
        $pedido = PesquisaPreviaPedido::find($this->pedidoId);

        if ($pedido === null) {
            return;
        }

        if (! in_array($pedido->estado, [PesquisaPreviaPedido::ENFILEIRADO, PesquisaPreviaPedido::CRIADO], true)) {
            $this->chamarProximo($pedido);

            return; // já resolvido, divergente ou apagado: nada a fazer, e repetir custaria dinheiro
        }

        $porta = $servico->podeProtocolar($pedido);

        if (! $porta['pode']) {
            $codigo = (string) $porta['codigo'];

            // 🔴 Duplicata não passa esperando 10 min: a janela da trava é de dias. Adiar só
            // segurava o cliente até a tela desistir (180 s) com a mensagem genérica "refaça a
            // busca". Encerra na hora, com o motivo, se nada foi ao portal.
            if ($codigo === 'DUPLICATA_NA_ORIGEM' && ! $pedido->tocouOPortal()) {
                $servico->encerrar($pedido, $codigo, (string) $porta['motivo']);
            } else {
                $this->adiar($pedido, $codigo, (string) $porta['motivo']);
            }

            // Motivo do PEDIDO (o saldo que não cobre este pode cobrir o próximo; a duplicata é
            // deste documento): a conta passa a vez. Motivo GERAL (trava, manutenção) barraria o
            // próximo do mesmo jeito, e cada volta gastaria uma tentativa dele.
            if (in_array($codigo, ['DUPLICATA_NA_ORIGEM', 'SEM_SALDO'], true)) {
                $this->chamarProximo($pedido);
            }

            return;
        }

        try {
            $this->processar($servico, $pedido);
        } finally {
            $this->chamarProximo($pedido);
        }
    }

    private function processar(PesquisaPreviaService $servico, PesquisaPreviaPedido $pedido): void
    {

        $pedido->increment('tentativas');

        // Etapa 1 — criar (grátis). Um pedido que já tem protocolo NÃO é criado de novo: a linha é
        // a memória que impede o segundo emolumento.
        if (! $pedido->tocouOPortal()) {
            $servico->protocolar($pedido);
            $pedido->refresh();

            if (! $pedido->tocouOPortal()) {
                return; // falhou sem tocar no portal; o erro já está gravado na linha
            }
        }

        // Etapa 2 — pagar (debita). Só sai daqui pago, divergente ou pendente para a varredura.
        if ($pedido->estado === PesquisaPreviaPedido::CRIADO) {
            $servico->pagar($pedido);

            // Pago sem esperar a origem: a espera vira sondas curtas, fora da trava da conta.
            if ($pedido->refresh()->estado === PesquisaPreviaPedido::PAGO && config('rpa.onr.pagar_sem_esperar', true)) {
                AcompanharPesquisaPreviaJob::agendar($pedido->id);
            }
        }

        Log::info('Pesquisa Prévia processada pela fila do RPA', [
            'pedido' => $pedido->id,
            'conta' => $pedido->conta,
            'estado' => $pedido->refresh()->estado,
            'protocolo' => $pedido->protocolo,
        ]);
    }

    /**
     * A vez da conta ficou livre: chama o próximo pedido que esperava por ela.
     *
     * 🔴 O job que esbarra na trava da conta é DESCARTADO (`dontRelease()`, ver `middleware()`) — e
     * nada o reenfileirava: em rajada (a API mandando dez de uma vez) só o primeiro andava, e os
     * outros ficavam ENFILEIRADOS para sempre, reservando caixa. O mais antigo que nunca rodou
     * (`tentativas = 0`; adiado tem o próprio retorno agendado) vai para a fila com folga de 2 s, o
     * tempo de a trava deste job ser solta. `rpa:pesquisa-previa-despachar` é a rede de segurança.
     */
    private function chamarProximo(PesquisaPreviaPedido $atual): void
    {
        $proximo = PesquisaPreviaPedido::query()
            ->where('conta', $atual->conta)
            ->where('estado', PesquisaPreviaPedido::ENFILEIRADO)
            ->where('tentativas', 0)
            ->whereKeyNot($atual->id)
            ->orderBy('enfileirado_em')
            ->orderBy('id')
            ->first();

        if ($proximo !== null) {
            self::dispatch($proximo->id)->onQueue($proximo->fila())->delay(now()->addSeconds(2));
        }
    }

    /**
     * Nada aconteceu no portal: guarda o motivo e tenta de novo mais tarde — ou para, se já esperou
     * demais. Parar é melhor que insistir: pedido preso por saldo precisa de depósito, não de fila.
     */
    private function adiar(PesquisaPreviaPedido $pedido, string $codigo, string $motivo): void
    {
        $pedido->increment('tentativas');
        $pedido->update(['erro' => ['codigo' => $codigo, 'mensagem' => $motivo]]);

        // Sem crédito NOSSO no ONR (EsperaCaixaOnr, 11/12/2026): espera até o prazo, com aviso ao admin,
        // em vez de parar calada depois de 8 voltas. Vencida, encerra sem tocar o portal (devolução pela
        // entrega tardia ou pelo relatório).
        // Saldo ilegível (sessão do ONR caída) espera do mesmo jeito, mas sem aviso de recarga: quem avisa
        // a queda é o `rpa:sessao-manter` (OnrSessaoAviso).
        if (in_array($codigo, ['SEM_SALDO', 'SALDO_ILEGIVEL'], true) && EsperaCaixaOnr::horas() > 0) {
            if (self::encerrarSeVencida($pedido)) {
                return;
            }
            if ($codigo === 'SEM_SALDO' && (int) $pedido->tentativas === 1) {
                app(EsperaCaixaOnr::class)->avisarEntrada();
            }
            self::dispatch($pedido->id)->onQueue($pedido->fila())->delay(now()->addMinutes(EsperaCaixaOnr::RETENTAR_MINUTOS));

            return;
        }

        if ($pedido->tentativas >= self::TENTATIVAS_MAX) {
            Log::warning('Pesquisa Prévia parada: esperou demais para poder protocolar', [
                'pedido' => $pedido->id, 'codigo' => $codigo, 'tentativas' => $pedido->tentativas,
            ]);

            return;
        }

        self::dispatch($pedido->id)->onQueue($pedido->fila())->delay(now()->addMinutes(self::ESPERA_MINUTOS));
    }
}

<?php

namespace App\Jobs;

use App\Models\Processo;
use App\Services\Monitoramento\CobrancaMonitoramento;
use App\Services\Monitoramento\ProgressoVarredura;
use App\Services\Monitoramento\VarreduraProcessos;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Inicialização fora do scheduler — cobra a primeira varredura e, quando necessário, traz a linha
 * de base do processo recém-assinado.
 *
 * O scheduler (`monitoramento:varrer-processos`) é `hourly`, então marcar
 * `proxima_varredura_em = now()` na ativação deixa o processo até 60 minutos com a timeline vazia:
 * o usuário paga e olha para uma tela em branco, que é indistinguível de defeito. Este job faz a
 * primeira varredura agora, com a MESMA `VarreduraProcessos` do comando. O débito acontece aqui,
 * antes da chamada externa: ativar não pode entregar a consulta e deixar a cobrança para depois.
 *
 * Recebe a COLEÇÃO de ids, nunca um id por job: `VarreduraProcessos::agrupar()` emite uma chamada
 * por documento cobrindo até 25 processos, e um job por processo transformaria o lote de 25 vindo
 * da busca em 25 chamadas pagas — justamente onde o agrupamento vale mais.
 *
 * Spec: docs/produtos/monitoramento-processos/espera-fora-do-modal.md
 */
class VarrerProcessosJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    /** @param  list<int>  $processoIds */
    public function __construct(public array $processoIds) {}

    public function handle(VarreduraProcessos $varredura, CobrancaMonitoramento $cobranca): void
    {
        $processos = Processo::query()
            ->whereIn('id', $this->processoIds)
            ->where('monitorado', true)
            ->with(['participante', 'cliente'])
            ->get();

        if ($processos->isEmpty()) {
            return;
        }

        $progresso = app(ProgressoVarredura::class);

        // Partição ANTES da cobrança, e não depois (invertido em 2026-08-18, quando o preço passou
        // a ser por varredura). Processo vindo da busca por documento já tem o histórico coletado e
        // este job não vai consultá-lo: no modelo mensal cobrá-lo aqui abria o mês que ele ia
        // consumir, mas agora seria debitar R$ 0,60 por uma verificação que nunca acontece.
        [$semLinhaDeBase, $comLinhaDeBase] = $processos
            ->partition(fn (Processo $processo) => $processo->ultima_verificacao_em === null
                && ! $processo->movimentacoes()->exists());

        // A consulta avulsa que descobriu o processo já vale como linha de base. A próxima leitura
        // segue a frequência contratada, em vez de o scheduler duplicá-la no próximo tick horário.
        $comLinhaDeBase->each(fn (Processo $processo) => $processo->update([
            'proxima_varredura_em' => now()
                ->addDays(max(1, (int) $processo->frequencia_dias))
                ->startOfDay()
                ->addHours(6),
        ]));

        // Ninguém vai consultar estes: o histórico já está no acervo. Sem o desfecho explícito, o
        // detalhe de um processo REATIVADO (tem `ultima_verificacao_em`, mas zero movimentação)
        // ficaria com o banner girando por uma varredura que este job decidiu não fazer.
        if ($comLinhaDeBase->isNotEmpty()) {
            $progresso->concluir($comLinhaDeBase, 0,
                'O histórico veio da consulta que descobriu o processo — não cobramos duas vezes '
                    .'pelo mesmo dado. A próxima leitura segue a frequência contratada.');
        }

        // Todo desfecho fecha a espera. O banner do detalhe pergunta "já chegou?" desde a
        // ativação; caminho que sai daqui sem emitir estado terminal deixa o spinner girando até o
        // teto do poll — que é o defeito que a F6 veio remover, reintroduzido pela porta da
        // cobrança.
        $semLinhaDeBase = $semLinhaDeBase->filter(function (Processo $processo) use ($cobranca, $progresso): bool {
            $resultado = $cobranca->cobrarProcesso($processo);

            if ($resultado === CobrancaMonitoramento::SEM_SALDO) {
                $progresso->falhar(
                    [$processo],
                    'O saldo mudou antes da cobrança. O monitoramento foi pausado e nenhuma '
                        .'consulta ao tribunal foi realizada.',
                );
            }

            if ($resultado === CobrancaMonitoramento::SEM_COBERTURA) {
                $progresso->indisponivel(
                    [$processo],
                    'O monitoramento segue ativo e tentamos de novo automaticamente — a '
                        .'verificação só é cobrada quando o tribunal voltar.',
                );
            }

            if ($resultado === CobrancaMonitoramento::INATIVO) {
                $progresso->falhar(
                    [$processo],
                    'O monitoramento deste processo foi desligado antes da primeira consulta.',
                );
            }

            // Só `COBRADO` autoriza consultar. `AGENDADA` significa que OUTRO executor pagou esta
            // verificação e está com ela na mão — seguir daqui produziria duas chamadas pagas pelo
            // mesmo dado. Ele emite o próprio progresso, então a espera do detalhe fecha igual.
            return $resultado === CobrancaMonitoramento::COBRADO;
        });

        $semLinhaDeBase = $semLinhaDeBase
            ->map(fn (Processo $processo) => $processo->fresh(['participante', 'cliente']));

        if ($semLinhaDeBase->isNotEmpty()) {
            $varredura->executar($semLinhaDeBase);
        }
    }

    /**
     * Job morto (2 tentativas queimadas) também é DESFECHO: sem isto o banner do detalhe ficaria
     * girando até o teto do poll para uma varredura que nunca vai voltar, e o usuário — que
     * acabou de pagar — daria F5 para descobrir que nada mudou.
     */
    public function failed(?\Throwable $e): void
    {
        $processos = Processo::query()
            ->whereIn('id', $this->processoIds)
            ->whereNull('ultima_verificacao_em')
            ->whereDoesntHave('movimentacoes')
            ->get();

        if ($processos->isNotEmpty()) {
            app(\App\Services\Monitoramento\ProgressoVarredura::class)->falhar(
                $processos,
                // Sem repetir o título que a tela põe acima ("A consulta ao tribunal foi
                // interrompida"): a mesma frase duas vezes seguidas parece defeito de render.
                'O monitoramento segue ativo e tentamos de novo automaticamente — nada foi '
                    .'cobrado por esta tentativa.',
            );
        }
    }
}

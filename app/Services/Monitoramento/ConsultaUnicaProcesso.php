<?php

namespace App\Services\Monitoramento;

use App\Jobs\ConsultarProcessoUmaVezJob;
use App\Models\Processo;
use App\Models\User;
use App\Services\SaldoService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Consulta ÚNICA de um processo no tribunal — ficha e movimentações, SEM ligar o monitoramento
 * recorrente (2026-09-30, decisão do Felipe, para os processos que chegam pela OAB).
 *
 * Não é um segundo motor: a leitura é a mesma `VarreduraProcessos` do monitoramento (que já estorna
 * quando o tribunal não responde e fecha o cartão de espera), e o preço é o da verificação da fonte
 * (`PrecoMonitoramento`). O que muda é só a cobrança: uma vez, aqui, em vez de a cada ciclo.
 */
class ConsultaUnicaProcesso
{
    /** Teto de uma consulta entre a cobrança e o desfecho — igual à reserva do monitoramento. */
    private const TRAVA_MINUTOS = 15;

    public function __construct(
        private TribunalRouter $router,
        private PrecoMonitoramento $precos,
        private SaldoService $saldo,
        private ProgressoVarredura $progresso,
    ) {}

    /** @return array{ok: bool, erro?: string, preco?: float, preco_alterado?: bool, ja_em_andamento?: bool} */
    public function iniciar(User $user, Processo $processo, ?float $precoConfirmado = null): array
    {
        if (($motivo = $this->router->motivoNaoCobre($processo->numero_cnj, $processo->grau)) !== null) {
            return ['ok' => false, 'erro' => $motivo];
        }
        if ($precoConfirmado !== null && ! $this->router->resolver($processo->numero_cnj, $processo->grau)?->aceitaNumeroProcesso()) {
            return ['ok' => false, 'erro' => 'Este tribunal ainda não oferece consulta pelo número do processo.'];
        }

        $preco = round($this->precos->porVarreduraDe(
            $user, $this->precos->chaveFonteDe($processo->numero_cnj, $processo->grau), $processo,
        ), 2);
        if ($precoConfirmado !== null && $precoConfirmado !== $preco) {
            return ['ok' => false, 'preco_alterado' => true, 'erro' => 'O preço mudou. Confira o novo valor antes de confirmar.'];
        }

        // A varredura do AGENDADOR também lê este processo: se ela está no meio, o botão só acompanha
        // o cartão dela. Espera parada há mais que a trava é worker derrubado, não consulta viva.
        if (self::varreduraEmCurso($processo)) {
            return ['ok' => true, 'preco' => $preco, 'ja_em_andamento' => true];
        }

        // Clique repetido não paga duas vezes: a trava é tomada ANTES do débito e solta pelo job.
        // `add` é atômico — o segundo clique, mesmo simultâneo, encontra a trava e só acompanha.
        if (! Cache::add(self::chaveTrava($processo), true, now()->addMinutes(self::TRAVA_MINUTOS))) {
            return ['ok' => true, 'preco' => $preco, 'ja_em_andamento' => true];
        }

        // Mesmo tipo de lançamento do monitoramento, de propósito: é o que o estorno da varredura
        // (`monitoramento_processo_refund`) devolve quando o tribunal não responde.
        if (! $this->saldo->deduct($user, $preco, 'monitoramento_processo', "Consulta única do processo {$processo->numero_formatado}", $processo)) {
            Cache::forget(self::chaveTrava($processo));

            return ['ok' => false, 'erro' => 'Saldo insuficiente para consultar este processo.'];
        }

        RegistroExecucaoMonitoramento::anotarCobranca(RegistroExecucaoMonitoramento::TIPO_PROCESSO, $processo->id, $preco,
            RegistroExecucaoMonitoramento::COBRANCA_CONSULTA_UNICA);
        $this->reservarVarredura($processo);
        $this->progresso->fila([$processo], consultaUnica: true);
        ConsultarProcessoUmaVezJob::dispatch($processo->id, $preco)->afterCommit();

        return ['ok' => true, 'preco' => $preco];
    }

    /**
     * Processo monitorado: a mesma reserva que a `CobrancaMonitoramento` faz (`proxima_varredura_em`
     * no futuro), para o agendador encontrar `AGENDADA` e não cobrar a mesma leitura enquanto esta
     * roda. Só ADIA — data já marcada mais adiante fica. A varredura reagenda ao terminar.
     */
    private function reservarVarredura(Processo $processo): void
    {
        if (! $processo->monitorado) {
            return;
        }

        DB::transaction(function () use ($processo) {
            $atual = Processo::withoutGlobalScopes()->lockForUpdate()->find($processo->id);
            $reserva = now()->addMinutes(self::TRAVA_MINUTOS);

            if ($atual !== null && ($atual->proxima_varredura_em === null || $atual->proxima_varredura_em->lt($reserva))) {
                $atual->update(['proxima_varredura_em' => $reserva]);
            }
        });
    }

    /**
     * Há leitura deste processo no tribunal agora — a do botão (trava tomada, job ainda não escreveu
     * a espera) ou a do agendador. É a MESMA regra que recusa o clique em `iniciar()`, e é o que o
     * botão da tela lê para sair desabilitado: se as duas divergissem, a tela ofereceria um clique
     * que só acompanha, ou travaria um que cobraria.
     */
    public static function emAndamento(Processo $processo): bool
    {
        return self::varreduraEmCurso($processo) || Cache::has(self::chaveTrava($processo));
    }

    private static function varreduraEmCurso(Processo $processo): bool
    {
        $emCurso = ProgressoVarredura::ler((int) $processo->user_id, (int) $processo->id);

        return $emCurso !== null && ! $emCurso['concluido'] && $emCurso['idade_segundos'] < self::TRAVA_MINUTOS * 60;
    }

    public static function chaveTrava(Processo $processo): string
    {
        return 'consulta-unica:'.$processo->id;
    }
}

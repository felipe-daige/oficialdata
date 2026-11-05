<?php

namespace App\Services\Analista;

use App\Models\ConsultaLote;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Models\UsuarioEstado;
use App\Services\SaldoService;
use Illuminate\Support\Carbon;

/**
 * Atribui a cada usuário UM dos cinco estados de uso e mantém o histórico em `usuario_estados`.
 * Existe para responder "com quem falar hoje e sobre o quê": o dado bruto são 103 contas; os
 * estados o reduzem a cinco respostas, e a prioridade ordena cada resposta.
 *
 * 🔴 A precedência é exclusiva e a ordem do `estadoDe()` É a regra: `ativo` primeiro, senão quem
 * se cadastrou e rodou o primeiro lote hoje seria classificado como "sumiu".
 *
 * 🔴 Todo corte de data é calculado no PHP (o PostgreSQL daqui roda em America/Sao_Paulo e as
 * colunas são `timestamp` sem fuso gravadas em UTC; `now()` do SQL erraria 3 horas).
 */
class ClassificadorEstados
{
    /** Lote nesta janela = cliente usando o produto; passa por cima de qualquer outro sinal. */
    public const ATIVO_DIAS = 7;

    /**
     * Sem lote por este tempo, quem comprou e deixou saldo parado, ou rodou uma vez só, deixa de ser
     * "ainda decidindo" e vira alguém para procurar. Duas semanas cobrem um ciclo de fechamento.
     */
    public const SUMIU_DIAS = 14;

    /**
     * Conta mais nova que isto fica fora: já tem fila própria em /app/marketing ("Clientes novos")
     * e tratar como "nunca rodou" duplicaria o contato no mesmo dia do cadastro.
     */
    public const NUNCA_RODOU_MIN_DIAS = 3;

    /** Devolvido para quem não entra em nenhum estado (ex.: conta nova demais). Não gera linha. */
    public const FORA_DA_CAMPANHA = 'fora_da_campanha';

    /**
     * Estornos que são falha NOSSA — lista explícita, não derivada de `TipoSaldo`. 🔴 FORA, de
     * propósito: `busca_processual_abatida` (natureza `estorno`, mas é DESCONTO) e `purchase_refund`
     * (ajuste financeiro). Derivar por natureza jogaria cliente com desconto na fila de conserto.
     */
    public const TIPOS_FALHA_NOSSA = [
        'consulta_refund', 'consulta_retry_refund', 'relatorio_refund', 'leitura_matricula_refund',
        'clearance_refund', 'monitoramento_processo_refund', 'refund',
    ];

    /**
     * A prioridade serve só para ORDENAR a fila de atenção humana; não é métrica nem previsão.
     * Valor em jogo = max(total pago, saldo parado, 1) (R$); frescor = 1/(1+dias desde o último
     * sinal). O produto é achatado em escala logarítmica, senão uma conta de R$ 5 mil esmagaria
     * todas as outras a 0, e 67 pareceres a prioridade igual é fila que ninguém lê.
     * VALOR_REFERENCIA é o valor em jogo, com sinal de hoje, que vale 100.
     */
    public const VALOR_REFERENCIA = 1000.0;

    public function __construct(private SaldoService $saldo) {}

    public function estadoDe(User $user): string
    {
        return $this->avaliar($user)['estado'];
    }

    /**
     * Classifica todo usuário e reconcilia `usuario_estados`. Devolve quantas ENTRADAS novas abriu
     * (mudanças reais de estado) — quem manteve o estado só tem a prioridade refrescada.
     */
    public function classificarTodos(): int
    {
        $entradas = 0;

        User::query()->orderBy('id')->chunkById(100, function ($usuarios) use (&$entradas) {
            foreach ($usuarios as $user) {
                $entradas += $this->reconciliar($user) ? 1 : 0;
            }
        });

        return $entradas;
    }

    /** Devolve true quando abriu uma linha nova. */
    private function reconciliar(User $user): bool
    {
        $avaliacao = $this->avaliar($user);
        $aberta = UsuarioEstado::where('user_id', $user->id)->whereNull('saiu_em')->latest('id')->first();

        if ($avaliacao['estado'] === self::FORA_DA_CAMPANHA) {
            $aberta?->update(['saiu_em' => now()]);

            return false;
        }

        // Idempotência por ESTADO: mesmo estado = nenhuma linha nova (só prioridade e motivo vivos).
        if ($aberta && $aberta->estado === $avaliacao['estado']) {
            $aberta->update(['prioridade' => $avaliacao['prioridade'], 'motivo' => $avaliacao['motivo']]);

            return false;
        }

        $aberta?->update(['saiu_em' => now()]);
        UsuarioEstado::create([
            'user_id' => $user->id,
            'estado' => $avaliacao['estado'],
            'entrou_em' => now(),
            'motivo' => $avaliacao['motivo'],
            'prioridade' => $avaliacao['prioridade'],
        ]);

        return true;
    }

    /** @return array{estado: string, prioridade: int, motivo: array<string, mixed>} */
    private function avaliar(User $user): array
    {
        $agora = now();
        $lotes = ConsultaLote::where('user_id', $user->id);
        $ultimoLote = (clone $lotes)->max('created_at');
        $ultimoLote = $ultimoLote ? Carbon::parse($ultimoLote) : null;
        $totalLotes = (clone $lotes)->count();

        $compras = SaldoTransacao::where('user_id', $user->id)->where('type', 'purchase')->where('amount', '>', 0);
        $totalPago = (float) (clone $compras)->sum('amount');
        $temCompra = $totalPago > 0;
        $saldo = $this->saldo->getBalance($user);

        $ultimaFalha = SaldoTransacao::where('user_id', $user->id)
            ->whereIn('type', self::TIPOS_FALHA_NOSSA)->max('created_at');
        $ultimaFalha = $ultimaFalha ? Carbon::parse($ultimaFalha) : null;

        $corteAtivo = $agora->copy()->subDays(self::ATIVO_DIAS);
        $corteSumiu = $agora->copy()->subDays(self::SUMIU_DIAS);

        $estado = self::FORA_DA_CAMPANHA;
        $saldoParado = 0.0;

        if ($ultimoLote && $ultimoLote >= $corteAtivo) {
            $estado = UsuarioEstado::ATIVO;
        } elseif ($ultimaFalha && (! $ultimoLote || $ultimoLote < $ultimaFalha)) {
            $estado = UsuarioEstado::PAROU_POS_FALHA;
        } elseif ($temCompra && $saldo > 0 && (! $ultimoLote || $ultimoLote <= $corteSumiu)) {
            $estado = UsuarioEstado::PAGOU_SALDO_PARADO;
            $saldoParado = $saldo;
        } elseif ($totalLotes === 1 && $ultimoLote <= $corteSumiu && ! $this->loteFalhou($lotes->first())) {
            $estado = UsuarioEstado::UMA_VEZ_E_SUMIU;
        } elseif ($totalLotes === 0 && $user->created_at <= $agora->copy()->subDays(self::NUNCA_RODOU_MIN_DIAS)) {
            $estado = UsuarioEstado::NUNCA_RODOU;
        }

        $ultimoSinal = collect([$ultimoLote, $ultimaFalha])->filter()->max() ?? $user->created_at;
        $dias = max(0, (int) $ultimoSinal->diffInDays($agora));

        return [
            'estado' => $estado,
            'prioridade' => $this->prioridade(max($totalPago, $saldoParado, 1.0), $dias),
            'motivo' => [
                'lotes' => $totalLotes,
                'total_pago' => round($totalPago, 2),
                'saldo' => round($saldo, 2),
                'dias_desde_ultimo_sinal' => $dias,
            ],
        ];
    }

    private function loteFalhou(?ConsultaLote $lote): bool
    {
        return $lote && ($lote->status === ConsultaLote::STATUS_ERRO || $lote->error_code !== null);
    }

    private function prioridade(float $valorEmJogo, int $diasDesdeUltimoSinal): int
    {
        $bruto = $valorEmJogo / (1 + $diasDesdeUltimoSinal);
        $escala = log(1 + $bruto) / log(1 + self::VALOR_REFERENCIA);

        return (int) max(0, min(100, round($escala * 100)));
    }
}

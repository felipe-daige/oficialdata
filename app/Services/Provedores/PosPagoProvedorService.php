<?php

namespace App\Services\Provedores;

use App\Models\ProvedorSaldo;
use App\Models\User;
use App\Notifications\FechamentoPosPagoAdmin;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Provedor PÓS-PAGO — o terceiro eixo de caixa, ao lado do saldo pré-pago (`SaldoProvedorService`)
 * e da assinatura (`MensalidadeProvedorService`). Hoje: Sollos Consultas.
 *
 * Responde a pergunta do dono: **quanto devemos, de qual mês, e já pagamos?** Sem data combinada
 * com o fornecedor, a regra é nossa (Felipe, 2026-10-07): a competência é o mês civil em São Paulo
 * e fecha no dia 1 — o mês anterior passa a "a pagar" e os admins recebem o valor.
 *
 * Duas medidas, de propósito:
 *
 * - **Origem** (`GET /consultas/faturamento` da Sollos): o que ELA vai cobrar. Conta toda chamada
 *   da conta, inclusive smoke e teste feitos fora do sistema. É o valor a pagar.
 * - **Ledger** (`provedor_custos`): o que passou pelo nosso motor. Serve de conferência — se a
 *   origem cobrar muito mais que o ledger, alguém está usando a conta por fora.
 *
 * ⚠️ A Sollos conta o dia em UTC; a competência aqui é em São Paulo. Uma chamada entre 21h e 0h
 * do último dia do mês cai num mês lá e no outro aqui. A diferença é pequena e aparece na tela.
 *
 * O pagamento é um marco `acerto_pos_pago` em `provedor_saldos` — sem tabela nova.
 */
class PosPagoProvedorService
{
    public const ESTADO_A_PAGAR = 'a_pagar';

    public const ESTADO_PAGA = 'paga';

    public const ESTADO_SEM_CONSUMO = 'sem_consumo';

    private const FUSO = 'America/Sao_Paulo';

    /** @return list<string> */
    public function provedores(): array
    {
        return array_keys((array) config('provedores.pos_pago', []));
    }

    /**
     * @return array<string, mixed>
     */
    public function situacao(string $provedor, bool $lerOrigem = false): array
    {
        $agora = now()->setTimezone(self::FUSO);
        $atual = $agora->copy()->startOfMonth();
        $anterior = $atual->copy()->subMonth();

        $mesAtual = $this->competencia($provedor, $atual, $lerOrigem);
        $mesAnterior = $this->competencia($provedor, $anterior, $lerOrigem);
        $mesAnterior['estado'] = $this->estado($mesAnterior);

        $dia = max(1, min(28, (int) config("provedores.pos_pago.{$provedor}.dia_fechamento", 1)));

        return [
            'provedor' => $provedor,
            'rotulo' => (string) config("provedores.pos_pago.{$provedor}.rotulo", $provedor),
            'dia_fechamento' => $dia,
            'proximo_fechamento' => $atual->copy()->addMonth()->day($dia),
            'atual' => $mesAtual,
            'anterior' => $mesAnterior,
            'acertos' => ProvedorSaldo::where('provedor', $provedor)
                ->where('tipo', ProvedorSaldo::TIPO_ACERTO_POS_PAGO)
                ->latest('referencia_em')
                ->limit(6)
                ->get(),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function situacoes(bool $lerOrigem = false): array
    {
        return array_map(fn (string $p) => $this->situacao($p, $lerOrigem), $this->provedores());
    }

    /** Registra o pagamento de uma competência ("Y-m"). */
    public function registrarAcerto(string $provedor, string $competencia, float $valor, \DateTimeInterface $pagoEm, ?int $userId, ?string $observacao): ProvedorSaldo
    {
        $inicio = Carbon::createFromFormat('Y-m-d H:i:s', $competencia.'-01 00:00:00', self::FUSO);

        return ProvedorSaldo::create([
            'provedor' => $provedor,
            'saldo_reais' => round($valor, 2),
            'tipo' => ProvedorSaldo::TIPO_ACERTO_POS_PAGO,
            'registrado_por_user_id' => $userId,
            'observacao' => $observacao,
            'referencia_em' => Carbon::instance($pagoEm),
            // Último instante da competência, em UTC — é o que `estado()` casa.
            'valido_ate' => $inicio->copy()->endOfMonth()->utc(),
        ]);
    }

    /**
     * Dia de fechamento: avisa os admins do valor da competência que acabou de fechar. Idempotente
     * por competência — o scheduler pode rodar duas vezes sem mandar dois e-mails.
     */
    public function avisarFechamento(bool $forcar = false): int
    {
        $avisados = 0;

        foreach ($this->provedores() as $provedor) {
            $situacao = $this->situacao($provedor, lerOrigem: true);
            $mes = $situacao['anterior'];
            $chave = "pos_pago:aviso:{$provedor}:{$mes['competencia']}";

            $antesDoFechamento = (int) now()->setTimezone(self::FUSO)->day < (int) $situacao['dia_fechamento'];
            if ($mes['estado'] !== self::ESTADO_A_PAGAR || (! $forcar && ($antesDoFechamento || Cache::has($chave)))) {
                continue;
            }

            try {
                $admins = User::where('is_admin', true)->get();
                if ($admins->isNotEmpty()) {
                    Notification::send($admins, new FechamentoPosPagoAdmin(
                        rotulo: $situacao['rotulo'],
                        competencia: $mes['rotulo'],
                        valorOrigem: $mes['origem_total'],
                        valorLedger: $mes['ledger_total'],
                        chamadas: $mes['origem_chamadas'] ?? $mes['ledger_chamadas'],
                        porConsulta: $mes['por_consulta'],
                    ));
                }
                Cache::put($chave, now()->toIso8601String(), now()->addDays(40));
                $avisados++;
            } catch (\Throwable $e) {
                Log::warning('Falha ao avisar fechamento de provedor pós-pago', ['provedor' => $provedor, 'erro' => $e->getMessage()]);
            }
        }

        return $avisados;
    }

    /**
     * @return array<string, mixed>
     */
    private function competencia(string $provedor, Carbon $inicioSp, bool $lerOrigem): array
    {
        $fimSp = $inicioSp->copy()->endOfMonth();
        [$de, $ate] = [$inicioSp->copy()->utc(), $fimSp->copy()->utc()];

        $ledger = DB::table('provedor_custos')
            ->where('provedor', $provedor)
            ->whereBetween('created_at', [$de, $ate])
            ->selectRaw('COUNT(*) AS chamadas, COALESCE(SUM(custo_reais), 0) AS total')
            ->first();

        $origem = $this->faturamentoOrigem($provedor, $inicioSp, $fimSp, $lerOrigem);

        $porConsulta = $origem['por_consulta'] ?? DB::table('provedor_custos')
            ->where('provedor', $provedor)
            ->whereBetween('created_at', [$de, $ate])
            ->selectRaw('slug, COUNT(*) AS quantidade, SUM(custo_reais) AS subtotal')
            ->groupBy('slug')
            ->orderByDesc('subtotal')
            ->get()
            ->map(fn ($r) => ['nome' => '#'.$r->slug, 'quantidade' => (int) $r->quantidade, 'subtotal' => (float) $r->subtotal])
            ->all();

        $acerto = ProvedorSaldo::where('provedor', $provedor)
            ->where('tipo', ProvedorSaldo::TIPO_ACERTO_POS_PAGO)
            ->whereBetween('valido_ate', [$de, $ate])
            ->latest('referencia_em')
            ->first();

        return [
            'competencia' => $inicioSp->format('Y-m'),
            'rotulo' => $this->nomeMes($inicioSp),
            'ledger_total' => round((float) $ledger->total, 2),
            'ledger_chamadas' => (int) $ledger->chamadas,
            'origem_total' => $origem['total'] ?? null,
            'origem_chamadas' => $origem['quantidade'] ?? null,
            'origem_nao_cobradas' => $origem['nao_cobradas'] ?? null,
            'origem_lida_em' => $origem['lida_em'] ?? null,
            'por_consulta' => $porConsulta,
            'acerto' => $acerto,
        ];
    }

    private function estado(array $mes): string
    {
        if ($mes['acerto'] !== null) {
            return self::ESTADO_PAGA;
        }

        $valor = $mes['origem_total'] ?? $mes['ledger_total'];

        return $valor > 0 ? self::ESTADO_A_PAGAR : self::ESTADO_SEM_CONSUMO;
    }

    public function atualizarFaturamentoDiario(): void
    {
        $ontem = now('UTC')->subDay()->startOfDay();
        $ultimo = DB::table('sollos_faturamento_diario')->max('dia_utc');
        $inicio = Carbon::parse($ultimo ?? '2026-11-26', 'UTC')->subDays(2)
            ->max(Carbon::parse('2026-11-26', 'UTC'));

        for ($dia = $inicio; $dia->lte($ontem); $dia->addDay()) {
            $dados = $this->faturamentoOrigem('sollos', $dia, $dia, true);
            if ($dados === null) {
                throw new \RuntimeException('Faturamento diário da Sollos indisponível em '.$dia->toDateString());
            }
            DB::table('sollos_faturamento_diario')->upsert([
                'dia_utc' => $dia->toDateString(),
                'total_reais' => $dados['total'],
            ], ['dia_utc'], ['total_reais']);
        }
    }

    /**
     * O faturamento que a Sollos informa para o período, com cache de 15 min. Sem `lerOrigem`, só
     * devolve o que já estiver em cache — abrir a tela não sai para a rede.
     *
     * @return array{total: float, quantidade: int, nao_cobradas: array<string, mixed>, por_consulta: list<array{nome: string, quantidade: int, subtotal: float}>, lida_em: string}|null
     */
    private function faturamentoOrigem(string $provedor, Carbon $inicioSp, Carbon $fimSp, bool $lerOrigem): ?array
    {
        if ($provedor !== 'sollos') {
            return null;
        }

        $chave = "pos_pago:origem:{$provedor}:{$inicioSp->toDateString()}:{$fimSp->toDateString()}";
        if (! $lerOrigem) {
            return Cache::get($chave);
        }

        $token = (string) config('consultas.providers.sollos.token');
        if ($token === '') {
            return Cache::get($chave);
        }

        try {
            $resp = Http::timeout(30)->acceptJson()
                ->withHeaders(['x-access-token' => $token])
                ->get(rtrim((string) config('consultas.providers.sollos.base_url'), '/').'/consultas/faturamento', [
                    'start_date' => $inicioSp->format('Y-m-d'),
                    'end_date' => $fimSp->format('Y-m-d'),
                ]);

            if (! $resp->successful() || ! is_array($resp->json())) {
                Log::warning('Sollos faturamento indisponível', ['http' => $resp->status()]);

                return Cache::get($chave);
            }

            $j = $resp->json();
            if (! is_numeric($j['total'] ?? null) || $j['total'] < 0) {
                return null;
            }

            $dados = [
                'total' => round((float) ($j['total'] ?? 0), 2),
                'quantidade' => (int) ($j['queries_realizadas'] ?? 0),
                'nao_cobradas' => (array) ($j['nao_cobradas'] ?? []),
                'por_consulta' => array_values(array_map(fn ($d) => [
                    'nome' => '#'.($d['query_id'] ?? '?').' '.($d['query_display_name'] ?? ''),
                    'quantidade' => (int) ($d['quantidade'] ?? 0),
                    'subtotal' => round((float) ($d['subtotal'] ?? 0), 2),
                ], (array) ($j['detalhes'] ?? []))),
                'lida_em' => now()->setTimezone(self::FUSO)->format('d/m/Y H:i'),
            ];
            usort($dados['por_consulta'], fn ($a, $b) => $b['subtotal'] <=> $a['subtotal']);
            Cache::put($chave, $dados, now()->addMinutes(15));

            return $dados;
        } catch (\Throwable $e) {
            Log::warning('Sollos faturamento falhou', ['erro' => $e->getMessage()]);

            return Cache::get($chave);
        }
    }

    private function nomeMes(Carbon $data): string
    {
        $meses = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

        return $meses[$data->month - 1].'/'.$data->year;
    }
}

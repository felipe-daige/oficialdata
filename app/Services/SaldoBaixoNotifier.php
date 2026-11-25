<?php

namespace App\Services;

use App\Models\Alerta;
use App\Models\SaldoTransacao;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Aviso GLOBAL de saldo baixo — dispara em qualquer débito, venha de onde vier.
 *
 * Mora no `SaldoService::deduct` (efeito colateral pós-débito, ao lado do auto top-up) porque esse
 * é o único ponto por onde TODO consumo passa: consulta CNPJ, clearance, monitoramento contínuo,
 * monitoramento de processos, expansão de páginas, retry, JUCESP. Um aviso por produto seria
 * inconsistente entre eles e envelheceria a cada produto novo.
 *
 * O que ele evita é concreto: monitoramento pausado por saldo é **pausa silenciosa em produto de
 * prazo**, e clearance interrompido no meio de um lote deixa notas sem verificar. Nos dois casos o
 * cliente descobre tarde — e a culpa recai sobre o produto, não sobre o saldo dele.
 */
class SaldoBaixoNotifier
{
    /**
     * Percentuais do consumo mensal que definem os degraus do aviso.
     *
     * Base em CONSUMO, não em valor fixo: R$ 50 é folga para quem gasta R$ 20/mês e véspera de
     * pane para quem gasta R$ 600. O aviso precisa dizer "acaba em X dias", que é o que o usuário
     * consegue agir em cima.
     */
    private const DEGRAUS = [
        // dias restantes estimados => severidade
        3 => 'alta',
        7 => 'media',
        15 => 'baixa',
    ];

    public function aposDeducao(User $user): void
    {
        try {
            $this->avaliar($user);
        } catch (Throwable $e) {
            // Nunca bloqueia nem lança: o débito já aconteceu e a operação do usuário está em
            // curso. Falhar aqui não pode derrubar uma consulta paga.
            Log::warning('SaldoBaixoNotifier falhou (ignorado)', [
                'user_id' => $user->id,
                'erro' => $e->getMessage(),
            ]);
        }
    }

    private function avaliar(User $user): void
    {
        $saldo = round((float) $user->credits, 2);

        // Saldo zerado tem aviso próprio (o produto já pausa e sinaliza); aqui só o que ANTECEDE.
        if ($saldo <= 0) {
            return;
        }

        $consumoDiario = $this->consumoDiario($user);

        if ($consumoDiario <= 0) {
            return;
        }

        $dias = (int) floor($saldo / $consumoDiario);
        $degrau = $this->degrauDe($dias);

        if ($degrau === null) {
            return;
        }

        // Um aviso por degrau por semana: sem isto, cada débito de um lote de 40 notas geraria um
        // alerta, e o usuário passaria a ignorar todos.
        $chave = "saldo_baixo:{$user->id}:{$degrau['limite']}";

        if (Cache::has($chave)) {
            return;
        }

        Cache::put($chave, true, now()->addDays(7));

        app(AlertaCentralService::class)->registrarAlertaMonitoramento([
            'user_id' => $user->id,
            'tipo' => 'saldo_baixo',
            'severidade' => $degrau['severidade'],
            'titulo' => $dias <= 3
                ? 'Saldo acaba em poucos dias'
                : "Saldo suficiente para cerca de {$dias} dias",
            'descricao' => $this->descricao($saldo, $dias, $consumoDiario),
        ]);
    }

    /**
     * Consumo médio por dia, dos últimos 30 dias.
     *
     * Só débitos (`amount < 0`) e só do que é consumo de serviço — concessão de plano, compra e
     * estorno entram na tabela como movimento e distorceriam a média.
     */
    private function consumoDiario(User $user): float
    {
        $gasto = (float) SaldoTransacao::where('user_id', $user->id)
            ->where('amount', '<', 0)
            ->where('created_at', '>=', now()->subDays(30))
            ->sum('amount');

        return round(abs($gasto) / 30, 4);
    }

    /** @return array{limite: int, severidade: string}|null */
    private function degrauDe(int $dias): ?array
    {
        foreach (self::DEGRAUS as $limite => $severidade) {
            if ($dias <= $limite) {
                return ['limite' => $limite, 'severidade' => $severidade];
            }
        }

        return null;
    }

    private function descricao(float $saldo, int $dias, float $consumoDiario): string
    {
        $saldoFmt = number_format($saldo, 2, ',', '.');
        $mensal = number_format($consumoDiario * 30, 2, ',', '.');

        return "Seu saldo é de R$ {$saldoFmt} e o consumo dos últimos 30 dias foi de R$ {$mensal} "
            .", o suficiente para cerca de {$dias} "
            .($dias === 1 ? 'dia' : 'dias')
            .'. Sem saldo, o monitoramento de processos e de CNPJs é pausado e as verificações de '
            .'notas deixam de rodar. Recarregue para não interromper o acompanhamento.';
    }

    /**
     * Recarga: resolve o alerta aberto e destrava os degraus.
     *
     * Sem isto, o throttle de 7 dias faria um NOVO período de saldo baixo passar mudo — e o
     * segundo susto é pior que o primeiro, porque a essa altura o usuário já confiava no aviso.
     */
    public static function aposRecarga(User $user): void
    {
        try {
            foreach (array_keys(self::DEGRAUS) as $limite) {
                Cache::forget("saldo_baixo:{$user->id}:{$limite}");
            }

            Alerta::where('user_id', $user->id)
                ->where('tipo', self::tipoAlerta())
                ->whereNull('resolvido_em')
                ->update(['resolvido_em' => now(), 'status' => 'resolvido']);
        } catch (Throwable $e) {
            Log::warning('SaldoBaixoNotifier::aposRecarga falhou (ignorado)', [
                'user_id' => $user->id,
                'erro' => $e->getMessage(),
            ]);
        }
    }

    /** Tipos de alerta que o notificador emite — usado pelo teste-guarda e pela central. */
    public static function tipoAlerta(): string
    {
        return 'saldo_baixo';
    }

    /** True se o usuário tem alerta de saldo baixo aberto (para badge/telas). */
    public static function temAvisoAberto(User $user): bool
    {
        return Alerta::where('user_id', $user->id)
            ->where('tipo', self::tipoAlerta())
            ->whereNull('resolvido_em')
            ->exists();
    }
}

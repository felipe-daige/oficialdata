<?php

namespace App\Services\Provedores;

use App\Models\ProvedorCusto;
use App\Models\User;
use App\Notifications\GastoOnrSemClienteAdmin;
use App\Services\Rpa\SaldoOnr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Pega gasto no caixa do ONR que não passou pelo nosso registro — o pedido que nenhuma tela mostra.
 *
 * 20/10/2026: a suíte de testes protocolou 3 atos pagos (R$ 177,04) no robô de produção. Nenhum
 * nasceu como lote, então a trilha não tinha o que mostrar e o operador só soube pelos e-mails do
 * ONR. A única prova que não depende de quem chamou é o SALDO: lido no portal (grátis), comparado
 * com a leitura anterior menos o que o ledger `provedor_custos` registrou no intervalo.
 *
 * - Bateu: avança a base.
 * - Subiu: depósito ou estorno do portal — avança a base, sem alarme.
 * - Caiu além do registrado: espera UMA leitura. O emolumento de um pedido legítimo pode chegar ao
 *   ledger segundos depois do débito no portal; na leitura seguinte ele já está lá e a diferença
 *   some. Se persistir, vira linha `origem = sem_cliente` no ledger (aparece na trilha e corrige o
 *   saldo derivado) e os admins são avisados.
 *
 * Limite conhecido: depósito e gasto sem dono no MESMO intervalo se compensam e passam calados.
 */
class VigiaCaixaOnr
{
    public const ORIGEM = 'sem_cliente';

    /** Centavos de arredondamento entre o portal e o ledger não são gasto. */
    private const TOLERANCIA = 0.05;

    public const BASE = 'base';

    public const SEM_LEITURA = 'sem_leitura';

    public const BATEU = 'bateu';

    public const DEPOSITO = 'deposito';

    public const SUSPEITA = 'suspeita';

    public const SEM_CLIENTE = 'sem_cliente';

    public function __construct(private SaldoOnr $onr) {}

    /** @return array{estado: string, lido: ?float, esperado: ?float, diferenca: ?float} */
    public function conferir(): array
    {
        $lido = $this->onr->noPortal(true);
        if ($lido === null) {
            return ['estado' => self::SEM_LEITURA, 'lido' => null, 'esperado' => null, 'diferenca' => null];
        }

        $agora = now();
        $estado = Cache::get($this->chave());

        if (! is_array($estado) || ! isset($estado['saldo'], $estado['em'])) {
            $this->guardar($lido, $agora);

            return ['estado' => self::BASE, 'lido' => $lido, 'esperado' => null, 'diferenca' => null];
        }

        $registrado = (float) ProvedorCusto::query()
            ->where('provedor', SaldoProvedorService::RIDIGITAL)
            ->where('created_at', '>', Carbon::parse($estado['em']))
            ->where('created_at', '<=', $agora)
            ->sum('custo_reais');
        $esperado = round((float) $estado['saldo'] - $registrado, 2);
        $diferenca = round($lido - $esperado, 2);
        $resultado = ['lido' => $lido, 'esperado' => $esperado, 'diferenca' => $diferenca];

        if ($diferenca >= -self::TOLERANCIA) {
            $this->guardar($lido, $agora);

            return ['estado' => $diferenca > self::TOLERANCIA ? self::DEPOSITO : self::BATEU] + $resultado;
        }

        if (empty($estado['suspeita'])) {
            // Base parada: a próxima leitura compara contra o MESMO ponto, com o ledger mais longo.
            Cache::forever($this->chave(), $estado + ['suspeita' => $agora->toIso8601String()]);

            return ['estado' => self::SUSPEITA] + $resultado;
        }

        $this->registrarSemCliente(-$diferenca, Carbon::parse($estado['em']), $agora);
        $this->guardar($lido, now());

        return ['estado' => self::SEM_CLIENTE] + $resultado;
    }

    private function registrarSemCliente(float $valor, Carbon $desde, Carbon $ate): void
    {
        ProvedorCusto::create([
            'provedor' => SaldoProvedorService::RIDIGITAL,
            'slug' => 'caixa/sem_registro/'.$desde->format('YmdHis').'-'.$ate->format('YmdHis'),
            'fonte_chave' => null,
            'custo_reais' => $valor,
            'billable' => true,
            'status' => 'sem_cliente',
            'origem' => self::ORIGEM,
            // Explícito: o default da coluna é do banco, que carimba em São Paulo, não em UTC.
            'created_at' => $ate,
        ]);

        try {
            $admins = User::query()->where('is_admin', true)->get();
            if ($admins->isNotEmpty()) {
                Notification::send($admins, new GastoOnrSemClienteAdmin($valor, $desde, $ate));
            }
        } catch (\Throwable $e) {
            // O registro no ledger já foi feito: é ele que aparece na trilha. O aviso é o cutucão.
            Log::warning('Falha ao avisar gasto sem cliente no ONR', ['valor' => $valor, 'erro' => $e->getMessage()]);
        }
    }

    private function guardar(float $saldo, Carbon $em): void
    {
        Cache::forever($this->chave(), ['saldo' => $saldo, 'em' => $em->toIso8601String()]);
    }

    /** Por conta, como o cache de saldo do {@see SaldoOnr}: virar a conta não herda a base da velha. */
    private function chave(): string
    {
        return 'onr:vigia-caixa:'.$this->onr->conta();
    }
}

<?php

namespace App\Services;

use App\Models\User;
use App\Support\Consultas\FranquiaConsumo;
use Illuminate\Support\Facades\Cache;

/**
 * Avisa quando a franquia do plano está acabando, ou acabou (D14 — 2026-09-14).
 *
 * 🔴 O aviso existe porque a franquia é ANUNCIADA: o cliente comprou "3.000 consultas inclusas" e
 * não pode descobrir que elas terminaram pela cobrança voltando. O medidor de `/app/saldo` mostra
 * a qualquer momento; este notificador vai atrás de quem não está olhando a tela.
 *
 * ⚠️ Os dois eixos avisam SEPARADAMENTE (consultas e processos). Quem esgota a franquia de
 * consultas e quem esgota a de processos precisam de mensagens diferentes — juntar as duas num
 * aviso só produziria a frase genérica que ninguém lê.
 *
 * Espelha `SaldoBaixoNotifier`: mesmo serviço de alerta, mesmo marcador de cache por degrau, mesma
 * razão — sem o marcador, cada consulta de um lote de 40 geraria um alerta e o usuário passaria a
 * ignorar todos.
 */
class FranquiaNotifier
{
    /** Degraus de aviso, em % de consumo. */
    private const DEGRAUS = [
        100 => ['severidade' => 'alta', 'rotulo' => 'esgotada'],
        80 => ['severidade' => 'media', 'rotulo' => 'esgotando'],
    ];

    public function verificar(User $user): void
    {
        $franquia = FranquiaConsumo::paraUsuario($user->id);

        foreach (['consultas', 'certidoes', 'protesto_divida', 'processos'] as $eixo) {
            $this->avisarEixo($user, $eixo, $franquia[$eixo], $franquia['renova_em']);
        }
    }

    /**
     * @param  array{usado:int,limite:?int,dentro:bool,pct:float}  $dados
     */
    private function avisarEixo(User $user, string $eixo, array $dados, ?\Carbon\CarbonInterface $renova): void
    {
        // Plano sem franquia declarada não tem o que avisar.
        if ($dados['limite'] === null) {
            return;
        }

        $degrau = $this->degrauDe($dados['pct']);

        if ($degrau === null) {
            return;
        }

        // Um aviso por eixo, por degrau, por CICLO — o marcador expira junto com a franquia. Avisar
        // de novo no ciclo seguinte é o comportamento certo; repetir dentro do mesmo é ruído.
        $chave = "franquia:{$user->id}:{$eixo}:{$degrau['pct']}:".($renova?->format('Y-m-d') ?? 'sem-ciclo');

        if (Cache::has($chave)) {
            return;
        }

        Cache::put($chave, true, $renova ? $renova->copy()->addDay() : now()->addDays(30));

        $restante = max(0, $dados['limite'] - $dados['usado']);
        $nome = match ($eixo) {
            'consultas' => 'consultas',
            'certidoes' => 'certidões de tribunais',
            'protesto_divida' => 'pesquisas de protesto e dívida ativa',
            default => 'processos monitorados',
        };

        app(AlertaCentralService::class)->registrarAlertaMonitoramento([
            'user_id' => $user->id,
            'tipo' => $degrau['pct'] >= 100 ? 'franquia_esgotada' : 'franquia_esgotando',
            'severidade' => $degrau['severidade'],
            'titulo' => $degrau['pct'] >= 100
                ? 'Franquia de '.$nome.' encerrada neste ciclo'
                : 'Franquia de '.$nome.' chegando ao fim',
            'descricao' => $this->descricao($eixo, $dados, $restante, $renova),
        ]);
    }

    /** @return array{pct:int,severidade:string,rotulo:string}|null */
    private function degrauDe(float $pct): ?array
    {
        // Do mais grave para o mais leve: quem já esgotou não recebe também o aviso de 80%.
        foreach (self::DEGRAUS as $limite => $degrau) {
            if ($pct >= $limite) {
                return $degrau + ['pct' => $limite];
            }
        }

        return null;
    }

    /** @param array{usado:int,limite:?int,dentro:bool,pct:float} $dados */
    private function descricao(string $eixo, array $dados, int $restante, ?\Carbon\CarbonInterface $renova): string
    {
        $usado = number_format($dados['usado'], 0, ',', '.');
        $limite = number_format($dados['limite'], 0, ',', '.');
        $quando = $renova ? ' A franquia renova em '.$renova->format('d/m/Y').'.' : '';

        if ($dados['pct'] >= 100) {
            // Dizer o que acontece AGORA importa mais que o número: ninguém é bloqueado, e o
            // excedente sai pelo preço de custo — que segue abaixo de qualquer outro plano.
            return match ($eixo) {
                'consultas' => "Você usou as {$limite} consultas inclusas deste ciclo. As próximas continuam disponíveis e passam a ser cobradas pelo preço de custo, sem bloqueio.{$quando}",
                'certidoes' => "Você usou as {$limite} certidões de tribunais inclusas deste ciclo. As próximas continuam disponíveis e passam a ser cobradas pelo preço de custo, sem bloqueio.{$quando}",
                default => "Você atingiu os {$limite} processos monitorados inclusos. Os próximos continuam sendo monitorados e passam a ser cobrados pelo preço de custo.{$quando}",
            };
        }

        return match ($eixo) {
            'consultas' => "Você já usou {$usado} das {$limite} consultas inclusas deste ciclo — restam {$restante}.{$quando}",
            'certidoes' => "Você já usou {$usado} das {$limite} certidões de tribunais inclusas deste ciclo — restam {$restante}.{$quando}",
            default => "Você monitora {$usado} dos {$limite} processos inclusos — restam {$restante}.{$quando}",
        };
    }
}

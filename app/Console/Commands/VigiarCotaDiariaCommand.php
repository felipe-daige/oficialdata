<?php

namespace App\Console\Commands;

use App\Models\Account;
use App\Models\FranquiaConsumoRegistro;
use App\Models\User;
use App\Notifications\CotaDiariaUsoAnormalAdmin;
use App\Services\Consultas\FranquiaCota;
use App\Services\Entitlements\EntitlementService;
use App\Support\Consultas\CustoFonte;
use App\Support\Consultas\EixoFranquia;
use App\Support\Planos\EscadaPlanos;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Vigia da cota DIÁRIA (spec docs/superpowers/specs/2026-12-08-planos-cota-diaria-design.md, seção
 * Alarme). A cota diária põe na conta da casa as fontes de captcha (R$ 0,03 a 0,04 cada): o pior
 * caso do Comercial é 175 por dia. Avisa o admin quando uma conta, no dia de São Paulo:
 *
 *  - gasta mais de `alarme.unidades_caras_dia` unidades em fontes que custam mais de R$ 0,01; ou
 *  - bate a cota cheia `alarme.dias_cota_cheia` dias seguidos (hoje incluído).
 *
 * Não bloqueia nada: é para o Felipe olhar a conta, não para o cliente perceber. Saída 1 quando
 * acusa, como os outros vigias, para o scheduler registrar.
 */
class VigiarCotaDiariaCommand extends Command
{
    protected $signature = 'planos:vigiar-cota-diaria';

    protected $description = 'Avisa o admin sobre uso anormal da cota diária de consultas';

    /** @var array<string, bool> */
    private array $cara = [];

    public function handle(EntitlementService $ent, FranquiaCota $cota): int
    {
        if (! EscadaPlanos::cotaDiaria()) {
            $this->line('Cota diária desligada (planos.cota_diaria.ativa): nada a vigiar.');

            return self::SUCCESS;
        }

        $limiteCaras = (int) config('planos.cota_diaria.alarme.unidades_caras_dia', 50);
        $diasCheia = max(1, (int) config('planos.cota_diaria.alarme.dias_cota_cheia', 5));
        $hoje = FranquiaCota::inicioDoDia();
        $desde = $hoje->copy()->subDays($diasCheia - 1);

        $registros = FranquiaConsumoRegistro::query()
            ->where('eixo', EixoFranquia::CONSULTAS)
            ->whereNull('estornado_em')
            ->where('created_at', '>=', $desde)
            ->get(['account_id', 'fonte_chave', 'unidades', 'created_at'])
            ->groupBy('account_id');

        $contas = [];
        foreach ($registros as $accountId => $linhas) {
            $conta = Account::find($accountId);
            $dono = $conta === null ? null : User::find($conta->owner_user_id);
            $porDia = $dono === null ? null : $ent->consultasInclusasDia($dono);
            if ($porDia === null) {
                continue;
            }

            $doDia = $linhas->filter(fn ($r) => $r->created_at >= $hoje);
            $caras = (int) $doDia->filter(fn ($r) => $this->ehCara((string) $r->fonte_chave))->sum('unidades');

            $cheia = true;
            for ($d = 0; $d < $diasCheia && $cheia; $d++) {
                $inicio = $hoje->copy()->subDays($d);
                $fim = $inicio->copy()->addDay();
                $usado = (int) $linhas->filter(fn ($r) => $r->created_at >= $inicio && $r->created_at < $fim)->sum('unidades');
                $cheia = $usado >= $porDia;
            }

            if ($caras > $limiteCaras || $cheia) {
                $contas[] = [
                    'account_id' => (int) $accountId,
                    'nome' => (string) ($conta->nome ?? 'Conta '.$accountId),
                    'plano' => EscadaPlanos::codigo($dono),
                    'cota_dia' => $porDia,
                    'usadas_hoje' => (int) $doDia->sum('unidades'),
                    'caras_hoje' => $caras,
                    'dias_cota_cheia' => $cheia ? $diasCheia : 0,
                ];
            }
        }

        foreach ($contas as $c) {
            $this->line("Conta {$c['account_id']} ({$c['plano']}): {$c['usadas_hoje']}/{$c['cota_dia']} hoje, {$c['caras_hoje']} caras".($c['dias_cota_cheia'] ? ", cota cheia {$c['dias_cota_cheia']} dias seguidos" : ''));
        }
        if ($contas === []) {
            $this->line('Nenhuma conta acima do alarme hoje.');

            return self::SUCCESS;
        }

        try {
            $admins = User::where('is_admin', true)->get();
            if ($admins->isNotEmpty()) {
                Notification::send($admins, new CotaDiariaUsoAnormalAdmin($contas, $limiteCaras, $diasCheia));
            }
        } catch (\Throwable $e) {
            Log::warning('Falha ao avisar admin sobre uso da cota diária', ['erro' => $e->getMessage()]);
        }

        return self::FAILURE;
    }

    /** A fonte custa mais de R$ 0,01 por chamada hoje? Sem custo mapeado, não conta. */
    private function ehCara(string $fonte): bool
    {
        return $this->cara[$fonte] ??= (CustoFonte::de($fonte) ?? 0.0) > 0.01;
    }
}

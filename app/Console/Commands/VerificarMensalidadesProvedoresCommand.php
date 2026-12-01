<?php

namespace App\Console\Commands;

use App\Services\Provedores\MensalidadeProvedorService;
use Illuminate\Console\Command;

/**
 * Lembra o operador da assinatura que está para vencer — antes de o corte acontecer.
 *
 * Gêmeo do `provedores:verificar-saldo` no outro eixo de caixa: lá o dinheiro acaba aos poucos e a
 * fonte segue vendendo; aqui a data chega de uma vez e **todas as fontes do provedor param juntas**.
 * Por isso o lembrete existe: o conserto é um pagamento, não um deploy, e ninguém quer descobrir
 * isso por uma consulta de cliente que falhou (lote 629, 2026-09-13).
 */
class VerificarMensalidadesProvedoresCommand extends Command
{
    protected $signature = 'provedores:verificar-mensalidades
                            {--forcar : reenvia mesmo que já tenha avisado hoje}';

    protected $description = 'Avisa os admins quando a assinatura de um provedor está para vencer ou venceu';

    public function handle(MensalidadeProvedorService $mensalidades): int
    {
        foreach ($mensalidades->provedores() as $provedor) {
            $s = $mensalidades->situacao($provedor);
            $ate = $s['valido_ate']?->format('d/m/Y') ?? '-';

            if (($s['saldo_gb'] ?? null) !== null) {
                $this->line(($s['estado'] === MensalidadeProvedorService::ESTADO_EM_DIA ? '✓' : '⚠')
                    ." {$provedor}: ".number_format($s['saldo_gb'], 2, ',', '.').' GB restantes (IPRoyal).');

                continue;
            }

            $this->line(match ($s['estado']) {
                MensalidadeProvedorService::ESTADO_SEM_REGISTRO => "· {$provedor}: sem pagamento registrado.",
                MensalidadeProvedorService::ESTADO_EM_DIA => "✓ {$provedor}: em dia até {$ate} ({$s['dias_restantes']} dia(s)).",
                MensalidadeProvedorService::ESTADO_VENCENDO => "⚠ {$provedor}: vence em {$s['dias_restantes']} dia(s) ({$ate}).",
                default => "⚠ {$provedor}: vencida em {$ate}".($s['bloqueado'] ? ', fontes fora da venda.' : '.'),
            });
        }

        $avisados = $mensalidades->lembrarVencimentos((bool) $this->option('forcar'));

        $this->info($avisados > 0 ? "{$avisados} aviso(s) enviado(s)." : 'Nenhum aviso a enviar.');

        return self::SUCCESS;
    }
}

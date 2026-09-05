<?php

namespace App\Console\Commands;

use App\Models\FonteSaudeEvento;
use Illuminate\Console\Command;

/**
 * Poda a trilha de saúde das fontes (docs/plataforma/camada-consultas/saude-fontes.md).
 *
 * `fonte_saude_eventos` ganha uma linha por FALHA de origem — numa instabilidade ampla isso são
 * milhares de linhas por dia, para sempre. A tela só olha os últimos 7 dias; guardar 90 cobre
 * folgado a pergunta que a trilha responde ("isto é instabilidade nova ou crônica?") sem virar
 * uma tabela que só cresce.
 */
class PodarEventosSaudeCommand extends Command
{
    protected $signature = 'saude:podar-eventos {--dias= : Retenção em dias (default: consultas.saude.retencao_eventos_dias)}';

    protected $description = 'Remove eventos antigos da trilha de saúde das fontes';

    public function handle(): int
    {
        $dias = (int) ($this->option('dias') ?: config('consultas.saude.retencao_eventos_dias', 90));

        if ($dias < 1) {
            $this->error('Retenção precisa ser de pelo menos 1 dia.');

            return self::FAILURE;
        }

        $removidos = FonteSaudeEvento::where('created_at', '<', now()->subDays($dias))->delete();

        $this->info("Eventos de saúde removidos (anteriores a {$dias} dias): {$removidos}");

        return self::SUCCESS;
    }
}

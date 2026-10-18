<?php

namespace App\Console\Commands;

use App\Services\Consultas\Eproc\CalendarioDistribuicaoTjsp;
use Illuminate\Console\Command;

class TjspCalendarioDistribuicaoCommand extends Command
{
    protected $signature = 'tjsp:calendario-distribuicao {--desde= : AAAA-MM-DD} {--ate= : AAAA-MM-DD} {--grau=* : 1/2, padrão ambos} {--json}';

    protected $description = 'Audita localmente calendário dia×grau e lista recoletas necessárias, sem chamar origem, solver ou vigilância';

    public function handle(CalendarioDistribuicaoTjsp $calendario): int
    {
        try {
            $r = $calendario->resumo((string) $this->option('desde'), (string) $this->option('ate'),
                array_values(array_unique(array_map('intval', (array) $this->option('grau') ?: [1, 2]))));
        } catch (\Throwable $e) {
            $this->error('Intervalo/graus inválidos: use --desde=AAAA-MM-DD --ate=AAAA-MM-DD --grau=1/2.');

            return self::FAILURE;
        }
        if ($this->option('json')) {
            $this->line(json_encode($r, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        } else {
            $this->table(['Dia', 'Grau', 'Status', 'Origem', 'Gravado', 'Recoletar'], array_map(fn ($d) => [
                $d['dia'], $d['grau'], $d['status'], $d['total_origem'] ?? '—', $d['total_gravado'] ?? '—', $d['necessita_recoleta'] ? 'sim' : 'não',
            ], $r['dias']));
            $this->line('Dias×graus sem prova completa: '.$r['dias_grau_sem_prova']);
        }

        return $r['completo'] ? self::SUCCESS : self::FAILURE;
    }
}

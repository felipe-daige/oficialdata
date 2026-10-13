<?php

namespace App\Console\Commands;

use App\Services\Rpa\EstadoLeitura;
use App\Services\Rpa\RpaClient;
use App\Services\Rpa\SessaoEprocGovbr;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class TjspEprocSessaoManterCommand extends Command
{
    protected $signature = 'tjsp-eproc:sessao-manter {--tribunal= : tjsp, tjsc ou tjms; omitido mantém TJSP/TJSC; TJMS exige seleção explícita até homologação}';

    protected $description = 'Renova as sessões eproc a cada 20 min, sem login automático (janela de 1 h no TJSP)';

    public function handle(RpaClient $rpa): int
    {
        $tribunal = $this->option('tribunal');
        if ($tribunal !== null && ! in_array($tribunal, ['tjsp', 'tjsc', 'tjms'], true)) {
            $this->error('Tribunal deve ser tjsp, tjsc ou tjms.');

            return self::FAILURE;
        }
        if (! $rpa->configurado()) {
            return self::SUCCESS;
        }

        $saida = self::SUCCESS;
        foreach ($tribunal === null ? ['tjsp', 'tjsc'] : [$tribunal] as $alvo) {
            $r = $rpa->manterSessaoEproc($alvo);
            if (EstadoLeitura::de($r['estado'] ?? null) === EstadoLeitura::SUCESSO) {
                // O protocolo direto lê este estado — ver `SessaoEprocGovbr`.
                if (($r['semSessao'] ?? false) === true) {
                    SessaoEprocGovbr::registrarCaida($alvo);
                    $this->comment(strtoupper($alvo).': sem sessão importada — nada a manter.');
                } else {
                    SessaoEprocGovbr::registrarViva($alvo, $r['sessao']['expiraEm'] ?? null);
                    $this->info(strtoupper($alvo).': sessão mantida até '.($r['sessao']['expiraEm'] ?? '?').'.');
                }

                continue;
            }

            $codigo = $r['codigo'] ?? 'FALHA';
            Log::warning('Falha ao manter sessão eproc', ['tribunal' => $alvo, 'codigo' => $codigo]);
            $this->error(strtoupper($alvo).': manutenção falhou ('.$codigo.').');
            if ($codigo === 'SESSAO_EXPIRADA') {
                SessaoEprocGovbr::registrarCaida($alvo);
                $this->line('Refaça o login humano via VNC e execute tjsp-eproc:sessao-importar --tribunal='.$alvo.'.');
            } else {
                $this->line('Falha técnica: o jar foi preservado. Confira o RPA e a disponibilidade do portal.');
            }
            $saida = self::FAILURE;
        }

        return $saida;
    }
}

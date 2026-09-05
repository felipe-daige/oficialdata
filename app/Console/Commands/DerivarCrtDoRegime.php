<?php

namespace App\Console\Commands;

use App\Models\Cliente;
use App\Models\Participante;
use App\Services\Consultas\RegimeEstimadoResolver;
use App\Support\Crt;
use Illuminate\Console\Command;

/**
 * Backfill do CRT nas fichas que JÁ tinham regime consultado antes do
 * AtualizarFichaCadastralService passar a derivá-lo. Sem isto, quem consultou o CNPJ
 * meses atrás continua vendo "CRT não informado" no cadastro, mesmo com o regime na tela.
 *
 * Só preenche quem está vazio (o CRT posto na mão é a única fonte de excesso de
 * sublimite, CRT 2) e só a partir de regime REAL da RFB — regime estimado pelo sistema
 * é heurística de CNAE/porte, e um CRT chutado viraria alerta CRT_DIVERGENTE falso
 * contra o XML do contribuinte.
 */
class DerivarCrtDoRegime extends Command
{
    protected $signature = 'crt:derivar-do-regime {--dry-run : Só mostra o que mudaria, sem gravar}';

    protected $description = 'Preenche o CRT das fichas com regime tributário já consultado e CRT vazio';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $total = 0;

        foreach (['participante' => Participante::class, 'cliente' => Cliente::class] as $tipo => $classe) {
            $alvos = $classe::whereNull('crt')
                ->whereNotNull('regime_tributario')
                ->where('regime_tributario', '<>', '')
                ->where(function ($q) {
                    $q->whereNull('regime_tributario_origem')
                        ->orWhere('regime_tributario_origem', '<>', RegimeEstimadoResolver::ORIGEM);
                })
                ->get();

            foreach ($alvos as $alvo) {
                $crt = Crt::doRegime($alvo->regime_tributario);

                if ($crt === null) {
                    continue;
                }

                $this->line("  {$tipo} #{$alvo->id}: {$alvo->regime_tributario} → CRT {$crt}");

                if (! $dry) {
                    $alvo->forceFill(['crt' => $crt])->save();
                }

                $total++;
            }
        }

        $this->info(($dry ? '[dry-run] ' : '')."{$total} ficha(s) com CRT derivado.");

        return self::SUCCESS;
    }
}

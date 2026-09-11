<?php

namespace App\Console\Commands;

use App\Services\Investigacao\AvisarCruzamentos;
use Illuminate\Console\Command;

/**
 * Emite o aviso de que uma consulta já paga nomeou alguém que também está no cadastro do usuário.
 *
 * 🔴 **Não consulta origem e não cobra.** Relê `consulta_resultados` — ver {@see AvisarCruzamentos}.
 * Pode rodar quantas vezes quiser; o dedup por hash impede a sineta repetida.
 */
class AvisarCruzamentosCommand extends Command
{
    protected $signature = 'investigacao:avisar-cruzamentos {user? : ID da conta; omitido varre todas}';

    protected $description = 'Avisa quando uma consulta já paga nomeou alguém do próprio cadastro';

    public function handle(AvisarCruzamentos $servico): int
    {
        $userId = $this->argument('user');
        $inicio = microtime(true);

        $total = $servico->executar($userId !== null ? (int) $userId : null);

        $ms = round((microtime(true) - $inicio) * 1000);
        $escopo = $userId !== null ? "conta {$userId}" : 'todas as contas';

        $this->info("Cruzamentos registrados ({$escopo}): {$total} em {$ms} ms.");

        return self::SUCCESS;
    }
}

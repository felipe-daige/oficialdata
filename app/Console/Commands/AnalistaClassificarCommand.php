<?php

namespace App\Console\Commands;

use App\Services\Analista\ClassificadorEstados;
use Illuminate\Console\Command;

/**
 * Reclassifica todos os usuários em `usuario_estados`. Idempotente por estado: rodar duas vezes
 * seguidas não abre linha nova, só refresca a prioridade, que envelhece sozinha com os dias.
 */
class AnalistaClassificarCommand extends Command
{
    protected $signature = 'analista:classificar';

    protected $description = 'Classifica cada usuário em um estado de uso e registra as mudanças';

    public function handle(ClassificadorEstados $classificador): int
    {
        $entradas = $classificador->classificarTodos();
        $this->info("Entradas novas em estado: {$entradas}");

        return self::SUCCESS;
    }
}

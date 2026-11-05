<?php

namespace App\Console\Commands;

use App\Models\ParecerUso;
use App\Models\UsuarioEstado;
use App\Services\Analista\AnalistaParecer;
use Illuminate\Console\Command;

/**
 * Gera pareceres para quem está em estado aberto que pede atenção. `--limite` limita o gasto e a
 * atenção do dono. A prioridade só compara pessoas DENTRO do mesmo estado (os oito de
 * `uma_vez_e_sumiu` pontuam 0 e são o melhor alvo de crédito): os estados entram em rodízio, e dentro
 * de cada um manda a prioridade. `ativo` não entra.
 */
class AnalistaParecerCommand extends Command
{
    protected $signature = 'analista:parecer {--limite=3 : Quantos pareceres gerar nesta passada}';

    protected $description = 'Gera pareceres de IA para usuários em estados que pedem atenção';

    private const ESTADOS = [
        UsuarioEstado::PAROU_POS_FALHA, UsuarioEstado::PAGOU_SALDO_PARADO,
        UsuarioEstado::UMA_VEZ_E_SUMIU, UsuarioEstado::NUNCA_RODOU,
    ];

    public function handle(AnalistaParecer $analista): int
    {
        $limite = max(0, (int) $this->option('limite'));
        $filas = [];
        foreach (self::ESTADOS as $estado) {
            $filas[$estado] = UsuarioEstado::with('user')->where('estado', $estado)->whereNull('saiu_em')
                ->whereNotExists(fn ($q) => $q->from('pareceres_uso')
                    ->whereColumn('pareceres_uso.user_id', 'usuario_estados.user_id')
                    ->where('pareceres_uso.estado', $estado)->where('pareceres_uso.decisao', ParecerUso::PENDENTE))
                ->orderByDesc('prioridade')->orderBy('id')->limit($limite)->get()->all();
        }

        $gerados = 0;
        while ($gerados < $limite && array_filter($filas)) {
            foreach ($filas as $estado => &$fila) {
                if ($gerados >= $limite) {
                    break;
                }
                $linha = array_shift($fila);
                if ($linha === null || $linha->user === null) {
                    continue;
                }
                try {
                    $analista->gerar($linha->user, $estado);
                    $gerados++;
                } catch (\Throwable $e) {
                    $this->warn("Usuário {$linha->user_id}: {$e->getMessage()}");
                }
            }
            unset($fila);
        }

        $this->info("Pareceres gerados: {$gerados}");

        return self::SUCCESS;
    }
}

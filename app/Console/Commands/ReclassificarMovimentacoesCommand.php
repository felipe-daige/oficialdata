<?php

namespace App\Console\Commands;

use App\Models\ProcessoMovimentacao;
use App\Services\Monitoramento\ClassificadorMovimentacao;
use Illuminate\Console\Command;

/**
 * Reprocessa `tier`, `rotulo` e `prazo_inicio_em` das movimentações JÁ persistidas.
 *
 * O classificador roda uma vez só, no momento em que a movimentação entra (`PersistenciaProcessos`).
 * Quando ele aprende a reconhecer um sinal novo — foi o caso do decurso da leitura no portal
 * eletrônico — o acervo antigo continua com a classificação velha, e o prazo que passou a existir
 * fica invisível para sempre. Este comando fecha essa lacuna sem custo: o `texto` está no banco,
 * então reclassificar não gasta nenhuma chamada de fonte paga.
 *
 * `--dry-run` por padrão NÃO: quem chama um comando de backfill quer o backfill. O dry-run existe
 * como flag explícita para inspecionar antes.
 */
class ReclassificarMovimentacoesCommand extends Command
{
    protected $signature = 'monitoramento:reclassificar-movimentacoes
                            {--dry-run : Só relata o que mudaria, sem gravar}
                            {--user= : Limita a um user_id}';

    protected $description = 'Reprocessa tier/rotulo/prazo_inicio_em das movimentações já persistidas';

    public function handle(ClassificadorMovimentacao $classificador): int
    {
        $seco = (bool) $this->option('dry-run');
        $userId = $this->option('user');

        $query = ProcessoMovimentacao::query()->orderBy('id');

        if ($userId !== null) {
            $query->whereIn(
                'processo_id',
                \App\Models\Processo::where('user_id', (int) $userId)->select('id'),
            );
        }

        $lidas = 0;
        $alteradas = 0;
        $prazosNovos = 0;
        $tiersMudados = 0;

        // chunkById e não get(): o acervo cresce sem teto e carregar o texto integral de tudo de
        // uma vez é o caminho conhecido para OOM.
        $query->chunkById(500, function ($movs) use (
            $classificador, $seco, &$lidas, &$alteradas, &$prazosNovos, &$tiersMudados
        ) {
            foreach ($movs as $mov) {
                $lidas++;

                $sinais = $classificador->classificar(
                    (string) $mov->texto,
                    $mov->data?->toDateString(),
                );

                $prazoAtual = $mov->prazo_inicio_em?->toDateString();
                $mudou = false;

                if ($prazoAtual !== $sinais['prazo_inicio_em']) {
                    if ($prazoAtual === null) {
                        $prazosNovos++;
                    }
                    $mudou = true;
                }

                if ($mov->tier !== $sinais['tier']) {
                    $tiersMudados++;
                    $mudou = true;
                }

                if ($mov->rotulo !== $sinais['rotulo']) {
                    $mudou = true;
                }

                if (! $mudou) {
                    continue;
                }

                $alteradas++;

                if ($seco) {
                    $this->line(sprintf(
                        '  #%d %s  prazo %s → %s  tier %s → %s',
                        $mov->id,
                        $mov->data?->format('d/m/Y') ?? '—',
                        $prazoAtual ?? 'null',
                        $sinais['prazo_inicio_em'] ?? 'null',
                        $mov->tier,
                        $sinais['tier'],
                    ));

                    continue;
                }

                // `notificada_em` e `vespera_avisada_em` ficam INTOCADOS de propósito: reclassificar
                // não pode reabrir aviso de movimentação que o usuário já recebeu. E movimentação
                // antiga que agora virou crítica também não deve disparar e-mail retroativo — só
                // passa a existir na agenda e na timeline.
                $mov->forceFill([
                    'tier' => $sinais['tier'],
                    'rotulo' => $sinais['rotulo'],
                    'prazo_inicio_em' => $sinais['prazo_inicio_em'],
                ])->save();
            }
        });

        $this->info(sprintf(
            '%s | lidas: %d | alteradas: %d | prazos novos: %d | tiers mudados: %d',
            $seco ? 'DRY-RUN' : 'GRAVADO',
            $lidas,
            $alteradas,
            $prazosNovos,
            $tiersMudados,
        ));

        return self::SUCCESS;
    }
}

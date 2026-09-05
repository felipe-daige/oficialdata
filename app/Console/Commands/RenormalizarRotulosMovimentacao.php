<?php

namespace App\Console\Commands;

use App\Models\MovimentacaoRotulo;
use App\Models\ProcessoMovimentacao;
use App\Services\Monitoramento\ClassificadorMovimentacao;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Recalcula `rotulo` (e o tier derivado) das movimentações já gravadas com a normalização atual.
 *
 * Necessário sempre que `ClassificadorMovimentacao::rotulo()` muda: o rótulo é a CHAVE entre a
 * movimentação, o seed e o override do admin. Rótulos gravados com a regra antiga viram chaves
 * mortas — o admin classifica uma linha da fila e nenhuma movimentação obedece.
 *
 * Rodada de 2026-08-10: a regra antiga não cortava a cauda variável do texto, então cada
 * movimentação gerava um rótulo inédito (17 rótulos, 17 desconhecidos, nenhum repetido) e ainda
 * carregava CPF/RG/matrícula de terceiro para dentro da tabela e da tela do operador.
 *
 * Dry-run por padrão: mostra o de/para e não escreve. `--force` aplica.
 */
class RenormalizarRotulosMovimentacao extends Command
{
    protected $signature = 'movimentacao:renormalizar-rotulos {--force : aplica as mudanças (sem isto, só simula)}';

    protected $description = 'Recalcula o rótulo das movimentações com a normalização atual e reconstrói a fila de triagem';

    public function handle(ClassificadorMovimentacao $classificador): int
    {
        $aplicar = (bool) $this->option('force');

        // Overrides do admin precisam ser re-chaveados junto: o tier decidido continua valendo, só
        // muda a chave sob a qual ele é procurado. Perder isto desfaria a triagem em silêncio.
        $triagem = MovimentacaoRotulo::where('origem', 'triagem')->get();
        $reChave = [];
        foreach ($triagem as $linha) {
            $novo = $classificador->rotulo((string) ($linha->exemplo_texto ?: $linha->rotulo));
            if ($novo !== '' && $novo !== $linha->rotulo) {
                $reChave[$linha->rotulo] = $novo;
            }
        }

        $mudancas = 0;
        $total = 0;
        $amostra = [];

        ProcessoMovimentacao::select('id', 'texto', 'rotulo', 'tier')
            ->orderBy('id')
            ->chunkById(500, function ($lote) use ($classificador, $aplicar, &$mudancas, &$total, &$amostra) {
                foreach ($lote as $mov) {
                    $total++;
                    $novo = $classificador->rotulo((string) $mov->texto);
                    if ($novo === '' || $novo === $mov->rotulo) {
                        continue;
                    }

                    $mudancas++;
                    if (count($amostra) < 15) {
                        $amostra[] = [mb_substr((string) $mov->rotulo, 0, 60).'…', $novo];
                    }

                    if ($aplicar) {
                        // Só o rótulo aqui. O tier é recalculado depois, com a fila já reconstruída,
                        // para que o override re-chaveado do admin participe da decisão.
                        $mov->forceFill(['rotulo' => $novo])->saveQuietly();
                    }
                }
            });

        $this->info(sprintf('%d de %d movimentação(ões) mudam de rótulo.', $mudancas, $total));
        if ($amostra !== []) {
            $this->table(['antes', 'depois'], $amostra);
        }

        if (! $aplicar) {
            $this->warn('Simulação — nada foi gravado. Rode com --force para aplicar.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($reChave) {
            foreach ($reChave as $de => $para) {
                MovimentacaoRotulo::where('rotulo', $de)->update(['rotulo' => $para]);
                $this->line("triagem re-chaveada: {$de} → {$para}");
            }

            // A fila de desconhecidos é derivada: apagar e deixar a reclassificação repopular é
            // mais seguro do que tentar migrar chave a chave (e zera as chaves mortas de uma vez).
            MovimentacaoRotulo::where('origem', 'desconhecido')->delete();
        });

        MovimentacaoRotulo::limparCache();

        // Reclassifica com a fila limpa: repopula os desconhecidos e corrige o tier de quem mudou
        // de rótulo (rótulo novo pode casar um padrão do seed que o antigo, poluído, não casava).
        $tiers = 0;
        ProcessoMovimentacao::select('id', 'texto', 'rotulo', 'tier')
            ->orderBy('id')
            ->chunkById(500, function ($lote) use ($classificador, &$tiers) {
                foreach ($lote as $mov) {
                    $tier = $classificador->classificar((string) $mov->texto)['tier'];
                    if ($tier !== $mov->tier) {
                        $tiers++;
                        $mov->forceFill(['tier' => $tier])->saveQuietly();
                    }
                }
            });

        $this->info(sprintf(
            'Aplicado: %d rótulo(s) reescrito(s), %d tier(s) corrigido(s), fila de triagem com %d rótulo(s) a classificar.',
            $mudancas,
            $tiers,
            MovimentacaoRotulo::where('origem', 'desconhecido')->count(),
        ));

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Models\BemEncontrado;
use App\Support\Bem;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Backfill: o imóvel achado pela Pesquisa Nacional de Bens deixa de se dizer URBANO.
 *
 * ## Por que existe
 *
 * `PatrimonioService::dePesquisaPrevia()` carimbava `imovel_urbano` em toda linha da prévia do ONR.
 * O registro de imóveis **não separa zona**: matricula o apartamento e a fazenda na mesma
 * serventia, e o contrato do PNB (`ConsultaPesquisaPrevia_v4`) devolve `IDCartorio`,
 * `NomeCartorio`, `Matricula`, `UltimaAtualizacao` e `QtdeOcorrencias` — nenhum campo de zona.
 *
 * Em 2026-08-29 eram **722 linhas** em produção afirmando zona que a origem nunca disse, várias
 * delas no 1º RI de Dourados/MS, região agro. Advogado que lê "Imóvel urbano" sobre uma fazenda
 * decide penhora sobre uma premissa falsa. A projeção foi corrigida; este comando conserta o que
 * já estava gravado.
 *
 * ## Por que comando e não migration
 *
 * Regra dura do projeto: nunca criar migration nova. E, mesmo que se pudesse, isto não é mudança de
 * schema — é reescrita de dado derivado, que precisa de ensaio, contagem e reversão.
 *
 * ## Segurança
 *
 * - **Dry-run por padrão.** Sem `--force` ele só conta e mostra a amostra.
 * - **Recorte estreito**: `fonte = pesquisa_previa_bens` E `tipo = imovel_urbano`. Linha de outra
 *   fonte que porventura tenha o tipo antigo fica de pé — não sabemos por que ela existe, e o
 *   comando não adivinha.
 * - **`--reverter`** desfaz exatamente o mesmo recorte, para o caso de o backfill sair errado.
 * - Roda dentro de transação: ou tudo, ou nada.
 *
 * 🔴 A chave única de `bens_encontrados` é `(user_id, alvo_tipo, alvo_documento, tipo,
 * identificador)`. Trocar o `tipo` MOVE a linha dentro do índice, então o comando recusa a
 * conversão se o destino já existir para o mesmo alvo — seria violação de unique no meio do UPDATE,
 * e o rollback deixaria o backfill pela metade sem ninguém perceber.
 *
 *   php artisan bens:reclassificar-imoveis            # ensaio
 *   php artisan bens:reclassificar-imoveis --force    # aplica
 *   php artisan bens:reclassificar-imoveis --reverter --force
 */
class ReclassificarImoveisCommand extends Command
{
    protected $signature = 'bens:reclassificar-imoveis'
        .' {--force : aplica de verdade (sem a flag é só ensaio)}'
        .' {--reverter : volta imovel_matriculado para imovel_urbano no mesmo recorte}';

    protected $description = 'Converte o imóvel da Pesquisa Prévia do ONR de "urbano" para "com matrícula" — o registro não informa zona';

    public function handle(): int
    {
        $reverter = (bool) $this->option('reverter');
        $force = (bool) $this->option('force');

        $de = $reverter ? Bem::TIPO_IMOVEL_MATRICULADO : Bem::TIPO_IMOVEL_URBANO;
        $para = $reverter ? Bem::TIPO_IMOVEL_URBANO : Bem::TIPO_IMOVEL_MATRICULADO;

        $alvos = BemEncontrado::query()
            ->where('fonte', 'pesquisa_previa_bens')
            ->where('tipo', $de);

        $total = (clone $alvos)->count();

        $this->info(sprintf(
            '%s: %d linha(s) de `pesquisa_previa_bens` com tipo `%s` → `%s`.',
            $reverter ? 'REVERSÃO' : 'Reclassificação',
            $total,
            $de,
            $para,
        ));

        if ($total === 0) {
            $this->line('Nada a fazer.');

            return self::SUCCESS;
        }

        $amostra = (clone $alvos)->limit(5)->get(['id', 'alvo_documento', 'identificador', 'descricao', 'uf']);

        $this->table(
            ['id', 'documento', 'identificador', 'descrição', 'UF'],
            $amostra->map(fn ($b) => [
                $b->id,
                $b->alvo_documento,
                $b->identificador,
                mb_strimwidth((string) $b->descricao, 0, 48, '…'),
                $b->uf,
            ])->all(),
        );

        // Colisão de unique: o mesmo alvo já ter uma linha no tipo de DESTINO com o mesmo
        // identificador. Não deveria acontecer, mas "não deveria" não é trava.
        $colisoes = DB::table('bens_encontrados as origem')
            ->join('bens_encontrados as destino', function ($join) use ($para) {
                $join->on('origem.user_id', '=', 'destino.user_id')
                    ->on('origem.alvo_tipo', '=', 'destino.alvo_tipo')
                    ->on('origem.alvo_documento', '=', 'destino.alvo_documento')
                    ->on('origem.identificador', '=', 'destino.identificador')
                    ->where('destino.tipo', '=', $para);
            })
            ->where('origem.fonte', 'pesquisa_previa_bens')
            ->where('origem.tipo', $de)
            ->count();

        if ($colisoes > 0) {
            $this->error("{$colisoes} linha(s) colidiriam com uma já existente em `{$para}`. Resolva antes — o UPDATE violaria o índice único.");

            return self::FAILURE;
        }

        if (! $force) {
            $this->warn('Ensaio. Rode de novo com --force para aplicar.');

            return self::SUCCESS;
        }

        $afetadas = DB::transaction(fn () => $alvos->update(['tipo' => $para]));

        $this->info("{$afetadas} linha(s) atualizadas.");

        return self::SUCCESS;
    }
}

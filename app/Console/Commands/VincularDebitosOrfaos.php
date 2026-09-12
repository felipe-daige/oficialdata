<?php

namespace App\Console\Commands;

use App\Models\ConsultaLote;
use App\Models\SaldoTransacao;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Backfill do DÉBITO ÓRFÃO da consulta e do clearance.
 *
 * Até 2026-09-12 a linha do ledger nascia sem `source_type`/`source_id`: o contrato de execução
 * manda debitar ANTES de criar o lote (o lote é o comprovante do que foi cobrado), e ninguém
 * voltava para amarrar depois. Quem lê essa ligação são duas coisas que quebraram em silêncio:
 *
 *   1. a trilha `/app/admin/consultas`, que descobre o EXECUTOR de um lote pelo ledger — sem ela
 *      nenhum assento aparecia no filtro "Usuário (dono ou executor)", porque `user_id` é sempre
 *      o dono do caixa;
 *   2. o estorno, que herda o ator do débito de mesma origem (`SaldoService::atorDaTransacao`) —
 *      sem origem ele caía com ator nulo e devolvia dinheiro ao caixa sem devolver COTA a ninguém.
 *
 * 🔴 A chave de reconciliação é (dono, valor, instante), e é forte porque as três coisas são
 * escritas na MESMA requisição: `creditos_cobrados` guarda exatamente o que saiu do caixa, e o
 * `create()` do lote acontece no mesmo segundo do débito ou logo depois. Nunca ANTES — daí a
 * janela ser unilateral, e um lote ser reivindicado UMA vez só.
 *
 * 🔴 Duas passadas, e a ordem importa: a primeira exige o MESMO SEGUNDO, a segunda abre a janela.
 * Sem isso, um débito cujo lote nunca nasceu (a execução morreu antes do `create()`) rouba o lote
 * do débito seguinte e passa a exibir o executor errado na trilha. Aconteceu de verdade: a tx das
 * 02:08:48 de 2026-08-28 não tem lote, e o lote #427 é das 02:09:12 — mesmo segundo da tx 395.
 *
 * Deliberadamente conservador: débito sem candidato fica como está. O caso real é a investigação,
 * que cobra com `type = consulta_lote` e nunca abre lote — casar por valor ali inventaria uma
 * origem que não existe.
 *
 * Idempotente: rodar de novo não tem o que fazer.
 */
class VincularDebitosOrfaos extends Command
{
    protected $signature = 'saldo:vincular-debitos-orfaos
        {--dry-run : Não grava, só relata o que seria amarrado}';

    protected $description = 'Amarra ao lote os débitos de consulta/clearance que ficaram sem origem no ledger, e devolve o ator aos estornos órfãos.';

    /** Tipos cujo débito paga um `ConsultaLote`. */
    private const TIPOS = ['consulta_lote', 'clearance_lote', 'consulta_retry'];

    /** Folga para o `create()` do lote depois do débito, na mesma requisição. */
    private const JANELA_SEGUNDOS = 60;

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $prefixo = $dryRun ? '[dry-run] ' : '';

        $amarrados = $this->amarrarDebitos($dryRun);
        $herdados = $this->herdarAtorDosEstornos($dryRun, $amarrados);

        $vinculados = count($amarrados);

        $this->info("{$prefixo}Débitos amarrados ao lote: {$vinculados}");
        $this->info("{$prefixo}Estornos que herdaram o ator: {$herdados}");

        return self::SUCCESS;
    }

    /**
     * @return array<int, int|null> lote => ator do débito que o pagou, do que foi amarrado agora
     */
    private function amarrarDebitos(bool $dryRun): array
    {
        // Lotes já reivindicados nesta rodada (e nas anteriores): um comprovante, um débito.
        $reivindicados = SaldoTransacao::where('source_type', ConsultaLote::class)
            ->where('amount', '<', 0)
            ->pluck('source_id')
            ->filter()
            ->flip()
            ->all();

        $orfaos = SaldoTransacao::whereNull('source_type')
            ->where('amount', '<', 0)
            ->whereIn('type', self::TIPOS)
            ->orderBy('id')
            ->get();

        $pendentes = $orfaos->all();
        $amarrados = [];

        // Passada 1: mesmo segundo. Passada 2: o resto da janela, só com o que sobrou dos dois
        // lados — quem já tem lote exato saiu, e o lote que ele levou saiu junto.
        foreach ([0, self::JANELA_SEGUNDOS] as $folga) {
            $sobraram = [];

            foreach ($pendentes as $debito) {
                $lote = $this->loteDoDebito($debito, $reivindicados, $folga);

                if ($lote === null) {
                    $sobraram[] = $debito;

                    continue;
                }

                $reivindicados[$lote->id] = true;
                $amarrados[$lote->id] = $debito->actor_user_id;

                $this->line(sprintf(
                    '  tx #%d (R$ %s, %s) → lote #%d',
                    $debito->id,
                    number_format(abs((float) $debito->amount), 2, ',', '.'),
                    $debito->created_at,
                    $lote->id
                ));

                if (! $dryRun) {
                    $debito->forceFill([
                        'source_type' => ConsultaLote::class,
                        'source_id' => $lote->id,
                    ])->save();
                }
            }

            $pendentes = $sobraram;
        }

        foreach ($pendentes as $debito) {
            $this->line(sprintf(
                '  tx #%d (R$ %s, %s) → sem lote correspondente, deixado como está',
                $debito->id,
                number_format(abs((float) $debito->amount), 2, ',', '.'),
                $debito->created_at
            ));
        }

        return $amarrados;
    }

    /**
     * @param  array<int, mixed>  $reivindicados
     */
    private function loteDoDebito(SaldoTransacao $debito, array $reivindicados, int $folga): ?ConsultaLote
    {
        return ConsultaLote::where('user_id', $debito->user_id)
            ->whereRaw('creditos_cobrados = ?', [abs((float) $debito->amount)])
            ->where('created_at', '>=', $debito->created_at)
            ->where('created_at', '<=', $debito->created_at->copy()->addSeconds($folga))
            ->whereNotIn('id', array_keys($reivindicados) ?: [0])
            ->orderBy('created_at')
            ->orderBy('id')
            ->first();
    }

    /**
     * Estorno gravado no worker nasce sem ator (não há requisição, logo não há `AccountContext`).
     * Com o débito já amarrado, quem pagou volta a ser conhecido — e a cota do membro volta junto.
     *
     * Recebe o que a passada anterior amarrou porque no ensaio nada foi gravado: sem isso o
     * `--dry-run` relataria zero estorno e o operador aprovaria uma rodada que mexe em cota.
     *
     * @param  array<int, int|null>  $amarradosAgora  lote => ator
     */
    private function herdarAtorDosEstornos(bool $dryRun, array $amarradosAgora): int
    {
        $atorPorLote = SaldoTransacao::where('source_type', ConsultaLote::class)
            ->where('amount', '<', 0)
            ->whereNotNull('actor_user_id')
            ->orderBy('id')
            ->pluck('actor_user_id', 'source_id');

        foreach ($amarradosAgora as $loteId => $ator) {
            if ($ator !== null && ! $atorPorLote->has($loteId)) {
                $atorPorLote->put($loteId, $ator);
            }
        }

        $estornos = SaldoTransacao::where('source_type', ConsultaLote::class)
            ->where('amount', '>', 0)
            ->whereNull('actor_user_id')
            ->whereIn('source_id', $atorPorLote->keys())
            ->get();

        foreach ($estornos as $estorno) {
            $ator = (int) $atorPorLote[$estorno->source_id];
            $this->line("  tx #{$estorno->id} (estorno do lote #{$estorno->source_id}) → ator {$ator}");

            if (! $dryRun) {
                DB::table('credit_transactions')->where('id', $estorno->id)->update(['actor_user_id' => $ator]);
            }
        }

        return $estornos->count();
    }
}

<?php

namespace App\Console\Commands;

use App\Models\ParecerUso;
use App\Models\SaldoTransacao;
use Illuminate\Console\Command;

/**
 * Mede o placar honesto da campanha: quanto do crédito aprovado a pessoa GASTOU em 14 dias.
 * Crédito concedido não é resultado; crédito usado é.
 *
 * Fonte: `credit_transactions.valor_campanha`, a fatia de campanha de cada lançamento. Débito
 * (amount < 0) soma o que a campanha pagou; estorno (amount > 0) grava o que de fato VOLTOU ao balde
 * (SaldoService::adicionar) e subtrai. Resultado = consumo líquido, o mesmo da identidade do balde.
 * Expiração não grava `valor_campanha`, então crédito vencido não conta como gasto.
 *
 * 🔴 Janela [creditado_em, creditado_em + 14 dias] calculada no PHP: o Postgres roda em
 * America/Sao_Paulo e as colunas são UTC naive; `now()` do SQL erraria 3 horas.
 *
 * Idempotência: o valor é função determinística do extrato, então rodar de novo regrava o mesmo
 * número. Parecer com janela aberta é recalculado a cada rodada (valor parcial). Fechada a janela,
 * ainda se recalcula por CARENCIA_DIAS (estorno tardio de um lote da janela ainda entra) e depois
 * CONGELA: nunca mais é tocado, para o histórico não se mexer sob a análise. Parecer nunca medido
 * (null) é medido mesmo velho.
 */
class AnalistaMedirCommand extends Command
{
    protected $signature = 'analista:medir';

    protected $description = 'Preenche pareceres_uso.gasto_em_14d: quanto do crédito de campanha foi gasto em 14 dias';

    public const JANELA_DIAS = 14;

    /** Dias após o fim da janela em que ainda se recalcula, para absorver estornos tardios. */
    public const CARENCIA_DIAS = 3;

    public function handle(): int
    {
        $congelaAntes = now()->subDays(self::JANELA_DIAS + self::CARENCIA_DIAS);
        $medidos = 0;

        ParecerUso::query()
            ->whereNotNull('creditado_em')
            ->where(fn ($q) => $q->whereNull('gasto_em_14d')->orWhere('creditado_em', '>', $congelaAntes))
            ->each(function (ParecerUso $p) use (&$medidos) {
                $inicio = $p->creditado_em;
                $fim = $inicio->copy()->addDays(self::JANELA_DIAS);

                $linhas = SaldoTransacao::where('user_id', $p->user_id)
                    ->where('valor_campanha', '>', 0)
                    ->where('created_at', '>=', $inicio)->where('created_at', '<=', $fim)
                    ->get(['amount', 'valor_campanha']);

                $gasto = 0.0;
                foreach ($linhas as $l) {
                    $gasto += (float) $l->amount < 0 ? (float) $l->valor_campanha : -(float) $l->valor_campanha;
                }

                $p->forceFill(['gasto_em_14d' => round(max(0.0, $gasto), 2)])->save();
                $medidos++;
            });

        $this->info("Pareceres medidos: {$medidos}");

        return self::SUCCESS;
    }
}

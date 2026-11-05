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
 * 🔴 A semântica é LÍQUIDO DOS ESTORNOS QUE CAÍRAM DENTRO DA JANELA, e não "líquido de todo
 * estorno daquele gasto". Estorno carimba `created_at` no momento em que acontece, então um lote
 * gasto no dia 2 e estornado no dia 20 fica para sempre contado como gasto — recalcular não muda
 * isso. Aceito de propósito: atribuir o estorno à data do débito de origem é mudança maior do que
 * este número merece, e a rota lenta (certidão, emolumento) nem consome crédito de campanha.
 *
 * Idempotência: o valor é função determinística do extrato, então rodar de novo regrava o mesmo
 * número. Parecer com janela aberta é recalculado a cada rodada (valor parcial). Fechada a janela,
 * ainda se recalcula por CARENCIA_DIAS e depois CONGELA: nunca mais é tocado, para o histórico não
 * se mexer sob a análise. A carência é load-bearing, mas não pelo estorno tardio: ela garante ao
 * menos duas passadas depois da janela fechar, então gasto no dia 13-14 nunca escapa de uma rodada
 * diária. Parecer nunca medido (null) é medido mesmo velho.
 */
class AnalistaMedirCommand extends Command
{
    protected $signature = 'analista:medir';

    protected $description = 'Preenche pareceres_uso.gasto_em_14d: quanto do crédito de campanha foi gasto em 14 dias';

    public const JANELA_DIAS = 14;

    /** Dias após o fim da janela em que ainda se recalcula, para a rodada diária não perder o dia 14. */
    public const CARENCIA_DIAS = 3;

    public function handle(): int
    {
        $congelaAntes = now()->subDays(self::JANELA_DIAS + self::CARENCIA_DIAS);
        $medidos = 0;

        ParecerUso::query()
            ->whereNotNull('creditado_em')
            ->where(fn ($q) => $q->whereNull('gasto_em_14d')->orWhere('creditado_em', '>', $congelaAntes))
            ->with('user')
            ->chunkById(500, function ($pareceres) use (&$medidos) {
                foreach ($pareceres as $p) {
                    $this->medir($p);
                    $medidos++;
                }
            });

        $this->info("Pareceres medidos: {$medidos}");

        return self::SUCCESS;
    }

    /**
     * 🔴 O extrato é do DONO da conta, não do `user_id` do parecer: `debitar`, `adicionar` e
     * `concederCreditoCampanha` abrem todos com `accountOwner()`. Lendo o id cru, se um dono
     * classificado virar membro de outra conta, a consulta devolve vazio e a tela diz
     * "R$ 0,00 gastos de R$ 20,00" — que se lê como "ninguém usa, mate a campanha".
     */
    private function medir(ParecerUso $p): void
    {
        $dono = $p->user?->accountOwner();
        if ($dono === null) {
            return;
        }

        $inicio = $p->creditado_em;
        $fim = $inicio->copy()->addDays(self::JANELA_DIAS);

        $linhas = SaldoTransacao::where('user_id', $dono->id)
            ->where('valor_campanha', '>', 0)
            ->where('created_at', '>=', $inicio)->where('created_at', '<=', $fim)
            ->get(['amount', 'valor_campanha']);

        $gasto = 0.0;
        foreach ($linhas as $l) {
            // Débito (amount < 0) é consumo; estorno (amount > 0) devolveu ao balde e subtrai.
            $gasto += ((float) $l->amount < 0) ? (float) $l->valor_campanha : -(float) $l->valor_campanha;
        }

        // `max` é cinto e suspensório: dinheiro de campanha só existe depois da concessão, e o
        // estorno herda a fatia do débito de origem, então negativo é inalcançável hoje.
        $p->forceFill(['gasto_em_14d' => round(max(0.0, $gasto), 2)])->save();
    }
}

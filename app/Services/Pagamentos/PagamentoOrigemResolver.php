<?php

namespace App\Services\Pagamentos;

use App\Services\Pagamentos\Contracts\PagamentoOrigem;
use App\Services\Pagamentos\Dto\ComprovantePagamento;
use App\Services\Pagamentos\Dto\GuiaPendente;
use Illuminate\Support\Facades\DB;

/**
 * Escolhe o trilho que paga a origem e aplica o teto diário antes de qualquer pagamento.
 *
 * 🔴 O trilho vem do CONFIG, nunca do tribunal: `PagamentoOrigem::para($origem)` recebe o slug do
 * tribunal só porque um trilho futuro (ex.: `btg`) pode precisar de conta bancária diferente por
 * praça — hoje só existe `assistido`, e o `match` não finge que `btg` já existe.
 */
class PagamentoOrigemResolver
{
    /**
     * 🔴 Fuso do TETO, não dos dados. `created_at` em `provedor_custos` continua em UTC — não
     * mexer nisso, é a convenção do projeto (Laravel/Postgres em UTC; ver CLAUDE.md). Mas o
     * TETO é um limite OPERACIONAL ("quanto gastamos hoje"), e "hoje" para quem opera é o
     * calendário de São Paulo. Usar `today()`/`whereDate()` sem fuso resolve no timezone padrão
     * do PHP (`config/app.php` fixa `UTC`), e como São Paulo é UTC-3 sem horário de verão, a
     * virada do dia UTC cai às 21h operacionais — o teto zerava 3h mais cedo todo dia,
     * liberando outros R$ 200 "de graça" no mesmo dia-calendário humano. Não criar helper
     * compartilhado aqui: o literal já se repete em outras classes (ex.:
     * `ExpedienteCartorio::timezone()`), e centralizar é decisão de arquitetura fora deste fix.
     */
    private const FUSO_OPERACIONAL = 'America/Sao_Paulo';

    public function para(string $origem): PagamentoOrigem
    {
        return match ((string) config('pagamentos.trilho')) {
            // 'btg' entra na Task 11; até lá o resolver não finge que existe.
            default => new PagamentoAssistido,
        };
    }

    /**
     * 🔴 O freio vem ANTES de enfileirar. Enfileirar e barrar depois deixaria a fila do operador
     * cheia de guias que ninguém deve pagar — e alguém pagaria.
     */
    public function pagarComTeto(GuiaPendente $guia): ComprovantePagamento
    {
        $inicioDoDia = now(self::FUSO_OPERACIONAL)->startOfDay()->utc();
        $fimDoDia = now(self::FUSO_OPERACIONAL)->endOfDay()->utc();

        $gastoHoje = (float) DB::table('provedor_custos')
            ->whereBetween('created_at', [$inicioDoDia, $fimDoDia])
            ->where('provedor', 'like', 'custas_%')
            ->sum('custo_reais');

        $teto = (float) config('pagamentos.teto_dia_reais');

        if ($gastoHoje + $guia->valor > $teto) {
            throw new PagamentoRecusado(
                'TETO_DIARIO',
                "Guia de R\$ {$guia->valor} estouraria o teto diário de R\$ {$teto} (já gastos R\$ {$gastoHoje})."
            );
        }

        return $this->para($guia->origem)->pagar($guia);
    }
}
